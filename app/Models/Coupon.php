<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'discount_amount',
        'expires_at',
    ];

    protected $casts = [
        'discount_amount' => 'decimal:2',
        'expires_at' => 'datetime',
    ];

    public function isValid(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
