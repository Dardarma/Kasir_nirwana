<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\PrintJob;
use App\Models\Role;
use App\Models\Transaksi;
use App\Models\Transaksi_detail;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThermalPrintQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config()->set('thermal_print.enabled', true);
        config()->set('thermal_print.agent_token', 'test-agent-secret-token');
        config()->set('thermal_print.paper_width', 58);
        config()->set('thermal_print.job_ttl_minutes', 10);
    }

    public function test_enqueue_requires_auth_and_kasir_view_permission(): void
    {
        $transaksi = $this->createSaleTransaction();

        $this->postJson(route('kasir.nota', ['id' => $transaksi->id]))
            ->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->postJson(route('kasir.nota', ['id' => $transaksi->id]))
            ->assertForbidden();
    }

    public function test_print_agent_endpoints_require_valid_bearer_token(): void
    {
        $this->getJson('/api/print-agent/health')->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer wrong-token')
            ->getJson('/api/print-agent/health')
            ->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->getJson('/api/print-agent/health')
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'paper_width' => 58,
                'pending_count' => 0,
            ]);
    }

    public function test_full_print_queue_lifecycle_enqueue_claim_complete_and_fail(): void
    {
        $user = $this->createSuperAdmin();
        $transaksi = $this->createSaleTransaction();

        $enqueueRes = $this->actingAs($user)
            ->postJson(route('kasir.nota', ['id' => $transaksi->id]))
            ->assertCreated()
            ->assertJson([
                'status' => 'queued',
                'kode_transaksi' => 'AS-20261216-0001',
                'paper_width' => 58,
            ]);

        $jobId = $enqueueRes->json('print_job_id');

        // Claim next job
        $claimRes = $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->postJson('/api/print-agent/jobs/next')
            ->assertOk();

        $this->assertSame($jobId, $claimRes->json('job.id'));
        $this->assertSame('AS-20261216-0001', $claimRes->json('job.kode_transaksi'));
        $this->assertNotEmpty($claimRes->json('job.payload_base64'));
        $this->assertStringContainsString('KASIR NIRWANA', $claimRes->json('job.preview_text'));
        $this->assertStringContainsString('Kerupuk Udang Super', $claimRes->json('job.preview_text'));

        // Calling next again returns null (no duplicate claim)
        $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->postJson('/api/print-agent/jobs/next')
            ->assertOk()
            ->assertExactJson(['job' => null]);

        // Complete job
        $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->postJson("/api/print-agent/jobs/{$jobId}/complete")
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => PrintJob::STATUS_DONE]);

        $job = PrintJob::findOrFail($jobId);
        $this->assertSame(PrintJob::STATUS_DONE, $job->status);
        $this->assertNotNull($job->printed_at);

        // Enqueue second job and mark failed
        $secondId = $this->actingAs($user)
            ->postJson(route('kasir.nota', ['id' => $transaksi->id]), ['paper_width' => 80])
            ->assertCreated()
            ->assertJson(['paper_width' => 80])
            ->json('print_job_id');

        $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->postJson('/api/print-agent/jobs/next')
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->postJson("/api/print-agent/jobs/{$secondId}/fail", [
                'error_message' => 'Printer offline',
            ])
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => PrintJob::STATUS_FAILED]);

        $this->assertSame('Printer offline', PrintJob::findOrFail($secondId)->error_message);
    }

    public function test_stale_pending_jobs_are_expired_automatically(): void
    {
        $user = $this->createSuperAdmin();
        $transaksi = $this->createSaleTransaction();

        $jobId = $this->actingAs($user)
            ->postJson(route('kasir.nota', ['id' => $transaksi->id]))
            ->assertCreated()
            ->json('print_job_id');

        PrintJob::where('id', $jobId)->update([
            'created_at' => now()->subMinutes(15),
        ]);

        $this->withHeader('Authorization', 'Bearer test-agent-secret-token')
            ->postJson('/api/print-agent/jobs/next')
            ->assertOk()
            ->assertExactJson(['job' => null]);

        $this->assertSame(PrintJob::STATUS_EXPIRED, PrintJob::findOrFail($jobId)->status);
    }

    public function test_when_thermal_print_is_disabled_nota_downloads_pdf(): void
    {
        config()->set('thermal_print.enabled', false);

        $user = $this->createSuperAdmin();
        $transaksi = $this->createSaleTransaction();

        $res = $this->actingAs($user)
            ->get(route('kasir.nota', ['id' => $transaksi->id]))
            ->assertOk();

        $this->assertStringContainsString('%PDF-1.4', $res->streamedContent());
        $this->assertDatabaseCount('print_jobs', 0);
    }

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create();
        $role = Role::where('slug', 'super-admin')->firstOrFail();
        $user->roles()->attach($role->id);

        return $user;
    }

    private function createSaleTransaction(): Transaksi
    {
        $barang = Barang::create([
            'nama_barang' => 'Kerupuk Udang Super',
            'satuan' => 'kg',
            'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku',
            'harga' => 25000,
        ]);

        $transaksi = Transaksi::create([
            'kode_transaksi' => 'AS-20261216-0001',
            'jenis_transaksi' => 'penjualan',
            'tanggal' => '2026-12-16',
            'customer' => 'Toko Berkah',
            'total_bayar' => 50000,
            'customer_bayar' => 50000,
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'metode_pembayaran' => 'tunai',
        ]);

        Transaksi_detail::create([
            'transaksi_id' => $transaksi->id,
            'barang_id' => $barang->id,
            'nama_barang' => 'Kerupuk Udang Super',
            'kategori_barang' => 'produksi',
            'jumlah' => 2,
            'jumlah_satuan_terkecil' => 2000,
            'satuan' => 'kg',
            'harga_satuan' => 25000,
            'subtotal' => 50000,
        ]);

        return $transaksi;
    }
}
