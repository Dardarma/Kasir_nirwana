<?php

namespace Tests\Feature;

use App\Models\{Barang, Customer, Permission, Role, Satuan, Stok_masuk, Stok_keluar, sub_barang, Transaksi, User};
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TransactionRevisionTest extends TestCase
{
    use RefreshDatabase;

    private Barang $barang;
    private sub_barang $sub;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', 'super-admin')->sole());
        $this->actingAs($user);
        $this->barang = Barang::create(['nama_barang' => 'Nugget', 'kategori' => 'jadi', 'sub_kategori' => 'produk_jadi', 'satuan' => 'gram', 'harga' => 1000]);
        $this->customer = Customer::create(['name' => 'Umum', 'status' => 'aktif']);
        $this->sub = sub_barang::create(['barang_id' => $this->barang->id, 'customer_id' => $this->customer->id, 'sub_nama' => 'Nugget Umum', 'satuan' => 'kg', 'satuan_terkecil' => 'gram', 'harga' => 10000]);
    }

    public function test_quantity_column_rename_preserves_existing_transactions_and_stock(): void
    {
        $transaction = $this->production();
        $detail = $transaction->transaksiDetail()->sole();
        $beforeDetail = (array) DB::table('transaksi_detail')->where('id', $detail->id)->first();
        $beforeStock = DB::table('stok_masuk')->get()->map(fn ($row) => (array) $row)->all();
        $migration = require database_path('migrations/2026_11_30_000001_rename_jumlah_gram_in_transaksi_detail.php');

        $migration->down();
        $this->assertEquals($beforeDetail['jumlah_satuan_terkecil'], DB::table('transaksi_detail')->where('id', $detail->id)->value('jumlah_gram'));
        $migration->up();

        $this->assertEquals($beforeDetail, (array) DB::table('transaksi_detail')->where('id', $detail->id)->first());
        $this->assertEquals($beforeStock, DB::table('stok_masuk')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertDatabaseHas('transaksi', ['id' => $transaction->id, 'status' => 'aktif']);
    }

    public function test_purchase_and_usage_revisions_preserve_history_and_prevent_negative_stock(): void
    {
        $this->barang->update(['kategori' => 'produksi', 'sub_kategori' => 'bahan_baku']);
        $payload = ['tanggal' => '2026-12-02', 'bayar' => 0, 'customer_bayar' => 0,
            'metode_pembayaran' => 'tunai', 'items' => [[
                'barang_id' => $this->barang->id, 'nama_barang' => 'Nugget',
                'jumlah' => 10, 'satuan' => 'kg', 'harga' => 1000,
            ]]];
        $purchase = $this->postJson(route('pembelian.store'), $payload)->assertOk();
        $old = Transaksi::findOrFail($purchase->json('transaksi_id'));
        $this->get(route('pembelian.edit', $old->id))->assertOk()->assertSee('Edit Pembelian');
        $usagePayload = $payload;
        $usagePayload['items'][0]['jumlah'] = 8;
        $usage = $this->postJson(route('pemakaian.store'), $usagePayload)->assertOk();
        $oldUsage = Transaksi::findOrFail($usage->json('transaksi_id'));
        $this->get(route('pemakaian.edit', $oldUsage->id))->assertOk()->assertSee('Edit Pemakaian');

        $revision = $this->payload($old, 7);
        $this->putJson(route('pembelian.revision', $old->id), $revision)->assertUnprocessable();
        $this->assertSame('aktif', $old->fresh()->status);
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
        $revision['items'][0]['jumlah'] = 9;
        $response = $this->putJson(route('pembelian.revision', $old->id), $revision)->assertOk();
        $new = Transaksi::findOrFail($response->json('transaksi_id'));
        $this->assertEquals(9000, $new->total_bayar);
        $this->assertSame($old->id, $new->menggantikan_id);
        $this->assertSame('dibatalkan', $old->fresh()->status);
        $this->assertNotSame($old->kode_transaksi, $new->kode_transaksi);
        $this->assertEquals(1000, get_stok_by_id($this->barang->id));

        $response = $this->putJson(route('pemakaian.revision', $oldUsage->id), $this->payload($oldUsage, 6))->assertOk();
        $newUsage = Transaksi::findOrFail($response->json('transaksi_id'));
        $this->assertSame($oldUsage->id, $newUsage->menggantikan_id);
        $this->assertSame('dibatalkan', $oldUsage->fresh()->status);
        $this->assertEquals(3000, get_stok_by_id($this->barang->id));
        $this->putJson(route('pemakaian.revision', $oldUsage->id), $this->payload($oldUsage, 6))->assertUnprocessable();
    }

    private function production(float $qty = 10): Transaksi
    {
        $this->postJson('/produksi', ['tanggal' => '2026-11-20', 'items' => [[
            'barang_id' => $this->barang->id, 'nama_barang' => 'Nugget', 'jumlah' => $qty, 'satuan' => 'kg',
        ]]])->assertOk();
        return Transaksi::where('jenis_transaksi', 'produksi')->latest('id')->firstOrFail();
    }

    public function test_production_sub_barang_is_available_in_sale_edit_nota_and_invoice(): void
    {
        $this->production();
        $this->barang->update(['kategori' => 'produksi', 'sub_kategori' => 'produk_jadi']);
        $sale = $this->sale();

        $this->get(route('kasir.edit', $sale->id))->assertOk()
            ->assertViewHas('subBarang', fn ($items) => $items->contains('id', $this->sub->id))
            ->assertViewHas('transaksi', fn ($transaction) => $transaction->transaksiDetail->contains('sub_barang_id', $this->sub->id));
        $nota = $this->get(route('kasir.nota', $sale->id))->assertOk();
        $this->assertStringContainsString('(Nugget Umum)', $nota->streamedContent());
        $invoice = $this->get(route('kasir.nota', ['id' => $sale->id, 'format' => 'invoice']))->assertOk();
        $this->assertStringContainsString('(Nugget Umum)', $invoice->streamedContent());

        $response = $this->putJson(route('kasir.revision', $sale->id), $this->payload($sale, 9))->assertOk();
        $replacement = Transaksi::findOrFail($response->json('transaksi_id'));
        $this->assertEquals($this->sub->id, $replacement->transaksiDetail()->sole()->sub_barang_id);
    }

    public function test_invoice_prints_all_items_across_pages_including_production_sub_barang(): void
    {
        $this->production();
        $sale = $this->sale();
        $this->barang->update(['kategori' => 'produksi', 'sub_kategori' => 'produk_jadi']);
        for ($i = 2; $i <= 8; $i++) {
            $sub = sub_barang::create([
                'barang_id' => $this->barang->id, 'customer_id' => $this->customer->id,
                'sub_nama' => 'Produk Tambahan '.$i, 'satuan' => 'kg',
                'satuan_terkecil' => 'gram', 'harga' => 10000,
            ]);
            $detail = $sale->transaksiDetail()->firstOrFail()->replicate();
            $detail->sub_barang_id = $sub->id;
            $detail->nama_barang = $sub->sub_nama;
            $detail->save();
        }
        $response = $this->get(route('kasir.nota', ['id' => $sale->id, 'format' => 'invoice']))->assertOk();
        $pdf = $response->streamedContent();
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertSame(1, substr_count($pdf, '(Nugget Umum)'));
        for ($i = 2; $i <= 8; $i++) {
            $this->assertSame(1, substr_count($pdf, '(Produk Tambahan '.$i.')'));
        }
        $nota = $this->get(route('kasir.nota', $sale->id))->assertOk();
        $this->assertStringContainsString('(Produk Tambahan 8)', $nota->streamedContent());
    }

    private function sale(float $qty = 8): Transaksi
    {
        $this->postJson('/kasir', ['tanggal' => '2026-11-20', 'customer_id' => $this->customer->id,
            'bayar' => 0, 'customer_bayar' => 0, 'metode_pembayaran' => 'tunai', 'items' => [[
                'barang_id' => $this->barang->id, 'sub_barang_id' => $this->sub->id,
                'nama_barang' => 'Nugget Umum', 'jumlah' => $qty,
            ]],
        ])->assertOk();
        return Transaksi::where('jenis_transaksi', 'penjualan')->latest('id')->firstOrFail();
    }

    private function payload(Transaksi $old, float $qty): array
    {
        $item = $old->transaksiDetail()->sole();
        return ['version' => $old->fresh()->revisionToken(), 'tanggal' => $old->tanggal,
            'customer_id' => $this->customer->id, 'customer_bayar' => 0, 'metode_pembayaran' => 'tunai',
            'items' => [['detail_id' => $item->id, 'barang_id' => $item->barang_id,
                'sub_barang_id' => $item->sub_barang_id, 'nama_barang' => $item->nama_barang,
                'jumlah' => $qty, 'satuan' => $item->satuan, 'harga' => $item->harga_satuan]],
        ];
    }

    public function test_sale_replacement_uses_own_previous_stock_and_preserves_history_and_price(): void
    {
        $this->production();
        $old = $this->sale();
        $this->sub->update(['harga' => 25000]);
        $payload = $this->payload($old, 9);
        $response = $this->putJson("/kasir/{$old->id}/revision", $payload)->assertOk();
        $new = Transaksi::findOrFail($response->json('transaksi_id'));
        $this->assertNotSame($old->kode_transaksi, $new->kode_transaksi);
        $this->assertSame($old->id, $new->menggantikan_id);
        $this->assertEquals(auth()->id(), $new->diedit_oleh);
        $this->assertSame('dibatalkan', $old->fresh()->status);
        $this->assertEquals(90000, $new->total_bayar);
        $this->assertEquals(1000, get_stok_by_id($this->barang->id));
        $this->assertSoftDeleted('stok_keluar', ['transaksi_detail_id' => $old->transaksiDetail()->sole()->id]);
        $this->assertDatabaseCount('stok_keluar', 2);
        $this->assertEquals(1, Stok_keluar::count());
        $this->putJson("/kasir/{$old->id}/revision", $payload)->assertUnprocessable();
        $this->assertEquals(1, Stok_keluar::count());
    }

    public function test_invalid_sale_replacement_rolls_back_stock_header_and_number(): void
    {
        $this->production();
        $old = $this->sale();
        $this->putJson("/kasir/{$old->id}/revision", $this->payload($old, 11))->assertUnprocessable();
        $this->assertSame('aktif', $old->fresh()->status);
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
        $this->assertDatabaseCount('transaksi', 2);
        $this->assertEquals(0, Stok_keluar::onlyTrashed()->count());
    }

    public function test_production_can_be_reduced_only_to_remaining_available_stock(): void
    {
        $old = $this->production();
        $this->sale();
        $this->putJson("/produksi/{$old->id}/revision", $this->payload($old, 7))->assertUnprocessable();
        $this->assertSame('aktif', $old->fresh()->status);
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
        $this->assertEquals(1, Stok_masuk::count());
        $this->assertEquals(0, Stok_masuk::onlyTrashed()->count());
        $this->putJson("/produksi/{$old->id}/revision", $this->payload($old, 9))->assertOk();
        $this->assertEquals(1000, get_stok_by_id($this->barang->id));
        $this->assertEquals(1, Stok_masuk::onlyTrashed()->count());
        $this->assertEquals(1, Stok_masuk::count());
    }

    public function test_production_cancellation_cannot_remove_consumed_stock(): void
    {
        $old = $this->production();
        $this->sale();
        $this->putJson("/produksi/delete/{$old->id}", ['konfirmasi_hapus' => \App\Http\Requests\ConfirmTransactionDeletion::PHRASE])->assertUnprocessable();
        $this->assertSame('aktif', $old->fresh()->status);
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
    }

    public function test_stale_form_is_rejected_even_when_payment_changes_in_same_second(): void
    {
        $this->production();
        $old = $this->sale();
        $payload = $this->payload($old, 7);
        $old->update(['customer_bayar' => 100]);
        $this->putJson("/kasir/{$old->id}/revision", $payload)->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->assertSame('aktif', $old->fresh()->status);
    }

    public function test_revision_routes_require_permission_and_correct_transaction_type(): void
    {
        $old = $this->production();
        $this->get("/produksi/{$old->id}/edit")->assertOk()->assertSee('Simpan Perubahan');
        $this->get("/kasir/{$old->id}/edit")->assertNotFound();
        $this->actingAs(User::factory()->create());
        $this->get("/produksi/{$old->id}/edit")->assertForbidden();
        $this->putJson("/produksi/{$old->id}/revision", $this->payload($old, 11))->assertForbidden();
    }

    public function test_permission_and_unit_deletion_keep_original_records(): void
    {
        $unit = Satuan::create(['nama' => 'test-unit']);
        $this->delete('/satuan/'.$unit->id)->assertRedirect();
        $this->assertSoftDeleted('satuan', ['id' => $unit->id]);
        $this->assertNull(Satuan::find($unit->id));
        $permission = Permission::create(['name' => 'Custom', 'slug' => 'custom.test']);
        $this->delete('/permissions/'.$permission->id)->assertRedirect();
        $this->assertSoftDeleted('permissions', ['id' => $permission->id]);
        $this->assertNull(Permission::find($permission->id));
    }

    public function test_production_replacement_can_change_units_without_changing_base_quantity(): void
    {
        $old = $this->production();
        $payload = $this->payload($old, 9000);
        $payload['items'][0]['satuan'] = 'gram';
        $this->putJson("/produksi/{$old->id}/revision", $payload)->assertOk();
        $this->assertEquals(9000, get_stok_by_id($this->barang->id));
        $this->assertDatabaseHas('transaksi_detail', ['jumlah' => 9000, 'satuan' => 'gram', 'faktor_satuan' => 1]);
    }

    public function test_sale_replacement_validates_combined_duplicate_item_quantities(): void
    {
        $this->production();
        $old = $this->sale();
        $payload = $this->payload($old, 6);
        $extra = $payload['items'][0];
        unset($extra['detail_id']);
        $payload['items'][] = $extra;
        $this->putJson("/kasir/{$old->id}/revision", $payload)->assertUnprocessable();
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
        $this->assertSame('aktif', $old->fresh()->status);
    }

    public function test_changing_customer_rejects_items_from_previous_customer(): void
    {
        $this->production();
        $old = $this->sale();
        $payload = $this->payload($old, 8);
        $payload['customer_id'] = Customer::create(['name' => 'RS'])->id;
        $this->putJson("/kasir/{$old->id}/revision", $payload)->assertUnprocessable();
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
    }

    public function test_upgrade_migration_keeps_existing_stock_transactions_units_and_permissions(): void
    {
        $migration = require database_path('migrations/2026_11_29_000001_add_soft_deletes_and_transaction_revisions.php');
        $migration->down();
        // Populate the pre-upgrade schema before applying the additive migration.
        foreach (['produksi' => ['stok_masuk', 'qty_masuk', 10000], 'penjualan' => ['stok_keluar', 'qty_keluar', 8000]] as $jenis => [$table, $qtyColumn, $qty]) {
            $id = DB::table('transaksi')->insertGetId(['tanggal' => '2026-11-20', 'kode_transaksi' => 'LEGACY-'.$jenis, 'jenis_transaksi' => $jenis, 'status' => 'aktif']);
            $detailId = DB::table('transaksi_detail')->insertGetId([
                'transaksi_id' => $id, 'barang_id' => $this->barang->id, 'jumlah' => $qty,
                'jumlah_satuan_terkecil' => $qty, 'nama_barang' => 'Nugget', 'satuan' => 'gram', 'kategori_barang' => 'jadi',
            ]);
            DB::table($table)->insert(['barang_id' => $this->barang->id, 'transaksi_detail_id' => $detailId, $qtyColumn => $qty]);
        }
        $before = [];
        foreach (['stok_masuk', 'stok_keluar', 'satuan', 'transaksi'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        $permission = DB::table('permissions')->where('slug', 'kasir.update')->first();
        $migration->up();
        foreach ($before as $table => $rows) {
            foreach ($rows as $row) {
                $this->assertDatabaseHas($table, $row);
            }
        }
        $this->assertDatabaseHas('permissions', ['id' => $permission->id, 'slug' => 'kasir.update', 'deleted_at' => null]);
        $this->assertEquals(2000, get_stok_by_id($this->barang->id));
    }
}
