# The Alana Hotel Bali — Core Property Management System (PMS)

Aplikasi manajemen operasional hotel berbasis web (**PHP 8+ + MySQL + Tailwind CSS**) untuk **The Alana Hotel Bali**, mencakup Front Office (Room Rack, Single & Group Booking, DND/Incognito), Housekeeping Mobile-First (konfirmasi status, audit trail, bukti foto), Manajemen Kamar & Tipe (720 unit / 30 lantai), Manajemen User (3 Role), Laporan Okupansi & Pendapatan, serta Integrasi OTA (Channel Manager).

> [!IMPORTANT]
> **Disclaimer Akademik:**
> Proyek ini dibuat **semata-mata untuk memenuhi tugas kuliah** dan keperluan pembelajaran pengembangan sistem informasi perhotelan. Apabila terdapat kesamaan nama hotel, merek, atau entitas (*The Alana Hotel Bali*) maupun data lainnya dengan pihak nyata, hal tersebut **murni di luar pemahaman dan maksud pembuat**. Aplikasi ini tidak berafiliasi secara resmi dengan perusahaan atau jaringan hotel mana pun dan tidak digunakan untuk kepentingan komersial.

---

## Fitur Utama

- **Dashboard Utama — Room Rack (Grid View)** (`dashboard.php`)
  - Visual status kamar berwarna soft-pastel secara *real-time* untuk **720 unit kamar (30 lantai × 24 kamar)**:
    - **VC (Vacant Clean)** — Hijau Emerald: kamar bersih dan siap Check-In.
    - **OCC (Occupied)** — Biru Sky: kamar sedang ditempati tamu (menampilkan nama tamu, kode booking, sumber, tanggal Check-Out, serta badge **DND** / **Incognito**).
    - **VD (Vacant Dirty)** — Kuning Amber: kamar kotor pasca Check-Out dan menunggu dibersihkan Housekeeping.
    - **OOO (Out of Order)** — Merah Rose: kamar dalam perbaikan teknis / maintenance.
  - Mode **Incognito** otomatis menyamarkan nama tamu pada tampilan Room Rack dan daftar kedatangan.
  - Filter berdasarkan status, lantai (1–30), pencarian nomor kamar/tamu, serta pengecekan ketersediaan berdasarkan rentang tanggal.
  - Aksi cepat langsung dari kartu kamar (Quick Walk-In Check-In beserta opsi DND/Incognito, Check-Out & Invoice, Tandai Bersih `VC`).

- **Reservasi, Group Booking, Privasi Tamu & Anti-Double-Booking** (`reservations.php`, `api_availability.php`)
  - **Single Room & Group Booking**: mendukung reservasi 1 kamar maupun banyak kamar sekaligus (*Auto-Assign* kamar kosong berdasarkan jumlah/tipe/lantai atau *Multi-Select* kamar manual).
  - **Status Privasi Tamu**: toggle **Enable/Disable** untuk **DND (Do Not Disturb)** dan **Incognito** langsung dari form maupun tabel reservasi.
  - Validasi ketersediaan kamar secara otomatis mencegah *double booking* pada tanggal yang beririsan menggunakan aturan:
    ```sql
    tgl_checkin < requested_checkout AND tgl_checkout > requested_checkin
    ```
    untuk status `Booked` dan `Checked-In` (*same-day turnover* tetap diizinkan) dengan penguncian baris transaksi (`SELECT ... FOR UPDATE`).

- **Invoice & Check-Out Tamu** (`checkout.php`)
  - Perhitungan otomatis biaya sewa kamar per malam, charge telepon PABX, biaya tambahan (minibar/laundry/spa), dan pajak hotel 10%.
  - Cetak invoice (`window.print()`) dan proses Check-Out yang otomatis mengubah status kamar menjadi **Vacant Dirty (VD)** serta mencatat log Housekeeping.

- **Dashboard Housekeeping Mobile-First** (`housekeeping.php`, `hk_photo.php`)
  - Dirancang ringkas untuk staf HK dari handphone: **Filter Lantai → Pilih Kamar → Set Status (`VC` / `VD` / `OOO`)**.
  - **Modal Konfirmasi Wajib** sebelum perubahan status agar tidak terjadi salah tekan (*accidental tap*).
  - **Peringatan Privasi** untuk kamar `OCC` berstatus **DND** atau **Incognito**.
  - **Audit Trail Otomatis**: mencatat `username` dan `timestamp` zona waktu **WITA (GMT+8)** untuk setiap pembaruan status.
  - **Wajib Bukti Foto**: status `OOO` (kerusakan), temuan **Barang Tertinggal**, atau **Kondisi Kamar Ekstrem** mewajibkan lampiran foto (kamera/galeri HP) yang disimpan aman di `storage/uploads/hk/` dan diakses via endpoint terautentikasi `hk_photo.php`.

- **Manajemen Kamar & Tipe Kamar** (`rooms.php`)
  - CRUD master tipe kamar (tarif/malam, kapasitas, fasilitas) dan unit kamar (nomor kamar, lantai, ekstensi telepon, status).

- **Manajemen User (3 Role)** (`users.php`)
  - Pengelolaan akun staf dengan hak akses terpisah untuk `admin`, `resepsionis`, dan `housekeeping` menggunakan `password_hash()` (bcrypt).

- **Laporan Pendapatan & Okupansi** (`reports.php`)
  - Agregasi total pendapatan, tingkat okupansi (%), ADR (*Average Daily Rate*), malam terjual, serta grafik kontribusi pendapatan per tipe kamar berdasarkan rentang periode.

- **Integrasi OTA (Channel Manager)** (`ota.php`)
  - Panel koneksi channel **Traveloka**, **Tiket.com**, **Booking.com**, dan **Agoda** lengkap dengan logo resmi, sinkronisasi status, dan simulasi *webhook* booking masuk dengan proteksi anti-double-booking.

- **UI/UX & Keamanan**
  - **Dark Mode & Light Mode** persisten (`localStorage`), tipografi **San Francisco Pro**, **Sticky Left Sidebar**, dan zona waktu **WITA (`Asia/Makassar` / GMT+8)** pada PHP & MySQL.
  - **Security Hardening**: proteksi **CSRF token** di seluruh form POST, rate-limiting login, session `HttpOnly` + `SameSite=Lax` + re-validasi role/status aktif ke DB, `display_errors=0` dengan pencatatan ke `storage/logs/app.log`, security headers, dan aturan `.htaccess` untuk memblokir akses langsung ke `.sql`, `.log`, `.md`, `config/`, `includes/`, `database/`, dan `storage/`.

---

## Struktur Database (`database/pms.sql`)

Menggunakan engine `InnoDB` (`utf8mb4_unicode_ci`) dengan **8 tabel utama**:

1. `users` — Akun staf & role (`admin`, `resepsionis`, `housekeeping`)
2. `room_types` — Master tipe kamar, tarif/malam, & kapasitas
3. `rooms` — 720 unit kamar (Lantai 1–30, status `VC`, `OCC`, `VD`, `OOO`)
4. `guests` — Data identitas tamu (NIK, nama, HP, email, alamat)
5. `reservations` — Data reservasi, check-in/out, `is_dnd`, `is_incognito`, & rincian tagihan
6. `housekeeping_logs` — Audit trail perubahan status kamar (`username`, `kategori_temuan`, `bukti_foto`, `created_at` WITA)
7. `ota_channels` — Konfigurasi channel OTA
8. `ota_logs` — Log sinkronisasi booking masuk dari OTA

---

## Struktur Direktori

```text
pms/
├── assets/
│   └── logos/               # Logo The Alana & logo resmi OTA (Traveloka, Tiket.com, Booking.com, Agoda)
├── config/
│   └── database.php         # Konfigurasi koneksi PDO MySQL, timezone WITA, & error logging
├── database/
│   └── pms.sql              # Skema 8 tabel & data dummy (720 kamar, 60 tamu, 168 reservasi)
├── includes/
│   ├── auth.php             # Session, CSRF, role guard, validasi input & anti-double-booking
│   └── layout.php           # Template header, sticky sidebar, dark mode toggle, & footer
├── storage/
│   ├── logs/                # File log error aplikasi (terproteksi .htaccess)
│   └── uploads/hk/          # Bukti foto temuan Housekeeping (terproteksi .htaccess)
├── .htaccess                # Security headers & blokir akses langsung ke folder/file sensitif
├── api_availability.php     # Endpoint JSON cek ketersediaan kamar bebas bentrok
├── checkout.php             # Halaman invoice & proses Check-Out
├── dashboard.php            # Dashboard utama Room Rack berwarna
├── hk_photo.php             # Endpoint aman penampil bukti foto Housekeeping
├── housekeeping.php         # Dashboard operasional Housekeeping mobile-first
├── index.php                # Entry point & redirect berdasarkan role
├── login.php                # Halaman login dengan rate-limiting
├── logout.php               # Logout & hapus session
├── ota.php                  # Integrasi OTA Channel Manager
├── reports.php              # Laporan pendapatan & okupansi
├── reservations.php         # Form Single/Group Booking, DND/Incognito, & daftar tamu
├── rooms.php                # Manajemen unit & master tipe kamar
├── users.php                # Manajemen user (khusus Admin)
└── README.md
```

---

## Persyaratan & Cara Menjalankan

1. **Persyaratan Server**
   - **PHP 8.1+** dengan ekstensi `pdo_mysql` dan `fileinfo` aktif.
   - **MySQL 5.7+ / MariaDB 10.4+** dan Apache (`mod_rewrite`, `mod_headers`).
2. **Import Database**
   - Buat database di phpMyAdmin / MySQL sesuai nama database yang dikonfigurasi pada `config/database.php` (default `pms.sql` menggunakan `USE psnoefdd_pms;` — sesuaikan baris `USE ...;` bila menggunakan nama database lain seperti `pms`).
   - Import file `database/pms.sql`.
3. **Konfigurasi Koneksi**
   - Sesuaikan `DB_HOST`, `DB_USER`, `DB_PASS`, dan `DB_NAME` di `config/database.php`.
4. **Akses Aplikasi**
   - Buka aplikasi melalui browser (lokal `http://localhost/pms` atau domain hosting Anda).

---

## Akun Demo Login

Semua akun demo menggunakan password: **`password`** *(segera ubah setelah login pertama pada lingkungan publik)*

| Role | Username | Akses Utama |
| :--- | :--- | :--- |
| **Admin** | `alana-administrator` | Akses penuh seluruh modul termasuk Manajemen User |
| **Resepsionis** | `alana-reception` | Room Rack, Single/Group Booking, DND/Incognito, Check-In/Out, Kamar, Laporan, OTA, Housekeeping |
| **Housekeeping** | `alana-hk` | Dashboard Housekeeping mobile, konfirmasi status, & upload bukti foto temuan |

---

## Identitas Pembuat

**Fabian Jason Song** — `231011400173` — `07TPLE004`
