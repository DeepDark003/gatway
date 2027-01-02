@extends('layouts.admin')

@section('title', 'New role')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('New role') }}@if ($role->exists) · {{ $role->name }}@endif</h1>
            <p>{{ __('Pick exactly what this role may do and how far it may go.') }}@if ($role->exists) {{ __(':count staff on this role.', ['count' => $role->users_count]) }}@endif</p>
        </div>
        <a href="{{ route('admin.roles.index') }}" class="btn">{{ __('Back') }}</a>
    </div>

    <div class="card" style="max-width: 980px">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.roles.store') }}">

                @include('admin.roles._form')
                <div class="form-actions">
                    <button type="submit" class="btn btn--primary">{{ __('Create') }}</button>
                    <a href="{{ route('admin.roles.index') }}" class="btn">{{ __('Cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
@endsection
