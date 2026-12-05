{{--
    The brand shown to the viewer: our logo, or the agency's («وكالة») logo / name when he belongs to one.
    Props: agency (explicit Agency or false = resolve from the viewer), alt.
    The class attribute sizes the logo (e.g. class="h-10"); an agency without a logo shows its name in a badge.
--}}
@props(['agency' => false, 'alt' => null, 'dark' => false])
@php
    $brandAgency = $agency === false ? \App\Support\Brand::agency() : $agency;
@endphp
@if($brandAgency && $brandAgency->logoUrl())
    <img src="{{ $brandAgency->logoUrl() }}" alt="{{ $brandAgency->name }}" {{ $attributes->merge(['class' => 'object-contain']) }}>
@elseif($brandAgency)
    <span class="inline-flex items-center rounded-2xl px-4 py-2 text-xl font-black leading-tight {{ $dark ? 'bg-white/10 text-white ring-1 ring-white/20' : 'bg-primary-50 text-primary-700 ring-1 ring-primary-100' }}">{{ $brandAgency->name }}</span>
@else
    <img src="{{ asset('logo.png?v=2') }}" alt="{{ $alt ?? \App\Support\Brand::DEFAULT_NAME }}" {{ $attributes->merge(['class' => 'object-contain']) }}>
@endif
