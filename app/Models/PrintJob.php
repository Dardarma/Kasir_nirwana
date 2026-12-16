<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintJob extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PRINTING = 'printing';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'transaksi_id',
        'requested_by',
        'kode_transaksi',
        'paper_width',
        'status',
        'payload_base64',
        'preview_text',
        'error_message',
        'attempts',
        'claimed_at',
        'printed_at',
    ];

    protected $casts = [
        'paper_width' => 'integer',
        'attempts' => 'integer',
        'claimed_at' => 'datetime',
        'printed_at' => 'datetime',
    ];

    public function transaksi(): BelongsTo
    {
        return $this->belongsTo(Transaksi::class, 'transaksi_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
