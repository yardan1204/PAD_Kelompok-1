@extends('layouts.app')

@section('title', 'Ubah Gedung')
@section('inline_error_fields', 'name')

@section('page_header')
    <x-page-header eyebrow="Data master" title="Ubah Gedung" :crumb="__('Manajemen Gedung')" />
@endsection

@section('content')
    <section class="cs-container-narrow ml-0" aria-label="Form ubah gedung">
        <x-route-form route="buildings.update" :params="$building" class="cs-card cs-card-body space-y-4" data-cs-validate>
            @include('buildings.partials.form')
            <div class="cs-form-actions">
                <a href="{{ route('buildings.index') }}" class="cs-btn cs-btn-ghost">Batal</a>
                <button type="submit" class="cs-btn cs-btn-primary">Simpan</button>
            </div>
        </x-route-form>
    </section>
@endsection
