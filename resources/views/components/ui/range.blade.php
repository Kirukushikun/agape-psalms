{{-- Slider with the lime fill. --}}
@props(['min' => 0, 'max' => 100, 'value' => 50, 'step' => 1, 'label' => 'Slider'])
<input type="range" {{ $attributes->class('rng') }} min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" value="{{ $value }}" aria-label="{{ $label }}"
       style="--p:{{ ($value - $min) / max($max - $min, 1) * 100 }}%"
       x-data x-on:input="$el.style.setProperty('--p', (($el.value - $el.min) / ($el.max - $el.min) * 100) + '%')">
