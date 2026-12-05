<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ setting('library_name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=1">
    <script>window.LMS_CURRENCY = @json(setting('currency_symbol'));</script>
    @stack('head')
</head>
<body>
@php
    $u = auth()->user();
    $unread = $u->can('alerts.view') ? \App\Models\Alert::unread()->count() : 0;
    $nav = [
        ['Overview', null, null],
        ['Dashboard', 'dashboard', 'dashboard.view', '▦', 'dashboard'],
        ['Circulation', null, null],
        ['Check-out', 'checkout', 'circulation.checkout', '⇢', 'checkout'],
        ['Check-in / Return', 'return', 'circulation.return', '⇠', 'return'],
        ['Current loans', 'loans.index', 'circulation.view', '⌛', 'loans*'],
        ['Borrowing history', 'borrowings.index', 'circulation.view', '☰', 'borrowings*'],
        ['Return history', 'returns.index', 'circulation.view', '↺', 'returns*'],
        ['Reservations', 'reservations.index', 'reservations.view', '⚑', 'reservations*'],
        ['Catalog', null, null],
        ['Books', 'books.index', 'books.view', '📚', 'books*'],
        ['Copies', 'copies.index', 'books.view', '🏷', 'copies*'],
        ['People & money', null, null],
        ['Members', 'members.index', 'members.view', '👥', 'members*'],
        ['Fines & penalties', 'fines.index', 'fines.view', '¤', 'fines*'],
        ['Payments', 'payments.index', 'fines.view', '🧾', 'payments*'],
        ['Insights', null, null],
        ['Reports', 'reports.index', null, '📈', 'reports*'],
        ['Alerts', 'alerts.index', 'alerts.view', '🔔', 'alerts*'],
        ['Audit trail', 'audit.index', 'audit.view', '🛡', 'audit*'],
        ['Administration', null, null],
        ['Settings', 'config.settings', 'config.manage', '⚙', 'config/settings*'],
        ['Membership types', 'config.membership-types.index', 'config.manage', '🎫', 'config/membership-types*'],
        ['Categories', ['config.lookups', 'categories'], 'config.manage', '▤', 'config/categories*'],
        ['Shelves & locations', ['config.lookups', 'shelves'], 'config.manage', '⌗', 'config/shelves*'],
        ['Authors', ['config.lookups', 'authors'], 'config.manage', '✎', 'config/authors*'],
        ['Publishers', ['config.lookups', 'publishers'], 'config.manage', '⌂', 'config/publishers*'],
        ['Users', 'config.users.index', 'users.manage', '👤', 'config/users*'],
        ['Roles & permissions', 'config.roles.index', 'users.manage', '🔐', 'config/roles*'],
    ];
    $canReports = $u->can('reports.view') || $u->can('reports.financial');
    // Hide empty section headers.
    $visible = [];
    $pendingHeader = null;
    foreach ($nav as $item) {
        if ($item[1] === null) { $pendingHeader = $item; continue; }
        $ok = $item[2] ? $u->can($item[2]) : $canReports;
        if (! $ok) continue;
        if ($pendingHeader) { $visible[] = $pendingHeader; $pendingHeader = null; }
        $visible[] = $item;
    }
@endphp
<div class="app">
    <aside class="sidebar">
        <div class="brand"><span class="logo">📖</span><span>{{ setting('library_name') }}</span></div>
        <nav>
            @foreach ($visible as $item)
                @if ($item[1] === null)
                    <div class="section">{{ $item[0] }}</div>
                @else
                    @php $href = is_array($item[1]) ? route($item[1][0], $item[1][1]) : route($item[1]); @endphp
                    <a href="{{ $href }}" class="{{ request()->is($item[4]) ? 'active' : '' }}"><span class="ico">{{ $item[3] }}</span>{{ $item[0] }}</a>
                @endif
            @endforeach
        </nav>
    </aside>
    <div class="main">
        <header class="topbar">
            <button class="menu-toggle" data-toggle-nav aria-label="Menu">☰</button>
            @can('books.view')
            <form class="search" action="{{ route('books.index') }}" method="get" role="search">
                <input type="search" name="q" placeholder="Search books by title, author, ISBN or barcode…" value="{{ request()->routeIs('books.index') ? request('q') : '' }}">
            </form>
            @endcan
            <div class="spacer"></div>
            @can('alerts.view')
                <a class="bell" href="{{ route('alerts.index') }}" title="Alerts">🔔 @if($unread)<span class="count">{{ $unread > 99 ? '99+' : $unread }}</span>@endif</a>
            @endcan
            <div class="user">
                <div class="avatar">{{ strtoupper(mb_substr($u->name, 0, 1)) }}</div>
                <div class="name"><div style="font-weight:600">{{ $u->name }}</div><small>{{ $u->role->name }}</small></div>
                <a class="btn sm ghost" href="{{ route('password.edit') }}" title="Change password">⚙</a>
                <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="btn sm" type="submit">Sign out</button></form>
            </div>
        </header>
        <main class="content">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
</div>
<script src="{{ asset('js/app.js') }}?v=1"></script>
@stack('scripts')
</body>
</html>
