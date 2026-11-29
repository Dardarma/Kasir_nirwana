<?php

use App\Models\Barang;
use Illuminate\Support\Facades\DB;

function format_jumlah($jumlah): string
{
    return rtrim(rtrim(number_format((float) $jumlah, 2, ',', '.'), '0'), ',');
}

if (!function_exists('format_rupiah')) {
    function format_rupiah($angka)
    {
        return 'Rp ' . number_format($angka, 0, ',', '.');
    }
}

if (!function_exists('get_barang_jadi')) {
    function get_barang_jadi()
    {
        return Barang::where('status', 'aktif')
            ->whereNotIn('sub_kategori', ['penolong/alat', 'bahan_baku'])
            ->get();
    }
}

if (!function_exists('get_stok')) {
    function get_stok()
    {
        // Clear any potential cache and get fresh data
        return Barang::select([
            'id',
            'nama_barang', // Tambahkan nama barang untuk debugging
            // Subquery untuk stok akhir dengan fresh data
            DB::raw('(
                SELECT COALESCE(SUM(qty_masuk), 0) 
                FROM stok_masuk 
                WHERE deleted_at IS NULL AND barang_id = barang.id
            ) - (
                SELECT COALESCE(SUM(qty_keluar), 0) 
                FROM stok_keluar 
                WHERE deleted_at IS NULL AND barang_id = barang.id
            ) as stok')
        ])
        ->where('status', 'aktif') // Hanya barang aktif
        ->whereNotIn('sub_kategori', ['penolong/alat', Barang::NON_STOK])
        ->orderBy('id')
        ->get()
        ->fresh(); // Force fresh data dari database
    }
}

if (!function_exists('get_stok_by_id')) {
    function get_stok_by_id($barang_id, $gramasi = 1)
    {
        // A single statement reads incoming and outgoing stock from one snapshot.
        $row = DB::selectOne('SELECT
            (SELECT COALESCE(SUM(qty_masuk), 0) FROM stok_masuk WHERE barang_id = ? AND deleted_at IS NULL)
            - (SELECT COALESCE(SUM(qty_keluar), 0) FROM stok_keluar WHERE barang_id = ? AND deleted_at IS NULL) AS stok',
            [$barang_id, $barang_id]);

        return $row->stok / $gramasi;
    }
}

if (!function_exists('get_barang_produksi')) {
    function get_barang_produksi()
    {
        return Barang::where('status', 'aktif')
            ->where('kategori', 'produksi')
            ->whereNotIn('sub_kategori', ['penolong/alat'])
            ->get();
    }
}

