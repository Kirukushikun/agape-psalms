{{-- Round icon button. variant: default | acc | ghost. size: md (40) | sm (36). --}}
@props(['icon', 'label', 'variant' => 'default', 'size' => 'md'])
<button type="button" {{ $attributes->class(['ib', 'acc' => $variant === 'acc', 'ghost' => $variant === 'ghost', 'sm' => $size === 'sm']) }} aria-label="{{ $label }}">
    <x-ui.icon :name="$icon" />
</button>
