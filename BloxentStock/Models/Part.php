<?php

namespace Paymenter\Extensions\Others\BloxentStock\Models;

use App\Models\Model;
use App\Models\Product;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Part extends Model
{
    protected $table = 'ext_bloxent_stock_parts';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['takes' => 'float'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(Pool::class);
    }
}
