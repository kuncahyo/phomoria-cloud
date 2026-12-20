<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintRecord extends Model
{
    protected $fillable = [
        'user_id',
        'device_id',
        'photo_session_id',
        'created_by',
        'quantity',
        'paper_cost_per_print',
        'status',
        'printed_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'paper_cost_per_print' => 'integer',
            'printed_at' => 'datetime',
        ];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function device() { return $this->belongsTo(Device::class); }
    public function photoSession() { return $this->belongsTo(PhotoSession::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
