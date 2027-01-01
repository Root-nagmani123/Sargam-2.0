@extends('admin.layouts.master')

@section('title', 'Recipe master')
@push('styles')
@include('otsmessmenu::partials.styles')
@endpush
@section('content')
@php($formItems = (array) old('items', [['name' => '']]))
<div class="container-fluid mess-menu-page">
    <x-breadcrum title="Recipe master" :showBack="false">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#recipeModal"><i class="bi bi-plus-lg" aria-hidden="true"></i>Add recipes</button>
    </x-breadcrum>
    <x-session_message />
    <div class="mb-3">@include('otsmessmenu::partials.tabs')</div>

    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" data-sargam-dt-ui="false">
                        <thead><tr><th style="width:6rem">S. No.</th><th>Recipe</th></tr></thead>
                        <tbody>
                            @forelse($recipes as $recipe)
                                <tr>
                                    <td>{{ $recipes->firstItem() + $loop->index }}</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-3">
                                            @if($recipe->image_url)
                                                <img class="mm-recipe-thumb" src="{{ $recipe->image_url }}" alt="" loading="lazy">
                                            @else
                                                <span class="mm-recipe-thumb"><i class="bi bi-egg" aria-hidden="true"></i></span>
                                            @endif
                                            <span>{{ $recipe->recipe_name }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="text-center py-4">No recipes have been added yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div class="programme-dt-pagination">{{ $recipes->onEachSide(1)->links('vendor.pagination.custom') }}</div>
                    <div class="ds-footer-count ms-lg-auto">Showing {{ $recipes->count() }} of {{ number_format($recipes->total()) }} items</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="recipeModal" tabindex="-1" aria-labelledby="recipeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content ds-modal" action="{{ route('mess-menu.recipes.store') }}" method="POST" enctype="multipart/form-data" id="recipeMasterForm" novalidate>
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="recipeModalLabel">Add recipes</h5>
                <span class="ds-status ms-2" id="recipeEntryCount">{{ count($formItems) }} / 5</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if($errors->any()) <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
                <p class="text-body-secondary small">Add up to five recipes at once. Each recipe can have its own image up to 500 KB.</p>
                <div id="recipeEntryRows" class="d-grid gap-3">
                    @foreach($formItems as $index => $item)
                        @include('otsmessmenu::partials.recipe-row', ['index' => $index, 'name' => $item['name'] ?? ''])
                    @endforeach
                </div>
                <template id="recipeEntryTemplate">@include('otsmessmenu::partials.recipe-row', ['index' => '__INDEX__', 'name' => ''])</template>
                <button type="button" class="btn btn-outline-primary rounded-1 mt-3" id="addRecipeRow"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add another recipe</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button class="btn ds-btn-submit" type="submit" id="saveRecipesButton">Save recipes</button>
            </div>
        </form>
    </div>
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
    @if($errors->any()) bootstrap.Modal.getOrCreateInstance(document.getElementById('recipeModal')).show(); @endif
});
</script>
@endpush
