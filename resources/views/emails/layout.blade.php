{{-- Every email from Admin > Email: the Naoero Airlines frame around the editable body. Inline styles only (email apps drop <style>). --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading ?: 'Naoero Airlines' }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f8;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#0f1f3d;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f8;padding:28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
                <tr>
                    <td style="background:#ffffff;border-radius:18px 18px 0 0;padding:8px 8px 6px;border-bottom:4px solid #ffc631;" align="left">
                        <img src="{{ $logoUrl }}" alt="Naoero Airlines" height="80" style="display:block;height:80px;width:auto;max-width:100%;border:0;">
                    </td>
                </tr>
                <tr>
                    <td style="background:#ffffff;padding:30px 32px 10px;font-size:15px;color:#33415c;">
                        @if ($heading)
                            <h1 style="margin:0 0 18px;font-size:23px;line-height:1.3;font-weight:800;color:#012169;">{{ $heading }}</h1>
                        @endif
                        @if ($panelHtml)
                            {!! $panelHtml !!}
                        @endif
                        {!! $bodyHtml !!}
                        @if ($buttonUrl && $buttonLabel)
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 22px;">
                                <tr>
                                    <td style="border-radius:12px;background:#012169;">
                                        <a href="{{ $buttonUrl }}" style="display:inline-block;padding:13px 26px;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:12px;">{{ $buttonLabel }}</a>
                                    </td>
                                </tr>
                            </table>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="background:#012169;border-radius:0 0 18px 18px;padding:18px 32px;font-size:12px;line-height:1.6;color:#c4cde2;">
                        {!! nl2br(e($footer ?? ''), false) !!}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
