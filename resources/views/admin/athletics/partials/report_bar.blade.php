{{-- Active / Archived course tabs (optional) + Download / Print, above a report card.
     $route (this page, for the tabs), $tab (null = no tabs), $params (current filters, kept across tabs),
     $export (export route), $exportParams, $prefix (export anchor id stem). --}}
@php
    $params = array_filter($params ?? [], fn ($v) => $v !== null && $v !== '');
    $exportParams = $exportParams ?? $params;
@endphp
<div class="d-flex flex-wrap align-items-center {{ isset($tab) ? 'justify-content-between' : 'justify-content-end' }} gap-3 mb-3">
    @isset($tab)
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0" aria-label="Course lifecycle">
            @foreach (['active' => 'Active', 'archived' => 'Archived'] as $key => $label)
                <li class="nav-item">
                    <a href="{{ route($route, ['tab' => $key] + $params) }}"
                       class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill {{ $tab === $key ? 'active' : '' }}"
                       @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
        </ul>
    @endisset
    <div class="d-flex flex-wrap gap-2">
        @include('admin.athletics.partials.export_actions', ['route' => $export, 'params' => array_filter($exportParams, fn ($v) => $v !== null && $v !== ''), 'prefix' => $prefix])
    </div>
</div>
