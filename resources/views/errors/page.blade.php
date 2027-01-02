@php
    // One page for every error code: Chinese first, English underneath, each
    // code with its own colours and picture. Kept free of anything that could
    // fail itself (no database unless a staff member is signed in).
    $code = (int) ($code ?? 500);
    $pages = [
        401 => ['请先登录', 'Please sign in', '登录后才能查看此页面。', 'You need to sign in to see this page.', 'user', '#2f54eb', '#13c2c2'],
        403 => ['无权访问', 'No permission', '你的账号没有这个权限。如需开通，请联系管理员。', 'Your account is not allowed to do this. Ask an admin to turn it on.', 'lock', '#fa8c16', '#f5222d'],
        404 => ['页面不存在', 'Page not found', '这个页面不存在，或者已经被移走了。', 'This page does not exist or has moved.', 'compass', '#1677ff', '#722ed1'],
        419 => ['页面已过期', 'Page expired', '页面停留时间太久，请刷新后再试。', 'The page was open too long. Reload it and try again.', 'clock', '#13c2c2', '#1677ff'],
        429 => ['操作太频繁', 'Too many requests', '你的操作太快了，请稍等片刻再试。', 'You are going a little too fast. Wait a moment and try again.', 'hourglass', '#eb2f96', '#fa8c16'],
        500 => ['服务器开小差了', 'Something went wrong', '系统出了点问题，我们会尽快处理。请稍后再试。', 'Something broke on our side. Please try again shortly.', 'bolt', '#f5222d', '#722ed1'],
        503 => ['系统维护中', 'Under maintenance', '系统正在升级维护，很快回来。', 'We are upgrading the system and will be back soon.', 'wrench', '#722ed1', '#2f54eb'],
    ];
    [$zh, $en, $zhText, $enText, $icon, $c1, $c2] = $pages[$code] ?? $pages[500];

    $path = request()->path();
    $inAdmin = str_starts_with($path, 'admin');
    $inMerchant = str_starts_with($path, 'merchant');
    $home = $inAdmin ? url('/admin') : ($inMerchant ? url('/merchant') : url('/'));

    $detail = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $generic = ['', 'Forbidden', 'Not Found', 'Too Many Attempts.', 'Too Many Requests', 'Unauthorized', 'Service Unavailable', 'Server Error', 'Page Expired', 'This action is unauthorized.'];
    if (in_array($detail, $generic, true) || ! in_array($code, [403, 429, 503], true)) {
        $detail = '';
    }

    $retry = null;
    if ($code === 429 && isset($exception) && method_exists($exception, 'getHeaders')) {
        $retry = (int) ($exception->getHeaders()['Retry-After'] ?? 0) ?: null;
    }

    $contact = null;
    if ($code === 403 && $inAdmin) {
        try {
            $contact = auth('web')->user()?->adminContact();
        } catch (\Throwable) {
            $contact = null;
        }
    }
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $code }} · {{ $zh }} · {{ $en }}</title>
    <style>
        :root { --c1: {{ $c1 }}; --c2: {{ $c2 }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; overflow-x: hidden; color: #141a29;
            font: 14px/1.6 -apple-system, BlinkMacSystemFont, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", "Segoe UI", Roboto, Arial, sans-serif;
            background: #f5f7fb; }
        .blob { position: fixed; z-index: 0; border-radius: 50%; filter: blur(70px); opacity: .45; animation: float 14s ease-in-out infinite alternate; }
        .blob--1 { width: 460px; height: 460px; background: var(--c1); top: -140px; left: -120px; }
        .blob--2 { width: 520px; height: 520px; background: var(--c2); bottom: -180px; right: -160px; animation-delay: -5s; }
        .blob--3 { width: 260px; height: 260px; background: #ffd666; top: 55%; left: 8%; opacity: .25; animation-delay: -9s; }
        @keyframes float { from { transform: translate(0, 0) scale(1); } to { transform: translate(40px, 30px) scale(1.08); } }
        .brand { position: fixed; top: 20px; left: 24px; z-index: 2; display: flex; align-items: center; gap: 8px; font-weight: 600; color: #141a29; text-decoration: none; }
        .brand i { display: inline-grid; place-items: center; width: 28px; height: 28px; border-radius: 8px; background: linear-gradient(135deg, var(--c1), var(--c2)); color: #fff; font-style: normal; font-size: 11px; font-weight: 700; }
        .card { position: relative; z-index: 1; width: 100%; max-width: 520px; padding: 40px 36px 32px; text-align: center; border-radius: 22px;
            background: rgba(255, 255, 255, .86); backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, .9); box-shadow: 0 24px 60px rgba(20, 30, 70, .16); animation: rise .5s cubic-bezier(.2, .9, .3, 1.2) both; }
        @keyframes rise { from { opacity: 0; transform: translateY(18px) scale(.98); } to { opacity: 1; transform: none; } }
        .badge { width: 84px; height: 84px; margin: 0 auto 10px; border-radius: 26px; display: grid; place-items: center; color: #fff;
            background: linear-gradient(135deg, var(--c1), var(--c2)); box-shadow: 0 14px 30px -8px var(--c2); animation: bob 3s ease-in-out infinite; }
        @keyframes bob { 50% { transform: translateY(-6px) rotate(-3deg); } }
        .badge svg { width: 40px; height: 40px; }
        .code { margin: 6px 0 0; font-size: 88px; line-height: 1; font-weight: 800; letter-spacing: 4px;
            background: linear-gradient(135deg, var(--c1), var(--c2)); -webkit-background-clip: text; background-clip: text; color: transparent; }
        h1 { margin: 12px 0 0; font-size: 26px; font-weight: 700; }
        h1 span { display: block; margin-top: 2px; font-size: 14px; font-weight: 500; color: #8a94a6; letter-spacing: .5px; }
        .text { margin: 14px 0 0; color: #4b5568; font-size: 15px; }
        .text span { display: block; margin-top: 2px; font-size: 13px; color: #8a94a6; }
        .detail { margin: 16px auto 0; padding: 10px 14px; border-radius: 12px; font-size: 13px; color: #4b5568; text-align: left;
            background: linear-gradient(90deg, color-mix(in srgb, var(--c1) 12%, #fff), color-mix(in srgb, var(--c2) 8%, #fff)); border-left: 4px solid var(--c1); }
        .pill { display: inline-flex; align-items: center; gap: 8px; margin-top: 16px; padding: 8px 16px; border-radius: 30px; font-size: 13px; font-weight: 600; color: #fff;
            background: linear-gradient(135deg, var(--c1), var(--c2)); text-decoration: none; }
        .pill b { font-variant-numeric: tabular-nums; font-size: 16px; }
        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 26px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; height: 42px; padding: 0 20px; border-radius: 12px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; transition: transform .15s, box-shadow .15s; }
        .btn:hover { transform: translateY(-2px); }
        .btn--main { border: 0; color: #fff; background: linear-gradient(135deg, var(--c1), var(--c2)); box-shadow: 0 10px 22px -8px var(--c2); }
        .btn--ghost { border: 1px solid #dfe4ec; color: #4b5568; background: #fff; }
        .btn small { font-weight: 400; opacity: .8; }
        .foot { margin-top: 24px; font-size: 12px; color: #a0a8b8; }
        @media (max-width: 480px) { .card { padding: 32px 20px 26px; } .code { font-size: 68px; } h1 { font-size: 22px; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }
    </style>
</head>
<body>
    <span class="blob blob--1"></span><span class="blob blob--2"></span><span class="blob blob--3"></span>
    <a class="brand" href="{{ $home }}"><i>QR</i>{{ config('app.name') }}</a>

    <main class="card" role="main">
        <div class="badge" aria-hidden="true">
            @switch($icon)
                @case('lock')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.5" r="1.5"/></svg>
                    @break
                @case('compass')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/></svg>
                    @break
                @case('clock')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    @break
                @case('hourglass')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12M6 21h12M7 3c0 5 10 5 10 9s-10 4-10 9M17 3c0 5-10 5-10 9s10 4 10 9"/></svg>
                    @break
                @case('wrench')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.2L3 17.8V21h3.2l6.3-6.3a4 4 0 0 0 5.2-5.4l-2.6 2.6-2.5-.6-.6-2.5z"/></svg>
                    @break
                @case('user')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                    @break
                @default
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>
            @endswitch
        </div>

        <div class="code">{{ $code }}</div>
        <h1>{{ $zh }}<span>{{ $en }}</span></h1>
        <p class="text">{{ $zhText }}<span>{{ $enText }}</span></p>

        @if ($detail !== '')
            <div class="detail">{{ $detail }}</div>
        @endif

        @if ($retry)
            <div class="pill"><b id="retry">{{ $retry }}</b> 秒后可以重试 · seconds until you can retry</div>
        @endif

        @if ($contact)
            <a class="pill" href="https://t.me/{{ $contact }}" target="_blank" rel="noopener">联系管理员 · Contact admin: {{ '@'.$contact }}</a>
        @endif

        <div class="actions">
            @if ($code === 419)
                <button type="button" class="btn btn--main" onclick="location.reload()">刷新页面 <small>Reload</small></button>
            @else
                <a class="btn btn--main" href="{{ $home }}">回到首页 <small>Home</small></a>
            @endif
            <button type="button" class="btn btn--ghost" onclick="history.length > 1 ? history.back() : location.assign('{{ $home }}')">返回上一页 <small>Go back</small></button>
        </div>

        <div class="foot">错误代码 · Error {{ $code }} · {{ now()->timezone('Asia/Karachi')->format('Y-m-d H:i') }}</div>
    </main>

    @if ($retry)
        <script>
            (function () {
                var el = document.getElementById('retry'), n = parseInt(el.textContent, 10);
                var t = setInterval(function () { n -= 1; if (n <= 0) { clearInterval(t); el.parentNode.textContent = '现在可以重试了 · You can try again now'; return; } el.textContent = n; }, 1000);
            })();
        </script>
    @endif
</body>
</html>
