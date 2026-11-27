# Sistem Penyewaan Lapangan Futsal (PHP OOP + PDO + MySQL)

Aplikasi web penyewaan lapangan futsal untuk tugas Project Akhir Pemrograman Berorientasi Objek.
Admin mengelola lapangan, perlengkapan, dan akun. Penyewa melakukan reservasi dan pembayaran.

## Fitur
- Login, logout, dan registrasi penyewa (password disimpan dengan `password_hash`)
- Dua peran: **admin** dan **penyewa**
- Dashboard ringkasan (lapangan, reservasi aktif, main hari ini, belum dibayar, pendapatan)
- CRUD Lapangan (Vinyl / Sintesis) dan CRUD Perlengkapan (admin)
- Tambah penyewa dan daftar akun (admin)
- Reservasi: pilih lapangan, jadwal, durasi, dan sewa perlengkapan; total biaya dihitung otomatis
- Cek jadwal bentrok, pembayaran (Tunai/Transfer/QRIS), dan pembatalan reservasi

## Cara Menjalankan (Laragon / XAMPP)
1. Letakkan folder proyek di `C:\laragon\www\` (atau `htdocs` pada XAMPP). `index.php` harus berada langsung di folder proyek.
2. Nyalakan Apache dan MySQL.
3. Import `database/futsal_db.sql` lewat HeidiSQL atau phpMyAdmin. File ini membuat ulang database `futsal_db`.
4. Jika user/password MySQL berbeda, ubah di `config/Database.php` (default: user `root`, password kosong).
5. Buka `http://localhost/NAMA_FOLDER/` di browser.

## Akun Demo
| Peran | Email | Password |
|---|---|---|
| Admin | admin@futsal.test | admin123 |
| Penyewa | budi@mail.test | budi123 |
| Penyewa | sari@mail.test | sari123 |

## Struktur Folder
```
index.php          halaman utama dan alur halaman
style.css          tampilan
config/            Database.php (koneksi PDO)
database/          futsal_db.sql
src/
  autoload.php     pemuat class otomatis
  Interfaces/      Hitungable, Bayarable
  Exceptions/      AppException, ValidationException, DataNotFoundException,
                   JadwalBentrokException, AuthException
  Models/          Akun, Admin, Penyewa, Lapangan, LapanganVinyl, LapanganSintesis,
                   Jadwal, Reservasi, Perlengkapan, DetailSewa, Pembayaran
  Repositories/    LapanganRepository, PerlengkapanRepository
  Services/        ReservasiService, AuthService
```

## Konsep OOP yang Diterapkan
| Konsep | Penerapan |
|---|---|
| Class & Object | 11 class model, 2 repository, 2 service |
| Encapsulation | Properti `private`, divalidasi lewat setter (misalnya `Lapangan::setHarga`) |
| Inheritance | `Admin` dan `Penyewa` turunan `Akun`; `LapanganVinyl` dan `LapanganSintesis` turunan `Lapangan` |
| Polymorphism | `hitungBiaya()` berbeda di Vinyl (diskon) dan Sintesis (biaya perawatan) |
| Abstract Class / Interface | Abstract `Akun` dan `Lapangan`; interface `Hitungable` dan `Bayarable` |
| Exception Handling | 4 custom exception turunan `AppException`, ditangkap di `index.php` |
| PDO + Prepared Statement | Semua query database; reservasi memakai transaction |

## Catatan
- Aplikasi dibuat untuk keperluan tugas kuliah. Sebelum dipublikasikan online, ganti password akun demo dan hapus tulisan akun demo di halaman login.

## Kelompok
Nama kelompok: ...
Anggota: ... (NPM) ...
Dosen pengampu: David Naista, M.T.I.
