<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Barang extends Model
{
    protected $table = 'barang';

    protected $guarded = ['id'];

    public const NON_STOK = 'non_stok';
    public const PENOLONG_ALAT = 'penolong/alat';
    public const SETENGAH_JADI = 'barang_setengah_jadi';

    public const SUB_KATEGORI_LABELS = [
        'barang_jadi' => 'Barang Jadi (Stok)',
        self::NON_STOK => 'Nonstok',
        'bahan_baku' => 'Bahan Baku',
        self::PENOLONG_ALAT => 'Penolong/Alat',
        'produk_jadi' => 'Produk Jadi',
        self::SETENGAH_JADI => 'Barang Setengah Jadi',
    ];

    public static function labelSubKategori(?string $subKategori): string
    {
        if ($subKategori === null || $subKategori === '') {
            return '-';
        }

        return self::SUB_KATEGORI_LABELS[$subKategori]
            ?? ucwords(str_replace('_', ' ', $subKategori));
    }

    public function scopeHasilProduksi(Builder $query): Builder
    {
        return $query->where(fn (Builder $items) => $items
            ->where(fn (Builder $finished) => $finished->where('kategori', 'jadi')->where('sub_kategori', '!=', self::NON_STOK))
            ->orWhere(fn (Builder $semiFinished) => $semiFinished->where('kategori', 'produksi')->where('sub_kategori', self::SETENGAH_JADI)));
    }

    protected static function booted(): void
    {
        static::updated(function (Barang $barang): void {
            if ($barang->wasChanged('status') && $barang->status === 'nonaktif') {
                $barang->sub_barang()->where('status', 'aktif')->update(['status' => 'nonaktif']);
            }
        });
    }

    public function isNonStok(): bool
    {
        return $this->sub_kategori === self::NON_STOK;
    }

    public static function tanpaStok(?string $subKategori): bool
    {
        return in_array($subKategori, [self::NON_STOK, self::PENOLONG_ALAT], true);
    }

    public function transaksi_detail()
    {
        return $this->hasmany(Transaksi_detail::class);
    }

    public function stok_masuk()
    {
        return $this->hasMany(Stok_masuk::class);
    }
    
    public function stok_keluar()
    {
        return $this->hasMany(Stok_keluar::class);
    }

    public function sub_barang()
    {
        return $this->hasMany(sub_barang::class);
    }
}
