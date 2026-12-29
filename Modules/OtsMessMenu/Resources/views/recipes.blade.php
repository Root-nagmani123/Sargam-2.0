@extends('admin.layouts.master')

@section('title', 'Recipe master')
@push('styles')
<style>
    .recipe-entry-row { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: var(--bs-body-bg); }
    .recipe-entry-grid { display: grid; grid-template-columns: 64px minmax(0, 1fr) minmax(0, 1fr) 44px; gap: 1rem; align-items: start; }
    .recipe-entry-grid > * { min-width: 0; }
    .recipe-entry-grid > :first-child, .recipe-entry-grid > :last-child { align-self: center; }
    .recipe-entry-preview { width: 58px; height: 58px; object-fit: cover; }
    .recipe-entry-placeholder { width: 58px; height: 58px; }
    @media (max-width: 767.98px) {
        .recipe-entry-grid { grid-template-columns: 48px minmax(0, 1fr) 40px; gap: .75rem; }
        .recipe-entry-image { grid-column: 2 / 4; }
        .recipe-entry-placeholder, .recipe-entry-preview { width: 44px; height: 44px; }
    }
</style>
@endpush
@section('content')
@php($formItems = old('items', [['name' => '']]))
<div class="container-fluid py-3">
    <x-breadcrum title="Recipe master" :showBack="false">
        <a href="{{ route('mess-menu.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Daily menu</a>
    </x-breadcrum>
    <x-session_message />
    @if($errors->any()) <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif

    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
                <div class="me-auto"><h2 class="h5 fw-bold mb-1">Add recipes</h2><p class="text-secondary small mb-0">Add up to five recipes at once. Each recipe can have its own image up to 500 KB.</p></div>
                <span class="badge bg-light text-dark border" id="recipeEntryCount">{{ count($formItems) }} / 5</span>
            </div>
            <form action="{{ route('mess-menu.recipes.store') }}" method="POST" enctype="multipart/form-data" id="recipeMasterForm" novalidate>
                @csrf
                <div id="recipeEntryRows" class="d-grid gap-3">
                    @foreach($formItems as $index => $item)
                        <div class="recipe-entry-row p-3" data-recipe-row>
                            <div class="recipe-entry-grid">
                                <span class="recipe-entry-placeholder rounded-3 bg-success-subtle text-success d-inline-flex align-items-center justify-content-center"><i class="bi bi-egg-fried fs-4"></i></span>
                                <div><label for="recipe-name-{{ $index }}" class="form-label fw-semibold">Recipe name</label><input class="form-control" id="recipe-name-{{ $index }}" name="items[{{ $index }}][name]" value="{{ $item['name'] ?? '' }}" maxlength="150" required placeholder="e.g. Vegetable pulao"></div>
                                <div class="recipe-entry-image"><label for="recipe-image-{{ $index }}" class="form-label fw-semibold">Recipe image <span class="text-secondary fw-normal">(optional)</span></label><input class="form-control" type="file" id="recipe-image-{{ $index }}" name="items[{{ $index }}][image]" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG or WebP · Max 500 KB</div></div>
                                <div><button type="button" class="btn btn-outline-danger js-remove-recipe" aria-label="Remove recipe"><i class="bi bi-trash"></i></button></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <template id="recipeEntryTemplate">
                    <div class="recipe-entry-row p-3" data-recipe-row>
                        <div class="recipe-entry-grid">
                            <span class="recipe-entry-placeholder rounded-3 bg-success-subtle text-success d-inline-flex align-items-center justify-content-center"><i class="bi bi-egg-fried fs-4"></i></span>
                            <div><label for="recipe-name-__INDEX__" class="form-label fw-semibold">Recipe name</label><input class="form-control" id="recipe-name-__INDEX__" name="items[__INDEX__][name]" maxlength="150" required placeholder="e.g. Vegetable pulao"></div>
                            <div class="recipe-entry-image"><label for="recipe-image-__INDEX__" class="form-label fw-semibold">Recipe image <span class="text-secondary fw-normal">(optional)</span></label><input class="form-control" type="file" id="recipe-image-__INDEX__" name="items[__INDEX__][image]" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG or WebP · Max 500 KB</div></div>
                            <div><button type="button" class="btn btn-outline-danger js-remove-recipe" aria-label="Remove recipe"><i class="bi bi-trash"></i></button></div>
                        </div>
                    </div>
                </template>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                    <button type="button" class="btn btn-outline-success" id="addRecipeRow"><i class="bi bi-plus-lg me-1"></i>Add another recipe</button>
                    <button class="btn btn-success px-4" type="submit" id="saveRecipesButton"><i class="bi bi-check2-circle me-1"></i>Save recipes</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-3"><div class="card-body p-3 p-md-4">
        <div class="d-flex align-items-center mb-3"><h2 class="h5 fw-bold mb-0">Saved recipes</h2><span class="badge text-bg-light border ms-2">{{ number_format($recipes->total()) }}</span></div>
        @if($recipes->isEmpty())
            <p class="text-secondary mb-0">No recipes have been added yet.</p>
        @else
            <div class="row g-3">
                @foreach($recipes as $recipe)
                    <div class="col-sm-6 col-xl-4"><div class="d-flex align-items-center gap-3 border rounded-3 p-3 h-100">
                        @if($recipe->image_url)
                            <img class="recipe-entry-preview rounded-3" src="{{  $recipe->image_url }}" alt="{{ $recipe->recipe_name }}" loading="lazy">
                        @else
                            <span class="recipe-entry-placeholder rounded-3 bg-light text-secondary d-inline-flex align-items-center justify-content-center"><i class="bi bi-egg fs-4"></i></span>
                        @endif
                        <div class="fw-semibold">{{ $recipe->recipe_name }}</div>
                    </div></div>
                @endforeach
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <small class="text-secondary">Showing {{ $recipes->firstItem() }}–{{ $recipes->lastItem() }} of {{ number_format($recipes->total()) }}</small>
                {{ $recipes->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div></div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('recipeMasterForm');
    const rows = document.getElementById('recipeEntryRows');
    const addButton = document.getElementById('addRecipeRow');
    let nextIndex = Math.max(-1, ...Array.from(rows.querySelectorAll('input[name$="[name]"]'), input => Number(input.name.match(/\d+/)[0]))) + 1;

    $.validator.addMethod('recipeImageUnder500Kb', function (value, element) {
        if (!element.files || !element.files.length) return true;
        const file = element.files[0];
        return file.size <= 512000 && (!file.type || /^image\//i.test(file.type));
    }, 'Choose an image no larger than 500 KB.');

    const validator = $('#recipeMasterForm').validate({
        ignore: ':hidden',
        errorElement: 'div',
        errorClass: 'invalid-feedback d-block',
        errorPlacement: function (error, element) { error.insertAfter(element); },
        submitHandler: function (submittedForm) {
            const button = document.getElementById('saveRecipesButton');
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Saving recipes…';
            submittedForm.submit();
        }
    });

    function addRules(row) {
        $(row).find('input[name$="[name]"]').rules('add', { required: true, maxlength: 150, messages: { required: 'Enter a recipe name.', maxlength: 'Recipe names can be up to 150 characters.' } });
        $(row).find('input[type="file"]').rules('add', { recipeImageUnder500Kb: true });
    }
    function refreshRows() {
        const recipeRows = rows.querySelectorAll('[data-recipe-row]');
        document.getElementById('recipeEntryCount').textContent = recipeRows.length + ' / 5';
        addButton.disabled = recipeRows.length >= 5;
        recipeRows.forEach(row => { row.querySelector('.js-remove-recipe').disabled = recipeRows.length <= 1; });
    }
    rows.querySelectorAll('[data-recipe-row]').forEach(addRules);
    refreshRows();

    addButton.addEventListener('click', function () {
        if (rows.querySelectorAll('[data-recipe-row]').length >= 5) return;
        const html = document.getElementById('recipeEntryTemplate').innerHTML.replaceAll('__INDEX__', String(nextIndex++));
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        const row = wrapper.firstElementChild;
        rows.appendChild(row);
        addRules(row);
        refreshRows();
        row.querySelector('input[name$="[name]"]').focus();
    });

    rows.addEventListener('click', function (event) {
        const removeButton = event.target.closest('.js-remove-recipe');
        if (!removeButton || removeButton.disabled) return;
        $(removeButton.closest('[data-recipe-row]')).find(':input').each(function () { validator.resetElements($(this)); });
        removeButton.closest('[data-recipe-row]').remove();
        refreshRows();
    });
});
</script>
@endpush
