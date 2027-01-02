@php
    use App\Support\Permissions;
    use App\Support\RoleShowcase;

    $total = count(Permissions::all());
    $hasLimits = $showLimits && collect($cards)->contains(fn ($c) => $c['everything'] || ! empty($c['limits']));
    $money = fn ($key, $v) => in_array($key, ['balance_adjust_max', 'payout_approve_max'], true) ? number_format((float) $v, 0) : (string) $v;
    $tone = fn ($level) => ['super' => 'gold', 'admin' => 'blue', 'manager' => 'green', 'agent' => 'orange'][$level] ?? 'geek';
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
    <style>
        :root { --primary: #1677ff; --ok: #52c41a; --no: #bfbfbf; --text: #1f1f1f; --text-2: #595959; --muted: #8c8c8c; --line: #f0f0f0; --line-2: #e5e5e5; --bg: #f5f7fa; --card: #fff; }
        * { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.6 -apple-system, BlinkMacSystemFont, "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        .wrap { max-width: 1180px; margin: 0 auto; padding: 0 20px; }
        .en { color: var(--muted); font-size: 12px; font-weight: 400; }
        .preview { background: #fffbe6; border-bottom: 1px solid #ffe58f; color: #874d00; font-size: 13px; padding: 8px 0; }
        .top { background: #fff; border-bottom: 1px solid var(--line); }
        .top .wrap { display: flex; align-items: center; justify-content: space-between; height: 56px; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 600; font-size: 16px; }
        .brand i { display: inline-grid; place-items: center; width: 28px; height: 28px; border-radius: 6px; background: var(--primary); color: #fff; font-style: normal; font-size: 12px; font-weight: 700; }
        .hero { padding: 36px 0 20px; }
        .hero h1 { margin: 0; font-size: 26px; font-weight: 600; letter-spacing: .5px; }
        .hero h1 .en { font-size: 15px; margin-left: 8px; }
        .hero p { margin: 8px 0 0; color: var(--text-2); }
        .legend { display: flex; flex-wrap: wrap; gap: 18px; margin-top: 14px; color: var(--text-2); font-size: 13px; }
        .legend span { display: inline-flex; align-items: center; gap: 6px; }
        h2 { display: flex; align-items: baseline; gap: 8px; margin: 34px 0 14px; font-size: 18px; font-weight: 600; }
        h2::before { content: ""; align-self: center; width: 3px; height: 16px; border-radius: 2px; background: var(--primary); }
        .cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 8px; padding: 18px 18px 16px; display: flex; flex-direction: column; }
        .card__top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .card__name { font-size: 18px; font-weight: 600; }
        .card__name .en { display: block; margin-top: 1px; }
        .card__count { margin-top: 14px; font-size: 13px; color: var(--text-2); }
        .card__count b { font-size: 22px; color: var(--text); font-weight: 600; margin-right: 2px; }
        .bar { height: 6px; margin-top: 6px; border-radius: 3px; background: var(--line); overflow: hidden; }
        .bar i { display: block; height: 100%; border-radius: 3px; background: var(--primary); }
        .card__desc { margin: 12px 0 0; color: var(--text-2); font-size: 13px; }
        .card__more { margin-top: auto; padding-top: 14px; font-size: 13px; }
        .card__more a { color: var(--primary); text-decoration: none; }
        .tag { display: inline-block; padding: 0 8px; border-radius: 4px; font-size: 12px; line-height: 20px; border: 1px solid; white-space: nowrap; }
        .tag--gold { color: #d48806; background: #fffbe6; border-color: #ffe58f; }
        .tag--blue { color: #0958d9; background: #e6f4ff; border-color: #91caff; }
        .tag--green { color: #389e0d; background: #f6ffed; border-color: #b7eb8f; }
        .tag--orange { color: #d46b08; background: #fff7e6; border-color: #ffd591; }
        .tag--geek { color: #1d39c4; background: #f0f5ff; border-color: #adc6ff; }
        .panel { background: var(--card); border: 1px solid var(--line); border-radius: 8px; }
        .toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-bottom: 1px solid var(--line); font-size: 13px; color: var(--text-2); }
        .toolbar label { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; user-select: none; }
        .toolbar input { width: 16px; height: 16px; accent-color: var(--primary); }
        .scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 10px 14px; border-bottom: 1px solid var(--line); text-align: center; vertical-align: middle; }
        thead th { position: sticky; top: 0; background: #fafafa; font-weight: 600; white-space: nowrap; z-index: 1; }
        thead th .en { display: block; }
        th.name, td.name { text-align: left; min-width: 260px; position: sticky; left: 0; background: #fff; }
        thead th.name { background: #fafafa; z-index: 2; }
        td.name .en { display: block; }
        tr.group td { background: #fafafa; text-align: left; font-weight: 600; color: var(--text); }
        tr.group td .en { margin-left: 6px; }
        tbody tr:not(.group):hover td { background: #f5faff; }
        .yes, .no { display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; font-size: 13px; font-weight: 700; }
        .yes { background: #f6ffed; color: var(--ok); border: 1px solid #b7eb8f; }
        .no { color: var(--no); }
        .val { font-weight: 600; }
        .only-diff tr[data-same="1"], .only-diff tr.group[data-empty="1"] { display: none; }
        .details { display: grid; gap: 16px; }
        .detail__head { display: flex; align-items: center; gap: 10px; padding: 14px 18px; border-bottom: 1px solid var(--line); }
        .detail__head strong { font-size: 16px; }
        .detail__cols { display: grid; grid-template-columns: 1fr 1fr; }
        .detail__col { padding: 14px 18px; }
        .detail__col + .detail__col { border-left: 1px solid var(--line); }
        .detail__col h3 { margin: 0 0 8px; font-size: 14px; font-weight: 600; }
        .detail__col h3.can { color: var(--ok); }
        .detail__col h3.cannot { color: #cf1322; }
        .detail__group { margin: 10px 0 4px; color: var(--muted); font-size: 12px; }
        .detail__col ul { list-style: none; margin: 0; padding: 0; }
        .detail__col li { display: flex; gap: 8px; padding: 3px 0; font-size: 13px; }
        .detail__col li::before { flex: none; width: 14px; text-align: center; font-weight: 700; }
        .can-list li::before { content: "✓"; color: var(--ok); }
        .cannot-list li::before { content: "✕"; color: #ff4d4f; }
        .detail__col li .en { display: block; }
        .detail__limits { padding: 12px 18px; border-top: 1px solid var(--line); background: #fcfcfc; font-size: 13px; color: var(--text-2); display: flex; flex-wrap: wrap; gap: 6px 22px; border-radius: 0 0 8px 8px; }
        .empty { padding: 60px 20px; text-align: center; color: var(--muted); background: #fff; border: 1px dashed var(--line-2); border-radius: 8px; }
        .foot { margin: 40px 0 30px; text-align: center; color: var(--muted); font-size: 12px; }
        @media (max-width: 720px) {
            .hero h1 { font-size: 22px; }
            .hero h1 .en { display: block; margin: 4px 0 0; }
            .detail__cols { grid-template-columns: 1fr; }
            .detail__col + .detail__col { border-left: 0; border-top: 1px solid var(--line); }
            th.name, td.name { min-width: 180px; }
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

<header class="top">
    <div class="wrap">
        <div class="brand"><i>QR</i> {{ config('app.name') }}</div>
        <span class="en">角色与权限 · Roles &amp; permissions</span>
    </div>
</header>

<main class="wrap">
    <section class="hero">
        <h1>角色与权限说明<span class="en">Roles &amp; permissions</span></h1>
        <p>每个角色可以做什么、不能做什么，以及角色之间的区别。<br><span class="en">What each role can and cannot do, and how the roles differ.</span></p>
        <div class="legend">
            <span><i class="yes">✓</i> 可以 · Allowed</span>
            <span><i class="no">—</i> 不可以 · Not allowed</span>
        </div>
    </section>

    @if (empty($cards))
        <div class="empty">暂无可显示的角色。<br><span class="en">No roles to show yet.</span></div>
    @else
        {{-- At a glance --}}
        <h2>角色一览 <span class="en">At a glance</span></h2>
        <div class="cards">
            @foreach ($cards as $card)
                @php $count = count($card['permissions']); @endphp
                <div class="card">
                    <div class="card__top">
                        <div class="card__name">{{ $card['zh'] }}@if ($card['en'] !== $card['zh'])<span class="en">{{ $card['en'] }}</span>@endif</div>
                        <span class="tag tag--{{ $tone($card['level']) }}">{{ $card['level_zh'] ?? ($card['everything'] ? '最高权限' : '内置角色') }}</span>
                    </div>
                    <div class="card__count"><b>{{ $count }}</b>/ {{ $total }} 项权限 <span class="en">· {{ $count }} of {{ $total }} permissions</span></div>
                    <div class="bar"><i style="width: {{ $total ? round($count / $total * 100) : 0 }}%"></i></div>
                    @if ($card['everything'])
                        <p class="card__desc">拥有全部权限，并且管理员工、角色和本页面。<br><span class="en">Everything, plus managing staff, roles and this page.</span></p>
                    @elseif (filled($card['description']))
                        <p class="card__desc">{{ $card['description'] }}</p>
                    @endif
                    <div class="card__more"><a href="#role-{{ $card['key'] }}">查看详情 · Details →</a></div>
                </div>
            @endforeach
        </div>

        {{-- Side-by-side comparison --}}
        <h2>权限对比 <span class="en">Compare roles</span></h2>
        <div class="panel" id="compare">
            @if (count($cards) > 1)
                <div class="toolbar">
                    <span>共 {{ $total }} 项权限 · {{ $total }} permissions</span>
                    <label><input type="checkbox" id="only-diff"> 只看区别 · Only show differences</label>
                </div>
            @endif
            <div class="scroll">
                <table>
                    <thead>
                    <tr>
                        <th class="name">权限 <span class="en">Permission</span></th>
                        @foreach ($cards as $card)
                            <th>{{ $card['zh'] }}@if ($card['en'] !== $card['zh'])<span class="en">{{ $card['en'] }}</span>@endif</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach (Permissions::GROUPS as $group => $perms)
                        @php
                            $rows = [];
                            foreach ($perms as $key => $label) {
                                $has = array_map(fn ($c) => in_array($key, $c['permissions'], true), $cards);
                                $rows[] = [$key, $label, $has, count(array_unique($has)) === 1];
                            }
                            $groupSame = collect($rows)->every(fn ($r) => $r[3]);
                        @endphp
                        <tr class="group" data-empty="{{ $groupSame ? 1 : 0 }}"><td colspan="{{ count($cards) + 1 }}">{{ RoleShowcase::groupZh($group) }}<span class="en">{{ $group }}</span></td></tr>
                        @foreach ($rows as [$key, $label, $has, $same])
                            <tr data-same="{{ $same ? 1 : 0 }}">
                                <td class="name">{{ RoleShowcase::permissionZh($key) }}<span class="en">{{ $label }}</span></td>
                                @foreach ($has as $yes)
                                    <td>@if ($yes)<i class="yes" title="可以 · Allowed">✓</i>@else<i class="no" title="不可以 · Not allowed">—</i>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach

                    @if ($hasLimits)
                        @php
                            $limitRows = [];
                            foreach (Permissions::LIMITS as $key => [$label]) {
                                $vals = array_map(fn ($c) => $c['everything'] ? null : ($c['limits'][$key] ?? null), $cards);
                                $limitRows[] = [$key, $label, $vals, count(array_unique(array_map('json_encode', $vals))) === 1];
                            }
                            $limitsSame = collect($limitRows)->every(fn ($r) => $r[3]);
                        @endphp
                        <tr class="group" data-empty="{{ $limitsSame ? 1 : 0 }}"><td colspan="{{ count($cards) + 1 }}">限额<span class="en">Limits</span></td></tr>
                        @foreach ($limitRows as [$key, $label, $vals, $same])
                            <tr data-same="{{ $same ? 1 : 0 }}">
                                <td class="name">{{ RoleShowcase::limitZh($key) }}<span class="en">{{ $label }}</span></td>
                                @foreach ($vals as $v)
                                    <td>@if ($v === null)<span class="en">不限 · No limit</span>@else<span class="val">{{ $money($key, $v) }}</span>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endif
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Each role: can / cannot --}}
        <h2>各角色详情 <span class="en">Role details</span></h2>
        <div class="details">
            @foreach ($cards as $card)
                <div class="panel" id="role-{{ $card['key'] }}">
                    <div class="detail__head">
                        <strong>{{ $card['zh'] }}</strong>
                        @if ($card['en'] !== $card['zh'])<span class="en">{{ $card['en'] }}</span>@endif
                        <span class="tag tag--{{ $tone($card['level']) }}">{{ count($card['permissions']) }} / {{ $total }}</span>
                    </div>
                    <div class="detail__cols">
                        <div class="detail__col can-list">
                            <h3 class="can">可以做 <span class="en">Can do</span></h3>
                            @php $any = false; @endphp
                            @foreach (Permissions::GROUPS as $group => $perms)
                                @php $mine = array_filter(array_keys($perms), fn ($k) => in_array($k, $card['permissions'], true)); @endphp
                                @if ($mine)
                                    @php $any = true; @endphp
                                    <div class="detail__group">{{ RoleShowcase::groupZh($group) }} · {{ $group }}</div>
                                    <ul>@foreach ($mine as $k)<li><span>{{ RoleShowcase::permissionZh($k) }}<span class="en">{{ $perms[$k] }}</span></span></li>@endforeach</ul>
                                @endif
                            @endforeach
                            @if ($card['everything'])
                                <div class="detail__group">员工与角色 · Staff &amp; roles</div>
                                <ul><li><span>管理员工、角色、权限和本页面<span class="en">Manage staff, roles, permissions and this page</span></span></li></ul>
                            @endif
                            @unless ($any)<p class="en">无 · Nothing</p>@endunless
                        </div>
                        <div class="detail__col cannot-list">
                            <h3 class="cannot">不能做 <span class="en">Cannot do</span></h3>
                            @php $none = true; @endphp
                            @foreach (Permissions::GROUPS as $group => $perms)
                                @php $missing = array_filter(array_keys($perms), fn ($k) => ! in_array($k, $card['permissions'], true)); @endphp
                                @if ($missing)
                                    @php $none = false; @endphp
                                    <div class="detail__group">{{ RoleShowcase::groupZh($group) }} · {{ $group }}</div>
                                    <ul>@foreach ($missing as $k)<li><span>{{ RoleShowcase::permissionZh($k) }}<span class="en">{{ $perms[$k] }}</span></span></li>@endforeach</ul>
                                @endif
                            @endforeach
                            @unless ($card['everything'])
                                <div class="detail__group">员工与角色 · Staff &amp; roles</div>
                                <ul><li><span>管理员工、角色和权限（仅超级管理员）<span class="en">Manage staff, roles and permissions (Super Admin only)</span></span></li></ul>
                            @endunless
                            @if ($none && $card['everything'])<p class="en">无 · Nothing</p>@endif
                        </div>
                    </div>
                    @if ($showLimits && ! $card['everything'] && ! empty($card['limits']))
                        <div class="detail__limits">
                            <strong>限额 · Limits：</strong>
                            @foreach ($card['limits'] as $key => $v)
                                <span>{{ RoleShowcase::limitZh($key) }}：<span class="val">{{ $money($key, $v) }}</span></span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <p class="foot">{{ config('app.name') }} · 本页面不会被搜索引擎收录 · This page is not listed on search engines.</p>
</main>

<script>
    (function () {
        var box = document.getElementById('only-diff');
        var panel = document.getElementById('compare');
        if (!box || !panel) return;
        box.addEventListener('change', function () { panel.classList.toggle('only-diff', box.checked); });
    })();
</script>
</body>
</html>
