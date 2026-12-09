<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="{{ __('SchoolMS: attendance, marks, report cards, fees and a parent portal in one place.') }}">
    <meta name="theme-color" content="#4f46e5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0f19" media="(prefers-color-scheme: dark)">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    @vite(['resources/js/styles/index.css', 'resources/js/main.tsx'])
</head>
<body>
    <div id="app"></div>
    <noscript>
        <p style="padding:24px;font-family:sans-serif">{{ __('SchoolMS needs JavaScript. Please open it in Chrome, Edge, Firefox, Safari or Samsung Internet.') }}</p>
    </noscript>
</body>
</html>
