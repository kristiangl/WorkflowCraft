@extends('layout')
@section('title', 'Updates')
@section('mode', 'app-shell')
@section('content')
<div class="page-heading">
    <div><h1>Updates</h1><p>Installed version: <strong>{{ $current ?? 'unknown' }}</strong></p></div>
    <form method="post" action="{{ route('updates.check') }}">@csrf<button class="button subdued">Check for updates</button></form>
</div>
@include('partials.settings-tabs')

@if($result && ($result['status'] ?? null) === 'completed')
    <p class="notice" role="status">Updated from {{ $result['from'] }} to {{ $result['to'] }}. The previous version and database backup are in <code>{{ $result['backup'] }}</code>.</p>
@elseif($result && ($result['status'] ?? null) === 'rolled_back')
    <div class="errors" role="alert"><p>The update to {{ $result['to'] }} failed, so {{ $result['from'] }} and its database were restored.</p><p>{{ $result['message'] ?? '' }}</p></div>
@endif

<div class="detail-grid">
    <section class="panel padded">
        <h2>Latest release</h2>
        @if($checkFailed)
            <p>{{ $checkFailed }}</p>
        @elseif(! $latest['newer'])
            <p>{{ $current }} is the latest release.</p>
        @else
            <p><strong>{{ $latest['name'] ?: $latest['tag'] }}</strong>@if($latest['published_at']) · published {{ \Illuminate\Support\Carbon::parse($latest['published_at'])->timezone(\App\Models\Organisation::timezone())->format('j M Y') }}@endif</p>
            @if($latest['notes'] !== '')<div class="latest-note" style="white-space:pre-wrap">{{ $latest['notes'] }}</div>@endif

            @if($blockers)
                <p>In-app updates are unavailable on this installation:</p>
                <ul>@foreach($blockers as $reason)<li>{{ $reason }}</li>@endforeach</ul>
            @else
                <form class="form-stack" data-update-form
                      data-download="{{ route('updates.download') }}" data-extract="{{ route('updates.extract') }}" data-install="{{ route('updates.install') }}"
                      data-resume="{{ $state['step'] ?? '' }}">
                    @csrf
                    <input type="hidden" name="tag" value="{{ $latest['tag'] }}">
                    <p>The site goes into maintenance mode for about a minute while the new version is swapped in. Everyone else sees a “back soon” page until it finishes.</p>
                    <div><button class="button primary" type="submit">{{ ($state['tag'] ?? null) === $latest['tag'] ? 'Continue installing' : 'Install' }} {{ $latest['tag'] }}</button></div>
                    <p data-update-status role="status" aria-live="polite"></p>
                </form>
                @if($state)
                    <form method="post" action="{{ route('updates.cancel') }}">@csrf<button class="button subdued">Discard prepared update</button></form>
                @endif
                <script src="{{ \App\Support\Asset::url('updates.js') }}" defer></script>
            @endif
        @endif
    </section>
    <section class="panel padded">
        <h2>How updates work</h2>
        <p>WorkflowCraft downloads the release, checks it is signed by the WorkflowCraft release key, and prepares it beside the live application. It then backs up the database, swaps the folders and runs any database changes. If the database changes fail, the previous version and database are restored automatically.</p>
        <p>Backups are kept in <code>{{ $backupRoot }}</code>. Delete older ones when you no longer need them.</p>
        <p>If the site stays unavailable after an update, open the newest backup folder with your host’s file manager. Rename the live application folder out of the way, move the <code>application</code> folder from the backup back into its place, and copy the backup’s <code>database.sqlite</code> over the one in <code>database/</code>.</p>
    </section>
</div>
@endsection
