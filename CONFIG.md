# Config, Asset, dan Cache

FastCrud menyediakan halaman admin untuk menyimpan nilai konfigurasi, upload gambar/file, menyimpan nilai rahasia secara terenkripsi, dan membaca nilai melalui cache.

## 1. Jalankan migration

```bash
php artisan migrate
php artisan storage:link
```

`storage:link` diperlukan jika memakai disk `public` agar file dapat diakses dari browser.

Migration `add_is_encrypted_to_configs_table` menambahkan kolom `is_encrypted` untuk fitur enkripsi.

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

Halaman daftar menampilkan 15 config per halaman, lengkap dengan:

- ringkasan: total, jumlah terenkripsi, config tanpa key, dan jumlah yang diubah 7 hari terakhir
- filter: kata kunci, tipe, enkripsi, ada/tidaknya key, dan urutan
- preview value per tipe
- modal detail berisi cara pakai yang bisa langsung disalin

Hak akses yang diperlukan:

- `config-index`: melihat config
- `config-create`: membuat config
- `config-edit`: mengubah config dan membersihkan cache
- `config-delete`: menghapus config

## 4. Buat config biasa

Isi form:

- **Deskripsi**: label untuk admin, contoh `Nama Aplikasi`
- **Key**: nama unik yang dipanggil dari program, contoh `app.name`
- **Tipe**: `string`, `int`, `boolean`, `url`, `text`, `image`, atau `file`
- **Value**: nilai konfigurasi
- **Enkripsi nilai**: opsional, untuk data rahasia

### Mode key: otomatis atau manual

- **Generate otomatis** (default saat membuat): key dibuat dari deskripsi dan dijamin unik. Contoh: `Logo Aplikasi` menjadi `logo_aplikasi`. Jika key itu sudah dipakai, hasilnya `logo_aplikasi_2`, dan seterusnya. Tombol **Generate** membuat ulang key.
- **Atur manual**: tulis key sendiri. Formatnya huruf kecil, angka, dan pemisah `.` `_` `-`, tanpa spasi. Contoh: `app.name`, `mail_from_address`.

Dari kode, key unik juga bisa dibuat dengan:

```php
Config::generateKey('Logo Aplikasi'); // logo_aplikasi
```

> Mengubah key config yang sudah dipakai di kode akan membuat kode itu mendapat nilai default. Form edit menampilkan peringatan jika key berubah.

## 5. Upload gambar

Pilih tipe `image`, lalu pilih file gambar. File disimpan sebagai path di `config_value`, bukan sebagai binary di database.

```text
Key: app.logo
Tipe: image
File: logo.png
```

`getValue()` mengembalikan URL file sesuai disk yang dipakai:

```blade
<img src="{{ \Satriotol\Fastcrud\Models\Config::getValue('app.logo') }}" alt="Logo">
```

## 6. Upload file umum

Pilih tipe `file` untuk PDF, dokumen, atau file lain.

```php
$url = \Satriotol\Fastcrud\Models\Config::getValue('company.document');
```

## 7. Baca dan simpan config dari kode

```php
use Satriotol\Fastcrud\Models\Config;

// Baca dari cache. Nilai terenkripsi otomatis didekripsi.
$appName = Config::getValue('app.name', 'Nama Default');

// Simpan atau update. Jika key belum ada, config dibuat dengan tipe string.
Config::setValue('app.name', 'Toko Saya');

// Simpan terenkripsi
Config::setValue('mail.password', $password, encrypt: true);

// Sekaligus mengatur atribut lain
Config::setValue('items.per_page', 25, attributes: ['type' => 'int', 'description' => 'Item per halaman']);
```

Contoh di Blade:

```blade
{{ \Satriotol\Fastcrud\Models\Config::getValue('app.name', 'Nama Default') }}
```

Aturan nilai kembalian `getValue()`:

| Kondisi | Hasil |
| --- | --- |
| Key tidak ada | nilai default |
| Tipe `image` / `file` | URL file |
| Terenkripsi | nilai asli (hasil dekripsi) |
| Gagal didekripsi (misalnya `APP_KEY` berubah) | nilai default |
| Lainnya | string tersimpan (`boolean` berupa `"true"` / `"false"`) |

`Config::remember()` masih tersedia sebagai alias dari `getValue()`.

## 8. Enkripsi nilai rahasia

Aktifkan **Enkripsi nilai** untuk password SMTP, token API, atau secret lain.

- Nilai disimpan dengan `Crypt::encryptString()` memakai `APP_KEY`.
- Di halaman daftar, nilai ditampilkan sebagai `••••••••` dan tidak ikut dalam pencarian.
- Form edit tidak menampilkan nilai lama. Kosongkan field value untuk mempertahankannya.
- Endpoint `getConfig/{uuid}` mengembalikan 404 untuk config terenkripsi.
- Tipe `image` dan `file` tidak dapat dienkripsi.

> Jika `APP_KEY` diganti, nilai terenkripsi lama tidak bisa dibaca lagi. Isi ulang nilai lewat form edit.

## 9. Cache

Semua config yang punya key di-cache dalam satu entri (`fastcrud.config.all`). Cache otomatis dibersihkan setiap kali config disimpan atau dihapus, termasuk lewat `setValue()` dan Eloquent.

Membersihkan cache secara manual dari halaman `/admin/config`: klik **Clear Cache**. Dari kode:

```php
Config::flushCache();
```

## 10. Endpoint akses berdasarkan UUID

Setiap config memiliki UUID. Endpoint berikut membaca nilai atau mengarahkan ke URL/asset:

```text
/admin/getConfig/{uuid}
```

Route prefix mengikuti `fastcrud.route_prefix`. Config terenkripsi tidak bisa diakses lewat endpoint ini.

## Catatan

- `config_key` harus unik. Config tanpa key (data lama) tetap tersimpan, tetapi tidak bisa dibaca via `getValue()`. Buka edit untuk menambahkan key.
- Upload maksimal 10 MB.
- Tipe `image` menerima file gambar.
- Tipe `file` menerima file umum.
