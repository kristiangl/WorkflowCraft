@extends('layout')
@section('title', 'Account security')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading"><div><h1>Account security</h1><p>Manage sign-in methods for this account across all your organisations.</p></div></div>
<div class="detail-grid">
    <section class="panel padded">
        <h2>Profile</h2>
        @if(session('status') === 'profile-information-updated')<p class="notice" role="status">Profile saved.</p>@endif
        @if($errors->updateProfileInformation->any())<div class="errors" role="alert"><ul>@foreach($errors->updateProfileInformation->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('user-profile-information.update') }}" class="form-stack">
            @csrf @method('PUT')
            <label>Name <input name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="255" autocomplete="name" required></label>
            <label>Work email <input name="email" type="email" value="{{ old('email', auth()->user()->email) }}" maxlength="255" autocomplete="username" required></label>
            <label>Current password <input name="current_password" type="password" autocomplete="current-password" placeholder="Required to change your email"></label>
            <div><button class="button primary">Save profile</button></div>
        </form>
    </section>
    <section class="panel padded">
        <h2>Password</h2>
        @if(session('status') === 'password-updated')<p class="notice" role="status">Password changed.</p>@endif
        @if($errors->updatePassword->any())<div class="errors" role="alert"><ul>@foreach($errors->updatePassword->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('user-password.update') }}" class="form-stack">
            @csrf @method('PUT')
            <label>Current password <input name="current_password" type="password" autocomplete="current-password" required></label>
            <label>New password <input name="password" type="password" minlength="12" autocomplete="new-password" required></label>
            <label>Confirm new password <input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
            <div><button class="button primary">Change password</button></div>
        </form>
    </section>
    <section class="panel padded">
        <h2>Authenticator app</h2>
        @if(auth()->user()->two_factor_confirmed_at)
            <p>Authenticator verification is enabled for password sign-in.</p>
            <details class="task-entry">
                <summary>Recovery codes</summary>
                <p>Keep these codes in a safe place. Each code can be used once.</p>
                <ul class="recovery-codes">@foreach(auth()->user()->recoveryCodes() as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
                <form method="post" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                    @csrf<button class="button subdued">Replace recovery codes</button>
                </form>
            </details>
        @elseif(auth()->user()->two_factor_secret)
            <p>Scan this code in an authenticator app, then enter the six-digit code it shows.</p>
            <div class="auth-qr">{!! auth()->user()->twoFactorQrCodeSvg() !!}</div>
            <details><summary>Enter the setup key manually</summary><code>{{ decrypt(auth()->user()->two_factor_secret) }}</code></details>
            <form method="post" action="{{ route('two-factor.confirm') }}" class="form-stack">
                @csrf
                <label>Authenticator code <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required></label>
                <div><button class="button primary">Confirm authenticator</button></div>
            </form>
        @else
            <p>Add a verification code to password sign-in.</p>
            <form method="post" action="{{ route('two-factor.enable') }}" class="form-stack">
                @csrf<div><button class="button primary">Set up authenticator</button></div>
            </form>
        @endif
        @if(auth()->user()->two_factor_secret)
            <form method="post" action="{{ route('two-factor.disable') }}" class="form-stack">
                @csrf @method('DELETE')
                <div><button class="button subdued">{{ auth()->user()->two_factor_confirmed_at ? 'Remove authenticator' : 'Cancel setup' }}</button></div>
            </form>
        @endif
    </section>
    <section class="panel padded">
        <h2>Passkeys</h2>
        <p>Use your device PIN, biometrics, or a security key to sign in.</p>
        @foreach($passkeys as $passkey)
            <div class="task-entry task-heading">
                <strong>{{ $passkey->name }}</strong>
                <form method="post" action="{{ route('passkey.destroy', $passkey) }}">
                    @csrf @method('DELETE')
                    <button class="button subdued" aria-label="Remove {{ $passkey->name }}">Remove</button>
                </form>
            </div>
        @endforeach
        <form class="form-stack" data-passkey="register" action="{{ route('passkey.store') }}" data-options="{{ route('passkey.registration-options') }}" data-destination="{{ route('account.security') }}">
            @csrf
            <label>Passkey name <input name="name" maxlength="255" placeholder="e.g. Office laptop" required></label>
            <div><button class="button primary" disabled>Add passkey</button></div>
            <p data-passkey-status role="status"></p>
        </form>
    </section>
</div>
<script src="{{ asset('passkeys.js') }}" defer></script>
@endsection
