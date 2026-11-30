# Config, Asset, dan Cache

FastCrud menyediakan halaman admin untuk menyimpan nilai konfigurasi, upload gambar/file, dan membaca nilai melalui cache.

## 1. Jalankan migration

```bash
php artisan migrate
php artisan storage:link
```

`storage:link` diperlukan jika memakai disk `public` agar file dapat diakses dari browser.

## 2. Atur disk upload

Tambahkan ke `.env`:

```env
FASTCRUD_ASSET_DISK=public
```

Nilai default adalah `public`. Disk lain harus sudah terdaftar di `config/filesystems.php`, misalnya `s3` atau `minio`.

Setelah mengubah `.env`, bersihkan cache konfigurasi Laravel:

```bash
php artisan config:clear
```

## 3. Buka halaman Config

Default URL:

```text
/admin/config
```

Jika `fastcrud.route_prefix` diubah, gunakan prefix tersebut.

Hak akses yang diperlukan:

- `config-index`: melihat config
- `config-create`: membuat config
- `config-edit`: mengubah config dan membersihkan cache
- `config-delete`: menghapus config

## 4. Buat config biasa

Isi form:

- **Key**: nama unik untuk dipanggil program, contoh `app.name`
- **Deskripsi**: label admin
- **Type**: `string`, `int`, `boolean`, `url`, atau `text`
- **Value**: nilai konfigurasi

Contoh:

```text
Key: app.name
Type: string
Value: Toko Saya
```

`Key` opsional. Config tanpa key tetap tersimpan, tetapi tidak tersedia melalui helper cache `Config::remember()`.

## 5. Upload gambar

Pilih type `image`, lalu pilih file gambar. File disimpan sebagai path di `config_value`, bukan sebagai binary di database.

Contoh:

```text
Key: app.logo
Type: image
File: logo.png
```

Ambil URL gambar di Blade:

```blade
<img src="{{ \Satriotol\Fastcrud\Models\Config::remember('app.logo') }}" alt="Logo">
```

Cara di atas mengembalikan path tersimpan. Untuk URL disk yang benar, ambil model config:

```php
$logo = \Satriotol\Fastcrud\Models\Config::where('config_key', 'app.logo')->first();
$logoUrl = $logo?->asset_url;
```

Lalu di Blade:

```blade
<img src="{{ $logoUrl }}" alt="Logo">
```

## 6. Upload file umum

Pilih type `file` untuk PDF, dokumen, atau file lain.

```text
Key: company.document
Type: file
File: company-profile.pdf
```

Ambil URL file:

```php
$file = \Satriotol\Fastcrud\Models\Config::where('config_key', 'company.document')->first();
$url = $file?->asset_url;
```

## 7. Baca config melalui cache

Gunakan `Config::remember()` dengan nilai `config_key`:

```php
use Satriotol\Fastcrud\Models\Config;

$appName = Config::remember('app.name', 'Nama Default');
```

Jika key belum ada, method mengembalikan nilai default.

Contoh di Blade:

```blade
{{ \Satriotol\Fastcrud\Models\Config::remember('app.name', 'Nama Default') }}
```

Cache memakai `rememberForever`, sehingga nilai tetap tersimpan sampai cache config dibersihkan.

## 8. Bersihkan cache

Dari halaman `/admin/config`, klik tombol **Clear Cache**.

Atau panggil dari kode:

```php
use Satriotol\Fastcrud\Models\Config;

Config::flushCache();
```

Cache otomatis dibersihkan setelah config dibuat, diubah, atau dihapus.

## 9. Endpoint akses asset berdasarkan UUID

Setiap config memiliki UUID. Endpoint berikut dapat dipakai untuk membaca nilai atau mengarahkan ke URL asset:

```text
/admin/getConfig/{uuid}
```

Route prefix mengikuti `fastcrud.route_prefix`.

## Catatan

- `config_key` harus unik.
- Upload maksimal 10 MB.
- Type `image` menerima file gambar.
- Type `file` menerima file umum.
- Jangan menyimpan secret sensitif melalui form config tanpa membatasi hak akses admin.
