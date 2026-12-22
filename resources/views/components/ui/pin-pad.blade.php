{{-- Number pad. Emits `pin-key` ('0'-'9', 'x' = clear, 'b' = delete) on window. --}}
<div {{ $attributes->class('pad') }} x-data>
    @foreach (range(1, 9) as $k)
        <button type="button" x-on:click="$dispatch('pin-key', { key: '{{ $k }}' })">{{ $k }}</button>
    @endforeach
    <button type="button" class="ghost2" aria-label="Clear" x-on:click="$dispatch('pin-key', { key: 'x' })">Clear</button>
    <button type="button" x-on:click="$dispatch('pin-key', { key: '0' })">0</button>
    <button type="button" class="ghost2" aria-label="Delete" x-on:click="$dispatch('pin-key', { key: 'b' })"><x-ui.icon name="chl" /></button>
</div>
