@extends('admin.layouts.master')

@section('title', 'Daily menu')
@push('styles')
@include('otsmessmenu::partials.styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@yaireo/tagify@4.39.0/dist/tagify.css">
<style>
    .mess-menu-page .tagify {
        width: 100%; min-height: var(--ds-control-h); border-radius: var(--ds-radius); background: var(--ds-surface);
        --tags-border-color: #d0d5dd; --tags-hover-border-color: #98a2b3; --tags-focus-border-color: var(--ds-primary);
    }
    .mess-menu-page .tagify.tagify--focus { box-shadow: var(--ds-focus-ring); }
    .mess-menu-page .tagify__input:focus { outline: none; box-shadow: none; }
    .mess-menu-page input.js-meal-recipes { display: none !important; }
</style>
@endpush

@section('content')
<div class="container-fluid mess-menu-page">
    <x-breadcrum :title="$isEditing ? 'Edit Daily Menu' : ($isCopy ? 'Copy Daily Menu' : 'Add Daily Menu')" :showBack="false">
        <a class="btn programme-dt-btn-columns" href="{{ route('mess-menu.recipes.index') }}"><i class="bi bi-journal-text" aria-hidden="true"></i>Manage Recipe Master</a>
    </x-breadcrum>
    @if($isCopy)
        <div class="alert alert-info"><i class="bi bi-copy me-1"></i>Recipes copied from the {{ \Illuminate\Support\Carbon::parse($copiedFromDate)->format('d M Y') }} menu. The date is set to today.</div>
    @endif
    @if($copyCourseInactive)
        <div class="alert alert-warning">The source course is not active. Select an active course before saving this copy.</div>
    @endif
    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <p class="text-body-secondary mb-4">Choose a course and date, then add at least one recipe for every meal. New names are added to Recipe Master automatically.</p>
            @if($courses->isEmpty())
                <div class="alert alert-warning">No active courses were found.</div>
            @endif
            <form method="POST" action="{{ $isEditing ? route('mess-menu.update', $menu->pk) : route('mess-menu.store') }}" id="dailyMenuForm" novalidate>
                @csrf
                @if($isEditing) @method('PUT') @endif
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="course_master_pk" class="ds-form-label">Course <span class="ds-req" aria-hidden="true">*</span></label>
                        <select class="form-select ds-control" data-searchable="true" data-placeholder="Select course" name="course_master_pk" id="course_master_pk" required>
                            <option value="">Select course</option>
                            @foreach($courses as $course)
                                <option value="{{ $course->pk }}" @selected(old('course_master_pk', $selectedCoursePk ?? '') == $course->pk)>{{ $course->course_name }}</option>
                            @endforeach
                        </select>
                         <div class="meal-validation-error ds-field-error" id="course-error">@error('course_master_pk'){{ $message }}@enderror</div>
                    </div>
                    <div class="col-md-6">
                        <label for="menu_date" class="ds-form-label">Menu date <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="date" class="form-control ds-control" name="menu_date" id="menu_date" min="{{ $today }}" value="{{ is_string($oldDate = old('menu_date', $menu->menu_date ?? $today)) ? $oldDate : '' }}" required>
                         <div class="meal-validation-error ds-field-error" id="menu-date-error">@error('menu_date'){{ $message }}@enderror</div>
                    </div>
                </div>
                <div class="row g-3">
                    @foreach($meals as $meal)
                        <div class="col-lg-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div><label for="recipes_{{ strtolower($meal) }}" class="ds-form-label d-inline">{{ $meal }}</label><span class="ds-req" aria-hidden="true">*</span></div>
                                <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0 js-clear-meal" aria-label="Clear all {{ strtolower($meal) }} recipes"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear</button>
                            </div>
                            <input id="recipes_{{ strtolower($meal) }}" class="js-meal-recipes" name="recipes[{{ $meal }}]" value="{{ is_string($oldRecipes = old('recipes.'.$meal, $recipesByMeal[$meal] ?? '')) ? $oldRecipes : '' }}" placeholder="Add {{ strtolower($meal) }} recipes">
                            <div class="meal-validation-error ds-field-error" id="meal-error-{{ strtolower($meal) }}">@error('recipes.'.$meal){{ $message }}@enderror</div>
                        </div>
                    @endforeach
                </div>
                <div class="ds-form-footer">
                    <a href="{{ route('mess-menu.listing') }}" class="btn ds-btn-cancel d-inline-flex align-items-center justify-content-center">Cancel</a>
                    <button class="btn ds-btn-submit" type="submit" id="saveDailyMenuButton" @disabled($courses->isEmpty())>{{ $isEditing ? 'Update daily menu' : ($isCopy ? 'Save copied menu' : 'Save daily menu') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/@yaireo/tagify@4.39.0/dist/tagify.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Requests still running on the server. Aborting one here does not stop PHP, which would then save the old session
    // over the new one, losing the save's one-time message. So old ones are ignored, and saving waits for them.
    const lookups = new Set();
    let saving = false;
    // Always select input.js-meal-recipes: Tagify copies the class onto its own wrapper, which has no __tagify
    document.querySelectorAll('input.js-meal-recipes').forEach(function (input) {
        const tagify = new Tagify(input, { delimiters: ',', dropdown: { enabled: 1, maxItems: 25, closeOnSelect: false, highlightFirst: true } });
        let timer, latest = 0;
        const stopLookup = function () {
            clearTimeout(timer);
            latest++;
            tagify.loading(false).dropdown.hide();
        };
        input.form.addEventListener('submit', stopLookup);
        tagify.on('input', function (event) {
            if (saving) return;
            const value = event.detail.value;
            const id = ++latest;
            clearTimeout(timer);
            tagify.whitelist = [];
            tagify.loading(true).dropdown.hide();
            timer = setTimeout(function () {
                const lookup = fetch(@json(route('mess-menu.recipes.suggestions')) + '?q=' + encodeURIComponent(value), { headers: { 'Accept': 'application/json' } })
                    .then(response => response.json())
                    .then(items => { if (id !== latest) return; tagify.whitelist = items; tagify.loading(false).dropdown.show(value); })
                    .catch(() => { if (id === latest) tagify.loading(false); })
                    .finally(() => lookups.delete(lookup));
                lookups.add(lookup);
            }, 300);
        });
        input.closest('.col-lg-6').querySelector('.js-clear-meal').addEventListener('click', function () {
            // Drop any pending suggestion lookup so its list does not open after clearing
            stopLookup();
            tagify.removeAllTags();
            tagify.input.set.call(tagify, ''); // text typed but not yet added as a recipe
            tagify.dropdown.hide();
            input.closest('.col-lg-6').querySelector('.meal-validation-error').textContent = '';
            tagify.DOM.scope.classList.remove('border-danger');
        });
    });
    document.querySelectorAll('input.js-meal-recipes').forEach(input => {
        const meal = input.closest('.col-lg-6').querySelector('label').textContent.trim();
        const clearMealError = function () {
            document.getElementById('meal-error-' + meal.toLowerCase()).textContent = '';
            input.__tagify.DOM.scope.classList.remove('border-danger');
        };
        input.__tagify.on('add', clearMealError);
        input.__tagify.on('remove', clearMealError);
    });
    const checkMealSlots = function () {
        let hasMissingMeal = false;
        document.querySelectorAll('input.js-meal-recipes').forEach(input => {
            const meal = input.closest('.col-lg-6').querySelector('label').textContent.trim();
            const error = document.getElementById('meal-error-' + meal.toLowerCase());
            const isEmpty = !input.__tagify || !input.__tagify.value.some(item => item.value.trim() !== '');
            error.textContent = isEmpty ? 'Please add at least one recipe for ' + meal + '.' : '';
            if (input.__tagify) input.__tagify.DOM.scope.classList.toggle('border-danger', isEmpty);
            if (isEmpty) hasMissingMeal = true;
        });
        return hasMissingMeal;
    };
    $('#dailyMenuForm').validate({
        rules: { course_master_pk: { required: true }, menu_date: { required: true, date: true } },
        messages: {
            course_master_pk: { required: 'Please select a course.' },
            menu_date: { required: 'Please select a menu date.', date: 'Enter a valid date.' }
        },
        errorElement: 'div',
        errorClass: 'invalid-feedback d-block',
        errorPlacement: function (error, element) {
            if (element.attr('name') === 'course_master_pk' || element.attr('name') === 'menu_date') {
                error.appendTo(element.closest('.col-md-6'));
            } else {
                error.insertAfter(element);
            }
        },
        invalidHandler: function () { checkMealSlots(); },
        submitHandler: function (form) {
            const inputs = Array.from(document.querySelectorAll('input.js-meal-recipes'));
            if (checkMealSlots()) return false;
            inputs.forEach(input => {
                const tagify = input.__tagify;
                input.value = tagify.value.map(item => item.value.trim()).filter(Boolean).join(', ');
            });
            const button = document.getElementById('saveDailyMenuButton');
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>{{ $isEditing ? 'Updating menu…' : 'Saving menu…' }}';
            saving = true;
            // At most 10 seconds, so a stuck lookup cannot block the save
            Promise.race([Promise.all(lookups), new Promise(resolve => setTimeout(resolve, 10000))]).then(() => form.submit());
        }
    });
    // Select2 fires only a jQuery change, which the validator does not listen for
    $('#course_master_pk').on('change', function () { $(this).valid(); });
});
</script>
@endpush
