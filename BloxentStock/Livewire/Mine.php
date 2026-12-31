<?php

namespace Paymenter\Extensions\Others\BloxentStock\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Others\BloxentStock\Models\Wait;
use Paymenter\Extensions\Others\BloxentStock\Places;

/** Everything somebody waits for, on their first page. */
class Mine extends Component
{
    public function leave(int $id): void
    {
        if ($wait = Wait::where('user_id', Auth::id())->find($id)) {
            Places::back($wait, 'left');
        }
    }

    public function render()
    {
        return view('bxstock::mine', ['waits' => Wait::with('product.category')->where('user_id', Auth::id())->whereIn('state', ['waits', 'free'])->orderBy('state')->orderBy('id')->get()->filter(fn (Wait $one): bool => (bool) $one->product)]);
    }
}
