@extends('layouts/layoutMaster')

@php
    $isEdit = isset($config);
    $currentType = old('type', $config->type ?? 'string');
    $keyMode = old('key_mode', $isEdit && $config->config_key ? 'manual' : 'auto');
    $keyValue = old('config_key', $config->config_key ?? '');
    $wasEncrypted = $isEdit && $config->is_encrypted;
    $encrypted = (bool) old('is_encrypted', $config->is_encrypted ?? false);

    // Nilai awal input value. Nilai terenkripsi tidak pernah dikirim ke browser.
    $initialValue = old('config_value');
    if ($initialValue === null && $isEdit && !$config->is_encrypted && !$config->isFileType()) {
        $initialValue = $config->config_value;
    }
    $existingFile = $isEdit && $config->isFileType() && $config->config_value
        ? ['type' => $config->type, 'url' => $config->asset_url, 'name' => basename($config->config_value)]
        : null;
@endphp

@section('title', ($isEdit ? 'Edit' : 'Tambah') . ' Config')

@section('vendor-style')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.css">
@endsection

@section('vendor-script')
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.js"></script>
@endsection

@section('page-style')
    <style>
        .type-card { cursor: pointer; border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .75rem; height: 100%; transition: border-color .15s, box-shadow .15s; }
        .type-card:hover { border-color: var(--bs-primary); }
        .type-input:checked + .type-card { border-color: var(--bs-primary); box-shadow: 0 0 0 1px var(--bs-primary); background: rgba(var(--bs-primary-rgb), .04); }
        .type-input:focus-visible + .type-card { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
        .type-card .avatar-initial { width: 34px; height: 34px; display: flex; align-items: center; justify-content: center; }
        .cfg-help { position: sticky; top: 90px; }
        .cfg-snippet { position: relative; }
        .cfg-snippet pre { margin: 0; padding: .6rem 2.5rem .6rem .75rem; background: var(--bs-light, #f5f5f9); border-radius: .375rem; white-space: pre-wrap; word-break: break-all; font-size: .8rem; }
        .cfg-snippet [data-copy] { position: absolute; top: .3rem; right: .3rem; }
        #config_key[readonly] { background-color: var(--bs-light, #f5f5f9); }
        .note-editor.note-frame { border-color: var(--bs-border-color); }
    </style>
@endsection

@section('page-script')
    <script>
        $(function () {
            const TYPE_META = @json($typeMeta);
            const FILE_TYPES = ['image', 'file'];
            const KEY_PATTERN = /^[a-z0-9]+([._-][a-z0-9]+)*$/;
            const GENERATE_URL = @json(route('config.generateKey'));
            const IGNORE_ID = @json($config->id ?? null);
            const ORIGINAL_KEY = @json($config->config_key ?? null);
            const WAS_ENCRYPTED = @json($wasEncrypted);
            const EXISTING_FILE = @json($existingFile);
            const ORIGINAL_TYPE = @json($config->type ?? null);

            const $desc = $('#description');
            const $key = $('#config_key');
            const $keyHint = $('#key_hint');
            const $encrypt = $('#is_encrypted');
            const valueCache = { [@json($currentType)]: @json($initialValue) };

            /* ---------- KEY ---------- */
            function slugify(text) {
                return (text || '').normalize('NFD').replace(/[̀-ͯ]/g, '')
                    .toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 180) || 'config';
            }

            let genTimer = null, genSeq = 0;
            function generateKey() {
                const desc = $desc.val().trim();
                $key.val(desc ? slugify(desc) : '');
                refreshKeyState();
                if (!desc) return;
                clearTimeout(genTimer);
                genTimer = setTimeout(() => {
                    const seq = ++genSeq;
                    $('#btn_generate i').addClass('ti-spin');
                    $.getJSON(GENERATE_URL, { description: desc, ignore: IGNORE_ID || '' })
                        .done(res => { if (seq === genSeq && keyMode() === 'auto') { $key.val(res.key); refreshKeyState(); } })
                        .always(() => $('#btn_generate i').removeClass('ti-spin'));
                }, 350);
            }

            function keyMode() { return $('input[name="key_mode"]:checked').val(); }

            function applyKeyModeUi() {
                const auto = keyMode() === 'auto';
                $key.prop('readonly', auto);
                $('#key_mode_help').text(auto
                    ? 'Key dibuat otomatis dari deskripsi dan dijamin unik. Ubah deskripsi untuk mengubah key.'
                    : 'Tulis key sendiri: huruf kecil, angka, dan pemisah . _ - (contoh: app.name, mail_from_address).');
            }

            function applyKeyMode() {
                applyKeyModeUi();
                if (keyMode() === 'auto') generateKey(); else { $key.trigger('focus'); refreshKeyState(); }
            }

            function refreshKeyState() {
                const v = $key.val().trim();
                let msg = '', cls = 'text-muted';
                if (keyMode() === 'manual' && v && !KEY_PATTERN.test(v)) {
                    msg = 'Format tidak valid: gunakan huruf kecil, angka, dan pemisah . _ - (tanpa spasi, tidak diawali/diakhiri pemisah).';
                    cls = 'text-danger';
                    $key.addClass('is-invalid');
                } else {
                    $key.removeClass('is-invalid');
                    if (ORIGINAL_KEY && v && v !== ORIGINAL_KEY) {
                        msg = 'Key berubah dari "' + ORIGINAL_KEY + '". Kode yang masih memakai key lama akan mendapat nilai default.';
                        cls = 'text-warning';
                    }
                }
                $keyHint.attr('class', 'small d-block mt-1 ' + cls).text(msg);
                renderSnippets();
            }

            $('input[name="key_mode"]').on('change', applyKeyMode);
            $('#btn_generate').on('click', function () {
                $('#key_mode_auto').prop('checked', true);
                applyKeyMode();
            });
            $desc.on('input', () => { if (keyMode() === 'auto') generateKey(); });
            $key.on('input', function () {
                if (keyMode() === 'manual') {
                    // Bantu: huruf besar & spasi langsung dirapikan.
                    const pos = this.selectionStart;
                    this.value = this.value.toLowerCase().replace(/\s+/g, '_');
                    this.setSelectionRange(pos, pos);
                }
                refreshKeyState();
            });

            /* ---------- VALUE ---------- */
            function currentType() { return $('input[name="type"]:checked').val(); }

            function destroySummernote() {
                const $ta = $('#config_value.summernote');
                if ($ta.length && $ta.next('.note-editor').length) {
                    valueCache.text = $ta.summernote('code');
                    $ta.summernote('destroy');
                }
            }

            function rememberValue() {
                const $v = $('#container_value [name="config_value"]');
                if (!$v.length || $v.attr('type') === 'file') return;
                const prev = $('#container_value').data('type');
                if (!prev || prev === 'text') return;
                valueCache[prev] = $v.attr('type') === 'radio' ? $v.filter(':checked').val() : $v.val();
            }

            function renderValueInput(type) {
                rememberValue();
                destroySummernote();
                const $c = $('#container_value').empty().data('type', type);
                const old = valueCache[type] ?? '';
                const keepSecret = WAS_ENCRYPTED && !FILE_TYPES.includes(type);
                const placeholder = keepSecret ? 'Kosongkan untuk mempertahankan nilai lama (terenkripsi)' : '';

                if (type === 'boolean') {
                    const $g = $('<div class="d-flex gap-2"></div>');
                    [['true', 'True', 'success', 'ti-toggle-right'], ['false', 'False', 'secondary', 'ti-toggle-left']].forEach(([v, l, c, i]) => {
                        const id = 'config_value_' + v;
                        $g.append($('<input type="radio" class="btn-check" name="config_value">').attr({ id, value: v }).prop('checked', old === v));
                        $g.append($('<label class="btn btn-outline-' + c + '">').attr('for', id).html('<i class="ti ' + i + ' me-1"></i>' + l));
                    });
                    $c.append($g);
                    if (keepSecret) $c.append('<small class="text-muted d-block mt-1">Tidak memilih = nilai lama dipertahankan.</small>');
                } else if (type === 'text') {
                    $c.append($('<textarea name="config_value" id="config_value" class="form-control summernote" rows="6">').val(old).attr('placeholder', placeholder));
                    $('#config_value').summernote({
                        height: 220,
                        placeholder: placeholder || 'Tulis konten...',
                        toolbar: [['style', ['bold', 'italic', 'underline']], ['para', ['ul', 'ol']], ['insert', ['link']], ['view', ['codeview']]],
                    });
                } else if (FILE_TYPES.includes(type)) {
                    const $in = $('<input type="file" name="config_value" id="config_value" class="form-control">');
                    if (type === 'image') $in.attr('accept', 'image/*');
                    const hasExisting = EXISTING_FILE && EXISTING_FILE.type === type;
                    $in.prop('required', !hasExisting);
                    $c.append($in).append('<small class="text-muted d-block mt-1">Maksimal 10 MB.' + (hasExisting ? ' Kosongkan untuk mempertahankan file saat ini.' : '') + '</small>');
                    const $preview = $('<div id="file_preview" class="mt-2"></div>');
                    if (hasExisting) {
                        if (type === 'image') $preview.append($('<img class="rounded border d-block" style="max-height:140px">').attr('src', EXISTING_FILE.url));
                        $preview.append($('<a target="_blank" rel="noopener" class="small d-inline-block mt-1">').attr('href', EXISTING_FILE.url).html('<i class="ti ti-file ti-xs me-1"></i>').append(document.createTextNode('File saat ini: ' + EXISTING_FILE.name)));
                    }
                    $c.append($preview);
                    $in.on('change', function () {
                        const f = this.files[0];
                        $preview.empty();
                        if (!f) return;
                        if (type === 'image' && f.type.startsWith('image/')) {
                            $preview.append($('<img class="rounded border d-block" style="max-height:140px">').attr('src', URL.createObjectURL(f)));
                        }
                        $preview.append($('<small class="text-muted d-block mt-1">').text(f.name + ' · ' + (f.size / 1024 / 1024).toFixed(2) + ' MB' + (f.size > 10485760 ? ' (melebihi 10 MB!)' : '')));
                    });
                } else {
                    const $in = $('<input name="config_value" id="config_value" class="form-control">').val(old).attr('placeholder', placeholder);
                    if (type === 'int') {
                        $in.attr({ type: 'number', step: 1, inputmode: 'numeric' }).on('keydown', e => { if (['e', 'E', '+', '.', ','].includes(e.key)) e.preventDefault(); });
                        if (!placeholder) $in.attr('placeholder', 'contoh: 25');
                    } else if (type === 'url') {
                        $in.attr('type', 'url');
                        if (!placeholder) $in.attr('placeholder', 'https://contoh.com/halaman');
                    } else {
                        // string: applyEncrypt() mengganti ke password saat enkripsi aktif.
                        $in.attr('type', 'text');
                        if (!placeholder) $in.attr('placeholder', 'Masukkan value');
                    }
                    $in.prop('required', !keepSecret);
                    $c.append($in);
                }
            }

            function applyType() {
                const type = currentType();
                const meta = TYPE_META[type] || {};
                const isFile = FILE_TYPES.includes(type);
                renderValueInput(type);

                // Enkripsi tidak berlaku untuk file.
                $encrypt.prop('disabled', isFile);
                if (isFile) $encrypt.prop('checked', false);
                $('#encrypt_file_note').toggleClass('d-none', !isFile);

                $('#help_type_icon').attr('class', 'avatar-initial rounded bg-label-' + meta.color).html('<i class="ti ' + meta.icon + '"></i>');
                $('#help_type_label').text(meta.label || type);
                $('#help_type_text').text(meta.help || '');
                $('#type_change_warning').toggleClass('d-none', !(ORIGINAL_TYPE && ORIGINAL_TYPE !== type));
                applyEncrypt();
            }

            function applyEncrypt() {
                const on = $encrypt.is(':checked');
                $('#encrypt_state').attr('class', 'badge bg-label-' + (on ? 'success' : 'secondary')).html(on ? '<i class="ti ti-lock ti-xs me-1"></i>Terenkripsi' : '<i class="ti ti-lock-open ti-xs me-1"></i>Plain text');
                $('#encrypt_off_warning').toggleClass('d-none', !(WAS_ENCRYPTED && !on && !$encrypt.prop('disabled')));
                const $in = $('#container_value input[name="config_value"]');
                if (currentType() === 'string' && $in.length) $in.attr('type', on ? 'password' : 'text');
                renderSnippets();
            }

            $('input[name="type"]').on('change', applyType);
            $encrypt.on('change', applyEncrypt);
            $(document).on('click', '#toggle_secret', function () {
                const $in = $('#container_value input[name="config_value"]');
                if (!$in.length || !['password', 'text'].includes($in.attr('type'))) return;
                $in.attr('type', $in.attr('type') === 'password' ? 'text' : 'password');
            });

            /* ---------- SNIPPETS ---------- */
            function renderSnippets() {
                const key = $key.val().trim() || 'nama_key';
                const enc = $encrypt.is(':checked');
                const isFile = FILE_TYPES.includes(currentType());
                const snippets = [
                    ['Baca nilai', "Config::getValue('" + key + "', 'default')" + (isFile ? '; // URL file' : ';')],
                    ['Blade', "{" + "{ \\Satriotol\\Fastcrud\\Models\\Config::getValue('" + key + "') }" + "}"],
                    ['Ubah dari kode', "Config::setValue('" + key + "', $nilai" + (enc ? ', encrypt: true' : '') + ');'],
                ];
                const $box = $('#snippets').empty();
                snippets.forEach(([label, code]) => {
                    $box.append($('<small class="text-muted d-block mb-1">').text(label));
                    const $s = $('<div class="cfg-snippet mb-2"><pre><code></code></pre></div>');
                    $s.find('code').text(code);
                    $s.append($('<button type="button" class="btn btn-sm btn-icon btn-text-secondary" title="Salin"><i class="ti ti-copy"></i></button>').attr('data-copy', code));
                    $box.append($s);
                });
            }

            $(document).on('click', '[data-copy]', function (e) {
                e.preventDefault();
                const icon = this.querySelector('i');
                navigator.clipboard.writeText(this.dataset.copy).then(() => {
                    if (!icon) return;
                    const old = icon.className;
                    icon.className = 'ti ti-check text-success';
                    setTimeout(() => icon.className = old, 1200);
                });
            });

            $('#config_form').on('submit', function (e) {
                // Editor kosong mengirim "<p><br></p>": kosongkan agar validasi/pertahankan-secret bekerja.
                const $ta = $('#config_value.summernote');
                if ($ta.length && $ta.next('.note-editor').length && $ta.summernote('isEmpty')) {
                    $ta.summernote('code', '');
                    $ta.val('');
                }
                if (keyMode() === 'manual' && !KEY_PATTERN.test($key.val().trim())) {
                    e.preventDefault();
                    refreshKeyState();
                    $key.addClass('is-invalid').trigger('focus');
                    if (!$key.val().trim()) $keyHint.attr('class', 'small d-block mt-1 text-danger').text('Key wajib diisi pada mode manual.');
                }
            });

            // init
            applyType();
            applyKeyModeUi();
            if (keyMode() === 'auto' && !$key.val()) generateKey(); else refreshKeyState();
        });
    </script>
@endsection

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4 mt-2">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ route('config.index') }}">Config</a></li>
                <li class="breadcrumb-item active">{{ $isEdit ? 'Edit' : 'Tambah' }}</li>
            </ol>
        </nav>
        <h4 class="mb-1"><i class="ti ti-adjustments me-1"></i> {{ $isEdit ? 'Edit Config' : 'Tambah Config' }}</h4>
        <div class="text-muted small">
            @if($isEdit)
                Mengubah <strong>{{ $config->description }}</strong>@if($config->config_key) (<code>{{ $config->config_key }}</code>)@endif.
            @else
                Simpan pengaturan aplikasi yang bisa dibaca dari kode lewat key-nya.
            @endif
        </div>
    </div>
    <a href="{{ route('config.index') }}" class="btn btn-label-secondary"><i class="ti ti-arrow-left me-1"></i> Kembali</a>
</div>

<form id="config_form" action="{{ $isEdit ? route('config.update', $config->uuid) : route('config.store') }}" method="POST" enctype="multipart/form-data" novalidate>
    @csrf
    @if($isEdit) @method('PUT') @endif

    <div class="row g-4">
        {{-- ===== FORM ===== --}}
        <div class="col-lg-8">
            @include('partials.errors')

            {{-- 1. Identitas --}}
            <div class="card mb-4">
                <div class="card-header"><h5 class="mb-0"><span class="badge bg-label-primary me-2">1</span>Identitas</h5></div>
                <div class="card-body">
                    <div class="mb-4">
                        <label class="form-label" for="description">Deskripsi <span class="text-danger">*</span></label>
                        <input type="text" id="description" name="description" maxlength="255" required
                            class="form-control @error('description') is-invalid @enderror"
                            value="{{ old('description', $config->description ?? '') }}" placeholder="contoh: Nama Aplikasi, Logo Header, Password SMTP">
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="text-muted">Label yang dilihat admin. Pada mode otomatis, key dibuat dari deskripsi ini.</small>
                    </div>

                    <div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <label class="form-label mb-0" for="config_key">Key <span class="text-danger">*</span></label>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Mode key">
                                <input type="radio" class="btn-check" name="key_mode" id="key_mode_auto" value="auto" @checked($keyMode === 'auto')>
                                <label class="btn btn-outline-primary" for="key_mode_auto"><i class="ti ti-wand me-1"></i> Generate otomatis</label>
                                <input type="radio" class="btn-check" name="key_mode" id="key_mode_manual" value="manual" @checked($keyMode === 'manual')>
                                <label class="btn btn-outline-primary" for="key_mode_manual"><i class="ti ti-pencil me-1"></i> Atur manual</label>
                            </div>
                        </div>
                        <div class="input-group has-validation">
                            <span class="input-group-text"><i class="ti ti-key"></i></span>
                            <input type="text" id="config_key" name="config_key" maxlength="191" autocomplete="off" spellcheck="false"
                                class="form-control font-monospace @error('config_key') is-invalid @enderror"
                                value="{{ $keyValue }}" placeholder="contoh: app.name">
                            <button type="button" class="btn btn-outline-secondary" id="btn_generate" title="Generate key unik dari deskripsi">
                                <i class="ti ti-refresh me-1"></i> Generate
                            </button>
                            @error('config_key')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <small class="text-muted d-block mt-1" id="key_mode_help"></small>
                        <small id="key_hint" class="small d-block mt-1"></small>
                    </div>
                </div>
            </div>

            {{-- 2. Tipe --}}
            <div class="card mb-4">
                <div class="card-header"><h5 class="mb-0"><span class="badge bg-label-primary me-2">2</span>Tipe Data</h5></div>
                <div class="card-body">
                    <div class="row g-2">
                        @foreach($typeMeta as $type => $m)
                            <div class="col-6 col-md-4 col-xl-3">
                                <input type="radio" class="btn-check type-input" name="type" id="type_{{ $type }}" value="{{ $type }}" @checked($currentType === $type)>
                                <label class="type-card d-block" for="type_{{ $type }}">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="avatar avatar-sm"><span class="avatar-initial rounded bg-label-{{ $m['color'] }}"><i class="ti {{ $m['icon'] }}"></i></span></span>
                                        <span class="fw-semibold">{{ $m['label'] }}</span>
                                    </div>
                                    <small class="text-muted d-block lh-sm">{{ \Illuminate\Support\Str::before($m['help'], '.') }}.</small>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('type')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
                    <div id="type_change_warning" class="alert alert-warning small mt-3 mb-0 d-none">
                        <i class="ti ti-alert-triangle me-1"></i> Tipe diubah dari <strong>{{ $isEdit ? ($typeMeta[$config->type]['label'] ?? $config->type) : '' }}</strong>. Pastikan kode yang memakai config ini siap menerima format baru.
                    </div>
                </div>
            </div>

            {{-- 3. Value --}}
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><span class="badge bg-label-primary me-2">3</span>Value</h5>
                    <span id="encrypt_state"></span>
                </div>
                <div class="card-body">
                    <div class="mb-1 d-flex justify-content-between align-items-center">
                        <label class="form-label mb-0" for="config_value">Value <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-sm btn-text-secondary" id="toggle_secret" title="Tampilkan/sembunyikan"><i class="ti ti-eye"></i></button>
                    </div>
                    <div id="container_value"></div>
                    @error('config_value')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    @if($wasEncrypted)
                        <div class="alert alert-info small mt-3 mb-0">
                            <i class="ti ti-lock me-1"></i> Nilai saat ini terenkripsi dan tidak ditampilkan. Kosongkan field value untuk mempertahankannya.
                        </div>
                    @endif

                    <hr class="my-4">

                    <div class="form-check form-switch mb-1">
                        <input type="hidden" name="is_encrypted" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_encrypted" name="is_encrypted" value="1" @checked($encrypted)>
                        <label class="form-check-label fw-semibold" for="is_encrypted"><i class="ti ti-lock me-1"></i> Enkripsi nilai</label>
                    </div>
                    <small class="text-muted d-block">
                        Untuk data rahasia (password SMTP, token API, secret). Nilai disimpan terenkripsi dengan <code>APP_KEY</code>,
                        disamarkan di daftar, tidak bisa diakses via URL getConfig, dan hanya terbaca lewat <code>Config::getValue()</code>.
                    </small>
                    <small id="encrypt_file_note" class="text-warning d-block mt-1 d-none">Tipe gambar/file tidak dapat dienkripsi.</small>
                    <small id="encrypt_off_warning" class="text-warning d-block mt-1 d-none">Enkripsi dimatikan: nilai akan disimpan sebagai teks biasa.</small>
                    @error('is_encrypted')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('config.index') }}" class="btn btn-label-secondary">Batal</a>
                <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Config' }}</button>
            </div>
        </div>

        {{-- ===== PANEL BANTUAN ===== --}}
        <div class="col-lg-4">
            <div class="cfg-help">
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="avatar avatar-sm"><span id="help_type_icon" class="avatar-initial rounded bg-label-primary"></span></span>
                            <h6 class="mb-0" id="help_type_label"></h6>
                        </div>
                        <p class="small text-muted mb-0" id="help_type_text"></p>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header pb-2"><h6 class="mb-0"><i class="ti ti-code me-1"></i> Cara pakai</h6></div>
                    <div class="card-body">
                        <div id="snippets"></div>
                        <small class="text-muted d-block mt-2">
                            <i class="ti ti-bolt ti-xs me-1"></i> Nilai di-cache permanen. Cache otomatis dibersihkan setiap config disimpan atau dihapus.
                        </small>
                    </div>
                </div>

                @if($isEdit)
                    <div class="card">
                        <div class="card-header pb-2"><h6 class="mb-0"><i class="ti ti-info-circle me-1"></i> Info</h6></div>
                        <div class="card-body small">
                            <dl class="row mb-0">
                                <dt class="col-5 text-muted fw-normal">UUID</dt>
                                <dd class="col-7"><code class="text-break">{{ $config->uuid }}</code></dd>
                                <dt class="col-5 text-muted fw-normal">Dibuat</dt>
                                <dd class="col-7">{{ $config->created_at?->format('d M Y H:i') }}</dd>
                                <dt class="col-5 text-muted fw-normal">Diubah</dt>
                                <dd class="col-7 mb-0">{{ $config->updated_at?->diffForHumans() }}</dd>
                            </dl>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</form>
@endsection
