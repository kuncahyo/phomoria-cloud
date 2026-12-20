<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class VoucherRedemption extends Model
{
    protected $fillable = [
        'voucher_code_id',
        'user_id',
        'device_id',
        'photo_session_id',
        'session_token_hash',
        'status',
        'amount',
        'voucher_type',
        'discount_percent',
        'expires_at',
        'completed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'completed_at' => 'datetime',
        'amount' => 'integer',
        'discount_percent' => 'integer',
    ];

    public function voucherCode(): BelongsTo
    {
        return $this->belongsTo(VoucherCode::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function photoSession(): BelongsTo
    {
        return $this->belongsTo(PhotoSession::class);
    }
}
