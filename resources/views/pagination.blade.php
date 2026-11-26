@if($paginator->hasPages())
    <nav class="page-nav" aria-label="Pagination">
        @if($paginator->onFirstPage())
            <span>← Previous</span>
        @elseif($live ?? false)
            <button wire:click="previousPage" type="button">← Previous</button>
        @else
            <a href="{{ $paginator->previousPageUrl() }}">← Previous</a>
        @endif
        <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        @if(! $paginator->hasMorePages())
            <span>Next →</span>
        @elseif($live ?? false)
            <button wire:click="nextPage" type="button">Next →</button>
        @else
            <a href="{{ $paginator->nextPageUrl() }}">Next →</a>
        @endif
    </nav>
@endif
