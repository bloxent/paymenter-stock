<?php

namespace Paymenter\Extensions\Others\BloxentStock;

use App\Attributes\ExtensionMeta;
use App\Classes\Cart as Basket;
use App\Classes\Extension\Extension;
use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Livewire\Cart;
use App\Livewire\Dashboard;
use App\Livewire\Products\Checkout;
use App\Livewire\Products\Show;
use App\Models\Extension as Installed;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentStock\Livewire\Line;
use Paymenter\Extensions\Others\BloxentStock\Livewire\Mine;
use Paymenter\Extensions\Others\BloxentStock\Models\Pool;
use Paymenter\Extensions\Others\BloxentStock\Models\Rule;
use Paymenter\Extensions\Others\BloxentStock\Models\Wait;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Stock',
    description: 'A waiting list that keeps the next open place, products that share what a machine has, and rules for who may order how much.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-stock',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSIzNyIgeT0iMTAiIHdpZHRoPSI1NCIgaGVpZ2h0PSI1MCIgcng9IjEzIiBmaWxsPSIjRjJBQjYyIi8+PHJlY3QgeD0iNTQiIHk9IjIzIiB3aWR0aD0iMjAiIGhlaWdodD0iNyIgcng9IjMuNSIgZmlsbD0iI0ZGRjFFMCIvPjxyZWN0IHg9IjciIHk9IjY2IiB3aWR0aD0iNTQiIGhlaWdodD0iNTAiIHJ4PSIxMyIgZmlsbD0iIzhFODdFMCIvPjxyZWN0IHg9IjI0IiB5PSI3OSIgd2lkdGg9IjIwIiBoZWlnaHQ9IjciIHJ4PSIzLjUiIGZpbGw9IiNFQUU2RkMiLz48cmVjdCB4PSI2NyIgeT0iNjYiIHdpZHRoPSI1NCIgaGVpZ2h0PSI1MCIgcng9IjEzIiBmaWxsPSIjNTc1MTk5Ii8+PHJlY3QgeD0iODQiIHk9Ijc5IiB3aWR0aD0iMjAiIGhlaWdodD0iNyIgcng9IjMuNSIgZmlsbD0iI0VBRTZGQyIvPjwvc3ZnPg==',
)]
class BloxentStock extends Extension
{
    private const string PATH = 'extensions/Others/BloxentStock/database/migrations';

    /** Somebody is ordering their own cart right now. */
    private bool $buys = false;

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'waiting', 'type' => 'checkbox', 'label' => 'Waiting list for products that are sold out', 'default' => true, 'required' => false],
            ['name' => 'hours', 'type' => 'number', 'label' => 'How many hours an open place is kept', 'default' => 24, 'required' => false, 'description' => 'Then it goes to the next one in line.'],
            ['name' => 'few', 'type' => 'number', 'label' => 'Say how many are left from this number on', 'default' => 5, 'required' => false, 'description' => 'It is always the true number. 0 says nothing.'],
        ];
    }

    public function boot(): void
    {
        View::addNamespace('bxstock', __DIR__.'/resources/views');
        Lang::addNamespace('bxstock', __DIR__.'/lang');
        Livewire::component('bxstock.line', Line::class);
        Livewire::component('bxstock.mine', Mine::class);
        foreach ([Pool::class, Rule::class, Wait::class] as $one) {
            Gate::policy($one, StockPolicy::class);
        }
        Places::$hours = min(720, max(1, (int) ($this->config('hours') ?: 24)));
        Event::listen('permissions', fn (): array => ['admin.bxstock.view' => 'View waiting lists, shared stock and rules for orders', 'admin.bxstock.update' => 'Change shared stock and rules for orders, and give places']);

        // The person a place is kept for sees one more than all others. What they buy is written back without it, so the count stays right.
        Event::listen('eloquent.retrieved: '.Product::class, function (Product $one): void {
            if (($one->getAttributes()['stock'] ?? null) !== null && ! Filament::getCurrentPanel() && Auth::check() && in_array($one->id, Places::mine(Auth::user()), true)) {
                $one->stock = max(0, (int) $one->stock) + 1;
                $one->syncOriginalAttribute('stock');
            }
        });

        Event::listen('eloquent.updated: '.Installed::class, function (Installed $one): void {
            if ($one->extension === 'BloxentStock' && $one->wasChanged('enabled') && ! $one->enabled) {
                $this->free();
            }
        });

        on('call', function ($component, $method): ?\Closure {
            if (! $component instanceof Cart || $method !== 'checkout') {
                return null;
            }
            $this->buys = true;

            return function (): void {
                $this->buys = false;
            };
        });
        Event::listen('eloquent.creating: '.Order::class, function (Order $order): void {
            // The team and the clock may make orders for anybody.
            if ($this->buys && (int) $order->user_id === Auth::id()) {
                $cart = Basket::items()->groupBy(fn ($item): int => (int) $item->product->id)->map(fn ($some): int => (int) $some->sum('quantity'))->all();
                if ($why = Rules::refuses(Auth::user(), $cart)) {
                    throw new DisplayException(__("bxstock::t.$why[0]", $why[1]));
                }
            }
        });
        Event::listen('eloquent.created: '.Service::class, function (Service $service): void {
            if ($kept = Wait::where('user_id', $service->user_id)->where('product_id', $service->product_id)->whereIn('state', ['waits', 'free'])->first()) {
                $kept->update(['state' => 'bought', 'until' => null]);
            }
            if (($pool = Places::pool((int) $service->product_id)) && Places::fill($pool) < 0 && $this->buys) {
                // Two products that share one machine were in one cart, or two people were faster than one minute.
                throw new DisplayException(__('product.out_of_stock', ['product' => $service->product->name]));
            }
        });
        Event::listen('eloquent.updated: '.Service::class, function (Service $service): void {
            if ($service->wasChanged(['status', 'product_id', 'quantity'])) {
                foreach (array_unique([(int) $service->product_id, (int) ($service->getPrevious()['product_id'] ?? $service->product_id)]) as $id) {
                    $this->count($id);
                }
            }
        });
        Event::listen('eloquent.deleted: '.Service::class, fn (Service $service) => $this->count((int) $service->product_id));
        Event::listen('eloquent.updated: '.Product::class, function (Product $product): void {
            if ($product->wasChanged('stock')) {
                $this->count($product->id, ! $this->buys);
            }
        });

        on('render', fn ($component) => match (true) {
            $component instanceof Show, $component instanceof Checkout => function (string $html, callable $replace) use ($component): void {
                $product = $component->product;
                if ($product?->stock !== null && ($at = strrpos($html, '</')) !== false && ($component instanceof Show || Places::kept(Auth::user(), $product->id))) {
                    $replace(substr($html, 0, $at).view('bxstock::on-product', ['product' => $product, 'few' => (int) ($this->config('few') ?? 5), 'waiting' => (bool) ($this->config('waiting') ?? true)])->render().substr($html, $at));
                }
            },
            $component instanceof Dashboard && Auth::check() && Wait::where('user_id', Auth::id())->whereIn('state', ['waits', 'free'])->exists() => function (string $html, callable $replace): void {
                if (preg_match('/^\s*<[a-z][^>]*>/i', $html, $start)) {
                    $replace($start[0].view('bxstock::on-dashboard')->render().substr($html, strlen($start[0])));
                }
            },
            default => null,
        });

        if (app()->runningInConsole()) {
            Schedule::call(function (): void {
                Pool::get()->each(fn (Pool $one) => Places::fill($one));
                Places::late();
                Places::give();
            })->name('bxstock-places')->everyMinute()->withoutOverlapping(10)->onOneServer();
        }

        Event::listen('bxguard.data', fn (User $user): array => ['stock' => Wait::with('product')->where('user_id', $user->id)->get()->map(fn (Wait $one): array => ['product' => $one->product?->name, 'state' => $one->state, 'since' => (string) $one->created_at])->all()]);
        Event::listen('bxguard.forget', fn (User $user) => Wait::where('user_id', $user->id)->get()->each(fn (Wait $one) => tap($one, fn () => Places::back($one, 'left'))->delete()));
    }

    /** Something changed for a product: counts what it shares again, and wakes the next one in line for it and for all that share with it. */
    private function count(int $product, bool $fill = true): void
    {
        $pool = Places::pool($product);
        if ($pool && $fill) {
            Places::fill($pool);
        }
        $all = $pool ? $pool->parts()->pluck('product_id')->all() : [$product];
        if (Wait::whereIn('product_id', $all)->where('state', 'waits')->exists()) {
            // Only when it is really written: an order that fails must not wake anybody.
            DB::afterCommit(fn () => array_map(Places::give(...), $all));
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    /** Kept places go back, or they would be lost while this is off. */
    private function free(): void
    {
        Wait::where('state', 'free')->get()->each(function (Wait $one): void {
            $one->update(['state' => 'waits', 'until' => null]);
            DB::table('products')->where('id', $one->product_id)->whereNotNull('stock')->increment('stock');
        });
    }

    public function uninstalled(): void
    {
        $this->free();
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
