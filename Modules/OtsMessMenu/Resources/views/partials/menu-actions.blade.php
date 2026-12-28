<div class="d-flex align-items-center gap-1">
    @if(! (bool) $row->has_feedback && $row->menu_date >= now()->toDateString())
        <a class="btn btn-sm btn-outline-primary" href="{{ route('mess-menu.edit', $row->pk) }}" title="Edit menu" aria-label="Edit menu">
            <i class="bi bi-pencil-square" aria-hidden="true"></i>
        </a>
    @endif
    <a class="btn btn-sm btn-outline-success" href="{{ route('mess-menu.copy', $row->pk) }}" title="Copy menu to today" aria-label="Copy menu to today">
        <i class="bi bi-copy" aria-hidden="true"></i>
    </a>
    @if($row->menu_date >= now()->toDateString() && ! (bool) $row->has_feedback)
        <form method="POST" action="{{ route('mess-menu.destroy', $row->pk) }}" class="js-menu-delete-form">
            @csrf
            @method('DELETE')
            <button class="btn btn-sm btn-outline-danger" type="submit" title="Delete menu" aria-label="Delete menu">
                <i class="bi bi-trash" aria-hidden="true"></i>
            </button>
        </form>
    @elseif($row->menu_date >= now()->toDateString() && (bool) $row->has_feedback)
        <button class="btn btn-sm btn-outline-secondary" type="button" disabled title="Feedback exists. Contact an administrator to request deletion." aria-label="Menu cannot be deleted because feedback exists">
            <i class="bi bi-lock" aria-hidden="true"></i>
        </button>
    @endif
</div>
