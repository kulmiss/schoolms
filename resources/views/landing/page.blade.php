<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title') — SchoolMS</title>
    <meta name="description" content="@yield('description')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta name="theme-color" content="#4f46e5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0f19" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @vite(['resources/css/landing.css', 'resources/js/landing.ts'])
</head>
<body data-landing class="bg-slate-50 text-slate-900 antialiased dark:bg-[#0b0f19] dark:text-slate-100">
@include('landing.partials.header')
<main id="main" class="mx-auto max-w-3xl px-5 py-14">
    @yield('content')
</main>
@include('landing.partials.footer')
</body>
</html>
