@extends('layout')
@section('title', 'Office wallboard')
@section('mode', 'wallboard')
@section('content')
    <livewire:job-board :wallboard="true" :public="true" />
    <p class="wallboard-refresh">Updated {{ now(\App\Models\Organisation::timezone())->format('g:i a') }} · refreshes every {{ $refresh === 1 ? 'minute' : $refresh.' minutes' }}</p>
    <script>
    (() => {
        // Reload only once the server answers, so a dropped connection leaves the board up and tries again in a minute.
        const check = delay => setTimeout(() => fetch(location.href, { cache: 'no-store', credentials: 'same-origin' })
            .then(response => response.ok ? location.reload() : check(60000))
            .catch(() => check(60000)), delay);
        check({{ $refresh }} * 60000);

        // Keep the screen awake where the browser allows it.
        const awake = () => navigator.wakeLock?.request('screen').catch(() => {});
        awake();
        document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && awake());
    })();
    </script>
@endsection
