{{--
    Tab title, icon and installed-app details of the brand the viewer sees: the agency's («وكالة») or ours.
    The manifest URL carries the agency (?a=slug) because browsers fetch it without cookies.
    Optional: $fallbackTitle.
--}}
@php
    $headAgency = \App\Support\Brand::agency();
    $headIcon = $headAgency?->logoUrl() ?? asset('logo.png?v=2');
@endphp
<title>{{ $headAgency?->name ?? config('app.name', $fallbackTitle ?? 'Teacher VC') }}</title>
<link rel="icon" href="{{ $headIcon }}">
<link rel="manifest" href="{{ route('brand.manifest', $headAgency ? ['a' => $headAgency->slug] : []) }}">
<meta name="theme-color" content="#f8f9fc">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $headAgency?->name ?? 'Teacher VC' }}">
<link rel="apple-touch-icon" href="{{ $headIcon }}">
