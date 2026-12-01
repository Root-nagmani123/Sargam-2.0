@if ($paginator->hasPages())
    <nav class="actions" aria-label="Pages">
        @if ($paginator->onFirstPage())
            <span class="btn ghost sm" aria-disabled="true" style="opacity:.5">← Previous</span>
        @else
            <a class="btn ghost sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">← Previous</a>
        @endif
        <span class="small muted" style="align-self:center">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="btn ghost sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Next →</a>
        @else
            <span class="btn ghost sm" aria-disabled="true" style="opacity:.5">Next →</span>
        @endif
    </nav>
@endif
