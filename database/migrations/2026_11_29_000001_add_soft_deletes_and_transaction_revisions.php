<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['stok_masuk', 'stok_keluar', 'satuan', 'permissions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->softDeletes();
            });
        }
        Schema::table('transaksi', function (Blueprint $table) {
            $table->unsignedBigInteger('menggantikan_id')->nullable()->unique();
            $table->unsignedBigInteger('diedit_oleh')->nullable()->index();
            // SQLite rebuilds tables to add foreign keys, which can cascade-delete
            // existing stock rows. Use native additive columns there instead.
            if (DB::getDriverName() !== 'sqlite') {
                $table->foreign('menggantikan_id')->references('id')->on('transaksi')->restrictOnDelete();
                $table->foreign('diedit_oleh')->references('id')->on('users')->nullOnDelete();
            }
        });
        DB::table('permissions')->insertOrIgnore([
            'slug' => 'produksi.update',
            'name' => 'Ubah Produksi',
            'description' => 'Mengedit hasil produksi dengan menyimpan riwayat transaksi sebelumnya.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = DB::table('permissions')->where('slug', 'produksi.update')->value('id');
        // Existing operators who can create production can also correct it.
        $roles = DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->where('permissions.slug', 'produksi.create')->pluck('role_id');
        foreach ($roles as $roleId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep permission records and role assignments when rolling back schema.
        Schema::table('transaksi', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['diedit_oleh']);
                $table->dropForeign(['menggantikan_id']);
            }
            $table->dropIndex(['diedit_oleh']);
            $table->dropUnique(['menggantikan_id']);
            $table->dropColumn(['menggantikan_id', 'diedit_oleh']);
        });
        foreach (['stok_masuk', 'stok_keluar', 'satuan', 'permissions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
        }
    }
};
