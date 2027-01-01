@extends('admin.layouts.master')

@section('title', 'Daily menu')
@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@yaireo/tagify@4.39.0/dist/tagify.css">
<style>
    .mess-menu-shell { max-width: 1080px; }
    .mess-menu-shell .tagify {
        width: 100%; min-height: 48px; border-radius: .5rem;
        --tags-border-color: #ced4da;
        --tags-hover-border-color: #ced4da;
        --tags-focus-border-color: #ced4da;
    }
    .mess-menu-shell .tagify.tagify--focus,
    .mess-menu-shell .tagify:hover {
        border-color: #ced4da !important;
        box-shadow: none !important;
        outline: none !important;
    }
    .mess-menu-shell .tagify__input:focus { outline: none !important; box-shadow: none !important; }
    .mess-menu-shell input.js-meal-recipes { display: none !important; }
</style>
@endpush

@section('content')
<div class="container-fluid mess-menu-shell py-3">
    <x-breadcrum :title="$isEditing ? 'Edit Daily Menu' : ($isCopy ? 'Copy Daily Menu' : 'Add Daily Menu')" :showBack="false">
        
        <a class="btn btn-outline-success" href="{{ route('mess-menu.listing') }}"><i class="bi bi-list-ul me-1"></i>Menu listings</a>
    </x-breadcrum>
    @if($isCopy)
        <div class="alert alert-info"><i class="bi bi-copy me-1"></i>Recipes copied from the {{ \Illuminate\Support\Carbon::parse($copiedFromDate)->format('d M Y') }} menu. The date is set to today.</div>
    @endif
    @if($copyCourseInactive)
        <div class="alert alert-warning">The source course is not active. Select an active course before saving this copy.</div>
    @endif
    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-body p-4 p-lg-5">
            <p class="text-secondary mb-4">Choose a course and date, then add at least one recipe for every meal. New names are added to Recipe Master automatically.</p>
            @if($courses->isEmpty())
                <div class="alert alert-warning">No active courses were found.</div>
            @endif
            <form method="POST" action="{{ $isEditing ? route('mess-menu.update', $menu->pk) : route('mess-menu.store') }}" id="dailyMenuForm" novalidate>
                @csrf
                @if($isEditing) @method('PUT') @endif
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="course_master_pk" class="form-label fw-semibold">Course</label>
                        <select class="form-select form-select-lg" name="course_master_pk" id="course_master_pk" required>
                            <option value="">Select course</option>
                            @foreach($courses as $course)
                                <option value="{{ $course->pk }}" @selected(old('course_master_pk', $selectedCoursePk ?? '') == $course->pk)>{{ $course->course_name }}</option>
                            @endforeach
                        </select>
                         <div class="meal-validation-error text-danger small mt-1" id="course-error">@error('course_master_pk'){{ $message }}@enderror</div>
                    </div>
                    <div class="col-md-6">
                        <label for="menu_date" class="form-label fw-semibold">Menu date</label>
                        <input type="date" class="form-control form-control-lg" name="menu_date" id="menu_date" min="{{ $today }}" value="{{ old('menu_date', $menu->menu_date ?? $today) }}" required>
                         <div class="meal-validation-error text-danger small mt-1" id="menu-date-error">@error('menu_date'){{ $message }}@enderror</div>
                    </div>
                </div>
                <div class="row g-3">
                    @foreach($meals as $meal)
                        <div class="col-lg-6">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label for="recipes_{{ strtolower($meal) }}" class="form-label fw-semibold mb-0">{{ $meal }}</label>
                                <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0 js-clear-meal" aria-label="Clear all {{ strtolower($meal) }} recipes"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear</button>
                            </div>
                            <input id="recipes_{{ strtolower($meal) }}" class="js-meal-recipes" name="recipes[{{ $meal }}]" value="{{ old('recipes.'.$meal, $recipesByMeal[$meal] ?? '') }}" placeholder="Add {{ strtolower($meal) }} recipes">
                            <div class="meal-validation-error text-danger small mt-1" id="meal-error-{{ strtolower($meal) }}">@error('recipes.'.$meal){{ $message }}@enderror</div>
                        </div>
                    @endforeach
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4">
                    <a href="{{ route('mess-menu.recipes.index') }}" class="link-success"><i class="bi bi-journal-text me-1"></i>Manage Recipe Master</a>
                    <button class="btn btn-success btn-lg px-4" type="submit" id="saveDailyMenuButton" @disabled($courses->isEmpty())><i class="bi bi-check2-circle me-1"></i>{{ $isEditing ? 'Update daily menu' : ($isCopy ? 'Save copied menu' : 'Save daily menu') }}</button>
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
    document.querySelectorAll('.js-meal-recipes').forEach(function (input) {
        const tagify = new Tagify(input, { delimiters: ',', dropdown: { enabled: 1, maxItems: 25, closeOnSelect: false, highlightFirst: true } });
        let timer, controller;
        tagify.on('input', function (event) {
            const value = event.detail.value;
            clearTimeout(timer);
            if (controller) controller.abort();
            tagify.whitelist = [];
            tagify.loading(true).dropdown.hide();
            timer = setTimeout(function () {
                controller = new AbortController();
                fetch(@json(route('mess-menu.recipes.suggestions')) + '?q=' + encodeURIComponent(value), { headers: { 'Accept': 'application/json' }, signal: controller.signal })
                    .then(response => response.json())
                    .then(items => { tagify.whitelist = items; tagify.loading(false).dropdown.show(value); })
                    .catch(error => { if (error.name !== 'AbortError') tagify.loading(false); });
            }, 300);
        });
        input.closest('.col-lg-6').querySelector('.js-clear-meal').addEventListener('click', function () {
            // Drop any pending suggestion lookup so its list does not open after clearing
            clearTimeout(timer);
            if (controller) controller.abort();
            tagify.removeAllTags();
            tagify.input.set.call(tagify, ''); // text typed but not yet added as a recipe
            tagify.loading(false).dropdown.hide();
            input.closest('.col-lg-6').querySelector('.meal-validation-error').textContent = '';
            tagify.DOM.scope.classList.remove('border-danger');
        });
    });
    document.querySelectorAll('.js-meal-recipes').forEach(input => {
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
        document.querySelectorAll('.js-meal-recipes').forEach(input => {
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
            const inputs = Array.from(document.querySelectorAll('.js-meal-recipes'));
            if (checkMealSlots()) return false;
            inputs.forEach(input => {
                const tagify = input.__tagify;
                input.value = tagify.value.map(item => item.value.trim()).filter(Boolean).join(', ');
            });
            const button = document.getElementById('saveDailyMenuButton');
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>{{ $isEditing ? 'Updating menu…' : 'Saving menu…' }}';
            form.submit();
        }
    });
});
</script>
@endpush
