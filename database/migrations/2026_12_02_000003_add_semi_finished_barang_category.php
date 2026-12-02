<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CATEGORIES = ['bahan_baku', 'penolong/alat', 'barang_jadi', 'produk_jadi', 'non_stok'];

    public function up(): void
    {
        $this->changeCategories([...self::CATEGORIES, 'barang_setengah_jadi']);
    }

    public function down(): void
    {
        if (DB::table('barang')->where('sub_kategori', 'barang_setengah_jadi')->exists()) {
            throw new RuntimeException('Ubah subkategori barang setengah jadi sebelum rollback.');
        }
        $this->changeCategories(self::CATEGORIES);
    }

    private function changeCategories(array $categories): void
    {
        Schema::table('barang', function (Blueprint $table) use ($categories) {
            $table->enum('sub_kategori', $categories)->change();
            if (DB::getDriverName() === 'sqlite') {
                $table->enum('kategori', ['produksi', 'jadi'])->change();
                $table->enum('status', ['aktif', 'nonaktif'])->default('aktif')->change();
            }
        });
    }
};
