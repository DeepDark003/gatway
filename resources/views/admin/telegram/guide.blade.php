@extends('layouts.admin')

@section('title', 'Telegram bot guide')

@php
    $bot = $botUsername ? '@'.$botUsername : '@YourBot';
    $botLink = $botUsername ? 'https://t.me/'.$botUsername : null;
    $linked = $merchants->filter->isTelegramLinked()->count();
    $loginUrl = url('/merchant/login');
    $ok = fn (bool $done) => $done
        ? '<span class="guide-check is-done" title="Done">✓</span>'
        : '<span class="guide-check" title="Not done yet">!</span>';

    // Ready-to-send message for merchants (the merchant portal is in Chinese).
    $merchantMsg = "您好！请按以下步骤绑定 Telegram 通知（约 1 分钟）：\n"
        ."1. 登录商户后台：{$loginUrl}\n"
        ."2. 左侧菜单「账户设置」→「账户与安全」\n"
        ."3. 在「Telegram 通知」中点击「连接 Telegram」\n"
        ."4. 点击「打开 Telegram」，在机器人 {$bot} 中点击「开始 / Start」\n"
        ."5. 收到「✅ Connected」即绑定成功，发送 /help 可查看全部命令。\n"
        ."注意：绑定链接 15 分钟内有效，过期请重新点击「连接 Telegram」。";
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Telegram bot guide</h1>
            <p>Set the bot up once, then connect your staff and onboard every merchant. Follow the parts in order.</p>
        </div>
        <div class="actions">
            @if ($botLink)
                <a href="{{ $botLink }}" target="_blank" rel="noopener" class="btn">Open {{ $bot }} ↗</a>
            @endif
            <a href="{{ route('admin.settings.edit', 'telegram') }}" class="btn btn--primary">Telegram settings</a>
        </div>
    </div>

    {{-- Live setup status --}}
    <div class="guide-status">
        <div class="card guide-stat">
            <span class="muted">Bot token</span>
            <strong>{!! $ok($configured) !!} {{ $configured ? 'Saved' : 'Not saved' }}</strong>
        </div>
        <div class="card guide-stat">
            <span class="muted">Bot username</span>
            <strong>{!! $ok((bool) $botUsername) !!} @if ($botUsername)<span class="mono">{{ $bot }}</span>@else Not set @endif</strong>
        </div>
        <div class="card guide-stat">
            <span class="muted">Webhook</span>
            <strong>{!! $ok($webhookSet) !!} {{ $webhookSet ? 'Registered' : 'Not registered' }}</strong>
        </div>
        <div class="card guide-stat">
            <span class="muted">Merchants connected</span>
            <strong>{!! $ok($merchants->isNotEmpty() && $linked === $merchants->count()) !!} {{ $linked }} / {{ $merchants->count() }}</strong>
        </div>
    </div>

    <nav class="tabs guide-jump">
        <a href="#part-1">1. Create the bot</a>
        <a href="#part-2">2. Connect to ZPay</a>
        <a href="#part-3">3. Your own alerts</a>
        <a href="#part-4">4. Onboard merchants</a>
        <a href="#part-5">5. Alerts &amp; commands</a>
        <a href="#part-6">6. Problems &amp; fixes</a>
    </nav>

    {{-- Part 1 --}}
    <div class="card" id="part-1">
        <div class="card-head"><h2>Part 1 · Create the bot in Telegram <span class="badge">one time</span></h2>{!! $ok($configured) !!}</div>
        <div class="card-body">
            <ol class="guide-steps">
                <li><b>Open Telegram</b> on your phone or computer and search <span class="mono">@BotFather</span>. Pick the one with the blue verified tick, then tap <b>Start</b>.</li>
                <li>Send <code>/newbot</code>.</li>
                <li>Send the bot's <b>display name</b>, for example <span class="mono">ZPay Notify</span>. Merchants see this name.</li>
                <li>Send the bot's <b>username</b>. It must end in <span class="mono">bot</span> and be unique, for example <span class="mono">ZPayNotifyBot</span>.</li>
                <li>BotFather replies with the <b>token</b>, which looks like <span class="mono">123456789:AAH4x…</span>. Copy it.
                    <div class="alert alert--warning guide-note">Keep the token secret: anyone who has it controls the bot. If it leaks, send <code>/revoke</code> to BotFather, then save the new token in Part 2.</div>
                </li>
                <li><b>Optional:</b> make it look official. Send <code>/setuserpic</code> (logo), <code>/setdescription</code> (text shown before Start) and <code>/setabouttext</code> to BotFather.</li>
            </ol>
        </div>
    </div>

    {{-- Part 2 --}}
    <div class="card" id="part-2">
        <div class="card-head"><h2>Part 2 · Connect the bot to ZPay <span class="badge">one time</span></h2>{!! $ok($configured && $webhookSet) !!}</div>
        <div class="card-body">
            <ol class="guide-steps">
                <li>Open <a href="{{ route('admin.settings.edit', 'telegram') }}">System settings → Telegram</a>.</li>
                <li>Paste the token into <b>Bot token</b>. Type the username <b>without</b> the @ into <b>Bot username</b>, for example <span class="mono">ZPayNotifyBot</span>. Click <b>Save Telegram settings</b>.
                    <div class="guide-state">{!! $ok($configured && (bool) $botUsername) !!} {{ $configured && $botUsername ? 'Done: token and username are saved.' : 'Not done yet.' }}</div>
                </li>
                <li>On the same page click <b>Register / refresh webhook</b>. You should see <i>“Webhook registered and the command menu set.”</i> This tells Telegram to send the bot's messages to this site.
                    <div class="guide-state">{!! $ok($webhookSet) !!} {{ $webhookSet ? 'Done: the webhook is registered.' : 'Not done yet.' }}</div>
                </li>
                <li><b>Test it.</b> Open the bot in Telegram{!! $botLink ? ' (<a href="'.e($botLink).'" target="_blank" rel="noopener">'.e($bot).'</a>)' : '' !!} and tap <b>Start</b>. It should reply <i>“👋 Welcome…”</i>. Then send <code>/id</code>: it replies with the chat ID. If the bot replies, the setup works.</li>
            </ol>
        </div>
    </div>

    {{-- Part 3 --}}
    <div class="card" id="part-3">
        <div class="card-head"><h2>Part 3 · Your own alerts (admin &amp; staff)</h2></div>
        <div class="card-body">
            <ol class="guide-steps">
                <li>Click your name at the top right → <a href="{{ route('admin.profile.edit') }}#telegram">My profile</a>.</li>
                <li>In <b>Telegram notifications</b> click <b>Connect Telegram</b>, then <b>Open Telegram →</b>.</li>
                <li>Telegram opens the bot. Tap <b>Start</b>. The bot replies <i>“✅ Connected to …”</i> with your name.</li>
            </ol>
            <p class="hint">The link works once and only for 15 minutes. If it has expired, click Connect Telegram again. Every staff member connects from their own profile.</p>
        </div>
    </div>

    {{-- Part 4 --}}
    <div class="card" id="part-4">
        <div class="card-head"><h2>Part 4 · Onboard merchants</h2></div>
        <div class="card-body">
            <p class="mt-0">There are two ways. Use <b>A</b> when one person runs the merchant, and <b>B</b> when the merchant has a team that should all see the alerts.</p>
            <div class="guide-methods">
                <div class="guide-method">
                    <h3><span class="guide-tag">A</span> The merchant connects by themselves <span class="badge badge--success">recommended</span></h3>
                    <ol class="guide-steps">
                        <li>The merchant logs in to the merchant portal: <span class="mono">{{ $loginUrl }}</span></li>
                        <li>In the left menu: <b>账户设置 → 账户与安全</b> (Account settings → Account &amp; security).</li>
                        <li>In the <b>Telegram 通知</b> card they click <b>连接 Telegram</b> (Connect Telegram).</li>
                        <li>They click <b>打开 Telegram</b> (Open Telegram) and tap <b>Start</b> in the bot. The bot replies <i>“✅ Connected”</i>.</li>
                    </ol>
                    <p class="hint">The merchant needs portal login switched on (Merchants → Edit → portal access).</p>
                    <div class="guide-copy">
                        <div class="guide-copy-head">
                            <b>Message to send the merchant (Chinese)</b>
                            <button type="button" class="btn btn--sm" data-copy="#merchant-msg">Copy</button>
                        </div>
                        <pre id="merchant-msg">{{ $merchantMsg }}</pre>
                    </div>
                </div>
                <div class="guide-method">
                    <h3><span class="guide-tag">B</span> You attach a Telegram group for the merchant</h3>
                    <ol class="guide-steps">
                        <li>In Telegram create a <b>group</b>, for example <span class="mono">Demo Store × ZPay</span>, and add the merchant's people.</li>
                        <li>Add the bot to the group: group info → <b>Add members</b> → search <span class="mono">{{ $bot }}</span>. For a <b>channel</b>, add the bot as an <b>admin</b> with “Post messages”.</li>
                        <li>In the group send <code>/id</code>. The bot replies with the group's chat ID, for example <span class="mono">-1001234567890</span>. The group now also shows up in the list below.</li>
                        <li>Go to <a href="{{ route('admin.merchants.index') }}">Merchants &amp; API Keys</a> → open the merchant → <b>Edit</b> → <b>Telegram notifications</b>. Choose the group from the list (or paste the chat ID / @username) and click <b>Save</b>.</li>
                        <li>Done: that merchant's alerts now post in the group, and everyone in it can use the commands.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    {{-- Status per merchant --}}
    <div class="card">
        <div class="card-head"><h2>Merchant onboarding status</h2><span class="muted">{{ $linked }} of {{ $merchants->count() }} connected</span></div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Merchant</th><th>Merchant ID</th><th>Portal login</th><th>Telegram</th><th>Connected since</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($merchants as $m)
                        <tr>
                            <td><a href="{{ route('admin.merchants.show', $m) }}">{{ $m->name }}</a> @unless ($m->is_active)<span class="badge badge--inactive">Inactive</span>@endunless</td>
                            <td class="mono">{{ $m->merchant_code }}</td>
                            <td>@if ($m->portal_enabled)<span class="badge badge--success">On</span>@else<span class="badge badge--inactive">Off</span>@endif</td>
                            <td>
                                @if ($m->isTelegramLinked())
                                    <span class="badge badge--success">Connected</span>
                                    <span class="muted">{{ $m->telegram_chat_type ?: 'chat' }}{{ $m->telegram_username ? ' · @'.$m->telegram_username : '' }}</span>
                                @else
                                    <span class="badge badge--warning">Not connected</span>
                                @endif
                            </td>
                            <td class="mono">{{ $m->telegram_linked_at?->timezone('Asia/Karachi')->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="text-right"><a href="{{ route('admin.merchants.edit', $m) }}" class="btn btn--sm">{{ $m->isTelegramLinked() ? 'Change' : 'Attach group' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">No merchants yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Groups the bot is in --}}
    <div class="card">
        <div class="card-head"><h2>Groups &amp; channels the bot is in</h2><span class="muted">used in method B</span></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Type</th><th>Chat ID</th><th>Last seen</th></tr></thead>
                <tbody>
                    @forelse ($chats as $chat)
                        <tr>
                            <td>{{ $chat->title ?: ($chat->username ? '@'.$chat->username : '—') }}</td>
                            <td>{{ $chat->type }}</td>
                            <td class="mono">{{ $chat->chat_id }}</td>
                            <td class="mono">{{ $chat->last_seen_at?->timezone('Asia/Karachi')->format('Y-m-d H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">None yet. Add the bot to a group and send <code>/id</code> there.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Part 5 --}}
    <div class="card" id="part-5">
        <div class="card-head"><h2>Part 5 · What the bot sends, and the commands</h2></div>
        <div class="card-body">
            <div class="guide-methods">
                <div>
                    <h3>Automatic alerts</h3>
                    <table class="guide-table">
                        <tbody>
                            <tr><td>✅ Payment received</td><td>When a payment is paid: amount, order ID, transaction ID, time.</td></tr>
                            <tr><td>⚠️ Callback failed</td><td>When the merchant's server did not accept the callback (first failure).</td></tr>
                            <tr><td>✅ / ❌ Withdrawal</td><td>When a withdrawal is paid or rejected.</td></tr>
                            <tr><td>🛠 Channel maintenance</td><td>When a payment channel goes into or out of maintenance.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h3>Commands (send them to the bot)</h3>
                    <table class="guide-table">
                        <tbody>
                            <tr><td><code>/help</code></td><td>Show all commands</td></tr>
                            <tr><td><code>/balance</code></td><td>Balance</td></tr>
                            <tr><td><code>/pay 500</code></td><td>Create a test order (merchants only)</td></tr>
                            <tr><td><code>/order ORD-123</code></td><td>Order status and callback</td></tr>
                            <tr><td><code>/txns</code></td><td>Recent pay-in transactions</td></tr>
                            <tr><td><code>/payouts</code></td><td>Recent withdrawals</td></tr>
                            <tr><td><code>/channels</code></td><td>Payment-channel status</td></tr>
                            <tr><td><code>/health</code></td><td>Account and gateway status</td></tr>
                            <tr><td><code>/id</code></td><td>Show this chat's ID (works before linking)</td></tr>
                            <tr><td><code>/unlink</code></td><td>Disconnect this chat</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Part 6 --}}
    <div class="card" id="part-6">
        <div class="card-head"><h2>Part 6 · Problems &amp; fixes</h2></div>
        <div class="card-body">
            <table class="guide-table guide-faq">
                <thead><tr><th>Problem</th><th>Fix</th></tr></thead>
                <tbody>
                    <tr><td>The bot does not reply to <code>/start</code>.</td><td>The webhook is not registered, or the token changed. Open <a href="{{ route('admin.settings.edit', 'telegram') }}">Settings → Telegram</a> and click <b>Register / refresh webhook</b>.</td></tr>
                    <tr><td>“This connect link is invalid or has expired.”</td><td>A connect link works once and for 15 minutes. Click <b>Connect Telegram</b> again for a fresh link.</td></tr>
                    <tr><td>“This chat is not connected to any account yet.”</td><td>The chat is not linked. Connect it with method A or B in Part 4.</td></tr>
                    <tr><td>The group is not in the list in the merchant form.</td><td>Send <code>/id</code> in the group and paste the ID into the merchant form by hand. Or remove the bot from the group and add it again.</td></tr>
                    <tr><td>Channel alerts do not arrive.</td><td>The bot must be an <b>admin</b> of the channel with “Post messages”.</td></tr>
                    <tr><td>You made a new token with <code>/revoke</code>.</td><td>Save the new token in Settings → Telegram, then click <b>Register / refresh webhook</b> again.</td></tr>
                    <tr><td>A merchant wants to stop the alerts.</td><td>Send <code>/unlink</code> in that chat, or click Disconnect in the merchant portal, or set “Not connected” in the merchant form.</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        document.querySelectorAll('[data-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var el = document.querySelector(btn.getAttribute('data-copy'));
                if (!el || !navigator.clipboard) return;
                navigator.clipboard.writeText(el.textContent).then(function () {
                    var old = btn.textContent;
                    btn.textContent = 'Copied ✓';
                    setTimeout(function () { btn.textContent = old; }, 1500);
                });
            });
        });
    </script>
@endsection
