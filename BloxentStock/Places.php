<?php

namespace Paymenter\Extensions\Others\BloxentStock;

use App\Helpers\NotificationHelper;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\BloxentStock\Models\Part;
use Paymenter\Extensions\Others\BloxentStock\Models\Pool;
use Paymenter\Extensions\Others\BloxentStock\Models\Wait;

/**
 * Free places, who waits for them and what is kept for whom.
 * A kept place is taken out of the stock of Paymenter, so nobody else can buy it, whichever way they order. Only the person it is kept for sees one more.
 */
class Places
{
    /** What still takes room. */
    private const array LIVES = ['pending', 'active', 'suspended'];

    public static int $hours = 24;

    public static function kept(?User $user, int $product): ?Wait
    {
        return $user ? Wait::where('user_id', $user->id)->where('product_id', $product)->where('state', 'free')->where('until', '>', now())->first() : null;
    }

    /** The products a place is kept of for this person. Asked for once in each request. */
    public static function mine(User $user): array
    {
        $kept = request()->attributes->get('bxstock.mine');
        if (($kept[0] ?? null) !== $user->id) {
            $kept = [$user->id, Wait::where('user_id', $user->id)->where('state', 'free')->where('until', '>', now())->pluck('product_id')->map(intval(...))->all()];
            request()->attributes->set('bxstock.mine', $kept);
        }

        return $kept[1];
    }

    /** What is free in a pool, without what is sold and without what is kept. */
    public static function room(Pool $pool): float
    {
        $parts = Part::where('pool_id', $pool->id)->pluck('takes', 'product_id');
        $sold = Service::whereIn('product_id', $parts->keys())->whereIn('status', self::LIVES)->groupBy('product_id')->selectRaw('product_id, sum(quantity) as many')->toBase()->pluck('many', 'product_id');
        $kept = Wait::whereIn('product_id', $parts->keys())->where('state', 'free')->groupBy('product_id')->selectRaw('product_id, count(*) as many')->toBase()->pluck('many', 'product_id');

        return round($pool->size - $parts->map(fn (float $takes, int $id): float => $takes * (($sold[$id] ?? 0) + ($kept[$id] ?? 0)))->sum(), 2);
    }

    /** Writes how many of each product still fit. Returns what is left; below zero more was sold than there is. */
    public static function fill(Pool $pool): float
    {
        return DB::transaction(function () use ($pool): float {
            $pool = Pool::whereKey($pool->id)->lockForUpdate()->first();
            if (! $pool) {
                return 0.0;
            }
            $room = self::room($pool);
            foreach (Part::where('pool_id', $pool->id)->get() as $part) {
                // Straight to the table: this must not start itself again.
                DB::table('products')->where('id', $part->product_id)->update(['stock' => $part->takes > 0 ? max(0, (int) floor($room / $part->takes + 1e-6)) : 0]);
            }

            return $room;
        });
    }

    public static function pool(int $product): ?Pool
    {
        return Part::with('pool')->where('product_id', $product)->first()?->pool;
    }

    /** Gives free places to the first in line. Called when a stock changes, and every minute. */
    public static function give(?int $product = null): int
    {
        $given = 0;
        foreach (Wait::where('state', 'waits')->when($product, fn ($q) => $q->where('product_id', $product))->orderBy('id')->pluck('product_id')->unique() as $id) {
            for ($n = 0; $n < 200; $n++) {
                $wait = DB::transaction(function () use ($id): ?Wait {
                    if ($pool = self::pool($id)) {
                        self::fill($pool);
                    }
                    $free = DB::table('products')->where('id', $id)->lockForUpdate()->value('stock');
                    // No number means there is no end of it: whoever waits may order.
                    $first = $free === null || $free > 0 ? Wait::where('product_id', $id)->where('state', 'waits')->orderBy('id')->lockForUpdate()->first() : null;
                    if (! $first) {
                        return null;
                    }
                    if ($free !== null) {
                        DB::table('products')->where('id', $id)->decrement('stock');
                    }
                    $first->update(['state' => 'free', 'until' => now()->addHours(self::$hours)]);
                    if (isset($pool)) {
                        self::fill($pool);
                    }

                    return $first;
                });
                if (! $wait) {
                    break;
                }
                $given++;
                self::tell($wait);
            }
        }

        return $given;
    }

    /** The team keeps a place for one person, before all others. One that is not there is given all the same: the team decides. */
    public static function now(Wait $wait): void
    {
        $done = DB::transaction(function () use ($wait): bool {
            $wait = Wait::whereKey($wait->id)->lockForUpdate()->first();
            if ($wait?->state !== 'waits') {
                return false;
            }
            DB::table('products')->where('id', $wait->product_id)->where('stock', '>', 0)->decrement('stock');
            $wait->update(['state' => 'free', 'until' => now()->addHours(self::$hours)]);
            ($pool = self::pool($wait->product_id)) && self::fill($pool);

            return true;
        });
        $done && self::tell($wait->fresh());
    }

    private static function tell(Wait $wait): void
    {
        $product = $wait->product;
        if ($wait->user && $product) {
            NotificationHelper::sendNotification('bxstock_free', ['product' => $product->name, 'until' => $wait->until->timezone(config('app.timezone'))->format('d.m.Y H:i'), 'url' => route('products.show', ['category' => $product->category, 'product' => $product->slug])], $wait->user);
        }
    }

    /** The person did not come, or does not want it: the place goes back, and on to the next one. */
    public static function back(Wait $wait, string $state): void
    {
        DB::transaction(function () use ($wait, $state): void {
            $wait = Wait::whereKey($wait->id)->lockForUpdate()->first();
            if (! $wait || ! in_array($wait->state, ['waits', 'free'], true)) {
                return;
            }
            $free = $wait->state === 'free';
            $wait->update(['state' => $state, 'until' => null]);
            if ($free) {
                DB::table('products')->where('id', $wait->product_id)->whereNotNull('stock')->increment('stock');
                if ($pool = self::pool($wait->product_id)) {
                    self::fill($pool);
                }
            }
        });
        self::give($wait->product_id);
    }

    public static function late(): int
    {
        $late = Wait::where('state', 'free')->where('until', '<=', now())->get();
        $late->each(fn (Wait $one) => self::back($one, 'missed'));

        return $late->count();
    }

    public static function line(User $user, Product $product): Wait
    {
        return DB::transaction(function () use ($user, $product): Wait {
            // One row at a time for one person: two clicks are one place in line.
            User::whereKey($user->id)->lockForUpdate()->first();

            return Wait::where('user_id', $user->id)->where('product_id', $product->id)->whereIn('state', ['waits', 'free'])->first() ?? Wait::create(['user_id' => $user->id, 'product_id' => $product->id, 'state' => 'waits']);
        });
    }

    public static function number(Wait $wait): int
    {
        return Wait::where('product_id', $wait->product_id)->where('state', 'waits')->where('id', '<=', $wait->id)->count();
    }

    /** When a place will probably be free for number $n: from services that were cancelled and end on a day we know. */
    public static function soon(int $product, int $n): ?Carbon
    {
        $ends = Service::where('product_id', $product)->whereIn('status', ['active', 'suspended'])->whereNotNull('expires_at')->where('expires_at', '>', now())
            ->whereHas('cancellation', fn ($q) => $q->where('type', 'end_of_period'))->orderBy('expires_at')->get(['expires_at', 'quantity']);
        foreach ($ends as $one) {
            if (($n -= max(1, (int) $one->quantity)) <= 0) {
                return $one->expires_at;
            }
        }

        return null;
    }

    /** What each product would bring if everybody who waits could buy. */
    public static function wanted(): Collection
    {
        return Wait::whereIn('state', ['waits', 'free'])->with('product')->get()->groupBy('product_id')->map(fn (Collection $some): array => ['product' => $some->first()->product, 'waits' => $some->where('state', 'waits')->count(), 'free' => $some->where('state', 'free')->count()])->sortByDesc('waits');
    }
}
