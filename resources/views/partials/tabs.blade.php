{{-- A row of section tabs. $tabs: [[route name, label, active route patterns], …] --}}
<nav class="job-tabs page-tabs" aria-label="{{ $label }}">
    @foreach($tabs as [$route, $text, $active])
        <a @class(['current' => request()->routeIs(...(array) $active)]) @if(request()->routeIs(...(array) $active)) aria-current="page" @endif href="{{ route($route) }}">{{ $text }}</a>
    @endforeach
</nav>
