<?php

namespace Tests\Feature;

use App\Http\Requests\ConfirmTransactionDeletion;
use App\Models\Barang;
use App\Models\Customer;
use App\Models\sub_barang;
use App\Models\Role;
use App\Models\Transaksi;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Barang $barang;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->barang = Barang::create([
            'nama_barang' => 'Tepung',
            'satuan' => 'kg',
            'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku',
            'harga' => 1000,
        ]);
    }

    public function test_transaction_creation_requires_login_and_permission(): void
    {
        $payload = $this->payload([$this->item('1', 'kg')]);

        $this->postJson(route('pemakaian.store'), $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->create())
            ->postJson(route('pemakaian.store'), $payload)->assertForbidden();

        $this->assertDatabaseCount('transaksi', 0);
    }

    public function test_incompatible_units_and_excess_precision_are_rejected(): void
    {
        $this->signInAsSuperAdmin();

        $this->postJson(route('pembelian.store'), $this->payload([$this->item('1', 'liter')]))
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson(route('pemakaian.store'), $this->payload([$this->item('1.001', 'kg')]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.jumlah');

        $this->assertDatabaseCount('transaksi', 0);
        $this->assertDatabaseCount('stok_masuk', 0);
        $this->assertDatabaseCount('stok_keluar', 0);
    }

    public function test_pemakaian_rejects_combined_quantity_above_available_stock(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();

        $this->postJson(route('pemakaian.store'), $this->payload([
            $this->item('0.70', 'kg'),
            $this->item('600', 'gram'),
        ]))->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('transaksi', 1);
        $this->assertDatabaseCount('stok_keluar', 0);
        $this->assertEquals(1250, get_stok_by_id($this->barang->id));
    }

    public function test_pemakaian_records_conversion_and_cancellation_restores_stock_once(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();

        $this->postJson(route('pemakaian.store'), $this->payload([$this->item('0.15', 'kg')]))
            ->assertOk();
        $transaksi = Transaksi::where('jenis_transaksi', 'pemakaian')->sole();

        $this->assertDatabaseHas('transaksi_detail', [
            'transaksi_id' => $transaksi->id,
            'jumlah_satuan_terkecil' => 150,
            'satuan_stok' => 'gram',
            'faktor_satuan' => 1000,
        ]);
        $this->assertEquals(1100, get_stok_by_id($this->barang->id));

        $url = route('pemakaian.destroy', $transaksi->id);
        $this->putJson($url)->assertUnprocessable()->assertJsonValidationErrors('konfirmasi_hapus');
        $this->assertEquals(1100, get_stok_by_id($this->barang->id));

        $confirmation = ['konfirmasi_hapus' => ConfirmTransactionDeletion::PHRASE];
        $this->put($url, $confirmation)->assertSessionHas('success');
        $this->put($url, $confirmation)->assertSessionHas('success');

        $this->assertDatabaseHas('transaksi', ['id' => $transaksi->id, 'status' => 'dibatalkan']);
        $this->assertDatabaseCount('stok_keluar', 1);
        $this->assertSoftDeleted('stok_keluar', ['transaksi_detail_id' => $transaksi->transaksiDetail()->sole()->id]);
        $this->assertEquals(1250, get_stok_by_id($this->barang->id));
    }

    public function test_purchase_detail_is_not_available_through_cashier_route(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();
        $id = Transaksi::where('jenis_transaksi', 'pembelian')->sole()->id;

        $this->getJson("/kasir/{$id}/detail")->assertNotFound();
    }

    public function test_purchase_cancellation_rejects_insufficient_stock_and_can_be_retried(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();
        $purchase = Transaksi::where('jenis_transaksi', 'pembelian')->sole();
        $this->postJson(route('pemakaian.store'), $this->payload([$this->item('0.25', 'kg')]))
            ->assertOk();
        $usage = Transaksi::where('jenis_transaksi', 'pemakaian')->sole();

        $confirmation = ['konfirmasi_hapus' => ConfirmTransactionDeletion::PHRASE];
        $url = route('pembelian.destroy', $purchase->id);
        $this->putJson($url, $confirmation)->assertUnprocessable()
            ->assertJsonValidationErrors('konfirmasi_hapus');
        $this->assertSame('aktif', $purchase->fresh()->status);
        $this->assertEquals(1000, get_stok_by_id($this->barang->id));

        $this->put(route('pemakaian.destroy', $usage->id), $confirmation)->assertSessionHas('success');
        $this->put($url, $confirmation)->assertSessionHas('success');
        $this->put($url, $confirmation)->assertSessionHas('success');

        $this->assertSame('dibatalkan', $purchase->fresh()->status);
        $this->assertDatabaseCount('stok_masuk', 1);
        $this->assertSoftDeleted('stok_masuk', ['transaksi_detail_id' => $purchase->transaksiDetail()->sole()->id]);
        $this->assertEquals(0, get_stok_by_id($this->barang->id));
        $this->putJson(route('pembelian.update', $purchase->id), ['customer_bayar' => 1250])
            ->assertUnprocessable();
        $this->assertSame('belum_lunas', $purchase->fresh()->status_pembayaran);
    }

    public function test_sale_cancellation_restores_stock_and_blocks_payment_updates(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();
        $customer = Customer::create(['name' => 'Umum']);
        $subBarang = sub_barang::create([
            'barang_id' => $this->barang->id,
            'customer_id' => $customer->id,
            'sub_nama' => 'Tepung 250g',
            'satuan' => 'pcs(250g)',
            'satuan_terkecil' => 'gram',
            'harga' => 1000,
            'status' => 'aktif',
        ]);

        $item = $this->item('1', 'pcs(250g)') + [
            'sub_barang_id' => $subBarang->id,
            'jumlah_satuan_terkecil' => 250,
        ];
        $item['harga'] = 1;
        $this->postJson(route('kasir.store'), $this->payload([$item]) + ['customer_id' => $customer->id])
            ->assertOk();
        $sale = Transaksi::where('jenis_transaksi', 'penjualan')->sole();
        $this->assertEquals(1000, $sale->total_bayar);
        $this->assertEquals(1000, get_stok_by_id($this->barang->id));

        $this->put(route('kasir.destroy', $sale->id), [
            'konfirmasi_hapus' => ConfirmTransactionDeletion::PHRASE,
        ])->assertSessionHas('success');

        $this->assertSame('dibatalkan', $sale->fresh()->status);
        $this->assertDatabaseCount('stok_keluar', 1);
        $this->assertSoftDeleted('stok_keluar', ['transaksi_detail_id' => $sale->transaksiDetail()->sole()->id]);
        $this->assertEquals(1250, get_stok_by_id($this->barang->id));
        $this->putJson(route('kasir.update', $sale->id), ['customer_bayar' => 1000])
            ->assertUnprocessable();
        $this->assertSame('belum_lunas', $sale->fresh()->status_pembayaran);
    }

    public function test_barang_can_be_deactivated_using_the_schema_status(): void
    {
        $this->signInAsSuperAdmin();

        $this->put(route('Barang_destroy', $this->barang->id))->assertSessionHas('success');
        $this->assertSame('nonaktif', $this->barang->fresh()->status);
    }

    public function test_non_stock_item_uses_manual_price_without_recording_stock(): void
    {
        $this->signInAsSuperAdmin();
        $customer = Customer::create(['name' => 'Umum']);
        $this->post(route('Barang_store'), [
            'nama_barang' => 'Ongkir',
            'kategori' => 'jadi',
            'sub_kategori' => 'non_stok',
            'satuan' => 'borongan',
        ])->assertSessionHas('success');
        $barang = Barang::where('nama_barang', 'Ongkir')->sole();
        $this->assertNull($barang->harga);

        $this->post(route('sub_barang.store'), [
            'barang' => $barang->id,
            'sub_nama' => 'Ongkir',
            'customer' => $customer->id,
            'satuan' => 'borongan',
        ])->assertSessionHas('success');
        $subBarang = $barang->sub_barang()->sole();
        $this->assertNull($subBarang->harga);

        $this->getJson(route('kasir.barang-by-customer', $customer->id))
            ->assertOk()->assertJsonPath('data.0.non_stok', true);
        $this->getJson(route('kasir.stok-realtime', $subBarang->id))
            ->assertOk()->assertJsonPath('stok', null);

        $item = [
            'barang_id' => $barang->id,
            'sub_barang_id' => $subBarang->id,
            'nama_barang' => 'Ongkir',
            'jumlah' => 1,
        ];
        $customerData = ['customer_id' => $customer->id];
        $this->postJson(route('kasir.store'), $this->payload([$item]) + $customerData)
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.harga');
        $this->postJson(route('kasir.store'), $this->payload([$item + ['harga' => -1]]) + $customerData)
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.harga');
        $this->assertDatabaseCount('transaksi', 0);

        $this->postJson(route('kasir.store'), $this->payload([$item + ['harga' => 20000]]) + $customerData)
            ->assertOk();
        $this->assertDatabaseHas('transaksi', ['total_bayar' => 20000]);
        $this->assertDatabaseHas('transaksi_detail', [
            'barang_id' => $barang->id,
            'harga_satuan' => 20000,
            'subtotal' => 20000,
            'jumlah_satuan_terkecil' => 0,
            'satuan_stok' => null,
        ]);
        $this->assertDatabaseCount('stok_keluar', 0);
        $this->assertFalse(get_stok()->contains('id', $barang->id));
    }

    private function signInAsSuperAdmin(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::where('slug', 'super-admin')->sole());
        $this->actingAs($user);
    }

    public function test_related_master_unit_change_preserves_snapshots_and_stock(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();
        $stock = \App\Models\Stok_masuk::sole();
        $snapshot = $stock->transaksiDetail->getAttributes();

        $this->put(route('Barang_update', $this->barang->id), [
            'nama_barang' => 'Tepung Baru', 'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku', 'satuan' => 'pcs(250g)',
        ])->assertSessionHasNoErrors();

        $this->assertSame('pcs(250g)', $this->barang->fresh()->satuan);
        $this->assertEquals($snapshot, $stock->fresh()->transaksiDetail->getAttributes());
        $this->assertEquals(1250, get_stok_by_id($this->barang->id));
        $this->postJson(route('pemakaian.store'), $this->payload([$this->item('2', 'pcs(250g)')]))->assertOk();
        $outgoing = \App\Models\Stok_keluar::sole();
        $this->assertEquals(500, $outgoing->qty_keluar);
        $this->assertSame('gram', $outgoing->transaksiDetail->satuan_stok);
        $this->assertSame('pcs(250g)', $outgoing->transaksiDetail->satuan);
        $this->assertEquals(750, get_stok_by_id($this->barang->id));
    }

    public function test_unrelated_master_unit_and_category_changes_are_rejected_after_transactions(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();
        $data = ['nama_barang' => 'Tepung', 'kategori' => 'produksi', 'sub_kategori' => 'bahan_baku', 'satuan' => 'liter'];
        $this->putJson(route('Barang_update', $this->barang->id), $data)->assertUnprocessable()->assertJsonValidationErrors('satuan');
        $this->putJson(route('Barang_update', $this->barang->id), array_replace($data, [
            'kategori' => 'jadi', 'sub_kategori' => 'barang_jadi', 'satuan' => 'kg',
        ]))->assertUnprocessable()->assertJsonValidationErrors('kategori');
        $this->assertSame('kg', $this->barang->fresh()->satuan);
        $this->assertEquals(1250, get_stok_by_id($this->barang->id));
    }

    public function test_unit_used_only_by_history_cannot_be_redefined_or_deleted(): void
    {
        $this->signInAsSuperAdmin();
        $this->purchaseStock();
        $this->barang->update(['satuan' => 'pcs(250g)']);
        $unit = \App\Models\Satuan::where('nama', 'kg')->sole();
        $this->putJson(route('satuan.update', $unit), [
            'nama' => 'kg', 'parent_id' => $unit->parent_id, 'faktor' => 2000,
        ])->assertUnprocessable()->assertJsonValidationErrors('nama');
        $this->deleteJson(route('satuan.destroy', $unit))->assertUnprocessable()->assertJsonValidationErrors('nama');
        $this->assertEquals(1000, $unit->fresh()->faktor);
    }

    public function test_unused_item_can_change_base_but_existing_sub_item_keeps_its_base(): void
    {
        $this->signInAsSuperAdmin();
        $data = ['nama_barang' => 'Tepung', 'kategori' => 'produksi', 'sub_kategori' => 'bahan_baku', 'satuan' => 'liter'];
        $this->putJson(route('Barang_update', $this->barang->id), $data)->assertSessionHasNoErrors();
        $this->assertSame('liter', $this->barang->fresh()->satuan);

        $customer = Customer::create(['name' => 'Umum', 'status' => 'aktif']);
        sub_barang::create([
            'barang_id' => $this->barang->id, 'customer_id' => $customer->id,
            'sub_nama' => 'Tepung Umum', 'satuan' => 'liter', 'satuan_terkecil' => 'ml', 'harga' => 1000,
        ]);
        $this->putJson(route('Barang_update', $this->barang->id), array_replace($data, ['satuan' => 'kg']))
            ->assertUnprocessable()->assertJsonValidationErrors('satuan');
        $this->get('/barang')->assertOk()->assertSee('data-satuan-terikat="1"', false);
    }

    public function test_purchase_records_tools_in_details_and_total_without_stock(): void
    {
        $this->signInAsSuperAdmin();
        $tool = Barang::create([
            'nama_barang' => 'Alat pembelian uji', 'satuan' => 'kg',
            'kategori' => 'produksi', 'sub_kategori' => 'penolong/alat', 'harga' => 5000,
        ]);
        $this->get(route('pembelian.index'))->assertOk()->assertSee($tool->nama_barang);
        $toolItem = [
            'barang_id' => $tool->id, 'nama_barang' => $tool->nama_barang,
            'jumlah' => 2, 'satuan' => 'kg', 'harga' => 5000,
        ];
        $this->postJson(route('pembelian.store'), $this->payload([
            $this->item('1', 'kg'), $toolItem,
        ]))->assertOk();
        $transaksi = Transaksi::where('jenis_transaksi', 'pembelian')->sole();
        $this->assertEquals(11000, $transaksi->total_bayar);
        $this->assertDatabaseHas('transaksi_detail', [
            'transaksi_id' => $transaksi->id, 'barang_id' => $tool->id,
            'jumlah' => 2, 'subtotal' => 10000,
        ]);
        $this->assertDatabaseCount('stok_masuk', 1);
        $this->assertDatabaseMissing('stok_masuk', ['barang_id' => $tool->id]);
        $this->assertEquals(1000, get_stok_by_id($this->barang->id));
        $this->assertEquals(0, get_stok_by_id($tool->id));

        $this->put(route('pembelian.destroy', $transaksi->id), [
            'konfirmasi_hapus' => ConfirmTransactionDeletion::PHRASE,
        ])->assertSessionHasNoErrors();
        $this->assertSame('dibatalkan', $transaksi->fresh()->status);
        $this->assertEquals(0, get_stok_by_id($this->barang->id));
        $this->assertEquals(0, get_stok_by_id($tool->id));
    }

    public function test_semi_finished_items_are_produced_and_used_without_price(): void
    {
        $this->signInAsSuperAdmin();
        $this->post(route('Barang_store'), [
            'nama_barang' => 'Adonan setengah jadi', 'kategori' => 'produksi',
            'sub_kategori' => 'barang_setengah_jadi', 'satuan' => 'kg',
        ])->assertSessionHasNoErrors();
        $semiFinished = Barang::where('nama_barang', 'Adonan setengah jadi')->sole();
        $this->assertNull($semiFinished->harga);
        $this->get('/produksi')->assertOk()->assertSee($semiFinished->nama_barang);
        $this->get('/pemakaian')->assertOk()->assertSee($semiFinished->nama_barang);
        $item = ['barang_id' => $semiFinished->id, 'nama_barang' => $semiFinished->nama_barang,
            'jumlah' => 2, 'satuan' => 'kg'];
        $response = $this->postJson('/produksi', $this->payload([$item]))->assertOk();
        $production = Transaksi::findOrFail($response->json('transaksi_id'));
        $this->assertEquals(2000, get_stok_by_id($semiFinished->id));
        $this->assertDatabaseHas('transaksi_detail', [
            'transaksi_id' => $production->id, 'barang_id' => $semiFinished->id,
            'kategori_barang' => 'produksi', 'harga_satuan' => null,
        ]);
        $this->get(route('produksi.edit', $production->id))->assertOk()->assertSee($semiFinished->nama_barang);
        $item['jumlah'] = 0.5;
        $response = $this->postJson('/pemakaian', $this->payload([$item]))->assertOk();
        $this->assertEquals(1500, get_stok_by_id($semiFinished->id));
        $this->assertDatabaseHas('transaksi_detail', [
            'transaksi_id' => $response->json('transaksi_id'), 'barang_id' => $semiFinished->id,
            'harga_satuan' => 0, 'subtotal' => 0,
        ]);
        $item['jumlah'] = 2;
        $this->postJson('/pemakaian', $this->payload([$item]))->assertUnprocessable();
        $this->assertEquals(1500, get_stok_by_id($semiFinished->id));
    }

    private function purchaseStock(): void
    {
        $this->postJson(route('pembelian.store'), $this->payload([$this->item('1.25', 'kg')]))
            ->assertOk();
        $this->assertEquals(1250, get_stok_by_id($this->barang->id));
    }

    private function item(string $jumlah, string $satuan): array
    {
        return [
            'barang_id' => $this->barang->id,
            'nama_barang' => $this->barang->nama_barang,
            'jumlah' => $jumlah,
            'satuan' => $satuan,
            'harga' => 1000,
        ];
    }

    private function payload(array $items): array
    {
        return [
            'tanggal' => '2026-11-15',
            'bayar' => 0,
            'customer_bayar' => 0,
            'metode_pembayaran' => 'tunai',
            'items' => $items,
        ];
    }
}
