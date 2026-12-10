<!doctype html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#101c2d">
    <title>@yield('title', 'Overview') · WorkflowCraft</title>
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('workflow.css') }}">
    <script src="{{ \App\Support\Asset::url('searchable-select.js') }}" defer></script>
    @livewireStyles
</head>
<body class="@yield('mode')">
@auth
    @unless(request()->routeIs('wallboard', 'wallboard.*', 'password.confirm'))
        @php
            $user = auth()->user();
            $role = $user->organisationRole();
            $admin = $user->is_active && $role === 'admin';
            $manager = $user->canManageJobs();
            $reports = $admin || \App\Models\Report::get()->contains(fn ($report) => $report->visibleTo($user));
            $settingsRoutes = ['settings.*', 'templates.*', 'tasks.*', 'setup.team', 'setup.import-page', 'setup.time-import-page', 'updates.*'];
            $item = fn (string $route, string $label, string $icon, array|string|null $active = null) =>
                '<a'.(request()->routeIs(...(array) ($active ?? $route)) ? ' class="current" aria-current="page"' : '').' href="'.e(route($route)).'"><span aria-hidden="true">'.$icon.'</span> '.e($label).'</a>';
        @endphp
        <aside class="sidebar">
            <div class="sidebar-top">
                <a href="{{ route('dashboard') }}" class="brand" aria-label="WorkflowCraft overview">@include('partials.wordmark')</a>
                <button type="button" class="menu-toggle" aria-controls="sidebar-panel" aria-expanded="false" aria-label="Open menu" data-menu-toggle><span></span><span></span><span></span></button>
            </div>
            <div class="sidebar-panel" id="sidebar-panel">
            <nav aria-label="Workspace">
                {!! $item('dashboard', 'Overview', '▦') !!}
                {!! $item('jobs.index', 'Jobs', '▤', 'jobs.*') !!}
                @if($manager){!! $item('clients.index', 'Clients', '◎', 'clients.*') !!}@endif
                <details class="nav-group" @if(request()->routeIs('timesheets.*', 'leave.*', 'payslips.*')) open @endif>
                    <summary><span aria-hidden="true">◷</span> Timesheets</summary>
                    <div class="nav-group-items">
                    {!! $item('timesheets.index', 'My timesheet', '·') !!}
                    @if($manager){!! $item('timesheets.queue', 'Review queue', '·', ['timesheets.queue', 'timesheets.review']) !!}@endif
                    {!! $item('leave.index', 'Leave', '·', 'leave.*') !!}
                    {!! $item('payslips.index', 'Payslips', '·', 'payslips.*') !!}
                    </div>
                </details>
                @if($manager)
                    <details class="nav-group" @if(request()->routeIs('invoices.*', 'payroll.*')) open @endif>
                        <summary><span aria-hidden="true">≡</span> Finance</summary>
                    <div class="nav-group-items">
                        {!! $item('invoices.index', 'Invoices', '·', 'invoices.*') !!}
                        @if($admin){!! $item('payroll.index', 'Payroll', '·', 'payroll.*') !!}@endif
                    </div>
                    </details>
                @endif
                @if($reports){!! $item('reports.index', 'Reports', '▥', 'reports.*') !!}@endif
                @if($admin)
                    {!! $item('settings.edit', 'Settings', '⚙', $settingsRoutes) !!}
                @elseif($manager)
                    {!! $item('tasks.index', 'Settings', '⚙', $settingsRoutes) !!}
                @endif
            </nav>
            <div class="account">
                <a href="{{ route('account.index') }}" @class(['account-link', 'current' => request()->routeIs('account.*', 'organisations.*')]) title="My account">
                    <span class="avatar">{{ mb_substr($user->name, 0, 1) }}</span>
                    <div><strong>{{ $user->name }}</strong><small>My account · {{ ucfirst($role) }}</small></div>
                </a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="signout" type="submit" aria-label="Sign out" title="Sign out">↗</button></form>
            </div>
            </div>
            <div class="menu-backdrop" data-menu-close></div>
        </aside>
        <script>
        (() => {
            const toggle = document.querySelector('[data-menu-toggle]');
            const panel = document.getElementById('sidebar-panel');
            const phone = window.matchMedia('(max-width: 760px)');
            const set = open => {
                document.body.classList.toggle('menu-open', open);
                toggle.setAttribute('aria-expanded', String(open));
                toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
                panel.inert = phone.matches && !open;
                if (open) panel.querySelector('a, summary')?.focus();
            };
            set(false);
            toggle.addEventListener('click', () => set(!document.body.classList.contains('menu-open')));
            document.querySelector('[data-menu-close]').addEventListener('click', () => set(false));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' && document.body.classList.contains('menu-open')) { set(false); toggle.focus(); }
            });
            phone.addEventListener('change', () => set(false));
        })();
        </script>
    @endunless
@endauth
<div class="workspace">
    @auth
        @unless(request()->routeIs('wallboard', 'wallboard.*', 'password.confirm'))
            <header class="topbar"><span><a class="topbar-organisation" href="{{ route('organisations.index') }}" title="Switch organisation">{{ request()->attributes->get('organisation_membership')?->organisation->name ?? 'Workspace' }}</a> <b aria-hidden="true">/</b> @yield('title', 'Overview')</span><time>{{ now(\App\Models\Organisation::timezone())->format('D, j M Y') }}</time></header>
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
