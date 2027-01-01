<div class="mm-recipe-row" data-recipe-row>
    <div>
        <label for="recipe-name-{{ $index }}" class="ds-form-label">Recipe name <span class="ds-req" aria-hidden="true">*</span></label>
        <input class="form-control ds-control" id="recipe-name-{{ $index }}" name="items[{{ $index }}][name]" value="{{ is_string($name) ? $name : '' }}" maxlength="150" required placeholder="e.g. Vegetable pulao">
    </div>
    <div>
        <label for="recipe-image-{{ $index }}" class="ds-form-label">Recipe image (optional)</label>
        <input class="form-control ds-control" type="file" id="recipe-image-{{ $index }}" name="items[{{ $index }}][image]" accept="image/jpeg,image/png,image/webp" aria-describedby="recipe-image-help-{{ $index }}">
        <div class="ds-form-help" id="recipe-image-help-{{ $index }}">JPG, PNG or WebP · Max 500 KB</div>
    </div>
    <button type="button" class="btn btn-outline-danger js-remove-recipe" aria-label="Remove recipe"><i class="bi bi-trash" aria-hidden="true"></i></button>
</div>
