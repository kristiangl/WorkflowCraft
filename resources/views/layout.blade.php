<!doctype html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#101c2d">
    <title>@yield('title', 'Overview') · WorkflowCraft</title>
    <link rel="stylesheet" href="{{ asset('workflow.css') }}">
    @livewireStyles
</head>
<body class="@yield('mode')">
@auth
    @unless(request()->routeIs('wallboard', 'password.confirm'))
        <aside class="sidebar">
            <a href="{{ route('dashboard') }}" class="brand" aria-label="WorkflowCraft overview">@include('partials.wordmark')</a>
            <nav aria-label="Workspace">
                <span class="nav-label">WORKSPACE</span>
                <a @class(['current' => request()->routeIs('dashboard')]) href="{{ route('dashboard') }}"><span aria-hidden="true">▦</span> Overview</a>
                <a @class(['current' => request()->routeIs('jobs.*')]) href="{{ route('jobs.index') }}"><span aria-hidden="true">▤</span> Jobs</a>
                <a @class(['current' => request()->routeIs('timesheets.*')]) href="{{ route('timesheets.index') }}"><span aria-hidden="true">◷</span> Timesheets</a>
                @if(auth()->user()->canManageJobs())
                    <a @class(['current' => request()->routeIs('clients.*')]) href="{{ route('clients.index') }}"><span aria-hidden="true">◎</span> Clients</a>
                    <a @class(['current' => request()->routeIs('invoices.*')]) href="{{ route('invoices.index') }}"><span aria-hidden="true">≡</span> Invoices</a>
                    <a @class(['current' => request()->routeIs('tasks.*')]) href="{{ route('tasks.index') }}"><span aria-hidden="true">☷</span> Task catalogue</a>
                @endif
                <a @class(['current' => request()->routeIs('leave.*')]) href="{{ route('leave.index') }}"><span aria-hidden="true">◴</span> Leave</a>
                @if(auth()->user()->organisationRole() !== 'admin' && \App\Models\Report::get()->contains(fn ($report) => $report->visibleTo(auth()->user())))
                    <a @class(['current' => request()->routeIs('reports.*')]) href="{{ route('reports.index') }}"><span aria-hidden="true">▦</span> Reports</a>
                @endif
                @if(auth()->user()->is_active && auth()->user()->organisationRole() === 'admin')
                    <a @class(['current' => request()->routeIs('reports.*')]) href="{{ route('reports.index') }}"><span aria-hidden="true">▦</span> Reports</a>
                    <a @class(['current' => request()->routeIs('payroll.*')]) href="{{ route('payroll.index') }}"><span aria-hidden="true">▤</span> Payroll</a>
                    <a @class(['current' => request()->routeIs('setup.*')]) href="{{ route('setup.team') }}"><span aria-hidden="true">⚙</span> Organisation</a>
                    <a @class(['current' => request()->routeIs('settings.*', 'templates.*')]) href="{{ route('settings.edit') }}"><span aria-hidden="true">☰</span> Settings</a>
                    @if(\App\Models\Organisation::currentId() === \App\Models\Organisation::DEFAULT_ID)
                        <a @class(['current' => request()->routeIs('updates.*')]) href="{{ route('updates.index') }}"><span aria-hidden="true">↻</span> Updates</a>
                    @endif
                @endif
                <a @class(['current' => request()->routeIs('organisations.*')]) href="{{ route('organisations.index') }}"><span aria-hidden="true">⇄</span> Switch organisation</a>
                <a href="{{ route('account.security') }}"><span aria-hidden="true">◇</span> Account security</a>
                <span class="nav-label secondary-label">DISPLAY</span>
                <a href="{{ route('wallboard') }}"><span aria-hidden="true">▣</span> Office wallboard</a>
            </nav>
            <div class="account">
                <span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
                <div><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->organisationRole()) }}</small></div>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="signout" type="submit" aria-label="Sign out" title="Sign out">↗</button></form>
            </div>
        </aside>
    @endunless
@endauth
<div class="workspace">
    @auth
        @unless(request()->routeIs('wallboard', 'password.confirm'))
            <header class="topbar"><span>{{ request()->attributes->get('organisation_membership')?->organisation->name ?? 'Workspace' }} <b aria-hidden="true">/</b> @yield('title', 'Overview')</span><time>{{ now(\App\Models\Organisation::timezone())->format('D, j M Y') }}</time></header>
        @endunless
    @endauth
    <main class="content">
        @if(session('notice'))<div class="notice" role="status">{{ session('notice') }}</div>@endif
        @if($errors->any())
            <div class="errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
</div>
@livewireScripts
</body>
</html>
