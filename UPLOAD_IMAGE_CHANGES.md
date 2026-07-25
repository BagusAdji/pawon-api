# Fitur Upload Foto PAWON API

## File baru

1. `helpers/upload_image.php`
2. `merchant/upload_foto_warung.php`
3. `merchant/menu/upload_foto_menu.php`
4. `uploads/.htaccess`
5. `uploads/warung/`
6. `uploads/menu/`

## File lama yang disesuaikan

- `merchant/create_warung.php`
  - `foto_warung` tidak lagi menerima path dari JSON.
  - Warung dibuat dahulu, lalu foto dikirim ke endpoint upload.

- `merchant/update_warung.php`
  - Selalu mempertahankan foto lama.
  - Pergantian foto hanya melalui endpoint upload.

- `merchant/menu/create_menu.php`
  - `foto_menu` tidak lagi menerima path dari JSON.
  - Menu dibuat dahulu agar memperoleh `menu_id`, lalu foto diunggah.

- `merchant/menu/update_menu.php`
  - Selalu mempertahankan foto lama.
  - Pergantian foto hanya melalui endpoint upload.

- `merchant/menu/delete_menu.php`
  - File foto ikut dihapus setelah data menu berhasil dihapus.

## Ketentuan upload

- Request method: `POST`
- Content type: `multipart/form-data`
- Authorization: `Bearer <token merchant>`
- Format: JPG, PNG, atau WEBP
- Ukuran maksimal: 2 MB
- Dimensi maksimal: 8000 × 8000 piksel
- Database menyimpan path relatif, bukan URL lengkap.

## Upload foto warung

Endpoint:

```text
POST /pawon_api/merchant/upload_foto_warung.php
```

Form-data:

```text
foto = file gambar
```

Warung harus sudah dibuat sebelumnya. Endpoint mencari warung berdasarkan token merchant.

Contoh cURL:

```bash
curl -X POST \
  -H "Authorization: Bearer TOKEN_MERCHANT" \
  -F "foto=@/path/foto-warung.jpg" \
  http://localhost/pawon_api/merchant/upload_foto_warung.php
```

## Upload foto menu

Endpoint:

```text
POST /pawon_api/merchant/menu/upload_foto_menu.php
```

Form-data:

```text
menu_id = ID menu
foto    = file gambar
```

Menu harus sudah dibuat sebelumnya dan wajib dimiliki oleh merchant yang sedang login.

Contoh cURL:

```bash
curl -X POST \
  -H "Authorization: Bearer TOKEN_MERCHANT" \
  -F "menu_id=5" \
  -F "foto=@/path/nasi-bakar.jpg" \
  http://localhost/pawon_api/merchant/menu/upload_foto_menu.php
```

## Alur Flutter

### Membuat warung

1. Kirim data JSON ke `create_warung.php` tanpa `foto_warung`.
2. Jika berhasil, kirim file ke `upload_foto_warung.php` menggunakan multipart request.
3. Muat ulang data warung.

### Membuat menu

1. Kirim data JSON ke `create_menu.php` tanpa `foto_menu`.
2. Ambil `data.id` dari response create menu.
3. Kirim `menu_id` dan file ke `upload_foto_menu.php` menggunakan multipart request.
4. Muat ulang daftar menu.

### Mengganti foto

Kirim file baru ke endpoint upload yang sama. File lama otomatis dihapus setelah database berhasil diperbarui.

## Konfigurasi server

Pastikan:

- Ekstensi PHP `fileinfo` aktif.
- `upload_max_filesize` minimal `2M`.
- `post_max_size` lebih besar dari `2M`, disarankan `3M` atau `4M`.
- Folder `uploads`, `uploads/warung`, dan `uploads/menu` dapat ditulis PHP.
- Untuk hosting Apache, file `.htaccess` mencegah eksekusi script di folder upload.
- Untuk Nginx, tambahkan aturan server agar file PHP di folder `/uploads/` tidak dieksekusi.

## URL gambar di Flutter

Response API tetap mengembalikan path relatif seperti:

```text
uploads/menu/menu_5_abc123.jpg
```

Gabungkan dengan base URL API:

```dart
String imageUrl(String? path) {
  if (path == null || path.trim().isEmpty) return '';
  return '${ApiConfig.baseUrl}/${path.replaceFirst(RegExp(r'^/+'), '')}';
}
```

Jangan menyimpan URL lokal lengkap ke database.
