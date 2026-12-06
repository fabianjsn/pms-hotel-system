# The Alana Hotel Bali — Core Property Management System (PMS)

Aplikasi manajemen operasional hotel berbasis web (**PHP + MySQL + Tailwind CSS**) untuk **The Alana Hotel Bali**, mencakup Front Office (Room Rack & Reservasi), Housekeeping, Manajemen Kamar & Tipe, Manajemen User (3 Role), Laporan Okupansi & Pendapatan, serta Integrasi OTA (Channel Manager).

> [!IMPORTANT]
> **Disclaimer Akademik:**
> Proyek ini dibuat **semata-mata untuk memenuhi tugas kuliah** dan keperluan pembelajaran pengembangan sistem informasi perhotelan. Apabila terdapat kesamaan nama hotel, merek, atau entitas (*The Alana Hotel Bali*) maupun data lainnya dengan pihak nyata, hal tersebut **murni di luar pemahaman dan maksud pembuat**. Aplikasi ini tidak berafiliasi secara resmi dengan perusahaan atau jaringan hotel mana pun dan tidak digunakan untuk kepentingan komersial.

---

## Fitur Utama

- **Dashboard Utama — Room Rack (Grid View)** (`dashboard.php`)
  - Visual status kamar berwarna secara *real-time*:
    - **VC (Vacant Clean)** — Hijau Emerald: kamar bersih dan siap Check-In.
    - **OCC (Occupied)** — Biru: kamar sedang ditempati tamu (menampilkan nama tamu, kode booking, sumber, dan tanggal Check-Out).
    - **VD (Vacant Dirty)** — Kuning Amber: kamar kotor pasca Check-Out dan menunggu dibersihkan Housekeeping.
    - **OOO (Out of Order)** — Merah: kamar dalam perbaikan teknis / maintenance.
  - Filter berdasarkan status, lantai, pencarian nomor kamar/tamu, serta pengecekan ketersediaan berdasarkan rentang tanggal.
  - Aksi cepat langsung dari kartu kamar (Quick Walk-In Check-In, Check-Out & Invoice, Tandai Bersih `VC`).

- **Reservasi & Anti-Double-Booking** (`reservations.php`, `api_availability.php`)
  - Validasi ketersediaan kamar secara otomatis mencegah *double booking* pada tanggal yang beririsan menggunakan aturan:
    ```sql
    tgl_checkin < requested_checkout AND tgl_checkout > requested_checkin
    ```
    untuk status `Booked` dan `Checked-In` (same-day turnover tetap diizinkan).
  - Penguncian baris transaksi (`SELECT ... FOR UPDATE`) di MySQL PDO untuk mencegah *race condition*.

- **Invoice & Check-Out Tamu** (`checkout.php`)
  - Perhitungan otomatis biaya sewa kamar per malam, charge telepon PABX, biaya tambahan (minibar/laundry/spa), dan pajak hotel 10%.
  - Cetak invoice (`window.print()`) dan proses Check-Out yang otomatis mengubah status kamar menjadi **Vacant Dirty (VD)** serta mencatat log Housekeeping.

- **Dashboard Housekeeping** (`housekeeping.php`)
  - Antrean kamar `VD` dan `OOO` dengan tombol pembaruan cepat ke `VC`, pelaporan kamar rusak/kotor, serta riwayat log pembersihan.

- **Manajemen Kamar & Tipe Kamar** (`rooms.php`)
  - CRUD master tipe kamar (tarif/malam, kapasitas, fasilitas) dan unit kamar (nomor kamar, lantai, ekstensi telepon, status).

- **Manajemen User (3 Role)** (`users.php`)
  - Pengelolaan akun staf dengan hak akses terpisah untuk `admin`, `resepsionis`, dan `housekeeping` menggunakan `password_hash()` (bcrypt).

- **Laporan Pendapatan & Okupansi** (`reports.php`)
  - Agregasi total pendapatan, tingkat okupansi (%), ADR (*Average Daily Rate*), malam terjual, serta grafik kontribusi pendapatan per tipe kamar berdasarkan rentang periode.

- **Integrasi OTA (Channel Manager)** (`ota.php`)
  - Panel koneksi channel **Traveloka**, **Tiket.com**, **Booking.com**, dan **Agoda** lengkap dengan logo resmi, sinkronisasi status, dan simulasi *webhook* booking masuk dengan proteksi anti-double-booking.

---

## Struktur Direktori

```text
pms/
├── assets/
│   └── logos/               # Logo The Alana & logo resmi OTA (Traveloka, Tiket.com, Booking.com, Agoda)
├── config/
│   └── database.php         # Konfigurasi koneksi PDO MySQL (localhost, root, DB: pms)
├── database/
│   └── pms.sql              # Skema tabel & data dummy lengkap (USE pms;)
├── includes/
│   ├── auth.php             # Autentikasi session, role guard, helper & logika anti-double-booking
│   └── layout.php           # Template header, sidebar navigasi, dan footer
├── api_availability.php     # Endpoint JSON cek ketersediaan kamar bebas bentrok
├── checkout.php             # Halaman invoice & proses Check-Out
├── dashboard.php            # Dashboard utama Room Rack berwarna
├── housekeeping.php         # Dashboard operasional Housekeeping
├── index.php                # Entry point & redirect berdasarkan role
├── login.php                # Halaman login 3 role
├── logout.php               # Logout & hapus session
├── ota.php                  # Integrasi OTA Channel Manager
├── reports.php              # Laporan pendapatan & okupansi
├── reservations.php         # Form reservasi & daftar tamu
├── rooms.php                # Manajemen unit & master tipe kamar
├── users.php                # Manajemen user (khusus Admin)
└── README.md
```

---

## Konfigurasi & Cara Menjalankan

1. **Jalankan XAMPP**
   - Aktifkan service **Apache** dan **MySQL** di XAMPP Control Panel.
2. **Buat & Import Database**
   - Buka **phpMyAdmin** (`http://localhost/phpmyadmin`), buat database baru bernama **`pms`**.
   - Pilih database `pms`, lalu import file `database/pms.sql`.
3. **Konfigurasi Koneksi (`config/database.php`)**
   - Host: `localhost`
   - User: `root`
   - Password: `""` (kosong)
   - Database: `pms`
4. **Akses Aplikasi**
   - Buka browser ke `http://localhost/pms`.

---

## Akun Demo Login

Semua akun demo menggunakan password: **`password`**

| Role | Username | Akses Utama |
| :--- | :--- | :--- |
| **Admin** | `alana-administrator` | Akses penuh seluruh modul termasuk Manajemen User |
| **Resepsionis** | `alana-reception` | Room Rack, Reservasi, Check-In/Out, Kamar, Laporan, OTA, Housekeeping |
| **Housekeeping** | `alana-hk` | Dashboard Housekeeping & pembaruan status kebersihan kamar |

---

## Identitas Pembuat

**Fabian Jason Song** — `231011400173` — `07TPLE004`
