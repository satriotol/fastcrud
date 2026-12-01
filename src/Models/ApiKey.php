<?php

namespace Satriotol\Fastcrud\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    use HasFactory;

    protected $table = 'api_keys';

    protected $fillable = ["key", "is_active", "last_used_at", "note", "rate_limit_per_minute", "allow_web", "allow_mobile", "allow_flutter", "allow_desktop", "allow_backend", "allow_localhost", "allowed_routes", "allowed_ips"];

    protected $casts = ['allowed_routes' => 'array', 'allowed_ips' => 'array', 'last_used_at' => 'datetime', 'rate_limit_per_minute' => 'integer'];

    public function logs()
    {
        return $this->hasMany(ApiKeyLog::class);
    }

    /**
     * Bucket counter rate limit, ganti tiap pergantian menit (fixed window).
     */
    public function rateLimitKey(): string
    {
        return 'api-key:rate:' . $this->id . ':' . now()->format('YmdHi');
    }

    /**
     * Cek apakah IP diizinkan oleh whitelist key ini.
     * Kosong = semua IP diizinkan. Support exact, wildcard (192.168.*) dan CIDR IPv4 (10.0.0.0/8).
     */
    public function allowsIp(?string $ip): bool
    {
        if (empty($this->allowed_ips) || !$ip) {
            return true;
        }

        foreach ($this->allowed_ips as $rule) {
            if (str_contains($rule, '/')) {
                if (static::ipInCidr($ip, $rule)) {
                    return true;
                }
            } elseif (fnmatch($rule, $ip)) {
                return true;
            }
        }

        return false;
    }

    public static function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);
        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false || !is_numeric($bits)) {
            return false;
        }
        $bits = (int) $bits;
        $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));

        return ($ipLong & $mask) === ($subnetLong & $mask);
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->uuid = Str::uuid()->toString();
        });
    }
}
