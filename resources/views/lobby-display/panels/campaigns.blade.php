@php($money = fn ($amount) => \Illuminate\Support\Number::currency((float) $amount, in: $currency, locale: $locale, precision: 0))
<h2 dir="auto">{{ $slide['name'] }}</h2>
@if ($slide['percent'] !== null)
    <div class="tube"><div class="fill" style="height: {{ min(100, $slide['percent']) }}%"></div></div>
@endif
<p class="raised">{{ $money($slide['raised']) }}</p>
@if ($slide['percent'] !== null)
    <p>{{ __('of :goal', ['goal' => $money($slide['goal'])]) }} · <b class="accent">{{ $slide['percent'] }}%</b></p>
@endif
<p class="soft">{{ __('Donors') }}: {{ $slide['donors'] }}</p>
