@extends('admin.layouts.master')

{{-- COE › Duty Pay shell (Figma "COE Duty Pay"): header card, then @section('page'); dialogs in @section('modals').
     Reuses the COE Reports cards, chips, filters, tables and A4 sheet (coe-reports.css). Filters are a GET
     form ([data-dp-auto] submits on change); dpPost() posts JSON and reloads on success. --}}

@section('title', $title)

@push('styles')
@include('admin.layouts.partials.select2-assets')
<link rel="stylesheet" href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
<link rel="stylesheet" href="{{ asset('css/coe-reports.css') }}?v={{ @filemtime(public_path('css/coe-reports.css')) ?: time() }}">
<style>
    .coe-dp .dp-tab-count { font-weight: 400; font-size: 13px; color: #59616b; margin-left: 6px; }
    .coe-dp .coe-tab.is-active .dp-tab-count { color: inherit; opacity: .85; }
    .coe-dp .dp-empty { text-align: center; color: #59616b; padding: 28px 12px; }
    .coe-dp .dp-kpi--blue .rep-kpi-value { color: #004a93; }
    .coe-dp .dp-kpi--green .rep-kpi-value { color: #1a7f45; }
    .coe-dp .dp-kpi--amber .rep-kpi-value { color: #b26b00; }
    .coe-dp .dp-kpi--red .rep-kpi-value { color: #c62828; }
    .coe-dp .dp-bulk { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; background: #eef3ff; border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; font-size: 14px; }
    .coe-dp .dp-bulk-count { font-weight: 600; color: #004a93; }
    .coe-dp .dp-bulk-label { color: #59616b; }
    .coe-dp .dp-mark { background: #fff; border: 1px solid; border-radius: 6px; padding: 5px 14px; font-size: 14px; }
    .coe-dp .dp-mark--paid { color: #1a7f45; border-color: #1a7f45; }
    .coe-dp .dp-mark--pending { color: #b26b00; border-color: #d99a2b; }
    .coe-dp .dp-mark--unpaid { color: #c62828; border-color: #c62828; }
    .coe-dp .dp-bulk-clear { color: #004a93; text-decoration: underline; }
    .coe-dp .dp-status-btn { border: 0; cursor: pointer; }
    .coe-dp .dp-status-btn .bi { font-size: 10px; margin-left: 2px; }
    .coe-dp .dp-update { color: #004a93; text-decoration: underline; }
    .coe-dp-modal .dp-pay-list { list-style: disc; padding-left: 18px; margin: 0 0 12px; max-height: 180px; overflow-y: auto; }
    .coe-dp-modal .dp-pay-list li { padding: 3px 0; }
    .coe-dp-modal .dp-pay-total { background: #f5f6f8; border-radius: 8px; padding: 10px 14px; font-weight: 600; margin-bottom: 14px; }
    .coe-dp .dp-warn { background: #fff4d9; color: #7a4f00; border-radius: 8px; padding: 10px 14px; font-size: 13px; margin-bottom: 12px; }
    .coe-dp .rep-toolbar form { display: contents; }
    .coe-dp-modal .dp-info { background: #e4ebff; color: #1c2a4a; border-radius: 8px; padding: 10px 14px; font-size: 13px; }
    .coe-dp-modal .dp-help { font-size: 12px; color: #59616b; margin-top: 4px; }
    .coe-dp-modal .dp-sub { color: #59616b; font-size: 13px; margin: 2px 0 0; }
    .coe-dp-modal .invalid-feedback { display: block; }
    /* Figma filter boxes: the filter's name as a small caption above the value ("Course / All courses"). */
    .coe-dp .coe-toolbar .programme-dt-filter-select { width: 170px; }
    .coe-dp .coe-toolbar .programme-dt-filter-select.coe-filter-wide { width: 250px; }
    .coe-dp .coe-toolbar .programme-dt-filter-select .select2-container .select2-selection--single { height: 48px; }
    .coe-dp .coe-toolbar .programme-dt-filter-select .select2-selection__rendered { text-align: left; line-height: 1.2; padding-top: 6px; padding-bottom: 6px; }
    .coe-dp .coe-toolbar .programme-dt-filter-select .select2-selection__arrow { height: 46px; }
    .coe-dp #dpPage.dp-loading { opacity: .55; pointer-events: none; transition: opacity .15s; }
    .coe-dp .dp-fsel { display: block; overflow: hidden; }
    .coe-dp .dp-fsel small { display: block; font-size: 11px; color: #6b7280; line-height: 1.3; }
    .coe-dp .dp-fsel span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #1f2937; font-size: 14px; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid coe-page coe-rep coe-dp">
    <x-breadcrum :title="$title" :subtitle="$subtitle" :showBack="false"
                 :items="['Setup', 'COE', $parent, $crumb]">@yield('header_action')</x-breadcrum>

    {{-- Filters reload only this part (dpLoad): no page refresh. --}}
    <div id="dpPage">@yield('page')</div>
</div>

@yield('modals')
@endsection

@push('scripts')
<script>
window.dpPost = function (url, data) {
    return fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
        body: JSON.stringify(data || {})
    }).then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (body) {
            if (res.ok) { return body; }
            var msg = body.message || 'Could not save. Please try again.';
            if (body.errors) { msg = Object.keys(body.errors).map(function (k) { return body.errors[k][0]; }).join('\n'); }
            var err = new Error(msg); err.errors = body.errors || {}; throw err;
        });
    });
};
window.dpDone = function (body) {
    // Refresh the page in place (filters, tab and scroll kept); a full reload only without dpLoad.
    var go = function () { window.dpLoad ? window.dpLoad(window.location.href) : window.location.reload(); };
    window.Swal ? Swal.fire({ icon: 'success', title: 'Saved', text: body.message || 'Saved.', timer: 1400, showConfirmButton: false }).then(go) : go();
};
window.dpFail = function (err) {
    window.Swal ? Swal.fire({ icon: 'error', title: 'Not saved', text: err.message }) : alert(err.message);
};

// Filters: searchable Select2 (list as wide as its longest option, see coe-grid.js filterSelect), submit on change.
// Started on jQuery ready, i.e. after custom.js's own ready handler: that one runs $(".select2").select2(),
// which would wrap a Select2 box made before it (its container carries the class "select2") in a second,
// empty one, so the filters looked blank with "No results found".
var dpFilters = function () {
    var $ = window.jQuery;
    var auto = document.querySelectorAll('select[data-dp-auto]');
    if (!$ || !$.fn.select2) {
        auto.forEach(function (sel) { sel.addEventListener('change', function () { sel.form.submit(); }); });
        return;
    }
    $(auto).each(function () {
        var $sel = $(this);
        // The box shows the filter's name (data-placeholder) above the chosen option ("All …" when none).
        var caption = function (d) {
            return $('<span class="dp-fsel">').append($('<small>').text($sel.data('placeholder')), $('<span>').text(d.id === '' || d.id == null ? ($sel.find('option[value=""]').first().text() || 'All') : d.text));
        };
        if (window.DropdownSearch) {
            window.DropdownSearch.init(this, { placeholder: $sel.data('placeholder'), allowClear: false, dropdownAutoWidth: true, templateSelection: caption });
        } else {
            $sel.select2({ width: '100%', dropdownAutoWidth: true, placeholder: $sel.data('placeholder'), templateSelection: caption });
        }
        var $box = function () { return $($sel.data('select2').$dropdown); };
        $sel.on('select2:open', function () {
            $box().css('margin-left', 0).find('.select2-dropdown').addClass('coe-filter-dd');
            setTimeout(function () {
                var dd = $box().find('.select2-dropdown')[0];
                if (!dd) { return; }
                var over = dd.getBoundingClientRect().right - (document.documentElement.clientWidth - 16);
                if (over > 0) { $box().css('margin-left', -over); }
                var search = $box().find('.select2-search__field')[0];
                if (search) { search.focus(); }
            }, 0);
        });
        $sel.on('change', function () { dpApply(this.form); });
    });
};

// Apply the filters without a page refresh: fetch the page for them and swap in #dpPage only.
// The address follows (history.replaceState), so a reload or a shared link shows the same view.
window.dpLoad = function (url) {
    var page = document.getElementById('dpPage');
    page.classList.add('dp-loading');
    return fetch(url, { headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(function (res) {
            if (!res.ok) { throw new Error('Could not load the report (' + res.status + '). Please try again.'); }
            return res.text();
        })
        .then(function (html) {
            var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('dpPage');
            if (!fresh) { window.location.href = url; return; } // e.g. sent to the login page
            if (window.jQuery && jQuery.fn.select2) {
                jQuery(page).find('select.select2-hidden-accessible').select2('destroy');
            }
            page.innerHTML = fresh.innerHTML;
            history.replaceState(null, '', url);
            dpFilters();
            document.dispatchEvent(new CustomEvent('dp:loaded'));
        })
        .catch(dpFail)
        .finally(function () { page.classList.remove('dp-loading'); });
};
var dpApply = function (form) {
    var url = new URL(form.action, window.location.href);
    new FormData(form).forEach(function (v, k) { if (v !== '') { url.searchParams.set(k, v); } });
    var tab = new URL(window.location.href).searchParams.get('tab');
    if (tab) { url.searchParams.set('tab', tab); }
    return dpLoad(url.toString());
};
document.addEventListener('submit', function (e) {
    if (e.target.closest('#dpPage') && e.target.method.toLowerCase() === 'get') { e.preventDefault(); dpApply(e.target); }
});
window.jQuery ? jQuery(dpFilters) : document.addEventListener('DOMContentLoaded', dpFilters);
document.addEventListener('click', function (e) {
    var el;
    if ((el = e.target.closest('a[data-dp-nav]'))) {
        e.preventDefault();
        dpLoad(el.href);
    } else if (e.target.closest('[data-rep-print]')) {
        window.print();
    } else if ((el = e.target.closest('[data-dp-tab]'))) {
        // Tabs over panels: show the panel the tab names; keep it in the address for reloads.
        e.preventDefault();
        el.parentNode.querySelectorAll('[data-dp-tab]').forEach(function (t) {
            var on = t === el;
            t.classList.toggle('is-active', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            document.getElementById(t.getAttribute('data-dp-tab')).hidden = !on;
        });
        var url = new URL(window.location.href);
        url.searchParams.set('tab', el.getAttribute('data-dp-tab-key'));
        history.replaceState(null, '', url);
    }
});
</script>
@endpush
