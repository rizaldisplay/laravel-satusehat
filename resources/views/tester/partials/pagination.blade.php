@if ($paginator->hasPages())
    <div class="actions" style="align-items:center">
        @if ($paginator->onFirstPage())
            <span class="btn btn-sm btn-ghost" style="opacity:.4">&larr; Sebelumnya</span>
        @else
            <a class="btn btn-sm btn-ghost" href="{{ $paginator->previousPageUrl() }}">&larr; Sebelumnya</a>
        @endif
        <span class="muted">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <a class="btn btn-sm btn-ghost" href="{{ $paginator->nextPageUrl() }}">Berikutnya &rarr;</a>
        @else
            <span class="btn btn-sm btn-ghost" style="opacity:.4">Berikutnya &rarr;</span>
        @endif
    </div>
@endif
