@extends('layouts/layoutMaster')

@section('title', ' ApiKey - Forms')

@section('vendor-style')
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/flatpickr/flatpickr.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/select2/select2.css') }}" />
@endsection

@section('vendor-script')
    <script src="{{ asset('assets/vendor/libs/select2/select2.js') }}"></script>
    <script src="https://cdn.ckeditor.com/4.17.0/full/ckeditor.js"></script>
@endsection

@section('page-script')
    <script src="{{ asset('assets/js/form-layouts.js') }}"></script>
    <script>
        $(document).ready(function() {
            CKEDITOR.replaceClass = 'ckeditor';
        });
    </script>
@endsection

@section('content')
    <h4 class="py-3 mb-4"><span class="text-muted fw-light">Forms/</span> ApiKey</h4>

    <!-- Basic Layout & Basic with Icons -->
    <div class="row">
        <!-- Basic Layout -->
        <div class="col-xxl">
            <div class="card mb-4">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h5 class="mb-0">ApiKey</h5>
                </div>
                <div class="card-body">
                    <form
                        action="@isset($api_key) {{ route('api_key.update', $api_key->uuid) }} @endisset @empty($api_key) {{ route('api_key.store') }} @endempty"
                        method="POST" enctype="multipart/form-data">
                        @csrf
                        @isset($api_key)
                            @method('PUT')
                        @endisset
                        <div class="row mb-3">
                            @include('partials.errors')
                        </div>
                        <div class="row mb-3">
                        <label class="col-sm-2 col-form-label" for="note">Catatan</label>
                            <div class="col-sm-10">
                                {{ html()->text('note', isset($api_key) ? $api_key->note : @old('note'))->class('form-control')->placeholder('Masukkan Catatan')->required(true) }}
                                @error('note')
                                    <small class="text-danger">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>

                        <div class="row mb-3">
                            <label class="col-sm-2 col-form-label">Platform Diizinkan</label>
                            <div class="col-sm-10">
                                @foreach(['allow_web'=>'Web','allow_mobile'=>'Mobile','allow_flutter'=>'Flutter','allow_desktop'=>'Desktop','allow_backend'=>'Backend','allow_localhost'=>'Localhost'] as $field => $label)
                                    <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" {{ isset($api_key) && $api_key->$field ? 'checked' : '' }}><label class="form-check-label">{{ $label }}</label></div>
                                @endforeach
                                <small class="text-muted d-block">Jika semua platform kosong, semua platform diizinkan.</small>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <label class="col-sm-2 col-form-label" for="allowed_routes">Whitelist Endpoint</label>
                            <div class="col-sm-10"><textarea name="allowed_routes_text" id="allowed_routes" class="form-control" rows="3" placeholder="Satu endpoint per baris, kosong = semua endpoint">{{ isset($api_key) ? implode("\n", $api_key->allowed_routes ?? []) : '' }}</textarea><small class="text-muted">Contoh: api/products atau api/orders/*</small></div>
                        </div>
                        <div class="row mb-3">
                            <label class="col-sm-2 col-form-label" for="allowed_ips">Whitelist IP</label>
                            <div class="col-sm-10"><textarea name="allowed_ips_text" id="allowed_ips" class="form-control" rows="3" placeholder="Pisahkan dengan koma atau baris baru, kosong = semua IP">{{ isset($api_key) ? implode("\n", $api_key->allowed_ips ?? []) : '' }}</textarea><small class="text-muted">Contoh: 203.0.113.5, 192.168.*, 10.0.0.0/8 — pisah dengan koma atau enter. Kosong = semua IP diizinkan.</small></div>
                        </div>
                                                    <div class="row mb-3">
                                                        <label class="col-sm-2 col-form-label" for="rate_limit_per_minute">Batas Request/Menit</label>
                                                        <div class="col-sm-10"><input type="number" min="0" max="1000000" name="rate_limit_per_minute" id="rate_limit_per_minute" class="form-control" value="{{ old('rate_limit_per_minute', $api_key->rate_limit_per_minute ?? '') }}" placeholder="0 atau kosong = tanpa batas"><small class="text-muted">Maksimal total request API key ini per menit (semua IP). Counter reset tiap pergantian menit. Lewat batas = HTTP 429.</small></div>
                                                    </div>
                        <div class="form-check mt-3">
                            {{ html()->checkbox('is_active', isset($api_key) ? $api_key->is_active : @old('is_active'))->class('form-check-input')->id('is_active') }}
                            <label class="form-check-label" for="is_active"> Aktif </label>
                        </div>
                        <div class="row justify-content-end text-end">
                            <div class="col-sm-10">
                                <a href="{{ route('api_key.index') }}" class="btn btn-warning">Kembali</a>
                                <button type="submit" class="btn btn-primary">Simpan</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
