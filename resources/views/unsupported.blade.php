<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
</head>
<body style="font-family:sans-serif;padding:24px;line-height:1.5">
    <h1 style="font-size:20px">SchoolMS</h1>
    <p>{{ __('This browser mode cannot run SchoolMS. Please open this page in Chrome (or turn off "extreme" data saving).') }}</p>
    <p><a href="{{ url()->current() }}">{{ url()->current() }}</a></p>
</body>
</html>
