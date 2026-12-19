<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;background:#f8fafc;color:#1e293b;font-family:Arial,sans-serif;">
    <main style="max-width:640px;margin:0 auto;padding:32px 20px;">
        <section style="background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;">
            <p style="margin:0 0 16px;color:#047857;font-weight:700;">ZEK Catering</p>
            <h1 style="margin:0 0 18px;font-size:24px;line-height:1.3;">{{ $heading }}</h1>
            <p style="margin:0;line-height:1.6;">{{ $body }}</p>
            @if ($actionUrl && $actionLabel)
                <p style="margin:26px 0 0;">
                    <a href="{{ $actionUrl }}" style="display:inline-block;border-radius:8px;background:#047857;color:#ffffff;padding:12px 18px;text-decoration:none;font-weight:700;">
                        {{ $actionLabel }}
                    </a>
                </p>
            @endif
        </section>
        <p style="margin:16px 4px;color:#64748b;font-size:12px;line-height:1.5;">
            This is a transactional update about your ZEK Catering request. It does not replace a confirmed reservation record.
        </p>
    </main>
</body>
</html>
