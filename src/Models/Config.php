<?php

namespace Satriotol\Fastcrud\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Config extends Model implements Auditable
{
    use HasFactory, AuditableTrait;

    /** Cache tunggal berisi semua config ber-key, di-keyBy config_key. */
    public const CACHE_KEY = 'fastcrud.config.all';

    /** Pola config_key: huruf kecil/angka, dipisah satu karakter . _ atau - */
    public const KEY_PATTERN = '/^[a-z0-9]+([._-][a-z0-9]+)*$/';

    protected $table = 'configs';

    protected $fillable = ['config_key', 'description', 'type', 'config_value', 'is_encrypted'];

    protected $casts = ['is_encrypted' => 'boolean'];

    protected $appends = ['model_config', 'asset_url'];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uuid = $model->uuid ?: Str::uuid()->toString();
        });

        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    public function getModelConfigAttribute()
    {
        return $this->config_key
            ? "Config::getValue('{$this->config_key}')"
            : "Config::where('uuid', '{$this->uuid}')->first()->config_value";
    }

    public static function types(): array
    {
        return array_keys(self::typeMeta());
    }

    /**
     * Label, ikon (tabler), warna badge, dan penjelasan per tipe.
     */
    public static function typeMeta(): array
    {
        return [
            'string' => ['label' => 'String', 'icon' => 'ti-letter-case', 'color' => 'primary', 'help' => 'Teks pendek satu baris, misalnya nama aplikasi atau email kontak.'],
            'int' => ['label' => 'Integer', 'icon' => 'ti-123', 'color' => 'info', 'help' => 'Bilangan bulat, misalnya batas upload atau jumlah item per halaman.'],
            'boolean' => ['label' => 'Boolean', 'icon' => 'ti-toggle-right', 'color' => 'success', 'help' => 'Saklar true/false untuk menyalakan atau mematikan fitur.'],
            'url' => ['label' => 'URL', 'icon' => 'ti-link', 'color' => 'warning', 'help' => 'Alamat web lengkap (https://...). Endpoint getConfig akan me-redirect ke URL ini.'],
            'text' => ['label' => 'Text / HTML', 'icon' => 'ti-file-text', 'color' => 'secondary', 'help' => 'Teks panjang dengan format (rich text), misalnya syarat & ketentuan.'],
            'image' => ['label' => 'Gambar', 'icon' => 'ti-photo', 'color' => 'danger', 'help' => 'Upload gambar (maks 10 MB). Yang disimpan adalah path file, getValue() mengembalikan URL.'],
            'file' => ['label' => 'File', 'icon' => 'ti-paperclip', 'color' => 'dark', 'help' => 'Upload file umum seperti PDF/dokumen (maks 10 MB). getValue() mengembalikan URL.'],
        ];
    }

    public static function fileTypes(): array
    {
        return ['image', 'file'];
    }

    public static function isFileTypeValue(?string $type): bool
    {
        return in_array($type, self::fileTypes(), true);
    }

    public function isFileType(): bool
    {
        return in_array($this->type, self::fileTypes(), true);
    }

    public static function disk(): \Illuminate\Filesystem\FilesystemAdapter
    {
        return Storage::disk(config('fastcrud.asset_disk', 'public'));
    }

    public function getAssetUrlAttribute(): ?string
    {
        return $this->isFileType() && $this->config_value
            ? self::disk()->url($this->config_value)
            : null;
    }

    /**
     * Nilai asli: didekripsi bila terenkripsi. Null bila gagal didekripsi (mis. APP_KEY berubah).
     */
    public function decryptedValue(): ?string
    {
        if (! $this->is_encrypted || $this->config_value === null || $this->config_value === '') {
            return $this->config_value;
        }

        try {
            return Crypt::decryptString($this->config_value);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * Semua config ber-key dari cache.
     */
    public static function allCached()
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => static::query()
            ->whereNotNull('config_key')
            ->get()
            ->keyBy('config_key'));
    }

    /**
     * Ambil value config dari cache (otomatis dekripsi jika is_encrypted = true).
     * Untuk tipe image/file mengembalikan URL asset.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $config = static::allCached()->get($key);

        if (! $config) {
            return $default;
        }

        if ($config->isFileType()) {
            return $config->asset_url ?? $default;
        }

        return $config->decryptedValue() ?? $default;
    }

    /**
     * Simpan atau update config dari kode.
     */
    public static function setValue(string $key, mixed $value, bool $encrypt = false, array $attributes = []): self
    {
        $existing = static::where('config_key', $key)->first();

        $value = is_bool($value) ? ($value ? 'true' : 'false') : $value;

        return static::updateOrCreate(
            ['config_key' => $key],
            array_merge([
                'description' => $existing?->description ?? $key,
                'type' => $existing?->type ?? 'string',
            ], $attributes, [
                'config_value' => $encrypt && $value !== null && $value !== '' ? Crypt::encryptString((string) $value) : $value,
                'is_encrypted' => $encrypt,
            ])
        );
    }

    /**
     * Alias lama, tetap didukung. Kini memakai getValue() sehingga nilai terenkripsi ikut didekripsi.
     */
    public static function remember(string $key, $default = null)
    {
        return static::getValue($key, $default);
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);

        // Sisa cache per-key dari versi sebelumnya.
        static::whereNotNull('config_key')->pluck('config_key')
            ->each(fn ($key) => Cache::forget("fastcrud.config.{$key}"));
    }

    /**
     * Buat config_key unik dari deskripsi: "Logo Aplikasi" -> logo_aplikasi, logo_aplikasi_2, ...
     */
    public static function generateKey(?string $description, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::ascii((string) $description), '_') ?: 'config';
        $base = Str::limit($base, 180, '');
        $base = trim($base, '_') ?: 'config';

        $key = $base;
        $i = 2;

        while (static::where('config_key', $key)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $key = "{$base}_{$i}";
            $i++;
        }

        return $key;
    }
}
