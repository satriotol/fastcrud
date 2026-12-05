{{-- Preview value config. $full = true untuk modal detail. Semua output di-escape. --}}
@php
    $raw = $config->config_value;
    $empty = $raw === null || $raw === '';
@endphp

@if($config->is_encrypted)
    <span class="text-muted cfg-mask" title="Nilai terenkripsi, baca lewat Config::getValue()"><i class="ti ti-lock ti-xs me-1"></i>••••••••</span>
    @if($full)
        <small class="d-block text-muted mt-1">Nilai disimpan terenkripsi dan tidak ditampilkan di sini. Ganti nilainya lewat halaman edit.</small>
    @endif
@elseif($empty)
    <span class="text-muted fst-italic">kosong</span>
@elseif($config->type === 'image')
    <a href="{{ $config->asset_url }}" target="_blank" rel="noopener" class="d-inline-flex align-items-center gap-2 text-body">
        <img src="{{ $config->asset_url }}" alt="{{ $config->description }}" class="{{ $full ? 'img-fluid rounded border' : 'cfg-thumb' }}" @if($full) style="max-height: 320px" @endif loading="lazy">
        @unless($full)<small class="text-muted text-truncate">{{ basename($raw) }}</small>@endunless
    </a>
    @if($full)<small class="d-block text-muted mt-1">{{ $raw }}</small>@endif
@elseif($config->type === 'file')
    <a href="{{ $config->asset_url }}" target="_blank" rel="noopener" class="d-inline-flex align-items-center gap-1">
        <i class="ti ti-file-download"></i> {{ basename($raw) }}
    </a>
    @if($full)<small class="d-block text-muted mt-1">{{ $raw }}</small>@endif
@elseif($config->type === 'boolean')
    @php $on = filter_var($raw, FILTER_VALIDATE_BOOLEAN); @endphp
    <span class="badge bg-label-{{ $on ? 'success' : 'secondary' }}"><i class="ti {{ $on ? 'ti-toggle-right' : 'ti-toggle-left' }} ti-xs me-1"></i>{{ $on ? 'True' : 'False' }}</span>
@elseif($config->type === 'url')
    <a href="{{ $raw }}" target="_blank" rel="noopener noreferrer" title="{{ $raw }}"><i class="ti ti-external-link ti-xs me-1"></i>{{ $full ? $raw : \Illuminate\Support\Str::limit($raw, 60) }}</a>
@elseif($config->type === 'int')
    <span class="fw-semibold font-monospace">{{ is_numeric($raw) ? number_format((float) $raw, 0, ',', '.') : $raw }}</span>
@elseif($config->type === 'text')
    @if($full)
        {{-- Dirender di iframe sandbox: HTML tampil apa adanya tanpa bisa menjalankan script. --}}
        <iframe class="cfg-html-frame" sandbox srcdoc="{{ $raw }}" title="Preview"></iframe>
    @else
        <span class="text-muted">{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br>', '</p>'], ' ', $raw)))), 110) ?: '(HTML tanpa teks)' }}</span>
    @endif
@else
    @if($full)
        <div class="p-2 bg-lighter rounded" style="white-space: pre-wrap">{{ $raw }}</div>
    @else
        <span>{{ \Illuminate\Support\Str::limit($raw, 110) }}</span>
    @endif
@endif
