<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;background:#f4f6fb;font-family:Arial,sans-serif;color:#13151c;font-size:16px;line-height:1.5">
<div style="max-width:520px;margin:0 auto;padding:24px 16px">
<p style="font-size:20px;font-weight:bold;margin:0 0 16px">{{ $company }}</p>
<div style="background:#fff;border:1px solid #e4e7f0;border-radius:12px;padding:24px">
@foreach ($words as $line)<p style="margin:0 0 10px">{{ $line }}</p>@endforeach
<p style="margin:20px 0 0"><a href="{{ $url }}" style="display:inline-block;background:#2146e8;color:#fff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:10px">See the invoice</a></p>
</div>
<p style="color:#5a6072;font-size:14px">Sent with {{ config('app.name') }}</p>
</div>
</body>
</html>
