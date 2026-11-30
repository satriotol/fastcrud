<?php

namespace Satriotol\Fastcrud\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Satriotol\Fastcrud\Models\ApiKey;

class ApiKeyController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:api_key-index|api_key-create|api_key-edit|api_key-delete', ['only' => ['index', 'show']]);
        $this->middleware('permission:api_key-create', ['only' => ['create', 'store']]);
        $this->middleware('permission:api_key-edit', ['only' => ['edit', 'update', 'toggle']]);
        $this->middleware('permission:api_key-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $api_keys = ApiKey::latest()->paginate();
        $request->flash();
        return view('fastcrud::api_key.index', compact('api_keys'));
    }

    public function create()
    {
        return view('fastcrud::api_key.create');
    }

    public function store(Request $request)
    {
        $key = bin2hex(random_bytes(32));
        $data = $request->validate([
            'note' => 'nullable',
            'allow_web' => 'boolean',
            'allow_mobile' => 'boolean',
            'allow_flutter' => 'boolean',
            'allow_desktop' => 'boolean',
            'allow_backend' => 'boolean',
            'allow_localhost' => 'boolean',
            'allowed_routes_text' => 'nullable|string',
            'allowed_ips_text' => 'nullable|string',
        ]);

        foreach (['allow_web', 'allow_mobile', 'allow_flutter', 'allow_desktop', 'allow_backend', 'allow_localhost'] as $field) {
            $data[$field] = $request->boolean($field);
        }

        $routes = array_filter(array_map('trim', explode("\n", $request->input('allowed_routes_text', ''))));
        $data['allowed_routes'] = count($routes) ? array_values($routes) : null;
        unset($data['allowed_routes_text']);

        $ips = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $request->input('allowed_ips_text', ''))));
        $data['allowed_ips'] = count($ips) ? array_values($ips) : null;
        unset($data['allowed_ips_text']);

        $data['key'] = $key;
        $data['is_active'] = true;
        $data['note'] = $request->note ?? '';

        ApiKey::create($data);
        return redirect(route('api_key.index'))->with('success', 'ApiKey Berhasil Tersimpan');
    }

    public function edit($uuid)
    {
        $api_key = ApiKey::where('uuid', $uuid)->firstOrFail();
        return view('fastcrud::api_key.create', compact('api_key'));
    }

    public function update(Request $request, $uuid)
    {
        $api_key = ApiKey::where('uuid', $uuid)->firstOrFail();
        $data = $request->validate([
            'last_used_at' => 'nullable',
            'note' => 'nullable',
            'allow_web' => 'boolean',
            'allow_mobile' => 'boolean',
            'allow_flutter' => 'boolean',
            'allow_desktop' => 'boolean',
            'allow_backend' => 'boolean',
            'allow_localhost' => 'boolean',
            'allowed_routes_text' => 'nullable|string',
            'allowed_ips_text' => 'nullable|string',
        ]);

        foreach (['allow_web', 'allow_mobile', 'allow_flutter', 'allow_desktop', 'allow_backend', 'allow_localhost'] as $field) {
            $data[$field] = $request->boolean($field);
        }

        $routes = array_filter(array_map('trim', explode("\n", $request->input('allowed_routes_text', ''))));
        $data['allowed_routes'] = count($routes) ? array_values($routes) : null;
        unset($data['allowed_routes_text']);

        $ips = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $request->input('allowed_ips_text', ''))));
        $data['allowed_ips'] = count($ips) ? array_values($ips) : null;
        unset($data['allowed_ips_text']);

        // Handle boolean fields
        $data['is_active'] = $request->has('is_active');

        $api_key->update($data);
        return redirect(route('api_key.index'))->with('success', 'ApiKey Berhasil Terupdate');
    }

    public function logs(Request $request, $uuid)
    {
        $api_key = ApiKey::where('uuid', $uuid)->firstOrFail();

        $f = [
            'filter'   => $request->input('filter', 'all'), // all|24h|7d|30d|custom
            'from'     => $request->input('from'),
            'to'       => $request->input('to'),
            'ip'       => trim((string) $request->input('ip', '')),
            'endpoint' => trim((string) $request->input('endpoint', '')),
            'method'   => strtoupper(trim((string) $request->input('method', ''))),
            'status'   => trim((string) $request->input('status', '')),
            'client'   => trim((string) $request->input('client', '')),
            'ua'       => trim((string) $request->input('ua', '')),
        ];
        $perPage = in_array((int) $request->input('per_page'), [25, 50, 100, 200], true) ? (int) $request->input('per_page') : 50;
        $filter = $f['filter'];
        $exactIp = $f['ip'] !== '' && filter_var($f['ip'], FILTER_VALIDATE_IP) !== false;

        $scoped = $this->applyLogFilters($api_key->logs()->getQuery(), $f, $exactIp);

        if ($request->input('export') === 'csv') {
            return $this->exportLogsCsv($api_key, clone $scoped);
        }

        $total = (clone $scoped)->count();
        $agg = (clone $scoped)->selectRaw('
            sum(case when status_code between 200 and 299 then 1 else 0 end) as success,
            sum(case when status_code between 300 and 399 then 1 else 0 end) as redirect,
            sum(case when status_code between 400 and 499 then 1 else 0 end) as client_error,
            sum(case when status_code >= 500 then 1 else 0 end) as server_error,
            sum(case when status_code = 401 then 1 else 0 end) as unauthorized,
            sum(case when status_code = 403 then 1 else 0 end) as forbidden,
            sum(case when status_code = 404 then 1 else 0 end) as not_found,
            sum(case when status_code = 429 then 1 else 0 end) as throttled,
            count(distinct ip_address) as unique_ips,
            count(distinct endpoint) as unique_endpoints,
            min(created_at) as first_hit,
            max(created_at) as last_hit
        ')->first();

        $stats = [
            'total'            => $total,
            'success'          => (int) ($agg->success ?? 0),
            'redirect'         => (int) ($agg->redirect ?? 0),
            'client_error'     => (int) ($agg->client_error ?? 0),
            'server_error'     => (int) ($agg->server_error ?? 0),
            'unauthorized'     => (int) ($agg->unauthorized ?? 0),
            'forbidden'        => (int) ($agg->forbidden ?? 0),
            'not_found'        => (int) ($agg->not_found ?? 0),
            'throttled'        => (int) ($agg->throttled ?? 0),
            'unique_ips'       => (int) ($agg->unique_ips ?? 0),
            'unique_endpoints' => (int) ($agg->unique_endpoints ?? 0),
            'first_hit'        => $agg->first_hit ?? null,
            'last_hit'         => $agg->last_hit ?? null,
            'all_time_total'   => $api_key->logs()->count(),
            'all_time_last'    => $api_key->logs()->max('created_at'),
            'last_24h'         => $api_key->logs()->where('created_at', '>=', now()->subDay())->count(),
            'last_1h'          => $api_key->logs()->where('created_at', '>=', now()->subHour())->count(),
        ];
        $stats['error_rate'] = $total > 0 ? round(($stats['client_error'] + $stats['server_error']) / $total * 100, 1) : 0.0;
        $stats['success_rate'] = $total > 0 ? round($stats['success'] / $total * 100, 1) : 0.0;
        $activeDays = (int) ((clone $scoped)->selectRaw('count(distinct DATE(created_at)) as c')->value('c') ?: 1);
        $stats['active_days'] = $activeDays;
        $stats['avg_per_day'] = round($total / $activeDays, 1);

        $errorSum = 'sum(case when status_code >= 400 then 1 else 0 end)';

        $topEndpoints = (clone $scoped)
            ->selectRaw("endpoint, count(*) as hits, {$errorSum} as errors, count(distinct ip_address) as ips, max(created_at) as last_hit")
            ->groupBy('endpoint')->orderByDesc('hits')->limit(10)->get();

        $byMethod = (clone $scoped)->selectRaw('method, count(*) as hits')
            ->groupBy('method')->orderByDesc('hits')->get();

        $byClient = (clone $scoped)->selectRaw("coalesce(client_type,'unknown') as client_type, count(*) as hits")
            ->groupBy('client_type')->orderByDesc('hits')->get();

        $byStatus = (clone $scoped)->selectRaw('coalesce(status_code,0) as status_code, count(*) as hits')
            ->groupBy('status_code')->orderByDesc('hits')->get();

        $topIps = (clone $scoped)
            ->selectRaw("ip_address, count(*) as hits, {$errorSum} as errors, count(distinct endpoint) as endpoints, min(created_at) as first_hit, max(created_at) as last_hit")
            ->groupBy('ip_address')->orderByDesc('hits')->limit(15)->get()
            ->each(fn ($row) => $row->whitelisted = $api_key->allowsIp($row->ip_address));

        $topErrorEndpoints = (clone $scoped)->where('status_code', '>=', 400)
            ->selectRaw('endpoint, status_code, count(*) as hits, max(created_at) as last_hit')
            ->groupBy('endpoint', 'status_code')->orderByDesc('hits')->limit(8)->get();

        // Hit per hari (maks 30 hari terakhir yang aktif, urut lama→baru)
        $daily = (clone $scoped)
            ->selectRaw("DATE(created_at) as day, count(*) as hits, {$errorSum} as errors")
            ->groupBy(DB::raw('DATE(created_at)'))->orderByDesc('day')->limit(30)->get()->sortBy('day')->values();

        $hourExpr = $this->hourExpression();
        $hourlyRaw = (clone $scoped)->selectRaw("{$hourExpr} as h, count(*) as hits")
            ->groupBy(DB::raw($hourExpr))->pluck('hits', 'h');
        $hourly = collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => (int) ($hourlyRaw[$h] ?? $hourlyRaw[str_pad($h, 2, '0', STR_PAD_LEFT)] ?? 0)]);
        $stats['peak_hour'] = $hourly->max() > 0 ? $hourly->search($hourly->max()) : null;

        // Profil IP (ketika mencari IP lengkap)
        $ipProfile = null;
        if ($exactIp) {
            $ipBase = $api_key->logs()->where('ip_address', $f['ip']);
            $ipProfile = [
                'ip'          => $f['ip'],
                'whitelisted' => $api_key->allowsIp($f['ip']),
                'private'     => filter_var($f['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false,
                'version'     => filter_var($f['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 'IPv6' : 'IPv4',
                'total'       => (clone $ipBase)->count(),
                'errors'      => (clone $ipBase)->where('status_code', '>=', 400)->count(),
                'blocked'     => (clone $ipBase)->where('status_code', 403)->count(),
                'first_hit'   => (clone $ipBase)->min('created_at'),
                'last_hit'    => (clone $ipBase)->max('created_at'),
                'user_agents' => (clone $ipBase)->selectRaw('user_agent, client_type, count(*) as hits, max(created_at) as last_hit')
                    ->groupBy('user_agent', 'client_type')->orderByDesc('hits')->limit(10)->get(),
                'endpoints'   => (clone $ipBase)->selectRaw("endpoint, method, count(*) as hits, {$errorSum} as errors, max(created_at) as last_hit")
                    ->groupBy('endpoint', 'method')->orderByDesc('hits')->limit(10)->get(),
                'other_keys'  => \Satriotol\Fastcrud\Models\ApiKeyLog::where('ip_address', $f['ip'])
                    ->where('api_key_id', '!=', $api_key->id)->distinct()->count('api_key_id'),
            ];
        }

        $options = [
            'methods' => $api_key->logs()->select('method')->distinct()->orderBy('method')->pluck('method'),
            'clients' => $api_key->logs()->selectRaw("coalesce(client_type,'unknown') as client_type")->distinct()->pluck('client_type'),
        ];

        $logs = (clone $scoped)->latest()->latest('id')->paginate($perPage)->withQueryString();

        return view('fastcrud::api_key.logs', compact(
            'api_key', 'logs', 'filter', 'f', 'perPage', 'stats', 'ipProfile', 'options',
            'topEndpoints', 'topErrorEndpoints', 'byMethod', 'byClient', 'byStatus', 'topIps', 'daily', 'hourly'
        ));
    }

    protected function applyLogFilters($query, array $f, bool $exactIp)
    {
        match ($f['filter']) {
            '1h'  => $query->where('created_at', '>=', now()->subHour()),
            '24h' => $query->where('created_at', '>=', now()->subDay()),
            '7d'  => $query->where('created_at', '>=', now()->subDays(7)),
            '30d' => $query->where('created_at', '>=', now()->subDays(30)),
            default => null,
        };

        if ($f['filter'] === 'custom') {
            if ($f['from'] && strtotime($f['from'])) {
                $query->where('created_at', '>=', Carbon::parse($f['from'])->startOfDay());
            }
            if ($f['to'] && strtotime($f['to'])) {
                $query->where('created_at', '<=', Carbon::parse($f['to'])->endOfDay());
            }
        }

        if ($f['ip'] !== '') {
            $exactIp
                ? $query->where('ip_address', $f['ip'])
                : $query->where('ip_address', 'like', '%' . $this->escapeLike($f['ip']) . '%');
        }
        if ($f['endpoint'] !== '') {
            $query->where('endpoint', 'like', '%' . $this->escapeLike(ltrim($f['endpoint'], '/')) . '%');
        }
        if ($f['ua'] !== '') {
            $query->where('user_agent', 'like', '%' . $this->escapeLike($f['ua']) . '%');
        }
        if ($f['method'] !== '') {
            $query->where('method', $f['method']);
        }
        if ($f['client'] !== '') {
            $f['client'] === 'unknown'
                ? $query->where(fn ($q) => $q->whereNull('client_type')->orWhere('client_type', 'unknown'))
                : $query->where('client_type', $f['client']);
        }
        if ($f['status'] !== '') {
            if (preg_match('/^([1-5])xx$/i', $f['status'], $m)) {
                $query->whereBetween('status_code', [$m[1] * 100, $m[1] * 100 + 99]);
            } elseif ($f['status'] === 'error') {
                $query->where('status_code', '>=', 400);
            } elseif (ctype_digit($f['status'])) {
                $query->where('status_code', (int) $f['status']);
            }
        }

        return $query;
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    protected function hourExpression(): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql'  => 'CAST(EXTRACT(HOUR FROM created_at) AS INTEGER)',
            'sqlite' => "CAST(strftime('%H', created_at) AS INTEGER)",
            'sqlsrv' => 'DATEPART(HOUR, created_at)',
            default  => 'HOUR(created_at)',
        };
    }

    protected function exportLogsCsv(ApiKey $api_key, $query)
    {
        $filename = 'api-key-logs-' . Str::slug($api_key->note ?: $api_key->uuid) . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'waktu', 'method', 'endpoint', 'ip_address', 'client_type', 'status_code', 'user_agent']);
            // Cegah CSV/formula injection: user_agent & endpoint berasal dari requester
            $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
            foreach ($query->orderByDesc('id')->limit(50000)->cursor() as $row) {
                fputcsv($out, array_map($safe, [$row->id, (string) $row->created_at, $row->method, $row->endpoint, $row->ip_address, $row->client_type, $row->status_code, $row->user_agent]));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function toggle($uuid)
    {
        $api_key = ApiKey::where('uuid', $uuid)->firstOrFail();
        $api_key->update(['is_active' => !$api_key->is_active]);
        return back()->with('success', 'Status ApiKey Berhasil Diubah');
    }

    public function destroy($uuid)
    {
        $api_key = ApiKey::where('uuid', $uuid)->firstOrFail();
        $api_key->delete();
        return back()->with('success', 'ApiKey Berhasil Dihapus');
    }
}
