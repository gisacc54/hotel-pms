<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- Inertia sends its own XSRF header, but a plain form POST (DataTable download actions) needs the raw token. --}}
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="application-name" content="{{ config('app.name') }}">
        <meta name="robots" content="noindex, nofollow">
        <title inertia>{{ config('app.name') }}</title>
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="icon" href="{{ asset('favicon-32.png') }}" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
        @fonts
        @viteReactRefresh
        @vite(['resources/css/admin.css', 'resources/js/admin.jsx'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
