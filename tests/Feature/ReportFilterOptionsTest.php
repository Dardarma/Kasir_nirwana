<?php

namespace Tests\Feature;

use App\Models\{Barang, Customer, Role, sub_barang, Transaksi, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportFilterOptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->roles()->attach(Role::create([
            'name' => 'Super Admin', 'slug' => 'super-admin', 'is_active' => true,
        ]));
        $this->actingAs($user);
    }

    private function transaction(Customer $customer, string $status = 'aktif'): Transaksi
    {
        return Transaksi::create([
            'customer_id' => $customer->id, 'tanggal' => '2026-12-03',
            'kode_transaksi' => 'TEST-'.Transaksi::count(),
            'status' => $status, 'jenis_transaksi' => 'penjualan',
        ]);
    }

    public function test_customers_are_searched_and_paginated_without_duplicate_transactions(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $customer = Customer::create(['name' => sprintf('Pelanggan %02d', $i), 'status' => 'aktif']);
            $this->transaction($customer);
            $this->transaction($customer);
        }
        $excluded = Customer::create(['name' => 'Batal', 'status' => 'aktif']);
        $this->transaction($excluded, 'dibatalkan');

        $url = route('reports.kasir.filter-options');
        $this->getJson($url.'?filter=customer')->assertOk()
            ->assertJsonCount(10, 'results')->assertJsonPath('pagination.more', true);
        $this->getJson($url.'?filter=customer&page=2')->assertOk()
            ->assertJsonCount(2, 'results')->assertJsonPath('pagination.more', false);
        $this->getJson($url.'?filter=customer&search=12')->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.text', 'Pelanggan 12');
    }

    public function test_sub_barang_requires_customer_and_only_returns_their_sales(): void
    {
        $first = Customer::create(['name' => 'Pertama', 'status' => 'aktif']);
        $second = Customer::create(['name' => 'Kedua', 'status' => 'aktif']);
        $barang = Barang::create([
            'nama_barang' => 'Nugget', 'kategori' => 'jadi', 'sub_kategori' => 'produk_jadi',
            'satuan' => 'gram', 'harga' => 1000,
        ]);
        foreach ([$first, $second] as $customer) {
            $sale = $this->transaction($customer);
            for ($i = 1; $i <= 11; $i++) {
                $sub = sub_barang::create([
                    'barang_id' => $barang->id, 'customer_id' => $customer->id,
                    'sub_nama' => sprintf('Nugget %s %02d', $customer->name, $i),
                    'satuan' => 'gram', 'satuan_terkecil' => 'gram', 'harga' => 1000,
                ]);
                $sale->transaksiDetail()->create([
                    'barang_id' => $barang->id, 'sub_barang_id' => $sub->id,
                    'jumlah' => 1, 'jumlah_satuan_terkecil' => 1,
                    'nama_barang' => $sub->sub_nama, 'satuan' => 'gram', 'kategori_barang' => 'jadi',
                ]);
            }
        }
        $url = route('reports.kasir.filter-options').'?filter=sub_barang';
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'results');
        $this->getJson($url.'&customer_id='.$first->id)->assertOk()
            ->assertJsonCount(10, 'results')->assertJsonPath('pagination.more', true)
            ->assertJsonPath('results.0.text', 'Nugget Pertama 01');
        $this->getJson($url.'&customer_id='.$first->id.'&page=2')->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('pagination.more', false);
        $this->getJson($url.'&customer_id='.$first->id.'&search=Kedua')->assertOk()
            ->assertJsonCount(0, 'results');
        $this->getJson($url.'&customer_id='.$first->id.'&search=11')->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.text', 'Nugget Pertama 11');
    }

    public function test_filter_options_require_kasir_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('reports.kasir.filter-options').'?filter=customer')
            ->assertForbidden();
    }
}
