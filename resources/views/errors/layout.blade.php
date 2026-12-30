{{--
    Branded error page for the admin panel and every non-API address.
    Self-contained (inline styles, no CDN) so it still shows when other
    services are down. Never shows exception details: those go to the log.
--}}
@php
    $status = isset($exception) && method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500;
    $pages = [
        400 => ['Bad request', 'Something in that request did not look right. Please go back and try again.'],
        401 => ['Please sign in', 'You need to sign in to open this page.'],
        403 => ['Access denied', 'Your account does not have permission to open this page. Ask an administrator if you need access.'],
        404 => ['Page not found', 'We could not find the page you were looking for. It may have moved or no longer exists.'],
        405 => ['Not allowed', 'That action is not available on this page.'],
        413 => ['File too large', 'What you tried to upload is too large. Please choose a smaller file.'],
        419 => ['Page expired', 'This page was open for a while and has expired for your security. Please refresh and try again.'],
        422 => ['Please check your details', 'Some of the details could not be accepted. Please go back and check them.'],
        429 => ['Too many requests', 'You have made too many requests in a short time. Please wait a minute and try again.'],
        500 => ['Something went wrong', 'An unexpected error happened on our side. It has been logged and our team will look into it.'],
        502 => ['Service hiccup', 'A service we rely on returned an error. Please try again in a moment.'],
        503 => ['Back shortly', 'We are carrying out maintenance or are very busy right now. Please try again in a few minutes.'],
        504 => ['Taking too long', 'A service we rely on took too long to answer. Please try again in a moment.'],
    ];
    [$title, $message] = $pages[$status] ?? ($status >= 500 ? $pages[500] : $pages[400]);
    // Our own abort() wording for 403/404 is safe to show; framework wording is not.
    $own = isset($exception) && in_array($status, [403, 404], true) ? trim((string) $exception->getMessage()) : '';
    if ($own !== '' && ! preg_match('/^(No query results|The route |This action is unauthorized|Forbidden$|Not Found$)/', $own)) {
        $message = $own;
    }
    $retry = in_array($status, [419, 429, 500, 502, 503, 504], true);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $status }} · {{ $title }} - Naoero Airlines</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
            font-family:'Plus Jakarta Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
            background:radial-gradient(1200px 600px at 10% -10%,#1652d4 0%,transparent 60%),#07194f;color:#0b235d}
        .card{width:100%;max-width:520px;background:#fff;border-radius:20px;padding:40px 36px;text-align:center;
            box-shadow:0 30px 60px -20px rgba(0,0,0,.45)}
        .logo{height:44px;margin:0 auto 28px;display:block}
        .code{display:inline-block;font-size:13px;font-weight:800;letter-spacing:.12em;color:#b45309;background:#fef3c7;
            border-radius:999px;padding:6px 14px;margin-bottom:16px}
        h1{font-size:26px;line-height:1.25;margin:0 0 12px;font-weight:800}
        p{margin:0 0 28px;color:#475569;font-size:15px;line-height:1.6}
        .actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
        a.btn,button.btn{appearance:none;border:0;cursor:pointer;text-decoration:none;font:inherit;font-weight:700;font-size:14px;
            border-radius:12px;padding:12px 20px;display:inline-flex;align-items:center;gap:8px}
        .primary{background:#0b235d;color:#fff}.primary:hover{background:#1652d4}
        .ghost{background:#f1f5f9;color:#0b235d}.ghost:hover{background:#e2e8f0}
        .gold{background:#fbb034;color:#0b235d}.gold:hover{background:#f59e0b}
        .foot{margin-top:28px;font-size:12px;color:#94a3b8}
    </style>
</head>
<body>
    <main class="card" role="main">
        <img class="logo" src="{{ asset('assets/logo.png') }}" alt="Naoero Airlines">
        <span class="code">ERROR {{ $status }}</span>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <div class="actions">
            @if ($retry)
                <button type="button" class="btn gold" onclick="location.reload()">Try again</button>
            @endif
            <button type="button" class="btn ghost" onclick="history.length > 1 ? history.back() : (location.href = '{{ url('/admin') }}')">Go back</button>
            @if ($status === 401 || $status === 419)
                <a class="btn primary" href="{{ url('/admin/login') }}">Sign in</a>
            @else
                <a class="btn primary" href="{{ url('/admin') }}">Admin home</a>
            @endif
        </div>
        <div class="foot">Naoero Airlines · <a href="https://napacificbridge.info" style="color:inherit">napacificbridge.info</a></div>
    </main>
</body>
</html>
