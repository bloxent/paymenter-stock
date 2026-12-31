<?php

namespace Paymenter\Extensions\Others\BloxentStock\Models;

use App\Models\Model;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wait extends Model
{
    protected $table = 'ext_bloxent_stock_waits';

    protected $guarded = [];

    protected $casts = ['until' => 'datetime'];

    protected static function booted(): void
    {
        foreach (['saved', 'deleted'] as $when) {
            static::$when(fn () => request()->attributes->remove('bxstock.mine'));
        }
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
