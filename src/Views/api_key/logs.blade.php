@extends('layouts/layoutMaster')

@section('title', 'Log API Key - ' . ($api_key->note ?: $api_key->uuid))

@use('Carbon\Carbon')
@use('Satriotol\Fastcrud\Models\ApiKeyLog')

@php
    // URL halaman ini dengan query sekarang + override (null = hapus parameter)
    $url = function (array $override = []) use ($api_key) {
        $query = array_merge(request()->except('page', 'export'), $override);
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '');
        return route('api_key.logs', array_merge(['uuid' => $api_key->uuid], $query));
    };
    $dt = fn ($value) => $value ? Carbon::parse($value) : null;
    $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;

    $periods = ['1h' => '1 Jam', '24h' => '24 Jam', '7d' => '7 Hari', '30d' => '30 Hari', 'all' => 'Semua', 'custom' => 'Rentang Tanggal'];
    $statusOptions = [
        '2xx' => '2xx — Berhasil', '3xx' => '3xx — Redirect', '4xx' => '4xx — Client error', '5xx' => '5xx — Server error',
        'error' => 'Semua error (≥ 400)', '401' => '401 — Unauthorized', '403' => '403 — Forbidden / diblokir',
        '404' => '404 — Not Found', '422' => '422 — Validasi gagal', '429' => '429 — Rate limit', '500' => '500 — Server error',
    ];
    $clientIcons = ['web' => 'ti-world', 'mobile' => 'ti-device-mobile', 'flutter' => 'ti-brand-flutter', 'desktop' => 'ti-device-desktop', 'backend' => 'ti-server', 'unknown' => 'ti-help'];
    $methodColors = ['GET' => 'info', 'POST' => 'success', 'PUT' => 'warning', 'PATCH' => 'warning', 'DELETE' => 'danger', 'OPTIONS' => 'secondary', 'HEAD' => 'secondary'];

    $activeFilters = collect([
        'ip' => $f['ip'] !== '' ? 'IP: ' . $f['ip'] : null,
        'endpoint' => $f['endpoint'] !== '' ? 'Endpoint: ' . $f['endpoint'] : null,
        'method' => $f['method'] !== '' ? 'Method: ' . $f['method'] : null,
        'status' => $f['status'] !== '' ? 'Status: ' . ($statusOptions[$f['status']] ?? $f['status']) : null,
        'client' => $f['client'] !== '' ? 'Client: ' . $f['client'] : null,
        'ua' => $f['ua'] !== '' ? 'User-Agent: ' . \Illuminate\Support\Str::limit($f['ua'], 30) : null,
    ])->filter();

    $periodLabel = $filter === 'custom'
        ? (($f['from'] ?: '…') . ' s/d ' . ($f['to'] ?: '…'))
        : ($periods[$filter] ?? 'Semua');

    $maxDaily = max(1, (int) $daily->max('hits'));
    $maxHourly = max(1, (int) $hourly->max());
    $total = $stats['total'];

    $platforms = ['allow_web' => 'Web', 'allow_mobile' => 'Mobile', 'allow_flutter' => 'Flutter', 'allow_desktop' => 'Desktop', 'allow_backend' => 'Backend'];
    $anyPlatform = collect(array_keys($platforms))->contains(fn ($p) => $api_key->$p);
@endphp

@section('page-style')
    <style>
        .log-kpi .avatar-initial { width: 42px; height: 42px; display: flex; align-items: center; justify-content: center; }
        .log-bars { display: flex; align-items: flex-end; gap: 3px; height: 170px; }
        .log-bars .bar { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; justify-content: flex-end; height: 100%; text-align: center; }
        .log-bars .bar-stack { display: flex; flex-direction: column-reverse; border-radius: 4px 4px 0 0; overflow: hidden; min-height: 2px; }
        .log-bars .bar small { font-size: .65rem; line-height: 1.6; white-space: nowrap; overflow: hidden; }
        .log-bars .bar:hover .bar-stack { filter: brightness(1.15); }
        .status-strip { display: flex; height: 12px; border-radius: 6px; overflow: hidden; }
        .log-table td { vertical-align: middle; }
        .log-table .log-detail td { background: var(--bs-tertiary-bg, rgba(0,0,0,.02)); }
        .log-table .endpoint-cell { max-width: 320px; }
        .filter-link { text-decoration: none; color: inherit; }
        .filter-link:hover { text-decoration: underline dotted; color: var(--bs-primary); }
        tr.log-detail.collapsing { transition: none; }
        .ua-full { word-break: break-all; white-space: normal; }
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
                icon.className = 'ti ti-check';
                setTimeout(() => icon.className = old, 1200);
            });
        });
        document.addEventListener('DOMContentLoaded', function () {
            const period = document.getElementById('log-period');
            const range = document.getElementById('log-custom-range');
            if (period && range) {
                const sync = () => range.classList.toggle('d-none', period.value !== 'custom');
                period.addEventListener('change', sync);
                sync();
            }
        });
    </script>
@endsection

@section('content')
{{-- ===== HEADER ===== --}}
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ route('api_key.index') }}">API Key</a></li>
                <li class="breadcrumb-item active">Log &amp; Analitik</li>
            </ol>
        </nav>
        <h4 class="mb-1 d-flex align-items-center gap-2">
            <i class="ti ti-key"></i> {{ $api_key->note ?: 'API Key tanpa catatan' }}
            <span class="badge bg-label-{{ $api_key->is_active ? 'success' : 'danger' }}">{{ $api_key->is_active ? 'Aktif' : 'Nonaktif' }}</span>
        </h4>
        <div class="text-muted small">UUID: <code>{{ $api_key->uuid }}</code></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ $url(['export' => 'csv']) }}" class="btn btn-label-success" title="Export log sesuai filter aktif (maks. 50.000 baris)">
            <i class="ti ti-file-spreadsheet me-1"></i> Export CSV
        </a>
        <a href="{{ $url() }}" class="btn btn-label-primary" title="Muat ulang data"><i class="ti ti-refresh me-1"></i> Refresh</a>
        <a href="{{ route('api_key.edit', $api_key->uuid) }}" class="btn btn-label-secondary"><i class="ti ti-settings me-1"></i> Atur Key</a>
        <a href="{{ route('api_key.index') }}" class="btn btn-warning"><i class="ti ti-arrow-left me-1"></i> Kembali</a>
    </div>
</div>

{{-- ===== INFO KEY ===== --}}
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="ti ti-info-circle me-1"></i> Informasi API Key</h5>
        <small class="text-muted">Dibuat {{ $api_key->created_at?->format('d M Y H:i') }} · diperbarui {{ $api_key->updated_at?->diffForHumans() }}</small>
    </div>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-6">
                <small class="text-muted d-block mb-1">API Key</small>
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control font-monospace key-mask" value="{{ \Illuminate\Support\Str::mask($api_key->key, '•', 6, -6) }}" readonly>
                    <button class="btn btn-outline-secondary" type="button" data-copy="{{ $api_key->key }}" title="Salin API key"><i class="ti ti-copy"></i></button>
                </div>
                <small class="text-muted">Dikirim lewat header <code>X-API-KEY</code>.</small>
            </div>
            <div class="col-6 col-lg-2">
                <small class="text-muted d-block mb-1">Terakhir dipakai</small>
                @if($stats['all_time_last'])
                    <strong>{{ $dt($stats['all_time_last'])->diffForHumans() }}</strong>
                    <div class="small text-muted">{{ $dt($stats['all_time_last'])->format('d M Y H:i:s') }}</div>
                @else
                    <span class="text-muted">Belum pernah</span>
                @endif
            </div>
            <div class="col-6 col-lg-4">
                <small class="text-muted d-block mb-1">Aktivitas terkini (semua filter diabaikan)</small>
                <div class="d-flex gap-3">
                    <div><strong class="fs-5">{{ number_format($stats['last_1h']) }}</strong> <small class="text-muted">/ 1 jam</small></div>
                    <div><strong class="fs-5">{{ number_format($stats['last_24h']) }}</strong> <small class="text-muted">/ 24 jam</small></div>
                    <div><strong class="fs-5">{{ number_format($stats['all_time_total']) }}</strong> <small class="text-muted">total</small></div>
                </div>
            </div>
            <div class="col-lg-4">
                <small class="text-muted d-block mb-1">Platform diizinkan</small>
                @if(!$anyPlatform)
                    <span class="badge bg-label-secondary">Semua platform (belum dibatasi)</span>
                @else
                    @foreach($platforms as $field => $label)
                        <span class="badge bg-label-{{ $api_key->$field ? 'success' : 'secondary' }} me-1 mb-1">
                            <i class="ti ti-{{ $api_key->$field ? 'check' : 'x' }} ti-xs"></i> {{ $label }}
                        </span>
                    @endforeach
                @endif
                <span class="badge bg-label-{{ $api_key->allow_localhost ? 'success' : 'warning' }} mb-1">
                    <i class="ti ti-{{ $api_key->allow_localhost ? 'check' : 'x' }} ti-xs"></i> Localhost / LAN
                </span>
            </div>
            <div class="col-lg-4">
                <small class="text-muted d-block mb-1">Whitelist IP</small>
                @forelse($api_key->allowed_ips ?? [] as $rule)
                    <a href="{{ str_contains($rule, '*') || str_contains($rule, '/') ? '#' : $url(['ip' => $rule]) }}" class="badge bg-label-primary me-1 mb-1 font-monospace">{{ $rule }}</a>
                @empty
                    <span class="badge bg-label-secondary">Semua IP diizinkan</span>
                @endforelse
            </div>
            <div class="col-lg-4">
                <small class="text-muted d-block mb-1">Whitelist Endpoint</small>
                @forelse($api_key->allowed_routes ?? [] as $route)
                    <span class="badge bg-label-info me-1 mb-1 font-monospace">{{ $route }}</span>
                @empty
                    <span class="badge bg-label-secondary">Semua endpoint diizinkan</span>
                @endforelse
            </div>
        </div>
    </div>
</div>

{{-- ===== FILTER & PENCARIAN ===== --}}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0"><i class="ti ti-filter me-1"></i> Filter &amp; Pencarian</h5>
        <div class="btn-group btn-group-sm flex-wrap">
            @foreach(['1h' => '1 Jam', '24h' => '24 Jam', '7d' => '7 Hari', '30d' => '30 Hari', 'all' => 'Semua'] as $value => $label)
                <a href="{{ $url(['filter' => $value, 'from' => null, 'to' => null]) }}" class="btn btn-{{ $filter === $value ? 'primary' : 'outline-primary' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('api_key.logs', $api_key->uuid) }}">
            <div class="row g-3">
                <div class="col-md-6 col-xl-3">
                    <label class="form-label" for="log-ip">Cari IP Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="ti ti-network"></i></span>
                        <input type="text" id="log-ip" name="ip" class="form-control font-monospace" list="log-ip-list" value="{{ $f['ip'] }}" placeholder="mis. 103.12. atau 103.12.4.5" autocomplete="off">
                    </div>
                    <datalist id="log-ip-list">
                        @foreach($topIps as $row) @if($row->ip_address)<option value="{{ $row->ip_address }}">{{ number_format($row->hits) }} request</option>@endif @endforeach
                    </datalist>
                    <small class="text-muted">IP lengkap = cocok persis + profil IP; sebagian = pencarian mengandung.</small>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label class="form-label" for="log-endpoint">Endpoint</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="ti ti-route"></i></span>
                        <input type="text" id="log-endpoint" name="endpoint" class="form-control font-monospace" value="{{ $f['endpoint'] }}" placeholder="mis. api/berita">
                    </div>
                </div>
                <div class="col-md-4 col-xl-2">
                    <label class="form-label" for="log-method">Method</label>
                    <select id="log-method" name="method" class="form-select">
                        <option value="">Semua</option>
                        @foreach($options['methods'] as $m)<option value="{{ $m }}" @selected($f['method'] === $m)>{{ $m }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl-2">
                    <label class="form-label" for="log-status">Status</label>
                    <select id="log-status" name="status" class="form-select">
                        <option value="">Semua</option>
                        @foreach($statusOptions as $value => $label)<option value="{{ $value }}" @selected($f['status'] === (string) $value)>{{ $label }}</option>@endforeach
                        @if($f['status'] !== '' && !isset($statusOptions[$f['status']]))<option value="{{ $f['status'] }}" selected>{{ $f['status'] }}</option>@endif
                    </select>
                </div>
                <div class="col-md-4 col-xl-2">
                    <label class="form-label" for="log-client">Client</label>
                    <select id="log-client" name="client" class="form-select">
                        <option value="">Semua</option>
                        @foreach($options['clients'] as $c)<option value="{{ $c }}" @selected($f['client'] === $c)>{{ ucfirst($c) }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label class="form-label" for="log-ua">User-Agent mengandung</label>
                    <input type="text" id="log-ua" name="ua" class="form-control" value="{{ $f['ua'] }}" placeholder="mis. Dart, okhttp, Chrome">
                </div>
                <div class="col-md-6 col-xl-2">
                    <label class="form-label" for="log-period">Periode</label>
                    <select id="log-period" name="filter" class="form-select">
                        @foreach($periods as $value => $label)<option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-8 col-xl-4" id="log-custom-range">
                    <label class="form-label">Rentang tanggal</label>
                    <div class="input-group">
                        <input type="date" name="from" class="form-control" value="{{ $f['from'] }}">
                        <span class="input-group-text">s/d</span>
                        <input type="date" name="to" class="form-control" value="{{ $f['to'] }}">
                    </div>
                </div>
                <div class="col-md-4 col-xl-1">
                    <label class="form-label" for="log-per-page">Per hal.</label>
                    <select id="log-per-page" name="per_page" class="form-select">
                        @foreach([25, 50, 100, 200] as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>@endforeach
                    </select>
                </div>
                <div class="col-xl-2 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary flex-fill"><i class="ti ti-search me-1"></i> Cari</button>
                    <a href="{{ route('api_key.logs', $api_key->uuid) }}" class="btn btn-label-secondary" title="Reset semua filter"><i class="ti ti-x"></i></a>
                </div>
            </div>
        </form>

        <div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-3 border-top">
            <small class="text-muted me-1"><i class="ti ti-calendar"></i> Periode: <strong>{{ $periodLabel }}</strong></small>
            @foreach($activeFilters as $key => $label)
                <a href="{{ $url([$key => null]) }}" class="badge bg-label-primary text-decoration-none" title="Hapus filter ini">{{ $label }} <i class="ti ti-x ti-xs"></i></a>
            @endforeach
            @if($activeFilters->isEmpty())<small class="text-muted">· tanpa filter tambahan</small>@endif
            <small class="text-muted ms-auto">
                {{ number_format($total) }} request cocok
                @if($stats['first_hit']) · {{ $dt($stats['first_hit'])->format('d M Y H:i') }} — {{ $dt($stats['last_hit'])->format('d M Y H:i') }} @endif
            </small>
        </div>
    </div>
</div>

{{-- ===== PROFIL IP ===== --}}
@if($ipProfile)
<div class="card mb-4 border border-primary">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0">
            <i class="ti ti-user-search me-1"></i> Profil IP <code class="fs-5">{{ $ipProfile['ip'] }}</code>
            <button class="btn btn-sm btn-icon btn-text-secondary" data-copy="{{ $ipProfile['ip'] }}" title="Salin IP"><i class="ti ti-copy"></i></button>
        </h5>
        <div class="d-flex flex-wrap gap-1">
            <span class="badge bg-label-secondary">{{ $ipProfile['version'] }}</span>
            <span class="badge bg-label-{{ $ipProfile['private'] ? 'warning' : 'info' }}">{{ $ipProfile['private'] ? 'IP privat / lokal' : 'IP publik' }}</span>
            <span class="badge bg-label-{{ $ipProfile['whitelisted'] ? 'success' : 'danger' }}">
                {{ empty($api_key->allowed_ips) ? 'Whitelist tidak aktif' : ($ipProfile['whitelisted'] ? 'Masuk whitelist' : 'TIDAK masuk whitelist') }}
            </span>
            @if($ipProfile['other_keys'] > 0)
                <span class="badge bg-label-warning">Juga dipakai di {{ $ipProfile['other_keys'] }} API key lain</span>
            @endif
            @unless($ipProfile['private'])
                <a href="https://ipinfo.io/{{ $ipProfile['ip'] }}" target="_blank" rel="noopener noreferrer" class="badge bg-label-dark text-decoration-none"><i class="ti ti-external-link ti-xs"></i> Lookup ipinfo.io</a>
            @endunless
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3 mb-4">
            @foreach([
                ['Total request (semua waktu)', number_format($ipProfile['total']), 'primary'],
                ['Error (≥ 400)', number_format($ipProfile['errors']) . ' (' . $pct($ipProfile['errors'], $ipProfile['total']) . '%)', 'warning'],
                ['Diblokir (403)', number_format($ipProfile['blocked']), 'danger'],
                ['Pertama terlihat', $ipProfile['first_hit'] ? $dt($ipProfile['first_hit'])->format('d M Y H:i') : '-', 'secondary'],
                ['Terakhir terlihat', $ipProfile['last_hit'] ? $dt($ipProfile['last_hit'])->diffForHumans() : '-', 'success'],
            ] as [$label, $value, $color])
                <div class="col-6 col-md">
                    <div class="border rounded p-3 h-100 border-start border-3 border-{{ $color }}">
                        <small class="text-muted d-block">{{ $label }}</small><strong class="fs-5">{{ $value }}</strong>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="row g-4">
            <div class="col-lg-6">
                <h6 class="mb-2">Endpoint yang diakses IP ini</h6>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Endpoint</th><th class="text-end">Hit</th><th class="text-end">Error</th><th>Terakhir</th></tr></thead>
                        <tbody>
                        @forelse($ipProfile['endpoints'] as $row)
                            <tr>
                                <td><span class="badge bg-label-{{ $methodColors[$row->method] ?? 'secondary' }} me-1">{{ $row->method }}</span><a class="filter-link font-monospace small" href="{{ $url(['endpoint' => $row->endpoint]) }}">/{{ $row->endpoint }}</a></td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                                <td class="text-end {{ $row->errors ? 'text-danger' : 'text-muted' }}">{{ number_format($row->errors) }}</td>
                                <td class="small text-muted text-nowrap">{{ $dt($row->last_hit)?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">-</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-lg-6">
                <h6 class="mb-2">User-Agent / perangkat dari IP ini</h6>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Perangkat</th><th class="text-end">Hit</th><th>Terakhir</th></tr></thead>
                        <tbody>
                        @forelse($ipProfile['user_agents'] as $row)
                            @php $ua = ApiKeyLog::parseUserAgent($row->user_agent); @endphp
                            <tr>
                                <td>
                                    <i class="ti {{ $clientIcons[$row->client_type ?? 'unknown'] ?? 'ti-help' }} me-1"></i>
                                    <strong>{{ $ua['browser'] }}</strong> <span class="text-muted">· {{ $ua['os'] }} · {{ $row->client_type ?? 'unknown' }}</span>
                                    <div class="small text-muted ua-full font-monospace">{{ $row->user_agent ?: '(kosong)' }}</div>
                                </td>
                                <td class="text-end">{{ number_format($row->hits) }}</td>
                                <td class="small text-muted text-nowrap">{{ $dt($row->last_hit)?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">-</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ===== KPI ===== --}}
<div class="row g-3 mb-4">
    @foreach([
        ['Total Request', number_format($total), 'primary', 'ti-activity', number_format($stats['avg_per_day'], 1) . ' / hari aktif (' . $stats['active_days'] . ' hari)', null],
        ['Berhasil (2xx)', number_format($stats['success']), 'success', 'ti-circle-check', $stats['success_rate'] . '% dari total', '2xx'],
        ['Client Error (4xx)', number_format($stats['client_error']), 'warning', 'ti-alert-triangle', $pct($stats['client_error'], $total) . '% dari total', '4xx'],
        ['Server Error (5xx)', number_format($stats['server_error']), 'danger', 'ti-server-off', $pct($stats['server_error'], $total) . '% dari total', '5xx'],
        ['Diblokir (403)', number_format($stats['forbidden']), 'danger', 'ti-shield-x', 'IP / platform / endpoint ditolak', '403'],
        ['Error Rate', $stats['error_rate'] . '%', $stats['error_rate'] >= 20 ? 'danger' : ($stats['error_rate'] >= 5 ? 'warning' : 'success'), 'ti-percentage', 'Semua status ≥ 400', 'error'],
        ['IP Unik', number_format($stats['unique_ips']), 'info', 'ti-network', 'alamat IP berbeda', null],
        ['Endpoint Unik', number_format($stats['unique_endpoints']), 'secondary', 'ti-route', 'Jam tersibuk: ' . ($stats['peak_hour'] !== null ? str_pad($stats['peak_hour'], 2, '0', STR_PAD_LEFT) . ':00' : '-'), null],
    ] as [$label, $value, $color, $icon, $sub, $statusFilter])
        <div class="col-6 col-md-4 col-xl-3">
            <div class="card h-100 log-kpi">
                <div class="card-body d-flex align-items-start gap-3">
                    <div class="avatar flex-shrink-0"><span class="avatar-initial rounded bg-label-{{ $color }}"><i class="ti {{ $icon }} ti-md"></i></span></div>
                    <div class="flex-grow-1 min-w-0">
                        <small class="text-muted d-block">{{ $label }}</small>
                        <h4 class="mb-0 text-{{ $color }}">
                            @if($statusFilter)<a href="{{ $url(['status' => $statusFilter]) }}" class="filter-link">{{ $value }}</a>@else{{ $value }}@endif
                        </h4>
                        <small class="text-muted text-truncate d-block">{{ $sub }}</small>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- ===== KOMPOSISI STATUS ===== --}}
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <h6 class="mb-0">Komposisi Status Response</h6>
            <div class="d-flex flex-wrap gap-3 small">
                <span><i class="ti ti-point-filled text-success"></i> 2xx {{ $pct($stats['success'], $total) }}%</span>
                <span><i class="ti ti-point-filled text-info"></i> 3xx {{ $pct($stats['redirect'], $total) }}%</span>
                <span><i class="ti ti-point-filled text-warning"></i> 4xx {{ $pct($stats['client_error'], $total) }}%</span>
                <span><i class="ti ti-point-filled text-danger"></i> 5xx {{ $pct($stats['server_error'], $total) }}%</span>
            </div>
        </div>
        <div class="status-strip bg-label-secondary">
            @if($total > 0)
                <div class="bg-success" style="width: {{ $pct($stats['success'], $total) }}%" title="2xx: {{ number_format($stats['success']) }}"></div>
                <div class="bg-info" style="width: {{ $pct($stats['redirect'], $total) }}%" title="3xx: {{ number_format($stats['redirect']) }}"></div>
                <div class="bg-warning" style="width: {{ $pct($stats['client_error'], $total) }}%" title="4xx: {{ number_format($stats['client_error']) }}"></div>
                <div class="bg-danger" style="width: {{ $pct($stats['server_error'], $total) }}%" title="5xx: {{ number_format($stats['server_error']) }}"></div>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            @foreach([401 => ['unauthorized', 'Unauthorized'], 403 => ['forbidden', 'Forbidden'], 404 => ['not_found', 'Not Found'], 429 => ['throttled', 'Rate limited']] as $code => [$key, $label])
                <a href="{{ $url(['status' => (string) $code]) }}" class="badge bg-label-{{ $stats[$key] ? ApiKeyLog::statusColor($code) : 'secondary' }} text-decoration-none">
                    {{ $code }} {{ $label }}: {{ number_format($stats[$key]) }}
                </a>
            @endforeach
        </div>
    </div>
</div>

{{-- ===== GRAFIK ===== --}}
<div class="row">
    <div class="col-xl-7 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="ti ti-chart-bar me-1"></i> Request per Hari</h5>
                <div class="small d-flex gap-3">
                    <span><i class="ti ti-square-filled text-primary"></i> Berhasil</span>
                    <span><i class="ti ti-square-filled text-danger"></i> Error</span>
                </div>
            </div>
            <div class="card-body">
                @if($daily->isEmpty())
                    <p class="text-muted mb-0">Belum ada data pada filter ini.</p>
                @else
                    <div class="log-bars">
                        @foreach($daily as $item)
                            @php $ok = $item->hits - $item->errors; $h = max(2, $item->hits / $maxDaily * 140); @endphp
                            <div class="bar" title="{{ Carbon::parse($item->day)->translatedFormat('l, d M Y') }}&#10;Total: {{ number_format($item->hits) }}&#10;Error: {{ number_format($item->errors) }}">
                                <small class="text-muted">{{ $item->hits >= 1000 ? round($item->hits / 1000, 1) . 'k' : $item->hits }}</small>
                                <div class="bar-stack" style="height: {{ $h }}px">
                                    <div class="bg-primary" style="height: {{ $item->hits ? $ok / $item->hits * 100 : 0 }}%"></div>
                                    <div class="bg-danger" style="height: {{ $item->hits ? $item->errors / $item->hits * 100 : 0 }}%"></div>
                                </div>
                                <small class="text-muted">{{ Carbon::parse($item->day)->format('d/m') }}</small>
                            </div>
                        @endforeach
                    </div>
                    <small class="text-muted d-block mt-2">Maks. 30 hari aktif terakhir. Arahkan kursor ke batang untuk detail.</small>
                @endif
            </div>
        </div>
    </div>
    <div class="col-xl-5 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="ti ti-clock me-1"></i> Sebaran per Jam</h5>
                <small class="text-muted">{{ config('app.timezone') }}</small>
            </div>
            <div class="card-body">
                <div class="log-bars">
                    @foreach($hourly as $hour => $hits)
                        <div class="bar" title="{{ str_pad($hour, 2, '0', STR_PAD_LEFT) }}:00 – {{ str_pad($hour, 2, '0', STR_PAD_LEFT) }}:59&#10;{{ number_format($hits) }} request">
                            <div class="bar-stack {{ $hits === $hourly->max() && $hits > 0 ? 'bg-warning' : 'bg-info' }}" style="height: {{ $hits ? max(2, $hits / $maxHourly * 150) : 2 }}px; {{ $hits ? '' : 'opacity:.25' }}"></div>
                            <small class="text-muted">{{ $hour % 3 === 0 ? str_pad($hour, 2, '0', STR_PAD_LEFT) : '' }}</small>
                        </div>
                    @endforeach
                </div>
                <small class="text-muted d-block mt-2">
                    Jam tersibuk ditandai kuning
                    @if($stats['peak_hour'] !== null) ({{ str_pad($stats['peak_hour'], 2, '0', STR_PAD_LEFT) }}:00, {{ number_format($hourly->max()) }} request)@endif.
                </small>
            </div>
        </div>
    </div>
</div>

{{-- ===== TOP IP & DISTRIBUSI ===== --}}
<div class="row">
    <div class="col-xl-8 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="ti ti-network me-1"></i> IP Paling Aktif</h5>
                <small class="text-muted">Klik IP untuk melihat profil lengkap</small>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr><th>IP Address</th><th class="text-end">Request</th><th style="min-width: 140px">Porsi</th><th class="text-end">Error</th><th class="text-end">Endpoint</th><th>Pertama / Terakhir</th></tr>
                    </thead>
                    <tbody>
                    @forelse($topIps as $row)
                        @php $errPct = $pct($row->errors, $row->hits); @endphp
                        <tr class="{{ $f['ip'] === $row->ip_address ? 'table-primary' : '' }}">
                            <td class="text-nowrap">
                                @if($row->ip_address)
                                    <a href="{{ $url(['ip' => $row->ip_address]) }}" class="filter-link font-monospace fw-medium">{{ $row->ip_address }}</a>
                                    <button class="btn btn-sm btn-icon btn-text-secondary p-0 ms-1" data-copy="{{ $row->ip_address }}" title="Salin"><i class="ti ti-copy ti-xs"></i></button>
                                    @if(!empty($api_key->allowed_ips))
                                        <i class="ti ti-{{ $row->whitelisted ? 'shield-check text-success' : 'shield-x text-danger' }}" title="{{ $row->whitelisted ? 'Masuk whitelist' : 'Tidak masuk whitelist' }}"></i>
                                    @endif
                                @else
                                    <span class="text-muted">(tanpa IP)</span>
                                @endif
                            </td>
                            <td class="text-end fw-medium">{{ number_format($row->hits) }}</td>
                            <td>
                                <div class="progress" style="height: 6px" title="{{ $pct($row->hits, $total) }}% dari total">
                                    <div class="progress-bar" style="width: {{ $pct($row->hits, $total) }}%"></div>
                                </div>
                                <small class="text-muted">{{ $pct($row->hits, $total) }}%</small>
                            </td>
                            <td class="text-end"><span class="text-{{ $errPct >= 50 ? 'danger fw-bold' : ($row->errors ? 'warning' : 'muted') }}">{{ number_format($row->errors) }}</span> <small class="text-muted">({{ $errPct }}%)</small></td>
                            <td class="text-end">{{ number_format($row->endpoints) }}</td>
                            <td class="small text-nowrap">
                                <span class="text-muted">{{ $dt($row->first_hit)?->format('d M H:i') }}</span><br>
                                <span title="{{ $dt($row->last_hit)?->format('d M Y H:i:s') }}">{{ $dt($row->last_hit)?->diffForHumans() }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4 mb-4">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="ti ti-chart-pie me-1"></i> Distribusi</h5></div>
            <div class="card-body">
                <h6 class="mb-2">Client / Platform</h6>
                @forelse($byClient as $item)
                    <a href="{{ $url(['client' => $item->client_type]) }}" class="d-block filter-link mb-2">
                        <div class="d-flex justify-content-between small">
                            <span><i class="ti {{ $clientIcons[$item->client_type] ?? 'ti-help' }} me-1"></i>{{ ucfirst($item->client_type) }}</span>
                            <span>{{ number_format($item->hits) }} <span class="text-muted">({{ $pct($item->hits, $total) }}%)</span></span>
                        </div>
                        <div class="progress" style="height: 5px"><div class="progress-bar bg-info" style="width: {{ $pct($item->hits, $total) }}%"></div></div>
                    </a>
                @empty <p class="text-muted small">-</p> @endforelse

                <h6 class="mb-2 mt-4">HTTP Method</h6>
                @forelse($byMethod as $item)
                    <a href="{{ $url(['method' => $item->method]) }}" class="badge bg-label-{{ $methodColors[$item->method] ?? 'secondary' }} me-1 mb-2 text-decoration-none">
                        {{ $item->method }} · {{ number_format($item->hits) }} ({{ $pct($item->hits, $total) }}%)
                    </a>
                @empty <p class="text-muted small">-</p> @endforelse

                <h6 class="mb-2 mt-3">Status Code</h6>
                @forelse($byStatus as $item)
                    <a href="{{ $url(['status' => (string) $item->status_code]) }}" class="badge bg-label-{{ ApiKeyLog::statusColor($item->status_code) }} me-1 mb-2 text-decoration-none" title="{{ ApiKeyLog::statusHint($item->status_code) ?? ApiKeyLog::statusText($item->status_code) }}">
                        {{ $item->status_code }} {{ ApiKeyLog::statusText($item->status_code) }} · {{ number_format($item->hits) }}
                    </a>
                @empty <p class="text-muted small">-</p> @endforelse
            </div>
        </div>
    </div>
</div>

{{-- ===== ENDPOINT ===== --}}
<div class="row">
    <div class="col-xl-7 mb-4">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="ti ti-route me-1"></i> Endpoint Paling Sering Diakses</h5></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Endpoint</th><th class="text-end">Hit</th><th class="text-end">Error</th><th class="text-end">IP</th><th>Terakhir</th></tr></thead>
                    <tbody>
                    @forelse($topEndpoints as $row)
                        @php $errPct = $pct($row->errors, $row->hits); @endphp
                        <tr>
                            <td class="endpoint-cell">
                                <a href="{{ $url(['endpoint' => $row->endpoint]) }}" class="filter-link font-monospace small text-break">/{{ $row->endpoint }}</a>
                                <div class="progress mt-1" style="height: 4px">
                                    <div class="progress-bar bg-success" style="width: {{ $pct($row->hits - $row->errors, $topEndpoints->max('hits')) }}%"></div>
                                    <div class="progress-bar bg-danger" style="width: {{ $pct($row->errors, $topEndpoints->max('hits')) }}%"></div>
                                </div>
                            </td>
                            <td class="text-end fw-medium">{{ number_format($row->hits) }}</td>
                            <td class="text-end text-nowrap"><span class="text-{{ $errPct >= 50 ? 'danger fw-bold' : ($row->errors ? 'warning' : 'muted') }}">{{ $errPct }}%</span></td>
                            <td class="text-end">{{ number_format($row->ips) }}</td>
                            <td class="small text-muted text-nowrap" title="{{ $dt($row->last_hit)?->format('d M Y H:i:s') }}">{{ $dt($row->last_hit)?->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada data.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-5 mb-4">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="ti ti-bug me-1"></i> Error Terbanyak</h5></div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Endpoint</th><th>Status</th><th class="text-end">Hit</th></tr></thead>
                    <tbody>
                    @forelse($topErrorEndpoints as $row)
                        <tr>
                            <td class="endpoint-cell">
                                <a href="{{ $url(['endpoint' => $row->endpoint, 'status' => (string) $row->status_code]) }}" class="filter-link font-monospace small text-break">/{{ $row->endpoint }}</a>
                                <div class="small text-muted">{{ ApiKeyLog::statusHint($row->status_code) }} · {{ $dt($row->last_hit)?->diffForHumans() }}</div>
                            </td>
                            <td><span class="badge bg-label-{{ ApiKeyLog::statusColor($row->status_code) }}">{{ $row->status_code }}</span></td>
                            <td class="text-end fw-medium">{{ number_format($row->hits) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-success py-4"><i class="ti ti-mood-happy me-1"></i> Tidak ada error pada filter ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ===== TABEL LOG ===== --}}
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0"><i class="ti ti-list-details me-1"></i> Log Request</h5>
        <small class="text-muted">
            @if($logs->total())
                Menampilkan {{ number_format($logs->firstItem()) }}–{{ number_format($logs->lastItem()) }} dari {{ number_format($logs->total()) }} log · terbaru di atas · klik baris untuk detail
            @endif
        </small>
    </div>
    <div class="table-responsive">
        <table class="table table-hover log-table mb-0">
            <thead>
            <tr>
                <th style="width: 1%"></th>
                <th>Waktu</th>
                <th>Request</th>
                <th>IP Address</th>
                <th>Client / Perangkat</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($logs as $log)
                @php
                    $ua = ApiKeyLog::parseUserAgent($log->user_agent);
                    $client = $log->client_type ?: 'unknown';
                    $ipOk = $api_key->allowsIp($log->ip_address);
                @endphp
                <tr role="button" data-bs-toggle="collapse" data-bs-target="#log-{{ $log->id }}" aria-expanded="false" class="{{ $log->status_code >= 500 ? 'table-danger' : ($log->status_code == 403 ? 'table-warning' : '') }}">
                    <td><i class="ti ti-chevron-down text-muted"></i></td>
                    <td class="text-nowrap">
                        <div class="fw-medium">{{ $log->created_at?->format('d M Y') }}</div>
                        <small class="text-muted">{{ $log->created_at?->format('H:i:s') }} · {{ $log->created_at?->diffForHumans() }}</small>
                    </td>
                    <td class="endpoint-cell">
                        <span class="badge bg-label-{{ $methodColors[$log->method] ?? 'secondary' }} me-1">{{ $log->method }}</span>
                        <code class="text-break">/{{ $log->endpoint }}</code>
                    </td>
                    <td class="text-nowrap">
                        <a href="{{ $url(['ip' => $log->ip_address]) }}" class="filter-link font-monospace" onclick="event.stopPropagation()">{{ $log->ip_address ?? '-' }}</a>
                        @if(!empty($api_key->allowed_ips))
                            <i class="ti ti-{{ $ipOk ? 'shield-check text-success' : 'shield-x text-danger' }} ti-xs" title="{{ $ipOk ? 'Masuk whitelist' : 'Tidak masuk whitelist' }}"></i>
                        @endif
                    </td>
                    <td>
                        <div class="text-nowrap"><i class="ti {{ $clientIcons[$client] ?? 'ti-help' }} me-1"></i>{{ ucfirst($client) }}</div>
                        <small class="text-muted text-nowrap">{{ $ua['browser'] }} · {{ $ua['os'] }}</small>
                    </td>
                    <td class="text-nowrap">
                        <span class="badge bg-{{ ApiKeyLog::statusColor($log->status_code) }}">{{ $log->status_code ?? '-' }}</span>
                        <small class="text-muted ms-1">{{ ApiKeyLog::statusText($log->status_code) }}</small>
                    </td>
                </tr>
                <tr class="collapse log-detail" id="log-{{ $log->id }}">
                    <td></td>
                    <td colspan="5">
                        <div class="row g-3 small py-2">
                            <div class="col-md-4">
                                <dl class="row mb-0">
                                    <dt class="col-5 text-muted fw-normal">Log ID</dt><dd class="col-7">#{{ $log->id }}</dd>
                                    <dt class="col-5 text-muted fw-normal">Waktu lengkap</dt><dd class="col-7">{{ $log->created_at?->translatedFormat('l, d F Y H:i:s') }}</dd>
                                    <dt class="col-5 text-muted fw-normal">Method</dt><dd class="col-7">{{ $log->method }}</dd>
                                    <dt class="col-5 text-muted fw-normal">URL</dt><dd class="col-7 text-break"><code>{{ url($log->endpoint) }}</code></dd>
                                </dl>
                            </div>
                            <div class="col-md-4">
                                <dl class="row mb-0">
                                    <dt class="col-5 text-muted fw-normal">Status</dt>
                                    <dd class="col-7">{{ $log->status_code }} {{ ApiKeyLog::statusText($log->status_code) }}</dd>
                                    <dt class="col-5 text-muted fw-normal">Keterangan</dt>
                                    <dd class="col-7">{{ ApiKeyLog::statusHint($log->status_code) ?? '-' }}</dd>
                                    <dt class="col-5 text-muted fw-normal">IP</dt>
                                    <dd class="col-7">
                                        <span class="font-monospace">{{ $log->ip_address ?? '-' }}</span>
                                        @if($log->ip_address)
                                            · {{ filter_var($log->ip_address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) ? 'publik' : 'privat/lokal' }}
                                            · {{ empty($api_key->allowed_ips) ? 'whitelist nonaktif' : ($ipOk ? 'masuk whitelist' : 'di luar whitelist') }}
                                        @endif
                                    </dd>
                                    <dt class="col-5 text-muted fw-normal">Perangkat</dt>
                                    <dd class="col-7">{{ $ua['browser'] }} · {{ $ua['os'] }} · {{ $ua['device'] }} @if($ua['bot'])<span class="badge bg-label-warning">bot</span>@endif</dd>
                                </dl>
                            </div>
                            <div class="col-md-4">
                                <div class="text-muted mb-1">User-Agent</div>
                                <div class="font-monospace ua-full border rounded p-2 mb-2">{{ $log->user_agent ?: '(kosong)' }}</div>
                                <div class="d-flex flex-wrap gap-1">
                                    @if($log->ip_address)<a href="{{ $url(['ip' => $log->ip_address]) }}" class="btn btn-sm btn-label-primary"><i class="ti ti-filter ti-xs me-1"></i>Semua dari IP ini</a>@endif
                                    <a href="{{ $url(['endpoint' => $log->endpoint]) }}" class="btn btn-sm btn-label-info"><i class="ti ti-filter ti-xs me-1"></i>Endpoint ini</a>
                                    @if($log->user_agent)<button type="button" class="btn btn-sm btn-label-secondary" data-copy="{{ $log->user_agent }}"><i class="ti ti-copy ti-xs me-1"></i>Salin UA</button>@endif
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-5">
                        <i class="ti ti-database-off ti-lg d-block mb-2"></i>
                        Tidak ada log yang cocok dengan filter.
                        @if($activeFilters->isNotEmpty() || $filter !== 'all')
                            <a href="{{ route('api_key.logs', $api_key->uuid) }}">Reset filter</a>
                        @endif
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
        <div class="card-footer d-flex justify-content-end">{{ $logs->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
