@extends('layouts/layoutMaster')

@section('title', 'API Key')

@use('Illuminate\Support\Str')

@php
    // URL halaman ini dengan query sekarang + override (null = hapus parameter)
    $url = function (array $override = []) {
        $query = array_filter(array_merge(request()->except('page'), $override), fn ($v) => $v !== null && $v !== '');
        return route('api_key.index', $query);
    };
    $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;

    $statusOptions = ['active' => 'Aktif', 'inactive' => 'Nonaktif'];
    $usageOptions = ['recent' => 'Dipakai 24 jam terakhir', 'idle' => 'Idle > 30 hari', 'never' => 'Belum pernah dipakai'];
    $platformOptions = ['web' => 'Web', 'mobile' => 'Mobile', 'flutter' => 'Flutter', 'desktop' => 'Desktop', 'backend' => 'Backend', 'localhost' => 'Localhost / LAN', 'unrestricted' => 'Tanpa batasan platform'];
    $restrictionOptions = ['ip' => 'Punya whitelist IP', 'route' => 'Punya whitelist endpoint', 'none' => 'Tanpa pembatasan sama sekali'];
    $sortOptions = ['latest' => 'Terbaru dibuat', 'last_used' => 'Terakhir dipakai', 'traffic' => 'Trafik 24 jam terbanyak', 'errors' => 'Error 24 jam terbanyak', 'note' => 'Catatan (A–Z)'];
    $platforms = ['allow_web' => ['Web', 'ti-world'], 'allow_mobile' => ['Mobile', 'ti-device-mobile'], 'allow_flutter' => ['Flutter', 'ti-brand-flutter'], 'allow_desktop' => ['Desktop', 'ti-device-desktop'], 'allow_backend' => ['Backend', 'ti-server']];

    $activeFilters = collect([
        'q' => $f['q'] !== '' ? 'Cari: ' . Str::limit($f['q'], 30) : null,
        'status' => $statusOptions[$f['status']] ?? null,
        'usage' => $usageOptions[$f['usage']] ?? null,
        'platform' => isset($platformOptions[$f['platform']]) ? 'Platform: ' . $platformOptions[$f['platform']] : null,
        'restriction' => $restrictionOptions[$f['restriction']] ?? null,
    ])->filter();

    // Kesehatan key berdasarkan error rate 24 jam
    $health = function ($key) use ($pct) {
        if (!$key->logs_24h) return ['Tidak ada trafik', 'secondary', 'ti-minus'];
        $rate = $pct($key->errors_24h, $key->logs_24h);
        return match (true) {
            $rate > 20 => ["Bermasalah · {$rate}% error", 'danger', 'ti-alert-octagon'],
            $rate >= 5 => ["Perhatian · {$rate}% error", 'warning', 'ti-alert-triangle'],
            default => ["Sehat · {$rate}% error", 'success', 'ti-heart-check'],
        };
    };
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
        .key-kpi .avatar-initial { width: 42px; height: 42px; display: flex; align-items: center; justify-content: center; }
        .key-table { table-layout: fixed; width: 100%; }
        .key-table th, .key-table td { padding-left: .75rem; padding-right: .75rem; }
        .key-table td { vertical-align: top; padding-top: .75rem; padding-bottom: .75rem; overflow-wrap: anywhere; }
        .spark { display: flex; align-items: flex-end; gap: 2px; height: 28px; width: 70px; flex-shrink: 0; }
        .spark span { flex: 1 1 0; border-radius: 2px 2px 0 0; background: var(--bs-primary); min-height: 2px; }
        .spark span.zero { opacity: .2; }
        .filter-link { text-decoration: none; color: inherit; }
        .filter-link:hover { text-decoration: underline dotted; color: var(--bs-primary); }
        .key-mask { letter-spacing: .5px; }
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
    </script>
@endsection

@section('content')
{{-- ===== HEADER ===== --}}
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4 mt-2">
    <div>
        <h4 class="mb-1"><i class="ti ti-key me-1"></i> API Key</h4>
        <div class="text-muted small">Kelola key akses API (header <code>X-API-KEY</code>), batasan platform/IP/endpoint, dan pantau trafiknya.</div>
    </div>
    @can('api_key-create')
        <a href="{{ route('api_key.create') }}" class="btn btn-primary"><i class="ti ti-plus me-1"></i> Tambah API Key</a>
    @endcan
</div>

{{-- ===== KPI ===== --}}
<div class="row g-3 mb-4">
    @foreach([
        ['Total Key', number_format($summary['total']), 'primary', 'ti-key', number_format($summary['active']) . ' aktif · ' . number_format($summary['inactive']) . ' nonaktif', null],
        ['Key Aktif', number_format($summary['active']), 'success', 'ti-circle-check', $pct($summary['active'], $summary['total']) . '% dari total', ['status' => 'active']],
        ['Dipakai 24 Jam', number_format($summary['recent']), 'info', 'ti-activity', 'key dengan aktivitas terbaru', ['usage' => 'recent']],
        ['Idle / Belum Dipakai', number_format($summary['idle']) . ' / ' . number_format($summary['never']), 'warning', 'ti-zzz', 'idle > 30 hari / belum pernah', ['usage' => 'idle']],
        ['Request 24 Jam', number_format($summary['requests_24h']), 'primary', 'ti-chart-bar', number_format($summary['ips_24h']) . ' IP unik', null],
        ['Error Rate 24 Jam', $summary['error_rate_24h'] . '%', $summary['error_rate_24h'] >= 20 ? 'danger' : ($summary['error_rate_24h'] >= 5 ? 'warning' : 'success'), 'ti-percentage', number_format($summary['errors_24h']) . ' request ≥ 400', ['sort' => 'errors']],
        ['Diblokir 24 Jam', number_format($summary['blocked_24h']), 'danger', 'ti-shield-x', 'ditolak 403 (IP/platform/endpoint)', null],
        ['Key Tersibuk 24 Jam', $summary['busiest'] ? number_format($summary['busiest']['hits']) . ' req' : '-', 'secondary', 'ti-flame', $summary['busiest'] ? ($summary['busiest']['key']?->note ?: 'tanpa catatan') : 'belum ada trafik', ['sort' => 'traffic']],
    ] as [$label, $value, $color, $icon, $sub, $link])
        <div class="col-6 col-md-4 col-xl-3">
            <div class="card h-100 key-kpi">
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

{{-- ===== FILTER ===== --}}
<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0"><i class="ti ti-filter me-1"></i> Filter &amp; Pencarian</h5></div>
    <div class="card-body">
        <form method="GET" action="{{ route('api_key.index') }}">
            <div class="row g-3">
                <div class="col-md-6 col-xl-4">
                    <label class="form-label" for="key-q">Cari</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="ti ti-search"></i></span>
                        <input type="text" id="key-q" name="q" class="form-control" value="{{ $f['q'] }}" placeholder="Catatan, UUID, atau awalan key">
                    </div>
                </div>
                <div class="col-md-3 col-xl-2">
                    <label class="form-label" for="key-status">Status</label>
                    <select id="key-status" name="status" class="form-select">
                        <option value="">Semua</option>
                        @foreach($statusOptions as $v => $l)<option value="{{ $v }}" @selected($f['status'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 col-xl-3">
                    <label class="form-label" for="key-usage">Pemakaian</label>
                    <select id="key-usage" name="usage" class="form-select">
                        <option value="">Semua</option>
                        @foreach($usageOptions as $v => $l)<option value="{{ $v }}" @selected($f['usage'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl-3">
                    <label class="form-label" for="key-platform">Platform diizinkan</label>
                    <select id="key-platform" name="platform" class="form-select">
                        <option value="">Semua</option>
                        @foreach($platformOptions as $v => $l)<option value="{{ $v }}" @selected($f['platform'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl-4">
                    <label class="form-label" for="key-restriction">Pembatasan</label>
                    <select id="key-restriction" name="restriction" class="form-select">
                        <option value="">Semua</option>
                        @foreach($restrictionOptions as $v => $l)<option value="{{ $v }}" @selected($f['restriction'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl-3">
                    <label class="form-label" for="key-sort">Urutkan</label>
                    <select id="key-sort" name="sort" class="form-select">
                        @foreach($sortOptions as $v => $l)<option value="{{ $v }}" @selected($f['sort'] === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl-2">
                    <label class="form-label" for="key-per-page">Per halaman</label>
                    <select id="key-per-page" name="per_page" class="form-select">
                        @foreach([10, 25, 50, 100] as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-8 col-xl-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-fill"><i class="ti ti-search me-1"></i> Cari</button>
                    <a href="{{ route('api_key.index') }}" class="btn btn-label-secondary" title="Reset semua filter"><i class="ti ti-x"></i></a>
                </div>
            </div>
        </form>

        <div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-3 border-top">
            @foreach($activeFilters as $key => $label)
                <a href="{{ $url([$key => null]) }}" class="badge bg-label-primary text-decoration-none" title="Hapus filter ini">{{ $label }} <i class="ti ti-x ti-xs"></i></a>
            @endforeach
            @if($activeFilters->isEmpty())<small class="text-muted">Tanpa filter</small>@endif
            <small class="text-muted ms-auto">{{ number_format($api_keys->total()) }} key cocok · urut: {{ $sortOptions[$f['sort']] ?? $sortOptions['latest'] }}</small>
        </div>
    </div>
</div>

{{-- ===== TABEL ===== --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0"><i class="ti ti-list-details me-1"></i> Daftar API Key</h5>
        @if($api_keys->total())
            <small class="text-muted">Menampilkan {{ number_format($api_keys->firstItem()) }}–{{ number_format($api_keys->lastItem()) }} dari {{ number_format($api_keys->total()) }} · statistik trafik = 24 jam terakhir</small>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-hover key-table mb-0">
            <thead>
            <tr>
                <th style="width: 4%">No</th>
                <th style="width: 30%">API Key</th>
                <th style="width: 24%" class="d-none d-md-table-cell">Akses</th>
                <th style="width: 32%">Aktivitas</th>
                <th style="width: 10%" class="text-end">Aksi</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($api_keys as $api_key)
                @php
                    [$healthLabel, $healthColor, $healthIcon] = $health($api_key);
                    $spark = $sparklines[$api_key->id] ?? collect();
                    $sparkMax = max(1, $spark->max() ?? 0);
                    $anyPlatform = collect(array_keys($platforms))->contains(fn ($p) => $api_key->$p);
                    $ips = $api_key->allowed_ips ?? [];
                    $routes = $api_key->allowed_routes ?? [];
                    $idle = $api_key->last_used_at && $api_key->last_used_at->lt(now()->subDays(30));
                    $shortKey = substr($api_key->key, 0, 6) . '••••' . substr($api_key->key, -4);
                @endphp
                <tr class="{{ $api_key->is_active ? '' : 'opacity-75' }}">
                    <td class="text-muted">{{ $api_keys->firstItem() + $loop->index }}</td>

                    {{-- API Key + status --}}
                    <td>
                        <a href="{{ route('api_key.logs', $api_key->uuid) }}" class="fw-medium d-block text-body text-truncate" title="{{ $api_key->note ?: 'Tanpa catatan' }}">{{ $api_key->note ?: 'Tanpa catatan' }}</a>
                        <div class="d-flex align-items-center gap-1 mb-1">
                            <code class="key-mask small text-truncate">{{ $shortKey }}</code>
                            <button type="button" class="btn btn-sm btn-icon btn-text-secondary p-0 flex-shrink-0" data-copy="{{ $api_key->key }}" title="Salin API key lengkap"><i class="ti ti-copy ti-xs"></i></button>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @can('api_key-edit')
                                <form action="{{ route('api_key.toggle', $api_key->uuid) }}" method="post" class="m-0">
                                    @csrf
                                    @method('patch')
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" id="toggle-{{ $api_key->id }}" onchange="this.form.submit()" @checked($api_key->is_active)>
                                        <label class="form-check-label small" for="toggle-{{ $api_key->id }}">{{ $api_key->is_active ? 'Aktif' : 'Nonaktif' }}</label>
                                    </div>
                                </form>
                            @else
                                <span class="badge bg-label-{{ $api_key->is_active ? 'success' : 'secondary' }}">{{ $api_key->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            @endcan
                            <span class="badge bg-label-{{ $healthColor }}" title="Berdasarkan error rate 24 jam"><i class="ti {{ $healthIcon }} ti-xs me-1"></i>{{ $healthLabel }}</span>
                        </div>
                        <small class="text-muted d-block mt-1" title="UUID: {{ $api_key->uuid }}">Dibuat {{ $api_key->created_at?->format('d M Y') }}</small>
                    </td>

                    {{-- Akses --}}
                    <td class="d-none d-md-table-cell">
                        <div class="mb-1">
                            @if($anyPlatform)
                                @foreach($platforms as $field => [$label, $icon])
                                    @if($api_key->$field)<span class="badge bg-label-info me-1 mb-1" title="{{ $label }} diizinkan"><i class="ti {{ $icon }} ti-xs"></i> {{ $label }}</span>@endif
                                @endforeach
                            @else
                                <span class="badge bg-label-secondary me-1 mb-1">Semua platform</span>
                            @endif
                            @if($api_key->allow_localhost)<span class="badge bg-label-info mb-1"><i class="ti ti-home ti-xs"></i> LAN</span>@endif
                        </div>
                        <small class="d-block {{ count($ips) ? '' : 'text-muted' }}" title="{{ count($ips) ? implode("\n", $ips) : 'Semua IP diizinkan' }}">
                            <i class="ti ti-network ti-xs"></i> {{ count($ips) ? count($ips) . ' rule IP' : 'Semua IP' }}
                        </small>
                        <small class="d-block {{ count($routes) ? '' : 'text-muted' }}" title="{{ count($routes) ? implode("\n", $routes) : 'Semua endpoint diizinkan' }}">
                            <i class="ti ti-route ti-xs"></i> {{ count($routes) ? count($routes) . ' rule endpoint' : 'Semua endpoint' }}
                        </small>
                    </td>

                    {{-- Aktivitas: trafik 24 jam + sparkline 7 hari + terakhir dipakai --}}
                    <td>
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="min-width: 0">
                                <div><strong>{{ number_format($api_key->logs_24h) }}</strong> <small class="text-muted">req / 24 jam</small></div>
                                <small class="d-block text-muted">{{ number_format($api_key->ips_24h ?? 0) }} IP · total {{ number_format($api_key->logs_count) }}</small>
                            </div>
                            <div class="spark" title="7 hari terakhir ({{ number_format($spark->sum()) }} req)&#10;{{ $spark->map(fn ($h, $d) => \Carbon\Carbon::parse($d)->format('d/m') . ': ' . $h)->implode("\n") }}">
                                @foreach($spark as $hits)
                                    <span class="{{ $hits ? '' : 'zero' }}" style="height: {{ $hits ? max(8, $hits / $sparkMax * 100) : 8 }}%"></span>
                                @endforeach
                            </div>
                        </div>
                        @if($api_key->errors_24h || $api_key->blocked_24h)
                            <a href="{{ route('api_key.logs', ['uuid' => $api_key->uuid, 'filter' => '24h', 'status' => 'error']) }}" class="small text-danger d-block">
                                {{ number_format($api_key->errors_24h) }} error · {{ number_format($api_key->blocked_24h) }} diblokir
                            </a>
                        @endif
                        <small class="d-block mt-1">
                            <i class="ti ti-clock ti-xs text-muted"></i>
                            @if($api_key->last_used_at)
                                <span title="{{ $api_key->last_used_at->format('d M Y H:i:s') }}">Dipakai {{ $api_key->last_used_at->diffForHumans() }}</span>
                                @if($idle)<span class="badge bg-label-warning ms-1">Idle &gt; 30 hari</span>@endif
                            @else
                                <span class="badge bg-label-secondary">Belum pernah dipakai</span>
                            @endif
                        </small>
                    </td>

                    {{-- Aksi --}}
                    <td class="text-end">
                        <div class="d-inline-flex align-items-center gap-1">
                            <a href="{{ route('api_key.logs', $api_key->uuid) }}" class="btn btn-sm btn-icon btn-label-primary" title="Log & analitik"><i class="ti ti-chart-dots"></i></a>
                            @canany(['api_key-edit', 'api_key-delete'])
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-icon btn-text-secondary dropdown-toggle hide-arrow" data-bs-toggle="dropdown"><i class="ti ti-dots-vertical"></i></button>
                                    <div class="dropdown-menu dropdown-menu-end">
                                        <a class="dropdown-item" href="{{ route('api_key.logs', $api_key->uuid) }}"><i class="ti ti-chart-dots me-1"></i> Log &amp; analitik</a>
                                        @can('api_key-edit')
                                            <a class="dropdown-item" href="{{ route('api_key.edit', $api_key->uuid) }}"><i class="ti ti-pencil me-1"></i> Edit</a>
                                        @endcan
                                        @can('api_key-delete')
                                            <form action="{{ route('api_key.destroy', $api_key->uuid) }}" method="post">
                                                @csrf
                                                @method('delete')
                                                <button type="submit" class="dropdown-item text-danger" onclick="return confirm('Hapus API key \'{{ addslashes($api_key->note ?: $api_key->uuid) }}\'? Semua log-nya ikut terhapus dan aplikasi yang memakainya akan berhenti bisa mengakses API.')">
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
            @empty
                <tr>
                    <td colspan="5" class="text-center text-muted py-5">
                        <i class="ti ti-key-off ti-lg d-block mb-2"></i>
                        @if($activeFilters->isNotEmpty())
                            Tidak ada API key yang cocok dengan filter. <a href="{{ route('api_key.index') }}">Reset filter</a>
                        @else
                            Belum ada API key.
                            @can('api_key-create') <a href="{{ route('api_key.create') }}">Buat yang pertama</a>@endcan
                        @endif
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($api_keys->hasPages())
        <div class="card-footer d-flex justify-content-end">{{ $api_keys->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
