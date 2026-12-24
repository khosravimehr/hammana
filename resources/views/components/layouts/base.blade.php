@props(['title' => null, 'bodyClass' => ''])
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1f5951">
    <meta name="robots" content="{{ auth()->check() ? 'noindex, nofollow' : 'index, follow' }}">
    <title>{{ $title ? $title.' | ' : '' }}هم‌مانا</title>
    <meta name="description" content="هم‌مانا، سامانه آشنایی محترمانه و امن برای ازدواج، با احراز هویت، پرسشنامه سازگاری و مشاوره تخصصی.">
    @auth
        <meta name="session-lifetime" content="{{ (int) config('session.lifetime') }}">
        <meta name="session-ping" content="{{ route('session.ping') }}">
        {{-- Opaque per-account tag so a saved draft is only restored for the same account. --}}
        <meta name="session-owner" content="{{ substr(hash_hmac('sha256', 'draft:'.auth()->id(), (string) config('app.key')), 0, 16) }}">
    @endauth
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    {{ $head ?? '' }}
</head>
<body class="min-h-screen {{ $bodyClass }}">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:right-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow">پرش به محتوای اصلی</a>
    {{ $slot }}
    @livewireScripts
</body>
</html>
