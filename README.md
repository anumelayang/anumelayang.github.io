# Tabungan App

Aplikasi web tabungan profesional dengan fitur tabungan pribadi dan bersama, dibangun menggunakan PHP dan MySQL.

## Fitur

- **Login dan Registrasi**: Sistem autentikasi pengguna
- **Tabungan Pribadi**: Kelola tabungan individu
- **Tabungan Bersama**: Bagikan tabungan dengan pengguna lain
- **Riwayat Transaksi**: Lacak semua deposit dan penarikan
- **Tema yang Dapat Dipilih**: Pilih tema favorit Anda (Default, Dark, Light, Blue, Green, Pink)
- **Responsive Design**: Kompatibel dengan desktop dan mobile, termasuk iPhone XR dan iPhone 13

## Instalasi

1. **Setup Database**:
   - Import file `database.sql` ke MySQL server Anda
   - Update konfigurasi database di `config.php` jika diperlukan

2. **Konfigurasi Server**:
   - Pastikan PHP dan MySQL terinstall
   - Letakkan folder `tabungan_app` di root web server (misalnya htdocs untuk XAMPP)
   - Akses melalui browser: `http://localhost/tabungan_app/`

3. **Konfigurasi Database**:
   - Edit `config.php` untuk mengubah kredensial database jika berbeda

## Struktur File

```
tabungan_app/
├── config.php          # Konfigurasi database dan fungsi helper
├── database.sql        # Schema database
├── index.php           # Halaman login/registrasi
├── dashboard.php       # Dashboard utama
├── add_savings.php     # Tambah tabungan pribadi
├── create_shared.php   # Buat tabungan bersama
├── manage_savings.php  # Kelola tabungan (deposit/tarik)
├── profile.php         # Pengaturan profil dan tema
├── logout.php          # Logout
├── style.css           # CSS utama
├── themes/             # File tema CSS
│   ├── default.css
│   ├── dark.css
│   ├── light.css
│   ├── blue.css
│   ├── green.css
│   └── pink.css
└── README.md           # Dokumentasi ini
```

## Penggunaan

1. **Registrasi**: Buat akun baru atau login jika sudah ada
2. **Dashboard**: Lihat semua tabungan pribadi dan bersama
3. **Tambah Tabungan**: Klik "Tambah Tabungan Pribadi" untuk membuat tabungan baru
4. **Tabungan Bersama**: Klik "Buat Tabungan Bersama" dan masukkan username partner
5. **Kelola Tabungan**: Klik "Kelola" pada tabungan untuk deposit atau tarik uang
6. **Profil**: Ubah tema aplikasi di halaman profil

## Tema

Aplikasi mendukung beberapa tema:
- **Default**: Tema biru standar
- **Dark**: Tema gelap untuk kenyamanan malam
- **Light**: Tema terang dengan latar belakang putih
- **Blue**: Tema biru dengan nuansa dingin
- **Green**: Tema hijau dengan nuansa alam
- **Pink**: Tema pink dengan nuansa feminin

## Kompatibilitas Mobile

Website ini dioptimalkan untuk:
- Desktop
- Tablet
- Smartphone (termasuk iPhone XR dan iPhone 13)
- Browser modern (Chrome, Firefox, Safari, Edge)

## Keamanan

- Password di-hash menggunakan bcrypt
- Input disanitasi untuk mencegah SQL injection
- Session management untuk autentikasi
- Akses terbatas berdasarkan kepemilikan tabungan

## Pengembangan

Untuk mengembangkan lebih lanjut:
- Tambahkan validasi input yang lebih ketat
- Implementasi notifikasi email
- Tambahkan fitur laporan keuangan
- Integrasi dengan payment gateway

## Lisensi

Proyek ini dibuat untuk tujuan edukasi dan pribadi.
