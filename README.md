# SIAKAD ITI - Frontend Noval

Modul frontend SIAKAD Institut Teknologi Indonesia berbasis Laravel Blade dan JavaScript. Alur Dosen-Mahasiswa saat ini menggunakan data contoh yang disimpan bersama di session, sehingga perubahan dapat diperiksa dengan berpindah role pada browser yang sama.

## Fitur utama

- **Role switcher** pada App Shell untuk beralih antara Dosen dan Mahasiswa.
- **Sesi perkuliahan 1-16** per mata kuliah, termasuk topik, jadwal, dan detail kelas.
- **Materi PDF** yang diunggah Dosen per sesi dan dapat dilihat/diunduh Mahasiswa.
- **Presensi per sesi**: Dosen memilih Hadir, Izin, Sakit, atau Alpa untuk setiap mahasiswa; rekap tampil di Beranda dan detail kelas.
- **Nilai**: Dosen menginput nilai tugas per sesi serta UTS/UAS; Mahasiswa melihat nilai di sesi, halaman Nilai, dan Transkrip.
- **Transkrip Nilai** dengan rincian nilai per semester dan ringkasan akademik.

## Uji alur Dosen ke Mahasiswa

1. Masuk ke aplikasi dan pilih role **Dosen** pada dropdown **Masuk sebagai**.
2. Buka **Presensi**, pilih mata kuliah dan sesi 1-16, lalu tandai kehadiran mahasiswa dan klik **Simpan Presensi**.
3. Di **Materi dan Tugas**, unggah materi PDF untuk sesi yang dipilih. Di **Nilai**, input nilai tugas per sesi dan nilai UTS/UAS.
4. Beralih ke role **Mahasiswa** tanpa mengganti browser/session.
5. Periksa rekap presensi di Beranda dan detail mata kuliah, materi di sesi kelas, serta nilai di halaman Nilai dan Transkrip.

## Persyaratan dan menjalankan aplikasi

- PHP **`^8.3.0`**
- Composer
- Node.js dan npm

Instal dependensi dan siapkan konfigurasi lokal:

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
php artisan migrate
npm install
```

Jalankan server Laravel, queue, dan Vite:

```powershell
composer run dev
```

Untuk membuat bundle frontend produksi:

```powershell
npm run build
```

## Pengujian

Jalankan seluruh Feature dan Unit test:

```powershell
php artisan test
```

Untuk memformat kode PHP dengan Laravel Pint:

```powershell
php vendor\bin\pint
```
