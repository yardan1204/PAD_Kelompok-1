<div>
    <label class="cs-form-label" for="building-name">
        Nama gedung <span class="cs-form-required" aria-hidden="true">*</span>
    </label>
    <input id="building-name" class="cs-form-control" name="name" type="text" required maxlength="100"
           value="{{ old('name', $building?->name) }}"
           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
    <x-field-error for="name" />
</div>
