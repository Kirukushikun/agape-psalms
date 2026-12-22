{{-- Pill button. variant: default | acc | red. Pass `toast` to say nothing is saved. --}}
@props(['variant' => 'default', 'icon' => null, 'trail' => null, 'toast' => null])
<button type="button" {{ $attributes->class(['pill', 'acc' => $variant === 'acc', 'red' => $variant === 'red'])->merge($toast ? ['data-toast' => $toast] : []) }}>
    @if ($icon)<x-ui.icon :name="$icon" :size="16" />@endif
    {{ $slot }}
    @if ($trail)<x-ui.icon :name="$trail" :size="16" />@endif
</button>
