<div>
    <label for="faculty-code" class="cs-form-label">Kode fakultas</label>
    <input id="faculty-code" name="code" class="cs-form-control" required maxlength="30"
           value="{{ old('code', $faculty?->code) }}"
           @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
    <x-field-error for="code" />
</div>

<div>
    <label for="faculty-name" class="cs-form-label">Nama fakultas</label>
    <input id="faculty-name" name="name" class="cs-form-control" required maxlength="150"
           value="{{ old('name', $faculty?->name) }}"
           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
    <x-field-error for="name" />
</div>
