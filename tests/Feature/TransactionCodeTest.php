<?php

namespace Tests\Feature;

use App\Models\Transaksi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TransactionCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_uses_an_independent_daily_sequence(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());

        $this->assertSame('PROD20261201001', Transaksi::generateCode('PROD'));
        $this->assertSame('AS20261201001', Transaksi::generateCode('AS'));
        $this->assertSame('PROD20261201002', Transaksi::generateCode('PROD'));

        $this->travel(1)->days();
        $this->assertSame('PROD20261202001', Transaksi::generateCode('PROD'));
    }

    public function test_purchases_and_usage_have_independent_daily_sequences(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->startOfDay());
        foreach (['AS', 'PROD', 'BELI', 'PAKAI'] as $prefix) {
            $this->assertSame($prefix . '20261202001', Transaksi::generateCode($prefix));
            $this->assertSame($prefix . '20261202002', Transaksi::generateCode($prefix));
        }
        $this->travel(1)->days();
        foreach (['BELI', 'PAKAI'] as $prefix) {
            $this->assertSame($prefix . '20261203001', Transaksi::generateCode($prefix));
        }
    }

    public function test_purchase_and_usage_sequences_roll_back_with_failed_transactions(): void
    {
        foreach (['BELI', 'PAKAI'] as $prefix) {
            DB::beginTransaction();
            $code = Transaksi::generateCode($prefix);
            DB::rollBack();
            $this->assertSame($code, Transaksi::generateCode($prefix));
        }
    }

    public function test_purchase_and_usage_reject_numbers_above_the_daily_limit(): void
    {
        foreach (['BELI' => 'pembelian', 'PAKAI' => 'pemakaian'] as $prefix => $label) {
            DB::table($label . '_code_sequences')->insert([
                'tanggal' => now()->toDateString(), 'last_number' => 999,
            ]);
            try {
                Transaksi::generateCode($prefix);
                $this->fail('Nomor di atas 999 harus ditolak.');
            } catch (RuntimeException $exception) {
                $this->assertSame("Nomor transaksi {$label} hari ini sudah mencapai batas 999.", $exception->getMessage());
            }
        }
    }

    public function test_production_rejects_numbers_above_the_daily_limit(): void
    {
        DB::table('produksi_code_sequences')->insert([
            'tanggal' => now()->toDateString(),
            'last_number' => 999,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Nomor transaksi produksi hari ini sudah mencapai batas 999.');
        Transaksi::generateCode('PROD');
    }
}
