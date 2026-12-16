<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionDateRangeFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_list_pages_render_single_date_range_filter(): void
    {
        $user = $this->viewer();

        foreach (['/produksi/list', '/pemakaian/list', '/pembelian/list', '/kasir/list'] as $url) {
            $response = $this->actingAs($user)->get($url);
            $response->assertOk();
            $response->assertSee('js-date-range-filter', false);
            $response->assertSee('name="tanggal_dari"', false);
            $response->assertSee('name="tanggal_sampai"', false);
            $response->assertDontSee('aria-label="Reset tanggal"', false);
            $response->assertDontSee('<span class="mx-1">s/d</span>', false);

            $filtered = $this->actingAs($user)->get($url . '?tanggal_dari=2026-12-01&tanggal_sampai=2026-12-10');
            $filtered->assertOk();
            $filtered->assertSee('value="01/12/2026 - 10/12/2026"', false);
            $filtered->assertSee('aria-label="Reset tanggal"', false);
            $filtered->assertSee('name="tanggal_dari" value="2026-12-01"', false);
            $filtered->assertSee('name="tanggal_sampai" value="2026-12-10"', false);
        }
    }

    private function viewer(): User
    {
        $role = Role::create(['name' => 'Lihat Transaksi', 'slug' => 'lihat-transaksi', 'is_active' => true]);
        foreach (['produksi.view', 'pemakaian.view', 'pembelian.view', 'kasir.view'] as $slug) {
            $role->permissions()->attach(Permission::create(['name' => $slug, 'slug' => $slug]));
        }

        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }
}
