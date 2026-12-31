<?php

namespace Paymenter\Extensions\Others\BloxentStock\Livewire;

use App\Livewire\Component;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentStock\Models\Wait;
use Paymenter\Extensions\Others\BloxentStock\Places;

/** The line in front of one product, on its page. */
class Line extends Component
{
    #[Locked]
    public int $product;

    private function wait(): ?Wait
    {
        return Auth::check() ? Wait::where('user_id', Auth::id())->where('product_id', $this->product)->whereIn('state', ['waits', 'free'])->first() : null;
    }

    public function join()
    {
        $product = Product::where('hidden', false)->find($this->product);
        if (! Auth::check()) {
            return $this->redirect(route('login'), true);
        }
        if (! $product || $product->stock === null || $product->stock > 0 || ! RateLimiter::attempt('bxstock:'.Auth::id(), 20, fn () => true, 600)) {
            return $product ? $this->redirect(route('products.show', ['category' => $product->category, 'product' => $product->slug]), true) : null;
        }
        Places::line(Auth::user(), $product);
        Places::give($product->id);
    }

    public function leave(): void
    {
        if ($wait = $this->wait()) {
            Places::back($wait, 'left');
        }
    }

    public function render()
    {
        $wait = $this->wait();
        $n = $wait?->state === 'waits' ? Places::number($wait) : null;

        return view('bxstock::line', ['wait' => $wait, 'n' => $n, 'soon' => Places::soon($this->product, $n ?? Wait::where('product_id', $this->product)->where('state', 'waits')->count() + 1), 'one' => Product::with('category')->find($this->product)]);
    }
}
