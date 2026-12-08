@extends('layout')
@section('title', 'My account')
@section('mode', 'app-shell')
@section('content')
@php($user = auth()->user())
<div class="page-heading">
    <div><h1>My account</h1><p>{{ $user->name }} · {{ ucfirst($user->organisationRole()) }} in {{ request()->attributes->get('organisation_membership')?->organisation->name ?? 'this organisation' }}</p></div>
    <div class="actions">
        <a class="button subdued" href="{{ route('organisations.index') }}">⇄ Switch organisation</a>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="button subdued">Sign out</button></form>
    </div>
</div>
@include('partials.account-tabs')
<div class="detail-grid">
    <section class="panel padded">
        <h2>Profile</h2>
        @if(session('status') === 'profile-information-updated')<p class="notice" role="status">Profile saved.</p>@endif
        @if($errors->updateProfileInformation->any())<div class="errors" role="alert"><ul>@foreach($errors->updateProfileInformation->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('user-profile-information.update') }}" class="form-stack">
            @csrf @method('PUT')
            <label>Name <input name="name" value="{{ old('name', $user->name) }}" maxlength="255" autocomplete="name" required></label>
            <label>Work email <input name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="255" autocomplete="username" required></label>
            <label>Current password <input name="current_password" type="password" autocomplete="current-password" placeholder="Required to change your email"></label>
            <div><button class="button primary">Save profile</button></div>
        </form>
    </section>
    <section class="panel padded" id="calendar">
        <h2>Calendar</h2>
        <p>Link your calendar to see its events on your timesheet and add them as time entries, one click at a time. Nothing is added unless you add it.</p>
        @error('calendar_url')<div class="errors" role="alert">{{ $message }}</div>@enderror
        <form method="post" action="{{ route('account.calendar') }}" class="form-stack">
            @csrf @method('PUT')
            @if($calendarHost)
                <p class="notice">Linked to a calendar at {{ $calendarHost }}.</p>
                <label class="check"><input type="checkbox" name="remove_calendar" value="1"> Unlink this calendar</label>
            @endif
            <label>{{ $calendarHost ? 'Replace with another calendar address' : 'Calendar address (iCal / .ics)' }} <input name="calendar_url" type="url" inputmode="url" maxlength="2000" autocomplete="off" placeholder="https://… or webcal://…">
                <small>Use the private iCal address: in Google Calendar, Settings → your calendar → “Secret address in iCal format”; in Outlook, Settings → Calendar → Shared calendars → Publish a calendar → ICS link. Keep it private: anyone with it can read your calendar.</small></label>
            <label>Default task <select name="default_task_id">
                <option value="">None, choose each time</option>
                @foreach($tasks as $task)<option value="{{ $task->id }}" @selected((int) $defaultTask === $task->id)>{{ $task->name }}</option>@endforeach
            </select><small>When an event names a job, its time goes to this task on that job, if the job has it.</small></label>
            <div><button class="button primary">Save calendar settings</button></div>
        </form>
    </section>
    <section class="panel padded">
        <h2>My work</h2>
        <div class="link-list">
            <a href="{{ route('timesheets.index') }}"><strong>My timesheet</strong><small>Enter and submit this week’s time</small></a>
            <a href="{{ route('leave.index') }}"><strong>Leave</strong><small>Request time off and see your balances</small></a>
            <a href="{{ route('timesheets.history') }}"><strong>Imported time</strong><small>Your historical WorkflowMax entries</small></a>
            <a href="{{ route('account.security') }}"><strong>Sign-in security</strong><small>Password, authenticator app and passkeys</small></a>
            <a href="{{ route('organisations.index') }}"><strong>Switch organisation</strong><small>Open another workspace you belong to</small></a>
        </div>
    </section>
</div>
@endsection
