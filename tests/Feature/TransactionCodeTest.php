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
