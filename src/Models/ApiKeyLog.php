<?php

namespace Satriotol\Fastcrud\Models;

use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyLog extends Model
{
    protected $table = 'api_key_logs';
    protected $fillable = ['api_key_id', 'method', 'endpoint', 'ip_address', 'user_agent', 'client_type', 'status_code'];

    public function apiKey()
    {
        return $this->belongsTo(ApiKey::class);
    }

    /** Teks standar HTTP untuk status code (mis. 403 → Forbidden). */
    public static function statusText(?int $code): string
    {
        return Response::$statusTexts[$code] ?? 'Unknown';
    }

    /** Warna badge Bootstrap berdasarkan kelas status code. */
    public static function statusColor(?int $code): string
    {
        return match (true) {
            $code >= 500 => 'danger',
            $code >= 400 => 'warning',
            $code >= 300 => 'info',
            $code >= 200 => 'success',
            default => 'secondary',
        };
    }

    /** Penjelasan singkat (Bahasa Indonesia) untuk status yang umum di API. */
    public static function statusHint(?int $code): ?string
    {
        return match ((int) $code) {
            200 => 'Request berhasil',
            201 => 'Data berhasil dibuat',
            204 => 'Berhasil tanpa konten',
            301, 302 => 'Dialihkan ke URL lain',
            304 => 'Tidak berubah (cache)',
            400 => 'Request tidak valid',
            401 => 'Tidak terautentikasi',
            403 => 'Ditolak: IP / platform / endpoint tidak diizinkan, atau tidak punya akses',
            404 => 'Endpoint / data tidak ditemukan',
            405 => 'Method tidak diizinkan',
            419 => 'Sesi / CSRF kedaluwarsa',
            422 => 'Validasi gagal',
            429 => 'Terlalu banyak request (rate limit)',
            500 => 'Error internal server',
            502, 503, 504 => 'Server / upstream tidak tersedia',
            default => null,
        };
    }

    /**
     * Ringkasan User-Agent sederhana: ['browser' => ..., 'os' => ..., 'device' => ..., 'bot' => bool].
     * Sengaja tanpa dependency; cukup untuk gambaran cepat di halaman log.
     */
    public static function parseUserAgent(?string $ua): array
    {
        $ua = (string) $ua;
        if ($ua === '') {
            return ['browser' => 'Tanpa User-Agent', 'os' => '-', 'device' => 'unknown', 'bot' => false];
        }

        $browser = 'Lainnya';
        foreach ([
            '/Dart\/([\d.]+)/i' => 'Dart',
            '/okhttp\/([\d.]+)/i' => 'OkHttp',
            '/PostmanRuntime\/([\d.]+)/i' => 'Postman',
            '/insomnia\/([\d.]+)/i' => 'Insomnia',
            '/curl\/([\d.]+)/i' => 'cURL',
            '/Wget\/([\d.]+)/i' => 'Wget',
            '/GuzzleHttp\/([\d.]+)/i' => 'Guzzle',
            '/axios\/([\d.]+)/i' => 'Axios',
            '/node-fetch\/?([\d.]*)/i' => 'node-fetch',
            '/Go-http-client\/([\d.]+)/i' => 'Go HTTP',
            '/python-requests\/([\d.]+)/i' => 'Python Requests',
            '/Python[- \/]?([\w.]*)/i' => 'Python',
            '/Java\/([\d.]+)/i' => 'Java',
            '/Electron\/([\d.]+)/i' => 'Electron',
            '/Edg[eA]?\/([\d.]+)/' => 'Edge',
            '/OPR\/([\d.]+)/' => 'Opera',
            '/SamsungBrowser\/([\d.]+)/' => 'Samsung Internet',
            '/Firefox\/([\d.]+)/' => 'Firefox',
            '/Chrome\/([\d.]+)/' => 'Chrome',
            '/Version\/([\d.]+).*Safari/' => 'Safari',
        ] as $pattern => $name) {
            if (preg_match($pattern, $ua, $m)) {
                $version = isset($m[1]) && $m[1] !== '' ? ' ' . implode('.', array_slice(explode('.', $m[1]), 0, 2)) : '';
                $browser = $name . $version;
                break;
            }
        }

        $os = match (true) {
            (bool) preg_match('/Windows NT 10/i', $ua) => 'Windows 10/11',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Android ?([\d.]+)?/i', $ua, $m) => 'Android' . (!empty($m[1]) ? ' ' . $m[1] : ''),
            (bool) preg_match('/(iPhone|iPad).*OS ([\d_]+)/i', $ua, $m) => $m[1] . ' iOS ' . str_replace('_', '.', $m[2]),
            (bool) preg_match('/Mac OS X/i', $ua) => 'macOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            (bool) preg_match('/\((android|ios|linux|macos|windows|fuchsia)\b/i', $ua, $m) => ucfirst(strtolower($m[1])),
            default => '-',
        };

        $bot = (bool) preg_match('/bot|crawl|spider|slurp|scan|monitor/i', $ua);
        $device = match (true) {
            $bot => 'bot',
            (bool) preg_match('/iPad|Tablet/i', $ua) => 'tablet',
            (bool) preg_match('/Mobile|iPhone|Android|Dart/i', $ua) => 'mobile',
            (bool) preg_match('/Mozilla/i', $ua) => 'desktop',
            default => 'script',
        };

        return compact('browser', 'os', 'device', 'bot');
    }
}
