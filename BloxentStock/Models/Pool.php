<?php

namespace Paymenter\Extensions\Others\BloxentStock\Models;

use App\Models\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pool extends Model
{
    protected $table = 'ext_bloxent_stock_pools';

    protected $guarded = [];

    protected $casts = ['size' => 'float'];

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class);
    }
}
