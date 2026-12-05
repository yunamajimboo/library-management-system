<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · {{ setting('library_name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="auth-wrap">
    <div class="auth-card">
        <div style="text-align:center;margin-bottom:1.4rem">
            <div style="font-size:2.2rem">📖</div>
            <h1>{{ setting('library_name') }}</h1>
            <div class="muted">Library Management System</div>
        </div>
        @include('partials.flash')
        <form method="post" action="{{ url('/login') }}">
            @csrf
            <x-field name="login" label="Username or e-mail" required autofocus autocomplete="username" />
            <div class="mt-1"><x-field name="password" type="password" label="Password" required autocomplete="current-password" /></div>
            <div class="mt-1"><x-field name="remember" type="checkbox" label="Keep me signed in" /></div>
            <button class="btn primary lg mt-2" style="width:100%;justify-content:center" type="submit">Sign in</button>
        </form>
    </div>
</div>
</body>
</html>
