<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;color:#111">
<table role="presentation" width="100%" style="max-width:560px;margin:0 auto;background:#fff;border-radius:8px">
<tr><td style="padding:24px">
<p style="margin:0 0 4px;color:#555;font-size:13px">{{ $school }}</p>
<h1 style="margin:0 0 16px;font-size:20px">{{ $title }}</h1>
<p style="margin:0 0 24px;font-size:15px;line-height:1.5;white-space:pre-line">{{ $body }}</p>
<p style="margin:0"><a href="{{ $link }}" style="display:inline-block;background:#111;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none">{{ __('Open SchoolMS') }}</a></p>
</td></tr>
</table>
<p style="max-width:560px;margin:16px auto 0;color:#777;font-size:12px">{{ __('You get this because of your choices under Settings → Notifications.') }}</p>
</body>
</html>
