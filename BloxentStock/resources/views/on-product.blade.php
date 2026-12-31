@php($kept = \Paymenter\Extensions\Others\BloxentStock\Places::kept(Auth::user(), $product->id))
@if ($kept || $product->stock === 0)
    @if ($kept || $waiting) <div style="margin-top: 1.25rem">@livewire('bxstock.line', ['product' => $product->id], key('bxstock-'.$product->id))</div> @endif
@elseif ($few > 0 && $product->stock <= $few)
    <div class="bx" style="margin-top: 1.25rem">@include('bxstock::kit')<p class="bx-state is-wait">{{ __('bxstock::t.left', ['n' => $product->stock]) }}</p></div>
@endif
