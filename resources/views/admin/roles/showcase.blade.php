@extends('layouts.admin')

@section('title', 'Public roles page')

@php
    $total = count(\App\Support\Permissions::all());
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Public roles page') }}</h1>
            <p>{{ __('A page you can send to anyone: what each role can and cannot do, and how the roles differ, in Chinese with English underneath. Search engines are told not to list it. You choose which roles it shows.') }}</p>
        </div>
        <div class="actions">
            <a href="{{ route('admin.roles.matrix') }}" class="btn">{{ __('Permissions overview') }}</a>
            <a href="{{ route('admin.proposals.preview') }}" target="_blank" rel="noopener" class="btn"><x-icon name="eye" :size="16" /> {{ __('Preview') }}</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.proposals.update') }}">
        @csrf
        @method('PUT')

        <div class="card">
            <div class="card-head">
                <h2>{{ __('Link') }}</h2>
                @if ($enabled)
                    <span class="badge badge--success">{{ __('Live') }}</span>
                @else
                    <span class="badge">{{ __('Off') }}</span>
                @endif
            </div>
            <div class="card-body">
                <div class="showcase-link">
                    <code id="showcase-url">{{ $url }}</code>
                    <button type="button" class="btn btn--sm" data-copy="#showcase-url">{{ __('Copy') }}</button>
                    <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn--sm"><x-icon name="external" :size="14" /> {{ __('Open') }}</a>
                </div>
                <div class="showcase-row">
                    <input type="hidden" name="enabled" value="0">
                    <label class="switch"><input type="checkbox" name="enabled" value="1" @checked($enabled)><span></span></label>
                    <div>
                        <strong>{{ __('Page is live') }}</strong>
                        <div class="hint">{{ __('Off: anyone opening the link gets "not found". You can still preview it.') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('Which roles the page shows') }}</h2></div>
            <div class="card-body">
                <div class="showcase-roles">
                    @foreach ($cards as $card)
                        <label class="showcase-role">
                            <span class="switch"><input type="checkbox" name="roles[]" value="{{ $card['key'] }}" @checked(in_array($card['key'], $shown, true))><span></span></span>
                            <span>
                                <strong>{{ $card['en'] }}</strong>
                                <span class="muted">· {{ $card['zh'] }}</span>
                                <span class="hint">
                                    @if ($card['everything'])
                                        {{ __('Everything') }} ({{ $total }} / {{ $total }})
                                    @else
                                        {{ count($card['permissions']) }} / {{ $total }} {{ __('permissions') }}
                                        @if ($card['level_en']) · {{ __($card['level_en']) }} @endif
                                    @endif
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <div class="showcase-row">
                    <input type="hidden" name="show_limits" value="0">
                    <label class="switch"><input type="checkbox" name="show_limits" value="1" @checked($showLimits)><span></span></label>
                    <div>
                        <strong>{{ __('Show limits too') }}</strong>
                        <div class="hint">{{ __('Max accounts, same bank, balance and payout limits of each role.') }}</div>
                    </div>
                </div>
                <p class="hint">{{ __('Roles are listed from most to fewest permissions. The biggest role you show is the main role: the others are compared with it, and only permissions these roles have are listed.') }}</p>
                <p class="hint">{{ __('The page always shows the current permissions: change a role in Permissions overview and the page follows. Staff names are never shown.') }}</p>
            </div>
        </div>

        <button type="submit" class="btn btn--primary">{{ __('Save') }}</button>
    </form>

    <script>
        document.querySelectorAll('[data-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var el = document.querySelector(btn.getAttribute('data-copy'));
                if (!el || !navigator.clipboard) return;
                navigator.clipboard.writeText(el.textContent.trim()).then(function () {
                    var old = btn.textContent;
                    btn.textContent = @json(__('Copied'));
                    setTimeout(function () { btn.textContent = old; }, 1500);
                });
            });
        });
    </script>
@endsection
