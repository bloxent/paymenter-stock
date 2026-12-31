<?php

namespace Paymenter\Extensions\Others\BloxentStock\Models;

use App\Models\Model;

class Rule extends Model
{
    protected $table = 'ext_bloxent_stock_rules';

    protected $guarded = [];

    protected $casts = ['products' => 'array', 'categories' => 'array', 'needs' => 'array', 'is_on' => 'boolean'];
}
