@php
    use App\Support\Permissions;
    use App\Support\RoleShowcase;

    $cards = $page['cards'];
    $main = $page['main'];
    $groups = $page['groups'];
    $base = $page['base'];
    $baseCount = count($base);
    $hasLimits = $showLimits && collect($cards)->contains(fn ($c) => $c['everything'] || ! empty($c['limits']));
    $money = fn ($key, $v) => in_array($key, ['balance_adjust_max', 'payout_approve_max'], true) ? number_format((float) $v, 0) : (string) $v;
    $tone = fn ($level) => ['super' => 'gold', 'admin' => 'blue', 'manager' => 'green', 'agent' => 'orange'][$level] ?? 'geek';
    $ring = 326.73; // 2πr for r = 52
    $groupOf = [];
    foreach ($groups as $g => $perms) {
        foreach ($perms as $k => $l) {
            $groupOf[$k] = $g;
        }
    }
    $js = [
        'roles' => array_map(fn ($c) => ['key' => $c['key'], 'zh' => $c['zh'], 'en' => $c['en'], 'perms' => $c['permissions']], $cards),
        'base' => $base,
        'labels' => collect($base)->mapWithKeys(fn ($k) => [$k => [RoleShowcase::permissionZh($k), Permissions::label($k), RoleShowcase::groupZh($groupOf[$k] ?? ''), $groupOf[$k] ?? '']])->all(),
    ];
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex">
    <meta name="googlebot" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>角色与权限说明 · Roles &amp; permissions</title>
    <script>document.documentElement.className += ' js';</script>
    <style>
        :root {
            --primary: #1677ff; --ok: #52c41a; --bad: #ff4d4f; --text: #141a29; --text-2: #4b5568; --muted: #8a94a6;
            --line: #edf0f5; --bg: #f3f5f9; --card: #fff; --navy: #0a1a3c;
            --shadow: 0 1px 2px rgba(16, 30, 64, .04), 0 10px 30px rgba(16, 30, 64, .07);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; -webkit-text-size-adjust: 100%; scroll-padding-top: 72px; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.6 -apple-system, BlinkMacSystemFont, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        .wrap { max-width: 1180px; margin: 0 auto; padding: 0 20px; }
        .en { color: var(--muted); font-size: 12px; font-weight: 400; }
        small { font-weight: 400; }

        .tone-gold { --c1: #ffd666; --c2: #fa8c16; --ct: #ad4e00; --cs: #fff7e6; }
        .tone-blue { --c1: #69b1ff; --c2: #1677ff; --ct: #0958d9; --cs: #e6f4ff; }
        .tone-green { --c1: #5cdbd3; --c2: #08979c; --ct: #006d75; --cs: #e6fffb; }
        .tone-orange { --c1: #ffbb96; --c2: #fa541c; --ct: #d4380d; --cs: #fff2e8; }
        .tone-geek { --c1: #adc6ff; --c2: #2f54eb; --ct: #1d39c4; --cs: #f0f5ff; }

        .preview { position: relative; z-index: 30; background: #fffbe6; border-bottom: 1px solid #ffe58f; color: #874d00; font-size: 13px; padding: 8px 0; }

        /* Top bar */
        .nav { position: sticky; top: 0; z-index: 20; background: rgba(255, 255, 255, .88); backdrop-filter: saturate(180%) blur(12px); -webkit-backdrop-filter: saturate(180%) blur(12px); border-bottom: 1px solid var(--line); }
        .nav .wrap { display: flex; align-items: center; justify-content: space-between; height: 56px; gap: 16px; }
        .brand { display: flex; align-items: center; gap: 10px; color: var(--text); font-weight: 600; font-size: 16px; text-decoration: none; }
        .brand i { display: inline-grid; place-items: center; width: 30px; height: 30px; border-radius: 8px; background: linear-gradient(135deg, #4096ff, #0958d9); color: #fff; font-style: normal; font-size: 12px; font-weight: 700; }
        .nav__links { display: flex; gap: 4px; }
        .nav__links a { padding: 6px 12px; border-radius: 6px; color: var(--text-2); text-decoration: none; font-size: 13px; transition: background .15s, color .15s; }
        .nav__links a:hover, .nav__links a.is-on { background: #eef4ff; color: var(--primary); }

        /* Hero */
        .hero { position: relative; overflow: hidden; color: #fff; padding: 56px 0 104px;
            background: radial-gradient(720px 320px at 88% -10%, rgba(64, 150, 255, .42), transparent 70%), linear-gradient(165deg, #081630 0%, #0b2152 60%, #0e2c6a 100%); }
        .hero::before { content: ""; position: absolute; inset: 0; background-image: linear-gradient(rgba(255, 255, 255, .045) 1px, transparent 1px), linear-gradient(90deg, rgba(255, 255, 255, .045) 1px, transparent 1px); background-size: 36px 36px; -webkit-mask-image: linear-gradient(to bottom, #000 30%, transparent 95%); mask-image: linear-gradient(to bottom, #000 30%, transparent 95%); }
        .hero .wrap { position: relative; }
        .hero__eyebrow { display: inline-block; padding: 3px 10px; border: 1px solid rgba(255, 255, 255, .22); border-radius: 20px; font-size: 11px; letter-spacing: 2px; color: rgba(255, 255, 255, .78); }
        .hero h1 { margin: 14px 0 6px; font-size: 38px; font-weight: 600; letter-spacing: 1px; }
        .hero__sub { margin: 0; font-size: 16px; color: rgba(255, 255, 255, .86); }
        .hero__sub span { display: block; font-size: 13px; color: rgba(255, 255, 255, .55); margin-top: 2px; }
        .hero__stats { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 28px; }
        .stat { min-width: 150px; padding: 12px 18px; border-radius: 10px; background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .14); }
        .stat b { display: block; font-size: 26px; font-weight: 600; line-height: 1.2; font-variant-numeric: tabular-nums; }
        .stat span { font-size: 12px; color: rgba(255, 255, 255, .65); }
        .stat--main b { font-size: 20px; padding: 3px 0; }

        .main { position: relative; margin-top: -64px; display: grid; gap: 20px; padding-bottom: 20px; }
        .panel { background: var(--card); border: 1px solid var(--line); border-radius: 14px; box-shadow: var(--shadow); padding: 24px; }
        .panel__head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 8px 20px; margin-bottom: 18px; }
        .panel__head h2 { margin: 0; font-size: 20px; font-weight: 600; }
        .panel__head h2 small { margin-left: 8px; font-size: 13px; color: var(--muted); }
        .panel__head p { margin: 0; color: var(--text-2); font-size: 13px; }
        .panel__head p .en { display: block; }

        /* Role ladder */
        .ladder__list { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
        .rung { display: grid; grid-template-columns: 46px minmax(150px, 230px) 1fr 112px; align-items: center; gap: 16px; padding: 14px 18px; border: 1px solid var(--line); border-radius: 12px; cursor: pointer; transition: border-color .2s, box-shadow .2s, transform .2s; background: #fff; }
        .rung:hover, .rung:focus-visible { border-color: var(--c1); box-shadow: 0 6px 18px rgba(16, 30, 64, .08); transform: translateY(-1px); outline: none; }
        .rung--main { background: linear-gradient(90deg, var(--cs), #fff 60%); border-color: var(--c1); }
        .rung__rank { display: grid; place-items: center; width: 40px; height: 40px; border-radius: 50%; background: var(--cs); color: var(--ct); font-size: 17px; font-weight: 700; }
        .rung--main .rung__rank { background: linear-gradient(135deg, var(--c1), var(--c2)); color: #fff; box-shadow: 0 4px 12px rgba(0, 0, 0, .12); }
        .rung__name b { display: block; font-size: 17px; font-weight: 600; }
        .rung__name em { font-style: normal; color: var(--muted); font-size: 12px; }
        .rung__tag { display: inline-block; margin-left: 6px; padding: 0 7px; border-radius: 4px; font-size: 11px; line-height: 18px; background: var(--cs); color: var(--ct); vertical-align: 2px; }
        .rung__meter, .rung__name, .rung__num { display: block; min-width: 0; }
        .bar { display: block; height: 10px; border-radius: 6px; background: #eef1f6; overflow: hidden; }
        .bar i { display: block; height: 100%; width: var(--w); border-radius: 6px; background: linear-gradient(90deg, var(--c1), var(--c2)); transition: width 1.1s cubic-bezier(.22, .9, .3, 1); }
        .js .reveal:not(.is-in) .bar i { width: 0; }
        .rung__diff { display: block; margin-top: 6px; font-size: 12px; color: var(--muted); }
        .rung__num { text-align: right; font-variant-numeric: tabular-nums; color: var(--muted); font-size: 13px; }
        .rung__num b { font-size: 24px; color: var(--text); font-weight: 600; }
        .rung__num small { display: block; color: var(--ct); font-weight: 600; font-size: 12px; }

        /* Two-role compare */
        .vs { display: grid; grid-template-columns: 1fr auto 1fr; gap: 14px; align-items: end; margin-bottom: 18px; }
        .pick span { display: block; margin-bottom: 6px; font-size: 12px; color: var(--muted); }
        .pick select { width: 100%; height: 42px; padding: 0 12px; border: 1px solid #d9dee8; border-radius: 8px; background: #fff; font: inherit; font-size: 15px; color: var(--text); cursor: pointer; transition: border-color .15s, box-shadow .15s; }
        .pick select:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(22, 119, 255, .15); }
        .pick--a select { border-left: 4px solid var(--primary); }
        .pick--b select { border-left: 4px solid #fa8c16; }
        .vs__badge { display: grid; place-items: center; width: 44px; height: 42px; border-radius: 8px; background: var(--navy); color: #fff; font-weight: 700; font-size: 13px; letter-spacing: 1px; }
        .diff { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
        .diff__col { border: 1px solid var(--line); border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; }
        .diff__col h3 { margin: 0; padding: 12px 16px; font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 8px; border-bottom: 1px solid var(--line); }
        .diff__col h3 small { margin-left: auto; color: var(--muted); font-size: 12px; }
        .diff__col h3 em { font-style: normal; min-width: 24px; padding: 0 7px; border-radius: 10px; text-align: center; font-size: 12px; line-height: 20px; color: #fff; }
        .diff__col--a h3 { background: #f0f6ff; } .diff__col--a h3 em { background: var(--primary); }
        .diff__col--both h3 { background: #f6f8fb; } .diff__col--both h3 em { background: #8a94a6; }
        .diff__col--b h3 { background: #fff7ed; } .diff__col--b h3 em { background: #fa8c16; }
        .diff__col ul { list-style: none; margin: 0; padding: 8px 16px 14px; max-height: 420px; overflow: auto; }
        .diff__col li { padding: 6px 0; border-bottom: 1px dashed var(--line); font-size: 13px; animation: pop .25s ease both; }
        .diff__col li:last-child { border-bottom: 0; }
        .diff__col li .en { display: block; }
        .diff__col li.grp { padding: 10px 0 2px; border: 0; color: var(--muted); font-size: 12px; animation: none; }
        .diff__col li.none { color: var(--muted); border: 0; }
        @keyframes pop { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }

        /* Matrix */
        .tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
        .search { position: relative; flex: 1 1 260px; max-width: 360px; }
        .search input { width: 100%; height: 38px; padding: 0 12px 0 36px; border: 1px solid #d9dee8; border-radius: 8px; font: inherit; background: #fff; transition: border-color .15s, box-shadow .15s; }
        .search input:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(22, 119, 255, .15); }
        .search svg { position: absolute; left: 11px; top: 11px; color: var(--muted); }
        .toggle { display: inline-flex; align-items: center; gap: 10px; cursor: pointer; user-select: none; font-size: 13px; color: var(--text-2); }
        .toggle input { position: absolute; opacity: 0; width: 0; height: 0; }
        .toggle span { position: relative; width: 40px; height: 22px; border-radius: 11px; background: #c9cfd9; transition: background .2s; }
        .toggle span::after { content: ""; position: absolute; top: 2px; left: 2px; width: 18px; height: 18px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, .2); transition: transform .2s; }
        .toggle input:checked + span { background: var(--primary); }
        .toggle input:checked + span::after { transform: translateX(18px); }
        .toggle input:focus-visible + span { outline: 2px solid var(--primary); outline-offset: 2px; }
        .scroll { overflow: auto; border: 1px solid var(--line); border-radius: 12px; max-height: 720px; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13px; }
        th, td { padding: 11px 14px; border-bottom: 1px solid var(--line); text-align: center; vertical-align: middle; }
        thead th { position: sticky; top: 0; z-index: 2; background: #f8fafc; font-weight: 600; white-space: nowrap; }
        thead th .en { display: block; }
        thead .mini { display: block; width: 64px; height: 4px; margin: 6px auto 0; border-radius: 2px; background: #e6eaf0; overflow: hidden; }
        thead .mini i { display: block; height: 100%; width: var(--w); background: linear-gradient(90deg, var(--c1), var(--c2)); }
        th.name, td.name { text-align: left; min-width: 280px; position: sticky; left: 0; z-index: 1; background: #fff; }
        thead th.name { background: #f8fafc; z-index: 3; }
        td.name .en { display: block; }
        tr.grp td { padding: 0; background: #f8fafc; text-align: left; }
        .grp__btn { display: flex; align-items: center; gap: 8px; width: 100%; padding: 10px 14px; border: 0; background: none; font: inherit; font-weight: 600; color: var(--text); cursor: pointer; text-align: left; }
        .grp__btn::before { content: ""; width: 0; height: 0; border-left: 5px solid transparent; border-right: 5px solid transparent; border-top: 6px solid #8a94a6; transition: transform .2s; }
        tr.grp.is-closed .grp__btn::before { transform: rotate(-90deg); }
        .grp__btn .n { margin-left: 4px; padding: 0 7px; border-radius: 10px; background: #e9eef6; color: var(--text-2); font-size: 11px; font-weight: 500; line-height: 18px; }
        tbody tr:not(.grp):hover td { background: #f5f9ff; }
        .yes, .no { display: inline-grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; font-style: normal; font-size: 13px; font-weight: 700; }
        .yes { background: #f0fbe6; color: var(--ok); box-shadow: inset 0 0 0 1px #b7eb8f; }
        .no { color: #c4cad4; }
        .val { font-weight: 600; font-variant-numeric: tabular-nums; }
        tr[hidden] { display: none; }
        .nores td { color: var(--muted); padding: 28px; }

        /* Details */
        .tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
        .tab { display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border: 1px solid var(--line); border-radius: 22px; background: #fff; font: inherit; color: var(--text-2); cursor: pointer; transition: all .15s; }
        .tab span { padding: 0 7px; border-radius: 10px; background: var(--cs); color: var(--ct); font-size: 12px; line-height: 18px; }
        .tab:hover { border-color: var(--c1); color: var(--text); }
        .tab.is-active { background: linear-gradient(135deg, var(--c1), var(--c2)); border-color: transparent; color: #fff; box-shadow: 0 4px 14px rgba(16, 30, 64, .15); }
        .tab.is-active span { background: rgba(255, 255, 255, .25); color: #fff; }
        .detail { display: grid; grid-template-columns: 250px 1fr; gap: 22px; padding-top: 6px; }
        .detail + .detail { margin-top: 28px; padding-top: 28px; border-top: 1px solid var(--line); }
        .js .detail { display: none; }
        .js .detail.is-active { display: grid; margin: 0; padding-top: 6px; border: 0; animation: pop .3s ease both; }
        .detail__side { text-align: center; padding: 18px; border-radius: 12px; background: linear-gradient(180deg, var(--cs), #fff); border: 1px solid var(--line); align-self: start; }
        .ring { position: relative; width: 140px; height: 140px; margin: 0 auto 10px; }
        .ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
        .ring circle { fill: none; stroke-width: 10; }
        .ring .bg { stroke: #e9edf3; }
        .ring .fg { stroke: var(--c2); stroke-linecap: round; stroke-dasharray: {{ $ring }}; stroke-dashoffset: var(--off); transition: stroke-dashoffset 1.2s cubic-bezier(.22, .9, .3, 1); }
        .js .detail:not(.is-active) .ring .fg { stroke-dashoffset: {{ $ring }}; }
        .ring b { position: absolute; inset: 0; display: grid; place-items: center; font-size: 28px; font-weight: 600; }
        .ring b small { display: block; font-size: 11px; color: var(--muted); margin-top: -34px; }
        .detail__side h3 { margin: 0; font-size: 20px; }
        .detail__side .en { display: block; }
        .detail__side p { margin: 10px 0 0; font-size: 13px; color: var(--text-2); }
        .limits { margin: 14px 0 0; padding: 0; list-style: none; text-align: left; font-size: 12px; }
        .limits li { display: flex; justify-content: space-between; gap: 8px; padding: 6px 0; border-top: 1px dashed #e3e7ee; color: var(--text-2); }
        .detail__cols { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .list { border: 1px solid var(--line); border-radius: 12px; padding: 14px 18px; }
        .list h4 { margin: 0 0 6px; font-size: 14px; display: flex; align-items: center; gap: 8px; }
        .list h4 em { font-style: normal; padding: 0 7px; border-radius: 10px; font-size: 12px; line-height: 20px; color: #fff; }
        .list--can h4 { color: #389e0d; } .list--can h4 em { background: var(--ok); }
        .list--cannot h4 { color: #cf1322; } .list--cannot h4 em { background: var(--bad); }
        .list h5 { margin: 12px 0 2px; color: var(--muted); font-size: 12px; font-weight: 400; }
        .list ul { list-style: none; margin: 0; padding: 0; }
        .list li { display: flex; gap: 10px; padding: 5px 0; font-size: 13px; }
        .list li::before { flex: none; width: 18px; height: 18px; margin-top: 2px; border-radius: 50%; display: grid; place-items: center; font-size: 11px; font-weight: 700; }
        .list--can li::before { content: "✓"; background: #f0fbe6; color: var(--ok); }
        .list--cannot li::before { content: "✕"; background: #fff1f0; color: var(--bad); }
        .list li .en { display: block; }
        .list .none { color: var(--muted); font-size: 13px; margin: 8px 0 0; }

        .empty { padding: 70px 20px; text-align: center; color: var(--muted); }
        .foot { margin: 28px 0 36px; text-align: center; color: var(--muted); font-size: 12px; }

        .js .reveal { opacity: 0; transform: translateY(14px); transition: opacity .6s ease, transform .6s ease; }
        .js .reveal.is-in { opacity: 1; transform: none; }

        @media (max-width: 900px) {
            .nav__links { display: none; }
            .rung { grid-template-columns: 40px 1fr auto; gap: 10px 14px; }
            .rung__meter { grid-column: 1 / -1; }
            .diff { grid-template-columns: 1fr; }
            .detail, .js .detail.is-active { grid-template-columns: 1fr; }
            .detail__cols { grid-template-columns: 1fr; }
        }
        @media (max-width: 560px) {
            .hero { padding: 40px 0 96px; }
            .hero h1 { font-size: 28px; }
            .panel { padding: 18px; }
            .vs { grid-template-columns: 1fr; }
            .vs__badge { justify-self: center; }
            th.name, td.name { min-width: 190px; }
        }
        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            *, *::before, *::after { transition: none !important; animation: none !important; }
        }
    </style>
</head>
<body>
@if ($preview)
    <div class="preview"><div class="wrap">
        预览 · Preview —
        @if ($live) 页面已上线 · The page is live. @else 页面已关闭，访客会看到“页面不存在” · The page is off: visitors get “not found”. @endif
    </div></div>
@endif

<nav class="nav">
    <div class="wrap">
        <a class="brand" href="#top"><i>QR</i><span>{{ config('app.name') }}</span></a>
        @if ($main)
            <div class="nav__links">
                <a href="#ladder">角色层级</a>
                @if (count($cards) > 1)<a href="#compare">角色对比</a>@endif
                <a href="#matrix">权限总表</a>
                <a href="#details">角色详情</a>
            </div>
        @endif
    </div>
</nav>

<header class="hero" id="top">
    <div class="wrap">
        <span class="hero__eyebrow">ROLES &amp; PERMISSIONS</span>
        <h1>角色与权限说明</h1>
        <p class="hero__sub">每个角色能做什么、不能做什么，一目了然。<span>What each role can and cannot do, at a glance.</span></p>
        @if ($main)
            <div class="hero__stats">
                <div class="stat"><b data-count="{{ count($cards) }}">{{ count($cards) }}</b><span>个角色 · roles</span></div>
                <div class="stat"><b data-count="{{ $baseCount }}">{{ $baseCount }}</b><span>项权限对比 · permissions compared</span></div>
                <div class="stat stat--main"><b>{{ $main['zh'] }}</b><span>主角色 · 对比基准 · Main role (baseline)</span></div>
            </div>
        @endif
    </div>
</header>

<main class="wrap main">
    @if (! $main)
        <div class="panel empty">暂无可显示的角色。<br><span class="en">No roles to show yet.</span></div>
    @else
        {{-- 1. Ladder: most permissions first, measured against the main role --}}
        <section class="panel reveal" id="ladder">
            <div class="panel__head">
                <h2>角色层级<small>Role ladder</small></h2>
                <p>按权限从多到少排列，以「{{ $main['zh'] }}」为基准（100%）。<span class="en">Most to fewest permissions, measured against {{ $main['en'] }} (100%).</span></p>
            </div>
            <ol class="ladder__list">
                @foreach ($cards as $c)
                    <li class="rung tone-{{ $tone($c['level']) }} {{ $c['rank'] === 1 ? 'rung--main' : '' }}" data-go="{{ $c['key'] }}" tabindex="0" role="button" aria-label="{{ $c['zh'] }} {{ $c['en'] }}">
                        <span class="rung__rank">{{ $c['rank'] }}</span>
                        <span class="rung__name">
                            <b>{{ $c['zh'] }}@if ($c['rank'] === 1)<span class="rung__tag">主角色 · Main</span>@elseif ($c['level_zh'])<span class="rung__tag">{{ $c['level_zh'] }}</span>@endif</b>
                            @if ($c['en'] !== $c['zh'])<em>{{ $c['en'] }}</em>@endif
                        </span>
                        <span class="rung__meter">
                            <span class="bar"><i style="--w: {{ $c['pct'] }}%"></i></span>
                            <span class="rung__diff">
                                @if ($c['rank'] === 1)
                                    对比基准，拥有全部 {{ $baseCount }} 项 · Baseline: all {{ $baseCount }} compared
                                @elseif ($c['fewer'] > 0)
                                    比上一级少 {{ $c['fewer'] }} 项 · {{ $c['fewer'] }} fewer than the role above
                                @else
                                    与上一级数量相同 · Same count as the role above
                                @endif
                            </span>
                        </span>
                        <span class="rung__num"><b data-count="{{ $c['count'] }}">{{ $c['count'] }}</b> / {{ $baseCount }}<small>{{ $c['pct'] }}%</small></span>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- 2. Any two roles side by side --}}
        @if (count($cards) > 1)
            <section class="panel reveal" id="compare">
                <div class="panel__head">
                    <h2>角色对比<small>Compare two roles</small></h2>
                    <p>任选两个角色，查看它们的区别。<span class="en">Pick any two roles to see exactly how they differ.</span></p>
                </div>
                <div class="vs">
                    <label class="pick pick--a"><span>角色 A · Role A</span>
                        <select id="pick-a">@foreach ($cards as $i => $c)<option value="{{ $c['key'] }}" @selected($i === 0)>{{ $c['zh'] }}{{ $c['en'] !== $c['zh'] ? ' · '.$c['en'] : '' }}（{{ $c['count'] }}）</option>@endforeach</select>
                    </label>
                    <span class="vs__badge">VS</span>
                    <label class="pick pick--b"><span>角色 B · Role B</span>
                        <select id="pick-b">@foreach ($cards as $i => $c)<option value="{{ $c['key'] }}" @selected($i === 1)>{{ $c['zh'] }}{{ $c['en'] !== $c['zh'] ? ' · '.$c['en'] : '' }}（{{ $c['count'] }}）</option>@endforeach</select>
                    </label>
                </div>
                <div class="diff">
                    <div class="diff__col diff__col--a"><h3>仅 <span data-name="a">A</span> 可以 <em id="n-a">0</em><small>Only A</small></h3><ul id="l-a"></ul></div>
                    <div class="diff__col diff__col--both"><h3>两者都可以 <em id="n-both">0</em><small>Both</small></h3><ul id="l-both"></ul></div>
                    <div class="diff__col diff__col--b"><h3>仅 <span data-name="b">B</span> 可以 <em id="n-b">0</em><small>Only B</small></h3><ul id="l-b"></ul></div>
                </div>
            </section>
        @endif

        {{-- 3. Every compared permission, every role --}}
        <section class="panel reveal" id="matrix">
            <div class="panel__head">
                <h2>权限总表<small>All permissions side by side</small></h2>
                <p>只列出以上角色拥有的权限。<span class="en">Only permissions these roles have are listed.</span></p>
            </div>
            <div class="tools">
                <label class="search">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" id="q" placeholder="搜索权限 · Search permissions" autocomplete="off">
                </label>
                @if (count($cards) > 1)
                    <label class="toggle"><input type="checkbox" id="only-diff"><span></span>只看区别 · Only differences</label>
                @endif
            </div>
            <div class="scroll">
                <table id="grid">
                    <thead>
                    <tr>
                        <th class="name">权限 <span class="en">Permission</span></th>
                        @foreach ($cards as $c)
                            <th class="tone-{{ $tone($c['level']) }}">{{ $c['zh'] }}@if ($c['en'] !== $c['zh'])<span class="en">{{ $c['en'] }}</span>@endif<div class="mini"><i style="--w: {{ $c['pct'] }}%"></i></div></th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($groups as $group => $perms)
                        <tr class="grp" data-grp="{{ $loop->index }}"><td colspan="{{ count($cards) + 1 }}"><button type="button" class="grp__btn">{{ RoleShowcase::groupZh($group) }} <span class="en">{{ $group }}</span><span class="n">{{ count($perms) }}</span></button></td></tr>
                        @foreach ($perms as $key => $label)
                            @php $has = array_map(fn ($c) => in_array($key, $c['permissions'], true), $cards); @endphp
                            <tr data-row data-grp="{{ $loop->parent->index }}" data-same="{{ count(array_unique($has)) === 1 ? 1 : 0 }}" data-text="{{ mb_strtolower(RoleShowcase::permissionZh($key).' '.$label.' '.$key) }}">
                                <td class="name">{{ RoleShowcase::permissionZh($key) }}<span class="en">{{ $label }}</span></td>
                                @foreach ($has as $yes)
                                    <td>@if ($yes)<i class="yes" title="可以 · Allowed">✓</i>@else<i class="no" title="不可以 · Not allowed">—</i>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach

                    @if ($hasLimits)
                        <tr class="grp" data-grp="limits"><td colspan="{{ count($cards) + 1 }}"><button type="button" class="grp__btn">限额 <span class="en">Limits</span><span class="n">{{ count(Permissions::LIMITS) }}</span></button></td></tr>
                        @foreach (Permissions::LIMITS as $key => [$label])
                            @php $vals = array_map(fn ($c) => $c['everything'] ? null : ($c['limits'][$key] ?? null), $cards); @endphp
                            <tr data-row data-grp="limits" data-same="{{ count(array_unique(array_map('json_encode', $vals))) === 1 ? 1 : 0 }}" data-text="{{ mb_strtolower(RoleShowcase::limitZh($key).' '.$label) }}">
                                <td class="name">{{ RoleShowcase::limitZh($key) }}<span class="en">{{ $label }}</span></td>
                                @foreach ($vals as $v)
                                    <td>@if ($v === null)<span class="en">不限 · No limit</span>@else<span class="val">{{ $money($key, $v) }}</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endif
                    <tr class="nores" hidden><td colspan="{{ count($cards) + 1 }}">没有匹配的权限 · No matching permission</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 4. One role at a time: can / cannot (compared with the main role) --}}
        <section class="panel reveal" id="details">
            <div class="panel__head">
                <h2>角色详情<small>Role details</small></h2>
                <p>“不能做”是与主角色「{{ $main['zh'] }}」相比缺少的权限。<span class="en">"Cannot do" lists what it lacks compared with the main role, {{ $main['en'] }}.</span></p>
            </div>
            <div class="tabs" role="tablist">
                @foreach ($cards as $c)
                    <button type="button" class="tab tone-{{ $tone($c['level']) }}" role="tab" data-tab="{{ $c['key'] }}">{{ $c['zh'] }}<span>{{ $c['count'] }}</span></button>
                @endforeach
            </div>
            @foreach ($cards as $c)
                <div class="detail tone-{{ $tone($c['level']) }}" id="role-{{ $c['key'] }}" data-pane="{{ $c['key'] }}" role="tabpanel">
                    <div class="detail__side">
                        <div class="ring">
                            <svg viewBox="0 0 120 120" aria-hidden="true"><circle class="bg" cx="60" cy="60" r="52"/><circle class="fg" cx="60" cy="60" r="52" style="--off: {{ round($ring * (1 - $c['pct'] / 100), 2) }}"/></svg>
                            <b>{{ $c['pct'] }}%</b>
                        </div>
                        <h3>{{ $c['zh'] }}</h3>
                        @if ($c['en'] !== $c['zh'])<span class="en">{{ $c['en'] }}</span>@endif
                        <p>{{ $c['count'] }} / {{ $baseCount }} 项权限 <span class="en">· {{ $c['count'] }} of {{ $baseCount }} permissions</span></p>
                        @if ($c['everything'])
                            <p>拥有全部权限，并且管理员工、角色和本页面。<span class="en">Everything, plus managing staff, roles and this page.</span></p>
                        @elseif (filled($c['description']))
                            <p>{{ $c['description'] }}</p>
                        @endif
                        @if ($showLimits && ! $c['everything'] && ! empty($c['limits']))
                            <ul class="limits">
                                @foreach ($c['limits'] as $key => $v)
                                    <li><span>{{ RoleShowcase::limitZh($key) }}</span><b class="val">{{ $money($key, $v) }}</b></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <div class="detail__cols">
                        <div class="list list--can">
                            <h4>可以做 <em>{{ $c['count'] }}</em> <span class="en">Can do</span></h4>
                            @foreach ($groups as $group => $perms)
                                @php $mine = array_values(array_filter(array_keys($perms), fn ($k) => in_array($k, $c['permissions'], true))); @endphp
                                @if ($mine)
                                    <h5>{{ RoleShowcase::groupZh($group) }} · {{ $group }}</h5>
                                    <ul>@foreach ($mine as $k)<li><span>{{ RoleShowcase::permissionZh($k) }}<span class="en">{{ $perms[$k] }}</span></span></li>@endforeach</ul>
                                @endif
                            @endforeach
                            @if ($c['everything'])
                                <h5>员工与角色 · Staff &amp; roles</h5>
                                <ul><li><span>管理员工、角色、权限和本页面<span class="en">Manage staff, roles, permissions and this page</span></span></li></ul>
                            @endif
                            @if ($c['count'] === 0)<p class="none">无 · Nothing</p>@endif
                        </div>
                        <div class="list list--cannot">
                            @php $missingCount = count($c['missing']) + ($page['hasSuper'] && ! $c['everything'] ? 1 : 0); @endphp
                            <h4>不能做 <em>{{ $missingCount }}</em> <span class="en">Cannot do</span></h4>
                            @foreach ($groups as $group => $perms)
                                @php $gap = array_values(array_filter(array_keys($perms), fn ($k) => in_array($k, $c['missing'], true))); @endphp
                                @if ($gap)
                                    <h5>{{ RoleShowcase::groupZh($group) }} · {{ $group }}</h5>
                                    <ul>@foreach ($gap as $k)<li><span>{{ RoleShowcase::permissionZh($k) }}<span class="en">{{ $perms[$k] }}</span></span></li>@endforeach</ul>
                                @endif
                            @endforeach
                            @if ($page['hasSuper'] && ! $c['everything'])
                                <h5>员工与角色 · Staff &amp; roles</h5>
                                <ul><li><span>管理员工、角色和权限（仅超级管理员）<span class="en">Manage staff, roles and permissions (Super Admin only)</span></span></li></ul>
                            @endif
                            @if ($missingCount === 0)<p class="none">无，拥有全部对比权限。<span class="en">Nothing: it has every permission compared.</span></p>@endif
                        </div>
                    </div>
                </div>
            @endforeach
        </section>
    @endif

    <p class="foot">{{ config('app.name') }} · 本页面不会被搜索引擎收录 · This page is not listed on search engines.</p>
</main>

@if ($main)
<script>
(function () {
    var DATA = @json($js);
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Numbers count up the first time they come into view.
    function countUp(el) {
        var end = parseInt(el.getAttribute('data-count'), 10) || 0;
        if (reduce || end === 0) { el.textContent = end; return; }
        var start = null;
        function step(t) {
            if (!start) start = t;
            var p = Math.min((t - start) / 900, 1);
            el.textContent = Math.round(end * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    }

    // Sections fade in; bars fill and numbers count when seen.
    var seen = function (el) {
        el.classList.add('is-in');
        el.querySelectorAll('[data-count]').forEach(countUp);
    };
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { if (e.isIntersecting) { seen(e.target); io.unobserve(e.target); } });
        }, { threshold: 0.12 });
        document.querySelectorAll('.reveal').forEach(function (el) { io.observe(el); });
    } else {
        document.querySelectorAll('.reveal').forEach(seen);
    }
    document.querySelectorAll('.hero [data-count]').forEach(countUp);

    // Role details tabs.
    var tabs = document.querySelectorAll('[data-tab]');
    function showRole(key, scroll) {
        tabs.forEach(function (t) { var on = t.getAttribute('data-tab') === key; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on); });
        document.querySelectorAll('[data-pane]').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-pane') === key); });
        if (scroll) document.getElementById('details').scrollIntoView({ behavior: reduce ? 'auto' : 'smooth' });
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { showRole(t.getAttribute('data-tab'), false); }); });
    var fromHash = (location.hash.match(/^#role-(.+)$/) || [])[1];
    showRole(fromHash && document.querySelector('[data-pane="' + fromHash + '"]') ? fromHash : DATA.roles[0].key, !!fromHash);

    // Ladder rows open that role's details.
    document.querySelectorAll('[data-go]').forEach(function (row) {
        var go = function () { showRole(row.getAttribute('data-go'), true); };
        row.addEventListener('click', go);
        row.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
    });

    // Two-role compare.
    var a = document.getElementById('pick-a'), b = document.getElementById('pick-b');
    function role(key) { return DATA.roles.filter(function (r) { return r.key === key; })[0]; }
    function fill(id, keys) {
        var ul = document.getElementById('l-' + id), html = '', last = null;
        keys.forEach(function (k, i) {
            var l = DATA.labels[k] || [k, k, '', ''];
            if (l[3] !== last) { html += '<li class="grp">' + esc(l[2]) + ' · ' + esc(l[3]) + '</li>'; last = l[3]; }
            html += '<li style="animation-delay:' + Math.min(i * 18, 360) + 'ms">' + esc(l[0]) + '<span class="en">' + esc(l[1]) + '</span></li>';
        });
        ul.innerHTML = html || '<li class="none">无 · None</li>';
        document.getElementById('n-' + id).textContent = keys.length;
    }
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function compare() {
        var ra = role(a.value), rb = role(b.value);
        var onlyA = [], both = [], onlyB = [];
        DATA.base.forEach(function (k) {
            var inA = ra.perms.indexOf(k) > -1, inB = rb.perms.indexOf(k) > -1;
            if (inA && inB) both.push(k); else if (inA) onlyA.push(k); else if (inB) onlyB.push(k);
        });
        document.querySelectorAll('[data-name="a"]').forEach(function (el) { el.textContent = ra.zh; });
        document.querySelectorAll('[data-name="b"]').forEach(function (el) { el.textContent = rb.zh; });
        fill('a', onlyA); fill('both', both); fill('b', onlyB);
    }
    if (a && b) { a.addEventListener('change', compare); b.addEventListener('change', compare); compare(); }

    // Matrix: search, only differences, fold groups.
    var q = document.getElementById('q'), diff = document.getElementById('only-diff');
    var rows = document.querySelectorAll('#grid tr[data-row]'), groups = document.querySelectorAll('#grid tr.grp');
    var closed = {};
    function filter() {
        var term = (q.value || '').trim().toLowerCase(), onlyDiff = diff && diff.checked, shown = {}, total = 0;
        rows.forEach(function (r) {
            var g = r.getAttribute('data-grp');
            var match = (!onlyDiff || r.getAttribute('data-same') === '0') && (!term || r.getAttribute('data-text').indexOf(term) > -1);
            if (match) { shown[g] = (shown[g] || 0) + 1; total++; }
            r.hidden = !match || !!closed[g];
        });
        groups.forEach(function (gr) {
            var g = gr.getAttribute('data-grp');
            gr.hidden = !shown[g];
            var n = gr.querySelector('.n'); if (n) n.textContent = shown[g] || 0;
        });
        document.querySelector('#grid .nores').hidden = total > 0;
    }
    groups.forEach(function (gr) {
        gr.querySelector('.grp__btn').addEventListener('click', function () {
            var g = gr.getAttribute('data-grp');
            closed[g] = !closed[g];
            gr.classList.toggle('is-closed', closed[g]);
            filter();
        });
    });
    q.addEventListener('input', filter);
    if (diff) diff.addEventListener('change', filter);

    // Highlight the section in view in the top bar.
    var links = document.querySelectorAll('.nav__links a');
    if ('IntersectionObserver' in window && links.length) {
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (!e.isIntersecting) return;
                links.forEach(function (l) { l.classList.toggle('is-on', l.getAttribute('href') === '#' + e.target.id); });
            });
        }, { rootMargin: '-45% 0px -50% 0px' });
        ['ladder', 'compare', 'matrix', 'details'].forEach(function (id) { var el = document.getElementById(id); if (el) spy.observe(el); });
    }
})();
</script>
@endif
</body>
</html>
