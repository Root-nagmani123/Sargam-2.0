<div class="ds-act-group" role="group" aria-label="Row actions">
    @if(! (bool) $row->has_feedback && $row->menu_date >= now()->toDateString())
        <a class="ds-act ds-act--edit" href="{{ route('mess-menu.edit', $row->pk) }}" title="Edit menu">
            <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
            <span class="ds-act__label">Edit</span>
        </a>
    @endif
    <a class="ds-act ds-act--view" href="{{ route('mess-menu.copy', $row->pk) }}" title="Copy menu to today">
        <span class="ds-act__icon"><i class="bi bi-copy" aria-hidden="true"></i></span>
        <span class="ds-act__label">Copy</span>
    </a>
    @if($row->menu_date >= now()->toDateString() && ! (bool) $row->has_feedback)
        <form method="POST" action="{{ route('mess-menu.destroy', $row->pk) }}" class="ds-act-form js-menu-delete-form">
            @csrf
            @method('DELETE')
            <button class="ds-act ds-act--del" type="submit" title="Delete menu">
                <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                <span class="ds-act__label">Delete</span>
            </button>
        </form>
    @elseif($row->menu_date >= now()->toDateString() && (bool) $row->has_feedback)
        <button class="ds-act" type="button" disabled title="Feedback exists. Contact an administrator to request deletion." aria-label="Delete: not available because feedback exists">
            <span class="ds-act__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
            <span class="ds-act__label">Delete</span>
        </button>
    @endif
</div>
