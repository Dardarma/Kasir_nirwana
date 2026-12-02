<?php

namespace App\Models;

use RuntimeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Transaksi extends Model
{
    protected $table = 'transaksi';

    protected $guarded = ['id'];



    public static function generateCode(string $prefix): string
    {
        $sequences = [
            'AS' => 'kasir',
            'PROD' => 'produksi',
            'BELI' => 'pembelian',
            'PAKAI' => 'pemakaian',
        ];
        if (isset($sequences[$prefix])) {
            $label = $sequences[$prefix];
            $table = $label . '_code_sequences';
            $today = now();
            $date = $today->toDateString();
            $codeDate = $today->format('Ymd');

            return DB::transaction(function () use ($date, $codeDate, $prefix, $table, $label) {
                DB::table($table)->insertOrIgnore([
                    'tanggal' => $date,
                    'last_number' => 0,
                ]);

                $sequence = DB::table($table)
                    ->where('tanggal', $date)
                    ->lockForUpdate()
                    ->first();
                $nextNumber = (int) $sequence->last_number + 1;

                if ($nextNumber > 999) {
                    throw new RuntimeException("Nomor transaksi {$label} hari ini sudah mencapai batas 999.");
                }

                DB::table($table)
                    ->where('tanggal', $date)
                    ->update(['last_number' => $nextNumber]);

                return $prefix . $codeDate . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
            });
        }

        return $prefix . now()->format('Ymd') . Str::ulid();
    }

    public function transaksi_detail()
    {
        return $this->hasMany(Transaksi_detail::class);
    }

    public function transaksiDetail()
    {
        return $this->hasMany(Transaksi_detail::class);
    }

    public function customerData(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function transaksiSebelumnya(): BelongsTo
    {
        return $this->belongsTo(self::class, 'menggantikan_id');
    }

    public function revisionToken(): string
    {
        return hash('sha256', json_encode($this->getAttributes(), JSON_THROW_ON_ERROR));
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diedit_oleh');
    }
 
}
