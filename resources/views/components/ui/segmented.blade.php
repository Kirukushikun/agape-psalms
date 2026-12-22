{{-- Segmented control. $options = ['key' => 'Label']. Local state only; bind it to a Livewire property later. --}}
@props(['options', 'selected' => null])
<div x-data="{ on: @js($selected ?? array_key_first($options)) }" {{ $attributes->class('seg') }} role="tablist">
    @foreach ($options as $key => $label)
        <button type="button" role="tab" :class="{ on: on === @js($key) }" x-on:click="on = @js($key); $dispatch('seg', { value: @js($key) })">{{ $label }}</button>
    @endforeach
</div>
