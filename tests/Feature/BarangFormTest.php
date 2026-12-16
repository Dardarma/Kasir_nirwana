<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Satuan;
use App\Models\Transaksi;
use App\Models\Transaksi_detail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarangFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_item_saves_without_price(): void
    {
        $this->actingAs($this->creator())->post(route('Barang_store'), [
            'nama_barang' => 'Tepung',
            'kategori' => 'produksi',
            'satuan' => 'gram',
            'sub_kategori' => 'bahan_baku',
        ])->assertRedirect('/barang')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('barang', ['nama_barang' => 'Tepung', 'harga' => null]);
    }

    public function test_finished_item_saves_without_price_or_sub_item(): void
    {
        $this->actingAs($this->creator())->post(route('Barang_store'), [
            'nama_barang' => 'Nugget',
            'kategori' => 'jadi',
            'satuan' => 'gram',
            'sub_kategori' => 'barang_jadi',
        ])->assertRedirect('/barang')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('barang', ['nama_barang' => 'Nugget', 'harga' => null]);
        $this->assertDatabaseCount('sub_barang', 0);
    }

    public function test_production_price_is_saved_on_create_and_edit(): void
    {
        $this->actingAs($this->creator())->post(route('Barang_store'), [
            'nama_barang' => 'Bandeng', 'kategori' => 'produksi',
            'satuan' => 'gram', 'sub_kategori' => 'bahan_baku', 'harga' => 25000,
        ])->assertRedirect('/barang')->assertSessionHasNoErrors();

        $barang = Barang::where('nama_barang', 'Bandeng')->sole();
        $this->assertDatabaseHas('barang', ['id' => $barang->id, 'harga' => 25000]);

        $this->put(route('Barang_update', $barang->id), [
            'nama_barang' => 'Bandeng', 'kategori' => 'produksi',
            'satuan' => 'gram', 'sub_kategori' => 'bahan_baku', 'harga' => 27000,
        ])->assertRedirect('/barang')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('barang', ['id' => $barang->id, 'harga' => 27000]);
    }

    public function test_edit_ignores_price_and_sub_item_fields(): void
    {
        $user = $this->creator();
        $barang = Barang::create([
            'nama_barang' => 'Nugget', 'kategori' => 'jadi',
            'sub_kategori' => 'barang_jadi', 'satuan' => 'gram',
            'harga' => 1000, 'status' => 'aktif',
        ]);
        $this->actingAs($user)->put(route('Barang_update', $barang->id), [
            'nama_barang' => 'Nugget Baru', 'kategori' => 'jadi',
            'sub_kategori' => 'barang_jadi', 'satuan' => 'gram',
            'harga' => 5000, 'sub_nama' => 'Tidak dibuat',
        ])->assertRedirect('/barang')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('barang', ['id' => $barang->id, 'nama_barang' => 'Nugget Baru', 'harga' => 1000]);
        $this->assertDatabaseCount('sub_barang', 0);
    }

    public function test_blocks_toggling_penolong_alat_when_item_has_transactions(): void
    {
        $user = $this->creator();
        $barang = Barang::create([
            'nama_barang' => 'Gas Melon', 'kategori' => 'produksi',
            'sub_kategori' => 'penolong/alat', 'satuan' => 'gram',
            'harga' => 25000, 'status' => 'aktif',
        ]);
        $transaksi = Transaksi::create([
            'tanggal' => '2026-12-01', 'total_bayar' => 25000, 'customer_bayar' => 25000,
            'status_pembayaran' => 'lunas', 'jenis_transaksi' => 'pembelian',
            'kode_transaksi' => 'BELI20261201001', 'status' => 'aktif',
        ]);
        Transaksi_detail::create([
            'transaksi_id' => $transaksi->id, 'barang_id' => $barang->id,
            'jumlah' => 1, 'jumlah_satuan_terkecil' => 1, 'satuan' => 'gram',
            'satuan_stok' => 'gram', 'faktor_satuan' => 1,
            'nama_barang' => 'Gas Melon', 'harga_satuan' => 25000, 'subtotal' => 25000,
            'kategori_barang' => 'jadi',
        ]);

        $this->actingAs($user)->put(route('Barang_update', $barang->id), [
            'nama_barang' => 'Gas Melon', 'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku', 'satuan' => 'gram', 'harga' => 25000,
        ])->assertSessionHasErrors('sub_kategori');

        $this->assertDatabaseHas('barang', ['id' => $barang->id, 'sub_kategori' => 'penolong/alat']);

        $bahanBaku = Barang::create([
            'nama_barang' => 'Tepung', 'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku', 'satuan' => 'gram',
            'harga' => 10000, 'status' => 'aktif',
        ]);
        Transaksi_detail::create([
            'transaksi_id' => $transaksi->id, 'barang_id' => $bahanBaku->id,
            'jumlah' => 1, 'jumlah_satuan_terkecil' => 1, 'satuan' => 'gram',
            'satuan_stok' => 'gram', 'faktor_satuan' => 1,
            'nama_barang' => 'Tepung', 'harga_satuan' => 10000, 'subtotal' => 10000,
            'kategori_barang' => 'jadi',
        ]);

        $this->actingAs($user)->put(route('Barang_update', $bahanBaku->id), [
            'nama_barang' => 'Tepung', 'kategori' => 'produksi',
            'sub_kategori' => 'penolong/alat', 'satuan' => 'gram', 'harga' => 10000,
        ])->assertSessionHasErrors('sub_kategori');

        $this->assertDatabaseHas('barang', ['id' => $bahanBaku->id, 'sub_kategori' => 'bahan_baku']);
    }

    public function test_allows_toggling_penolong_alat_when_item_has_no_transactions(): void
    {
        $user = $this->creator();
        $barang = Barang::create([
            'nama_barang' => 'Gas Baru', 'kategori' => 'produksi',
            'sub_kategori' => 'penolong/alat', 'satuan' => 'gram',
            'harga' => 25000, 'status' => 'aktif',
        ]);

        $this->actingAs($user)->put(route('Barang_update', $barang->id), [
            'nama_barang' => 'Gas Baru', 'kategori' => 'produksi',
            'sub_kategori' => 'bahan_baku', 'satuan' => 'gram', 'harga' => 25000,
        ])->assertRedirect('/barang')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('barang', ['id' => $barang->id, 'sub_kategori' => 'bahan_baku']);
    }

    public function test_index_displays_human_readable_sub_kategori_labels(): void
    {
        $user = $this->creator();
        $items = [
            ['Item A', 'jadi', 'barang_jadi', 'Barang Jadi (Stok)'],
            ['Item B', 'jadi', 'non_stok', 'Nonstok'],
            ['Item C', 'produksi', 'bahan_baku', 'Bahan Baku'],
            ['Item D', 'produksi', 'penolong/alat', 'Penolong/Alat'],
            ['Item E', 'produksi', 'produk_jadi', 'Produk Jadi'],
            ['Item F', 'produksi', 'barang_setengah_jadi', 'Barang Setengah Jadi'],
        ];

        foreach ($items as [$nama, $kategori, $subKategori]) {
            Barang::create([
                'nama_barang' => $nama,
                'kategori' => $kategori,
                'sub_kategori' => $subKategori,
                'satuan' => 'gram',
                'status' => 'aktif',
            ]);
        }

        $response = $this->actingAs($user)->get('/barang');
        $response->assertOk();

        foreach ($items as [, , $raw, $label]) {
            $response->assertSee('<td style="white-space: nowrap;">' . $label . '</td>', false);
            $response->assertDontSee('<td style="white-space: nowrap;">' . $raw . '</td>', false);
        }
    }

    private function creator(): User
    {
        Satuan::create(['nama' => 'gram', 'is_satuan_terkecil' => true]);
        $role = Role::create(['name' => 'Buat Barang', 'slug' => 'buat-barang', 'is_active' => true]);
        foreach (['barang.view', 'barang.create', 'barang.update'] as $slug) {
            $role->permissions()->attach(Permission::create(['name' => $slug, 'slug' => $slug]));
        }

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
