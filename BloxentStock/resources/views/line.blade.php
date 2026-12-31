<div class="bx">
    @include('bxstock::kit')
    <div class="bx-box bx-stack" role="status">
        @if ($wait?->state === 'free')
            <h2 class="bx-head">{{ __('bxstock::t.kept', ['date' => $wait->until->timezone(config('app.timezone'))->isoFormat('D MMMM, HH:mm')]) }}</h2>
            <div class="bx-row">
                <div class="bx-fit"><x-button.primary x-on:click.prevent="Livewire.navigate('{{ route('products.checkout', ['category' => $one->category, 'product' => $one->slug]) }}')">{{ __('bxstock::t.order') }}</x-button.primary></div>
                <div class="bx-fit"><x-button.secondary wire:click="leave" wire:loading.attr="disabled">{{ __('bxstock::t.give') }}</x-button.secondary></div>
            </div>
        @elseif ($wait)
            <h2 class="bx-head">{{ __('bxstock::t.place', ['n' => $n]) }}</h2>
            <p>{{ $soon ? __('bxstock::t.soon', ['date' => $soon->isoFormat('D MMMM')]) : '' }} {{ __('bxstock::t.told') }}</p>
            <div class="bx-row"><div class="bx-fit"><x-button.secondary wire:click="leave" wire:loading.attr="disabled">{{ __('bxstock::t.leave') }}</x-button.secondary></div></div>
        @else
            <h2 class="bx-head">{{ __('bxstock::t.out') }}</h2>
            <p>{{ __('bxstock::t.text', ['hours' => \Paymenter\Extensions\Others\BloxentStock\Places::$hours]) }} {{ $soon ? __('bxstock::t.soon', ['date' => $soon->isoFormat('D MMMM')]) : '' }}</p>
            <div class="bx-row"><div class="bx-fit"><x-button.primary wire:click="join" wire:loading.attr="disabled">{{ __(Auth::check() ? 'bxstock::t.join' : 'bxstock::t.login') }}</x-button.primary></div></div>
        @endif
    </div>
</div>
