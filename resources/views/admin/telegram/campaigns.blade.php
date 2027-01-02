@extends('layouts.admin')

@section('title', 'Telegram campaigns')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Telegram campaigns & reports') }}</h1>
            <p>{{ __('Send announcements and offers to linked merchants or staff, and let the bot send each merchant a regular status report.') }}</p>
        </div>
        @if (auth()->user()->hasPermission('settings.manage'))
            <a href="{{ route('admin.telegram.guide') }}" class="btn"><x-icon name="book" :size="16" /> {{ __('Telegram bot guide') }}</a>
        @endif
    </div>

    @unless ($configured)
        <div class="alert alert--warning">{{ __('The Telegram bot is not set up yet (Settings → Telegram). Nothing can be sent until it is.') }}</div>
    @endunless

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h2>{{ __('New campaign') }}</h2></div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.telegram.campaigns.store') }}" data-confirm="{{ __('Send this campaign now?') }}">
                    @csrf
                    <div class="form-row">
                        <label for="audience">{{ __('Send to') }}</label>
                        <select id="audience" name="audience">
                            @foreach (\App\Models\TelegramCampaign::AUDIENCES as $key => $label)
                                <option value="{{ $key }}" @selected(old('audience', 'merchants') === $key)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="hint">{{ __(':merchants merchant group(s) and :staff staff member(s) are linked.', ['merchants' => $merchants->count(), 'staff' => $staffCount]) }}</div>
                    </div>
                    <div class="form-row" id="pick-merchants" style="{{ old('audience') === 'selected' ? '' : 'display:none' }}">
                        <label>{{ __('Merchants') }}</label>
                        <div class="perm-groups" style="max-height: 220px; overflow: auto">
                            @forelse ($merchants as $m)
                                <label class="checkbox"><input type="checkbox" name="merchant_ids[]" value="{{ $m->id }}" @checked(in_array($m->id, old('merchant_ids', [])))> {{ $m->name }} <span class="muted mono">{{ $m->merchant_code }}</span></label>
                            @empty
                                <span class="muted">{{ __('No merchant has a Telegram group linked yet.') }}</span>
                            @endforelse
                        </div>
                    </div>
                    <div class="form-row">
                        <label for="message">{{ __('Message') }}</label>
                        <textarea id="message" name="message" rows="7" maxlength="3500" required placeholder="{{ __('e.g. 🎉 New: JazzCash payments are now live. Contact us for lower fees this month!') }}">{{ old('message') }}</textarea>
                        <div class="hint">{{ __('Plain text; emojis and line breaks are kept. Sent right away.') }}</div>
                    </div>
                    <button type="submit" class="btn btn--primary" @disabled(! $configured)><x-icon name="send" :size="16" /> {{ __('Send campaign') }}</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('Automatic status reports') }}</h2></div>
            <div class="card-body">
                <p class="hint mt-0">{{ __('Every few hours each linked, active merchant gets: running / needs attention, today\'s payments and success rate, how much of the receiving limit is used (%), and the available balance.') }}</p>
                <form method="POST" action="{{ route('admin.telegram.campaigns.schedule') }}">
                    @csrf
                    <div class="form-row">
                        <input type="hidden" name="reports_enabled" value="0">
                        <label class="checkbox"><input type="checkbox" name="reports_enabled" value="1" @checked($reportsEnabled)> {{ __('Send status reports automatically') }}</label>
                    </div>
                    <div class="form-row">
                        <label for="reports_every_hours">{{ __('Every') }}</label>
                        <select id="reports_every_hours" name="reports_every_hours">
                            @foreach ([1, 2, 3, 4, 6, 8, 12, 24] as $h)
                                <option value="{{ $h }}" @selected($reportsEvery === $h)>{{ trans_choice(':count hour|:count hours', $h, ['count' => $h]) }}</option>
                            @endforeach
                        </select>
                        <div class="hint">{{ __('Last sent:') }} {{ $reportsLastRun ? \Illuminate\Support\Carbon::parse($reportsLastRun)->diffForHumans() : __('Never') }} · {{ __('Needs the server cron (schedule:run) to be running.') }}</div>
                    </div>
                    <button type="submit" class="btn btn--primary">{{ __('Save schedule') }}</button>
                </form>
                <p class="hint">{{ __('To send one merchant its status right now, open the merchant and press "Send status now".') }}</p>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>{{ __('Sent campaigns') }}</h2></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('When') }}</th><th>{{ __('Audience') }}</th><th>{{ __('Message') }}</th><th class="num">{{ __('Delivered') }}</th><th>{{ __('By') }}</th></tr></thead>
                <tbody>
                @forelse ($campaigns as $c)
                    <tr>
                        <td class="nowrap">{{ $c->created_at->format('Y-m-d H:i') }}</td>
                        <td>{{ __(\App\Models\TelegramCampaign::AUDIENCES[$c->audience] ?? $c->audience) }}</td>
                        <td style="white-space: pre-line; max-width: 480px">{{ \Illuminate\Support\Str::limit($c->message, 220) }}</td>
                        <td class="num">{{ $c->sent }} / {{ $c->recipients }}@if ($c->failed) <span class="badge badge--warning">{{ $c->failed }} {{ __('failed') }}</span>@endif</td>
                        <td>{{ $c->creator?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">{{ __('No campaigns sent yet.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $campaigns->links() }}
    </div>

    <script>
        (function () {
            var a = document.getElementById('audience'), box = document.getElementById('pick-merchants');
            if (a && box) a.addEventListener('change', function () { box.style.display = a.value === 'selected' ? '' : 'none'; });
        })();
    </script>
@endsection
