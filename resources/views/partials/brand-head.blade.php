{{--
    Tab title, icon and installed-app details of the brand the viewer sees: the agency's («وكالة») or ours.
    The manifest URL carries the agency (?a=slug) because browsers fetch it without cookies.
    The agency's own color (if it chose one) replaces ours: every primary-* / accent-* class reads these shades.
    Optional: $fallbackTitle.
--}}
@php
    $headAgency = \App\Support\Brand::agency();
    // An agency's users never get our logo, even when the agency has none (neutral icon then)
    $headIcon = $headAgency ? $headAgency->iconUrl() : asset('logo.png?v=2');
    $headColors = $headAgency?->cssVariables() ?? '';
@endphp
@if($headColors !== '')
    <style>:root{ {{ $headColors }} }</style>
@endif
<title>{{ $headAgency?->name ?? config('app.name', $fallbackTitle ?? 'Teacher VC') }}</title>
<link rel="icon" href="{{ $headIcon }}">
<link rel="manifest" href="{{ route('brand.manifest', $headAgency ? ['a' => $headAgency->slug] : []) }}">
<meta name="theme-color" content="#f8f9fc">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $headAgency?->name ?? 'Teacher VC' }}">
<link rel="apple-touch-icon" href="{{ $headIcon }}">
