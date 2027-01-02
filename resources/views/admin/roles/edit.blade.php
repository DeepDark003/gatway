@extends('layouts.admin')

@section('title', 'Edit role')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('Edit role') }}@if ($role->exists) · {{ $role->name }}@endif</h1>
            <p>{{ __('Pick exactly what this role may do and how far it may go.') }}@if ($role->exists) {{ __(':count staff on this role.', ['count' => $role->users_count]) }}@endif</p>
        </div>
        <a href="{{ route('admin.roles.index') }}" class="btn">{{ __('Back') }}</a>
    </div>

    <div class="card" style="max-width: 980px">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.roles.update', $role) }}">
                @method('PUT')
                @include('admin.roles._form')
                <div class="form-actions">
                    <button type="submit" class="btn btn--primary">{{ __('Save') }}</button>
                    <a href="{{ route('admin.roles.index') }}" class="btn">{{ __('Cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
