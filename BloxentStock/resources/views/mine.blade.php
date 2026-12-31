<div @class(['bx' => $waits->isNotEmpty()])>
@if ($waits->isNotEmpty())
    @include('bxstock::kit')
    <div class="bx-box bx-stack">
        <h2 class="bx-head">{{ __('bxstock::t.menu') }}</h2>
        @foreach ($waits as $one)
            <div class="bx-row" style="justify-content: space-between" wire:key="wait-{{ $one->id }}">
                <div class="bx-stack" style="gap: .35rem"><strong>{{ $one->product->name }}</strong>
                    <p @class(['bx-state', 'is-good' => $one->state === 'free', 'is-wait' => $one->state !== 'free'])>{{ $one->state === 'free' ? __('bxstock::t.kept', ['date' => $one->until->timezone(config('app.timezone'))->isoFormat('D MMMM, HH:mm')]) : __('bxstock::t.place', ['n' => \Paymenter\Extensions\Others\BloxentStock\Places::number($one)]) }}</p></div>
                <div class="bx-row">
                    @if ($one->state === 'free') <div class="bx-fit"><x-button.primary x-on:click.prevent="Livewire.navigate('{{ route('products.checkout', ['category' => $one->product->category, 'product' => $one->product->slug]) }}')">{{ __('bxstock::t.order') }}</x-button.primary></div> @endif
                    <div class="bx-fit"><x-button.secondary wire:click="leave({{ $one->id }})">{{ __($one->state === 'free' ? 'bxstock::t.give' : 'bxstock::t.leave') }}</x-button.secondary></div>
                </div>
            </div>
        @endforeach
    </div>
@endif
</div>
