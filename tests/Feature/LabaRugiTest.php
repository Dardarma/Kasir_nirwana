<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabaRugiTest extends TestCase
{
    use RefreshDatabase;

    public function test_excludes_cancelled_and_non_financial_transactions_and_routes_overpayments(): void
    {
        $user = $this->viewer();

        // Active penjualan: overpaid by 150.000 -> Utang += 150.000, Piutang += 0
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'AS20261206001',
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'jenis_transaksi' => 'penjualan',
            'total_bayar' => 300000,
            'customer_bayar' => 450000,
        ]);

        // Active penjualan: unpaid 90.000 -> Piutang += 90.000 (must NOT be offset by overpayment above)
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'AS20261206002',
            'status' => 'aktif',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'penjualan',
            'total_bayar' => 90000,
            'customer_bayar' => 0,
        ]);

        // Active pembelian: underpaid by 50.000 -> Utang += 50.000
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'BELI20261206001',
            'status' => 'aktif',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'pembelian',
            'total_bayar' => 200000,
            'customer_bayar' => 150000,
        ]);

        // Active pembelian: overpaid by 25.000 -> Piutang += 25.000
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'BELI20261206002',
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'jenis_transaksi' => 'pembelian',
            'total_bayar' => 100000,
            'customer_bayar' => 125000,
        ]);

        // Cancelled pembelian & penjualan (must be completely ignored)
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'BELI20261206003',
            'status' => 'dibatalkan',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'pembelian',
            'total_bayar' => 5000000,
            'customer_bayar' => 0,
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'AS20261206003',
            'status' => 'dibatalkan',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'penjualan',
            'total_bayar' => 4000000,
            'customer_bayar' => 0,
        ]);

        // Produksi & pemakaian on another day (must NOT create a Rp 0 row)
        Transaksi::create([
            'tanggal' => '2026-12-07',
            'kode_transaksi' => 'PROD20261207001',
            'status' => 'aktif',
            'jenis_transaksi' => 'produksi',
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-07',
            'kode_transaksi' => 'PAKAI20261207001',
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'jenis_transaksi' => 'pemakaian',
            'total_bayar' => 0,
            'customer_bayar' => 0,
        ]);

        $response = $this->actingAs($user)->get('/laba-rugi?month=2026-12');
        $response->assertOk();

        $rows = $response->viewData('data');
        $summary = $response->viewData('summary');

        $this->assertCount(1, $rows);
        $row = $rows->first();

        // Pemasukan = 300.000 + 90.000 = 390.000
        // Pengeluaran = 200.000 + 100.000 = 300.000
        // Utang = 150.000 (overpaid penjualan) + 50.000 (underpaid pembelian) = 200.000
        // Piutang = 90.000 (underpaid penjualan) + 25.000 (overpaid pembelian) = 115.000
        // Laba/Rugi = 390.000 - 300.000 = 90.000
        $this->assertSame('2026-12-06', $row->tanggal);
        $this->assertEquals(200000, (int) $row->hutang);
        $this->assertEquals(115000, (int) $row->piutang);
        $this->assertEquals(390000, (int) $row->pemasukan);
        $this->assertEquals(300000, (int) $row->pengeluaran);
        $this->assertEquals(90000, (int) $row->laba_rugi);

        $this->assertEquals(200000, (int) $summary->hutang);
        $this->assertEquals(115000, (int) $summary->piutang);
        $this->assertEquals(390000, (int) $summary->pemasukan);
        $this->assertEquals(300000, (int) $summary->pengeluaran);
        $this->assertEquals(90000, (int) $summary->laba_rugi);
    }

    public function test_monthly_summary_includes_all_pages_when_paginated(): void
    {
        $user = $this->viewer();

        for ($day = 1; $day <= 12; $day++) {
            $date = sprintf('2026-12-%02d', $day);
            Transaksi::create([
                'tanggal' => $date,
                'kode_transaksi' => sprintf('AS202612%02d001', $day),
                'status' => 'aktif',
                'status_pembayaran' => 'lunas',
                'jenis_transaksi' => 'penjualan',
                'total_bayar' => 100000,
                'customer_bayar' => 100000,
            ]);
        }

        $response = $this->actingAs($user)->get('/laba-rugi?month=2026-12&paginate=10');
        $response->assertOk();

        $rows = $response->viewData('data');
        $summary = $response->viewData('summary');

        $this->assertCount(10, $rows);
        $this->assertSame(12, $rows->total());
        $this->assertEquals(1200000, (int) $summary->pemasukan);
        $this->assertEquals(1200000, (int) $summary->laba_rugi);
    }

    public function test_detail_endpoint_returns_per_transaction_breakdown_with_status_and_flow(): void
    {
        $user = $this->viewer();

        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'AS20261206001',
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'jenis_transaksi' => 'penjualan',
            'total_bayar' => 300000,
            'customer_bayar' => 300000,
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'AS20261206002',
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'jenis_transaksi' => 'penjualan',
            'total_bayar' => 300000,
            'customer_bayar' => 450000,
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'AS20261206003',
            'status' => 'aktif',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'penjualan',
            'total_bayar' => 90000,
            'customer_bayar' => 0,
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'BELI20261206001',
            'status' => 'aktif',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'pembelian',
            'total_bayar' => 200000,
            'customer_bayar' => 150000,
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'BELI20261206002',
            'status' => 'aktif',
            'status_pembayaran' => 'lunas',
            'jenis_transaksi' => 'pembelian',
            'total_bayar' => 100000,
            'customer_bayar' => 125000,
        ]);
        Transaksi::create([
            'tanggal' => '2026-12-06',
            'kode_transaksi' => 'BELI20261206999',
            'status' => 'dibatalkan',
            'status_pembayaran' => 'belum_lunas',
            'jenis_transaksi' => 'pembelian',
            'total_bayar' => 999000,
            'customer_bayar' => 0,
        ]);

        $page = $this->actingAs($user)->get('/laba-rugi?month=2026-12');
        $page->assertOk();
        $page->assertSee('btn-laba-rugi-detail', false);
        $page->assertSee('/laba-rugi/2026-12-06/detail', false);

        $detail = $this->actingAs($user)->getJson('/laba-rugi/2026-12-06/detail');
        $detail->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('tanggal', '06-12-2026')
            ->assertJsonPath('summary.hutang', 200000)
            ->assertJsonPath('summary.piutang', 115000)
            ->assertJsonPath('summary.pemasukan', 690000)
            ->assertJsonPath('summary.pengeluaran', 300000)
            ->assertJsonPath('summary.laba_rugi', 390000);

        $byCode = collect($detail->json('data'))->keyBy('kode_transaksi');
        $this->assertCount(5, $byCode);
        $this->assertFalse($byCode->has('BELI20261206999'));

        $this->assertSame('lunas', $byCode['AS20261206001']['status']);
        $this->assertSame('pemasukan', $byCode['AS20261206001']['arus']);
        $this->assertSame(300000, $byCode['AS20261206001']['total']);
        $this->assertNull($byCode['AS20261206001']['detail_url']);

        $this->assertSame('utang', $byCode['AS20261206002']['status']);
        $this->assertSame(150000, $byCode['AS20261206002']['nominal_selisih']);
        $this->assertSame('pemasukan', $byCode['AS20261206002']['arus']);

        $this->assertSame('piutang', $byCode['AS20261206003']['status']);
        $this->assertSame(90000, $byCode['AS20261206003']['nominal_selisih']);
        $this->assertSame('pemasukan', $byCode['AS20261206003']['arus']);

        $this->assertSame('utang', $byCode['BELI20261206001']['status']);
        $this->assertSame(50000, $byCode['BELI20261206001']['nominal_selisih']);
        $this->assertSame('pengeluaran', $byCode['BELI20261206001']['arus']);
        $this->assertNull($byCode['BELI20261206001']['detail_url']);

        $this->assertSame('piutang', $byCode['BELI20261206002']['status']);
        $this->assertSame(25000, $byCode['BELI20261206002']['nominal_selisih']);
        $this->assertSame('pengeluaran', $byCode['BELI20261206002']['arus']);

        // User with kasir.view and pembelian.view gets direct filtered links
        $fullViewer = $this->viewer(['kasir.view', 'pembelian.view']);
        $detailWithLinks = $this->actingAs($fullViewer)->getJson('/laba-rugi/2026-12-06/detail');
        $detailWithLinks->assertOk();
        $linkedByCode = collect($detailWithLinks->json('data'))->keyBy('kode_transaksi');

        $this->assertSame('/kasir/list?table_search=AS20261206001', $linkedByCode['AS20261206001']['detail_url']);
        $this->assertSame('/pembelian/list?table_search=BELI20261206001', $linkedByCode['BELI20261206001']['detail_url']);

        $this->actingAs($fullViewer)->get($linkedByCode['AS20261206001']['detail_url'])
            ->assertOk()
            ->assertSee('AS20261206001')
            ->assertDontSee('AS20261206002');

        $this->actingAs($fullViewer)->get($linkedByCode['BELI20261206001']['detail_url'])
            ->assertOk()
            ->assertSee('BELI20261206001')
            ->assertDontSee('BELI20261206002');

        $this->actingAs($user)->getJson('/laba-rugi/2026-02-30/detail')->assertStatus(422);
    }

    private function viewer(array $extraPermissions = []): User
    {
        $slugs = array_unique(array_merge(['laba-rugi.view'], $extraPermissions));
        $role = Role::create([
            'name' => 'Lihat Laba Rugi ' . implode('-', $slugs),
            'slug' => 'lihat-laba-rugi-' . substr(md5(implode(',', $slugs)), 0, 8),
            'is_active' => true,
        ]);

        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug]);
            $role->permissions()->attach($permission);
        }

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
