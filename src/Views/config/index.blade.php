@extends('layouts/layoutMaster')

@section('title', 'Config')

@use('Illuminate\Support\Str')
@use('Illuminate\Support\Carbon')

@php
    // URL halaman ini dengan query sekarang + override (null = hapus parameter)
    $url = function (array $override = []) {
        $query = array_filter(array_merge(request()->except('page'), $override), fn ($v) => $v !== null && $v !== '');
        return route('config.index', $query);
    };

    $encryptedOptions = ['1' => 'Terenkripsi', '0' => 'Tidak terenkripsi'];
    $hasKeyOptions = ['1' => 'Punya key', '0' => 'Tanpa key'];
    $sortOptions = ['latest' => 'Terbaru dibuat', 'updated' => 'Terakhir diubah', 'key' => 'Key (A–Z)', 'description' => 'Deskripsi (A–Z)'];

    $activeFilters = collect([
        'q' => $f['q'] !== '' ? 'Cari: ' . Str::limit($f['q'], 30) : null,
        'type' => $f['type'] ? 'Tipe: ' . ($typeMeta[$f['type']]['label'] ?? $f['type']) : null,
        'encrypted' => $encryptedOptions[$f['encrypted']] ?? null,
        'has_key' => $hasKeyOptions[$f['has_key']] ?? null,
    ])->filter();

    $lastUpdated = $stats['last_updated'] ? Carbon::parse($stats['last_updated']) : null;
    $meta = fn ($type) => $typeMeta[$type] ?? ['label' => $type, 'icon' => 'ti-settings', 'color' => 'secondary', 'help' => ''];
@endphp

@section('vendor-style')
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/toastr/toastr.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/animate-css/animate.css') }}" />
@endsection

@section('vendor-script')
    <script src="{{ asset('assets/vendor/libs/toastr/toastr.js') }}"></script>
@endsection

@section('page-style')
    <style>
        .cfg-kpi .avatar-initial { width: 42px; height: 42px; display: flex; align-items: center; justify-content: center; }
        .cfg-table { table-layout: fixed; width: 100%; }
        .cfg-table th, .cfg-table td { padding-left: .75rem; padding-right: .75rem; }
        .cfg-table td { vertical-align: top; padding-top: .75rem; padding-bottom: .75rem; overflow-wrap: anywhere; }
        .cfg-thumb { width: 56px; height: 56px; object-fit: cover; border-radius: .375rem; border: 1px solid var(--bs-border-color); }
        .cfg-mask { letter-spacing: 2px; }
        .cfg-chip { text-decoration: none; }
        .cfg-chip.active { box-shadow: 0 0 0 2px var(--bs-primary) inset; }
        .filter-link { text-decoration: none; color: inherit; }
        .filter-link:hover { text-decoration: underline dotted; color: var(--bs-primary); }
        .cfg-snippet { position: relative; }
        .cfg-snippet pre { margin: 0; padding: .6rem 2.5rem .6rem .75rem; background: var(--bs-light, #f5f5f9); border-radius: .375rem; white-space: pre-wrap; word-break: break-all; font-size: .8rem; }
        .cfg-snippet [data-copy] { position: absolute; top: .3rem; right: .3rem; }
        .cfg-html-frame { width: 100%; min-height: 240px; border: 1px solid var(--bs-border-color); border-radius: .375rem; background: #fff; }
    </style>
@endsection

@section('page-script')
    @include('partials.success')
    <script>
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-copy]');
            if (!btn) return;
            e.preventDefault();
            navigator.clipboard.writeText(btn.dataset.copy).then(() => {
                const icon = btn.querySelector('i');
                if (!icon) return;
                const old = icon.className;
                icon.className = 'ti ti-check text-success';
                setTimeout(() => icon.className = old, 1200);
            });
        });
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
            if (window.bootstrap?.Tooltip) new bootstrap.Tooltip(el);
        });
    </script>
@endsection

@section('content')
{{-- ===== HEADER ===== --}}
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4 mt-2">
    <div>
        <h4 class="mb-1"><i class="ti ti-adjustments me-1"></i> Config</h4>
        <div class="text-muted small">
            Pengaturan aplikasi yang bisa diubah tanpa deploy. Baca dari kode dengan
            <code>Config::getValue('key')</code>; nilai di-cache dan cache dibersihkan otomatis setiap kali config disimpan/dihapus.
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @can('config-edit')
            <form action="{{ route('config.clearCache') }}" method="POST" class="d-inline"
                onsubmit="return confirm('Bersihkan cache config sekarang?')">
                @csrf
                <button class="btn btn-label-warning" type="submit"><i class="ti ti-refresh me-1"></i> Clear Cache</button>
            </form>
        @endcan
        @can('config-create')
            <a href="{{ route('config.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i> Tambah Config</a>
        @endcan
    </div>
</div>

{{-- ===== KPI ===== --}}
<div class="row g-3 mb-3">
    @foreach([
        ['Total Config', number_format($stats['total']), 'primary', 'ti-adjustments', $stats['by_type']->count() . ' tipe dipakai', null],
        ['Terenkripsi', number_format($stats['encrypted']), 'success', 'ti-lock', 'disimpan dengan APP_KEY', ['encrypted' => '1']],
        ['Tanpa Key', number_format($stats['without_key']), $stats['without_key'] > 0 ? 'warning' : 'secondary', 'ti-key-off', $stats['without_key'] > 0 ? 'tidak bisa dibaca via getValue()' : 'semua config punya key', ['has_key' => '0']],
        ['Diubah 7 Hari', number_format($stats['recent']), 'info', 'ti-history', $lastUpdated ? 'terakhir ' . $lastUpdated->diffForHumans() : 'belum ada perubahan', ['sort' => 'updated']],
    ] as [$label, $value, $color, $icon, $sub, $link])
        <div class="col-6 col-xl-3">
            <div class="card h-100 cfg-kpi">
                <div class="card-body d-flex align-items-start gap-3">
                    <div class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $color }}"><i class="ti {{ $icon }} ti-md"></i></span></div>
                    <div class="flex-grow-1" style="min-width: 0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <h4 class="mb-0 text-{{ $color }}">
                            @if($link)<a href="{{ $url($link) }}" class="filter-link">{{ $value }}</a>@else{{ $value }}@endif
                        </h4>
                        <small class="text-muted text-truncate d-block" title="{{ $sub }}">{{ $sub }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- ===== CHIP TIPE ===== --}}
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="{{ $url(['type' => null]) }}" class="badge rounded-pill bg-label-secondary cfg-chip py-2 px-3 {{ $f['type'] ? '' : 'active' }}">
        Semua tipe · {{ number_format($stats['total']) }}
    </a>
    @foreach($typeMeta as $type => $m)
        <a href="{{ $url(['type' => $f['type'] === $type ? null : $type]) }}"
            class="badge rounded-pill bg-label-{{ $m['color'] }} cfg-chip py-2 px-3 {{ $f['type'] === $type ? 'active' : '' }}"
            title="{{ $m['help'] }}">
            <i class="ti {{ $m['icon'] }} me-1"></i>{{ $m['label'] }} · {{ number_format($stats['by_type'][$type] ?? 0) }}
        </a>
    @endforeach
</div>

{{-- ===== FILTER ===== --}}
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="ti ti-filter me-1"></i> Filter &amp; Pencarian
            @if($activeFilters->count())<span class="badge bg-primary ms-1">{{ $activeFilters->count() }} aktif</span>@endif
        </h5>
        <button class="btn btn-sm btn-text-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#cfgFilter"
            aria-expanded="{{ $activeFilters->count() ? 'true' : 'false' }}"><i class="ti ti-chevron-down"></i></button>
    </div>
    <div id="cfgFilter" class="collapse {{ $activeFilters->count() || $f['sort'] !== 'latest' ? 'show' : '' }}">
        <div class="card-body">
            <form method="GET" action="{{ route('config.index') }}">
                <div class="row g-3">
                    <div class="col-md-6 col-xl-4">
                        <label class="form-label" for="cfg-q">Cari</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="ti ti-search"></i></span>
                            <input type="text" id="cfg-q" name="q" class="form-control" value="{{ $f['q'] }}" placeholder="Key, deskripsi, UUID, atau value">
                        </div>
                        <small class="text-muted">Value terenkripsi tidak ikut dicari.</small>
                    </div>
                    <div class="col-md-6 col-xl-2">
                        <label class="form-label" for="cfg-type">Tipe</label>
                        <select id="cfg-type" name="type" class="form-select">
                            <option value="">Semua</option>
                            @foreach($typeMeta as $type => $m)
                                <option value="{{ $type }}" @selected($f['type'] === $type)>{{ $m['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="cfg-enc">Enkripsi</label>
                        <select id="cfg-enc" name="encrypted" class="form-select">
                            <option value="">Semua</option>
                            @foreach($encryptedOptions as $v => $l)
                                <option value="{{ $v }}" @selected($f['encrypted'] === (string) $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="cfg-key">Key</label>
                        <select id="cfg-key" name="has_key" class="form-select">
                            <option value="">Semua</option>
                            @foreach($hasKeyOptions as $v => $l)
                                <option value="{{ $v }}" @selected($f['has_key'] === (string) $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 col-xl-2">
                        <label class="form-label" for="cfg-sort">Urutkan</label>
                        <select id="cfg-sort" name="sort" class="form-select">
                            @foreach($sortOptions as $v => $l)
                                <option value="{{ $v }}" @selected($f['sort'] === $v)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <a href="{{ route('config.index') }}" class="btn btn-label-secondary"><i class="ti ti-x me-1"></i> Reset</a>
                    <button class="btn btn-primary" type="submit"><i class="ti ti-search me-1"></i> Cari</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===== TABEL ===== --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="mb-0">Daftar Config</h5>
            <small class="text-muted">
                @if($configs->total())
                    Menampilkan {{ number_format($configs->firstItem()) }}–{{ number_format($configs->lastItem()) }} dari {{ number_format($configs->total()) }} config
                @else
                    Tidak ada config yang cocok
                @endif
            </small>
        </div>
        @if($activeFilters->count())
            <div class="d-flex flex-wrap gap-1">
                @foreach($activeFilters as $param => $label)
                    <a href="{{ $url([$param => null]) }}" class="badge bg-label-primary cfg-chip" title="Hapus filter">{{ $label }} <i class="ti ti-x ti-xs"></i></a>
                @endforeach
            </div>
        @endif
    </div>

    @if($configs->isEmpty())
        <div class="card-body text-center py-5">
            <span class="avatar avatar-xl mb-3"><span class="avatar-initial rounded-circle bg-label-secondary"><i class="ti ti-adjustments-off ti-lg"></i></span></span>
            @if($activeFilters->count())
                <h6 class="mb-1">Tidak ada config yang cocok dengan filter</h6>
                <p class="text-muted mb-3">Coba ubah kata kunci atau hapus beberapa filter.</p>
                <a href="{{ route('config.index') }}" class="btn btn-label-secondary">Reset filter</a>
            @else
                <h6 class="mb-1">Belum ada config</h6>
                <p class="text-muted mb-3">Simpan pengaturan seperti nama aplikasi, logo, atau kredensial SMTP di sini.</p>
                @can('config-create')
                    <a href="{{ route('config.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i> Tambah Config</a>
                @endcan
            @endif
        </div>
    @else
        <div class="table-responsive">
            <table class="table cfg-table mb-0">
                <thead>
                    <tr>
                        <th style="width: 5%">No</th>
                        <th style="width: 32%">Key &amp; Deskripsi</th>
                        <th style="width: 13%">Tipe</th>
                        <th style="width: 30%" class="d-none d-md-table-cell">Value</th>
                        <th style="width: 12%">Diubah</th>
                        <th style="width: 8%" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($configs as $config)
                        @php $m = $meta($config->type); @endphp
                        <tr>
                            <td class="text-muted">{{ $configs->firstItem() + $loop->index }}</td>
                            <td>
                                @if($config->config_key)
                                    <div class="d-flex align-items-center gap-1">
                                        <code class="fw-semibold">{{ $config->config_key }}</code>
                                        <button type="button" class="btn btn-sm btn-icon btn-text-secondary rounded-pill" style="width:24px;height:24px"
                                            data-copy="{{ $config->config_key }}" title="Salin key"><i class="ti ti-copy ti-xs"></i></button>
                                    </div>
                                @else
                                    <span class="badge bg-label-warning" title="Tambahkan key agar bisa dibaca dengan Config::getValue()"><i class="ti ti-key-off ti-xs me-1"></i>tanpa key</span>
                                @endif
                                <div class="mt-1">{{ $config->description }}</div>
                            </td>
                            <td>
                                <a href="{{ $url(['type' => $config->type]) }}" class="badge bg-label-{{ $m['color'] }} cfg-chip">
                                    <i class="ti {{ $m['icon'] }} ti-xs me-1"></i>{{ $m['label'] }}
                                </a>
                                @if($config->is_encrypted)
                                    <div class="mt-1"><span class="badge bg-label-success"><i class="ti ti-lock ti-xs me-1"></i>terenkripsi</span></div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell">
                                @include('fastcrud::config.partials.value-preview', ['config' => $config, 'full' => false])
                            </td>
                            <td>
                                <span data-bs-toggle="tooltip" title="{{ $config->updated_at?->format('d M Y H:i:s') }}">{{ $config->updated_at?->diffForHumans() ?? '-' }}</span>
                                <small class="text-muted d-block">dibuat {{ $config->created_at?->format('d M Y') }}</small>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex align-items-center">
                                    <button type="button" class="btn btn-sm btn-icon btn-text-primary rounded-pill" data-bs-toggle="modal"
                                        data-bs-target="#modalDetail{{ $config->id }}" title="Detail & cara pakai"><i class="ti ti-eye"></i></button>
                                    @canany(['config-edit', 'config-delete'])
                                        <div class="dropdown">
                                            <button type="button" class="btn btn-sm btn-icon btn-text-secondary rounded-pill dropdown-toggle hide-arrow" data-bs-toggle="dropdown"><i class="ti ti-dots-vertical"></i></button>
                                            <div class="dropdown-menu dropdown-menu-end">
                                                @can('config-edit')
                                                    <a class="dropdown-item" href="{{ route('config.edit', $config->uuid) }}"><i class="ti ti-pencil me-1"></i> Edit</a>
                                                @endcan
                                                @can('config-delete')
                                                    <form action="{{ route('config.destroy', $config->uuid) }}" method="post">
                                                        @csrf
                                                        @method('delete')
                                                        <button type="submit" class="dropdown-item text-danger"
                                                            data-confirm-label="{{ $config->config_key ?? $config->description }}"
                                                            onclick="return confirm('Hapus config ' + this.dataset.confirmLabel + '? Kode yang memakai key ini akan mendapat nilai default.')">
                                                            <i class="ti ti-trash me-1"></i> Hapus
                                                        </button>
                                                    </form>
                                                @endcan
                                            </div>
                                        </div>
                                    @endcanany
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($configs->hasPages())
            <div class="card-body border-top py-3">
                {{ $configs->links('pagination::bootstrap-5') }}
            </div>
        @endif
    @endif
</div>

{{-- ===== MODAL DETAIL ===== --}}
@foreach ($configs as $config)
    @php
        $m = $meta($config->type);
        $keyArg = $config->config_key ? "'" . $config->config_key . "'" : null;
    @endphp
    <div class="modal fade" id="modalDetail{{ $config->id }}" tabindex="-1" aria-labelledby="modalDetailLabel{{ $config->id }}" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="modalDetailLabel{{ $config->id }}">{{ $config->description }}</h5>
                        <div class="mt-1 d-flex flex-wrap gap-1">
                            <span class="badge bg-label-{{ $m['color'] }}"><i class="ti {{ $m['icon'] }} ti-xs me-1"></i>{{ $m['label'] }}</span>
                            @if($config->is_encrypted)<span class="badge bg-label-success"><i class="ti ti-lock ti-xs me-1"></i>terenkripsi</span>@endif
                            @if(!$config->config_key)<span class="badge bg-label-warning">tanpa key</span>@endif
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row small mb-3">
                        <dt class="col-sm-3 text-muted fw-normal">Key</dt>
                        <dd class="col-sm-9">@if($config->config_key)<code>{{ $config->config_key }}</code>@else<span class="text-muted">—</span>@endif</dd>
                        <dt class="col-sm-3 text-muted fw-normal">UUID</dt>
                        <dd class="col-sm-9"><code>{{ $config->uuid }}</code></dd>
                        <dt class="col-sm-3 text-muted fw-normal">Dibuat</dt>
                        <dd class="col-sm-9">{{ $config->created_at?->format('d M Y H:i') }}</dd>
                        <dt class="col-sm-3 text-muted fw-normal">Terakhir diubah</dt>
                        <dd class="col-sm-9">{{ $config->updated_at?->format('d M Y H:i') }} ({{ $config->updated_at?->diffForHumans() }})</dd>
                    </dl>

                    <h6 class="mb-2">Value</h6>
                    <div class="mb-4">
                        @include('fastcrud::config.partials.value-preview', ['config' => $config, 'full' => true])
                    </div>

                    <h6 class="mb-2">Cara pakai</h6>
                    @if($keyArg)
                        @php
                            $snippets = [
                                'PHP' => "use Satriotol\\Fastcrud\\Models\\Config;\n\n\$value = Config::getValue({$keyArg}, 'default');",
                                'Blade' => '{' . '{ \\Satriotol\\Fastcrud\\Models\\Config::getValue(' . $keyArg . ') }' . '}',
                                'Ubah dari kode' => "Config::setValue({$keyArg}, \$nilaiBaru" . ($config->is_encrypted ? ', encrypt: true' : '') . ');',
                            ];
                            if (!$config->is_encrypted) {
                                $snippets['URL (getConfig)'] = route('config.getConfig', $config->uuid);
                            }
                        @endphp
                        @foreach($snippets as $label => $code)
                            <small class="text-muted d-block mb-1">{{ $label }}</small>
                            <div class="cfg-snippet mb-2">
                                <pre><code>{{ $code }}</code></pre>
                                <button type="button" class="btn btn-sm btn-icon btn-text-secondary" data-copy="{{ $code }}" title="Salin"><i class="ti ti-copy"></i></button>
                            </div>
                        @endforeach
                        <small class="text-muted">
                            @if($config->isFileType())
                                Untuk tipe {{ strtolower($m['label']) }}, <code>getValue()</code> mengembalikan URL file.
                            @elseif($config->is_encrypted)
                                <code>getValue()</code> otomatis mendekripsi nilai. Endpoint getConfig/UUID menolak config terenkripsi (404).
                            @else
                                Nilai di-cache permanen; cache dibersihkan otomatis setiap config disimpan atau dihapus.
                            @endif
                        </small>
                    @else
                        <div class="alert alert-warning mb-0 small">
                            Config ini belum punya key sehingga tidak bisa dibaca dengan <code>Config::getValue()</code>.
                            @can('config-edit')<a href="{{ route('config.edit', $config->uuid) }}">Tambahkan key</a> (bisa digenerate otomatis).@endcan
                            @unless($config->is_encrypted)
                                <div class="mt-2">Sementara bisa diakses via <code>{{ route('config.getConfig', $config->uuid) }}</code></div>
                            @endunless
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    @can('config-edit')
                        <a href="{{ route('config.edit', $config->uuid) }}" class="btn btn-label-primary"><i class="ti ti-pencil me-1"></i> Edit</a>
                    @endcan
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endforeach
@endsection
