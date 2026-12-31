<?php

namespace Paymenter\Extensions\Others\BloxentStock;

use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Others\BloxentStock\Models\Rule;

/** Who may order how much of what. */
class Rules
{
    /** All products of a rule, with everything in its categories. */
    public static function products(Rule $rule): Collection
    {
        $in = array_map('intval', $rule->categories ?? []);
        if ($in) {
            $all = Category::pluck('parent_id', 'id');
            do {
                $many = count($in);
                $in = array_values(array_unique([...$in, ...$all->filter(fn ($up): bool => in_array((int) $up, $in, true))->keys()->all()]));
            } while (count($in) > $many);
        }

        return Product::whereIn('category_id', $in)->pluck('id')->concat(array_map('intval', $rule->products ?? []))->unique()->values();
    }

    /**
     * Why somebody may not order this: the word and what stands in it. Nothing if they may.
     *
     * @param  array<int, int>  $cart  product and how many of it
     */
    public static function refuses(User $user, array $cart): ?array
    {
        foreach (Rule::where('is_on', true)->orderBy('id')->get() as $rule) {
            $ids = self::products($rule);
            $wants = array_sum(array_intersect_key($cart, array_flip($ids->all())));
            if (! $wants) {
                continue;
            }
            $has = fn (?array $states): int => (int) Service::where('user_id', $user->id)->whereIn('product_id', $ids)->when($states, fn ($q) => $q->whereIn('status', $states))->sum('quantity');
            if ($rule->days && $user->created_at?->gt(now()->subDays($rule->days))) {
                return ['refuse_days', ['days' => $rule->days]];
            }
            if ($rule->needs && ! Service::where('user_id', $user->id)->whereIn('product_id', array_map('intval', $rule->needs))->where('status', 'active')->exists()) {
                return ['refuse_needs', ['names' => Product::whereIn('id', array_map('intval', $rule->needs))->orderBy('name')->limit(4)->pluck('name')->implode(', ')]];
            }
            if ($rule->most !== null && $has(['pending', 'active', 'suspended']) + $wants > $rule->most) {
                return ['refuse_most', ['most' => $rule->most, 'name' => $rule->name]];
            }
            if ($rule->ever !== null && $has(null) + $wants > $rule->ever) {
                return ['refuse_ever', ['most' => $rule->ever, 'name' => $rule->name]];
            }
        }

        return null;
    }
}
