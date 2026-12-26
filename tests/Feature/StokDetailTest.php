<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Satuan;
use App\Models\Transaksi;
use App\Models\Transaksi_detail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StokDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_stok_splits_produksi_and_jadi_with_produk_jadi_in_jadi_and_no_category_filter(): void
    {
        $user = $this->viewer();
        $bahanBaku = Barang::create([
            'nama_barang' => 'Gas Melon',
            'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku',
            'satuan' => 'Tabung',
            'status' => 'aktif',
        ]);
        $setengahJadi = Barang::create([
            'nama_barang' => 'Adonan Ikan',
            'kategori' => 'produksi',
            'sub_kategori' => Barang::SETENGAH_JADI,
            'satuan' => 'Tabung',
            'status' => 'aktif',
        ]);
        $produksiProdukJadi = Barang::create([
            'nama_barang' => 'Bakso Produk Jadi',
            'kategori' => 'produksi',
            'sub_kategori' => 'produk_jadi',
            'satuan' => 'Pack',
            'status' => 'aktif',
        ]);
        $barangJadi = Barang::create([
            'nama_barang' => 'Nugget Ayam',
            'kategori' => 'jadi',
            'sub_kategori' => 'barang_jadi',
            'satuan' => 'Pack',
            'status' => 'aktif',
        ]);

        $this->actingAs($user)
            ->get('/stok')
            ->assertRedirect(route('stok.produksi'));

        $this->actingAs($user)
            ->get(route('stok.produksi'))
            ->assertOk()
            ->assertSee('STOK PRODUKSI')
            ->assertDontSee('name="filter"', false)
            ->assertSee('Gas Melon')
            ->assertSee('Adonan Ikan')
            ->assertDontSee('Bakso Produk Jadi')
            ->assertDontSee('Nugget Ayam')
            ->assertSee('btn-stok-detail')
            ->assertSee(route('stok.detail', $bahanBaku->id, false))
            ->assertSee('stok-detail-modal');

        $this->actingAs($user)
            ->get(route('stok.jadi'))
            ->assertOk()
            ->assertSee('STOK JADI')
            ->assertDontSee('name="filter"', false)
            ->assertSee('Bakso Produk Jadi')
            ->assertSee('Nugget Ayam')
            ->assertDontSee('Gas Melon')
            ->assertDontSee('Adonan Ikan')
            ->assertSee(route('stok.detail', $produksiProdukJadi->id, false))
            ->assertSee(route('stok.detail', $barangJadi->id, false));
    }

    public function test_detail_returns_active_transactions_without_customer_for_bahan_baku(): void
    {
        $user = $this->viewer();
        $barang = Barang::create([
            'nama_barang' => 'Gas Melon',
            'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku',
            'satuan' => 'Tabung',
            'status' => 'aktif',
        ]);

        $beli = Transaksi::create([
            'tanggal' => '2026-12-09', 'total_bayar' => 650000, 'customer_bayar' => 650000,
            'status_pembayaran' => 'lunas', 'jenis_transaksi' => 'pembelian',
            'kode_transaksi' => 'BELI20261215006', 'status' => 'aktif',
        ]);
        Transaksi_detail::create([
            'transaksi_id' => $beli->id, 'barang_id' => $barang->id,
            'jumlah' => 26, 'jumlah_satuan_terkecil' => 26, 'satuan' => 'Tabung',
            'satuan_stok' => 'Tabung', 'faktor_satuan' => 1,
            'nama_barang' => 'Gas Melon', 'harga_satuan' => 25000, 'subtotal' => 650000,
            'kategori_barang' => 'jadi', 'status' => 'aktif',
        ]);

        $batal = Transaksi::create([
            'tanggal' => '2026-12-08', 'total_bayar' => 250000, 'customer_bayar' => 250000,
            'status_pembayaran' => 'lunas', 'jenis_transaksi' => 'pembelian',
            'kode_transaksi' => 'BELI20261215001', 'status' => 'dibatalkan',
        ]);
        Transaksi_detail::create([
            'transaksi_id' => $batal->id, 'barang_id' => $barang->id,
            'jumlah' => 10, 'jumlah_satuan_terkecil' => 10, 'satuan' => 'Tabung',
            'satuan_stok' => 'Tabung', 'faktor_satuan' => 1,
            'nama_barang' => 'Gas Melon', 'harga_satuan' => 25000, 'subtotal' => 250000,
            'kategori_barang' => 'jadi', 'status' => 'nonaktif',
        ]);

        $this->actingAs($user)
            ->getJson(route('stok.detail', $barang->id))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('show_customer', false)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kode_transaksi', 'BELI20261215006')
            ->assertJsonPath('data.0.jenis_transaksi', 'pembelian')
            ->assertJsonPath('data.0.satuan', 'Tabung')
            ->assertJsonPath('data.0.harga_satuan', 25000)
            ->assertJsonPath('data.0.subtotal', 650000)
            ->assertJsonPath('data.0.edit_url', null);
    }

    public function test_detail_returns_edit_urls_only_for_permitted_transaction_types(): void
    {
        $user = $this->viewer();
        $role = $user->roles()->first();
        $role->permissions()->attach([
            Permission::create(['name' => 'pembelian.update', 'slug' => 'pembelian.update'])->id,
            Permission::create(['name' => 'produksi.update', 'slug' => 'produksi.update'])->id,
            Permission::create(['name' => 'kasir.update', 'slug' => 'kasir.update'])->id,
        ]);

        $barang = Barang::create([
            'nama_barang' => 'Tepung Maizena',
            'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku',
            'satuan' => 'kg',
            'status' => 'aktif',
        ]);

        $cases = [
            ['jenis' => 'pembelian', 'kode' => 'BELI20261226001', 'tanggal' => '2026-12-26', 'expected' => 'pembelian.edit'],
            ['jenis' => 'produksi', 'kode' => 'PROD20261226001', 'tanggal' => '2026-12-25', 'expected' => 'produksi.edit'],
            ['jenis' => 'penjualan', 'kode' => 'AS20261226001', 'tanggal' => '2026-12-24', 'expected' => 'kasir.edit'],
            ['jenis' => 'pemakaian', 'kode' => 'PAKAI20261226001', 'tanggal' => '2026-12-23', 'expected' => null],
        ];

        $expectedUrls = [];
        foreach ($cases as $case) {
            $trx = Transaksi::create([
                'tanggal' => $case['tanggal'],
                'total_bayar' => 10000,
                'customer_bayar' => 10000,
                'status_pembayaran' => 'lunas',
                'jenis_transaksi' => $case['jenis'],
                'kode_transaksi' => $case['kode'],
                'status' => 'aktif',
            ]);
            Transaksi_detail::create([
                'transaksi_id' => $trx->id,
                'barang_id' => $barang->id,
                'jumlah' => 1,
                'jumlah_satuan_terkecil' => 1,
                'satuan' => 'kg',
                'satuan_stok' => 'kg',
                'faktor_satuan' => 1,
                'nama_barang' => 'Tepung Maizena',
                'harga_satuan' => 10000,
                'subtotal' => 10000,
                'kategori_barang' => 'jadi',
                'status' => 'aktif',
            ]);
            $expectedUrls[] = $case['expected'] ? route($case['expected'], $trx->id, false) : null;
        }

        $this->actingAs($user)
            ->getJson(route('stok.detail', $barang->id))
            ->assertOk()
            ->assertJsonPath('data.0.edit_url', $expectedUrls[0])
            ->assertJsonPath('data.1.edit_url', $expectedUrls[1])
            ->assertJsonPath('data.2.edit_url', $expectedUrls[2])
            ->assertJsonPath('data.3.edit_url', $expectedUrls[3]);
    }

    public function test_detail_shows_customer_for_jadi_and_produksi_produk_jadi(): void
    {
        $user = $this->viewer();
        $customer = Customer::create(['name' => 'Toko Maju', 'status' => 'aktif']);

        $jadi = Barang::create([
            'nama_barang' => 'Nugget Ayam',
            'kategori' => 'jadi',
            'sub_kategori' => 'barang_jadi',
            'satuan' => 'Pack',
            'status' => 'aktif',
        ]);
        $produkJadi = Barang::create([
            'nama_barang' => 'Bakso Jadi',
            'kategori' => 'produksi',
            'sub_kategori' => 'produk_jadi',
            'satuan' => 'Pack',
            'status' => 'aktif',
        ]);

        $jual = Transaksi::create([
            'tanggal' => '2026-12-10', 'total_bayar' => 100000, 'customer_bayar' => 100000,
            'customer_id' => $customer->id, 'customer' => 'Toko Maju',
            'status_pembayaran' => 'lunas', 'jenis_transaksi' => 'penjualan',
            'kode_transaksi' => 'AS20261210001', 'status' => 'aktif',
        ]);

        foreach ([$jadi, $produkJadi] as $barang) {
            Transaksi_detail::create([
                'transaksi_id' => $jual->id, 'barang_id' => $barang->id,
                'jumlah' => 2, 'jumlah_satuan_terkecil' => 2, 'satuan' => 'Pack',
                'satuan_stok' => 'Pack', 'faktor_satuan' => 1,
                'nama_barang' => $barang->nama_barang, 'harga_satuan' => 50000, 'subtotal' => 100000,
                'kategori_barang' => 'jadi', 'status' => 'aktif',
            ]);

            $this->actingAs($user)
                ->getJson(route('stok.detail', $barang->id))
                ->assertOk()
                ->assertJsonPath('show_customer', true)
                ->assertJsonPath('data.0.customer', 'Toko Maju')
                ->assertJsonPath('data.0.kode_transaksi', 'AS20261210001');
        }
    }

    private function viewer(): User
    {
        Satuan::firstOrCreate(['nama' => 'Tabung'], ['is_satuan_terkecil' => true]);
        Satuan::firstOrCreate(['nama' => 'Pack'], ['is_satuan_terkecil' => true]);

        $role = Role::create(['name' => 'Lihat Stok', 'slug' => 'lihat-stok', 'is_active' => true]);
        $permission = Permission::create(['name' => 'stock.view', 'slug' => 'stock.view']);
        $role->permissions()->attach($permission);

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
