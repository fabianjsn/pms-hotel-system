-- ============================================================================
-- The Alana Hotel Bali — Core Property Management System (PMS)
-- Database: pms
-- Catatan: Pastikan database `pms` sudah dibuat terlebih dahulu di MySQL/phpMyAdmin.
-- ============================================================================

USE pms;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS ota_logs;
DROP TABLE IF EXISTS ota_channels;
DROP TABLE IF EXISTS housekeeping_logs;
DROP TABLE IF EXISTS reservations;
DROP TABLE IF EXISTS guests;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS room_types;
DROP TABLE IF EXISTS users;

-- ----------------------------------------------------------------------------
-- 1. Tabel Users (3 Role: admin, resepsionis, housekeeping)
-- Password default semua akun demo: password
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'resepsionis', 'housekeeping') NOT NULL DEFAULT 'resepsionis',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel Room Types (Master Tipe Kamar)
-- ----------------------------------------------------------------------------
CREATE TABLE room_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_tipe VARCHAR(100) NOT NULL,
    harga_per_malam DECIMAL(12,2) NOT NULL,
    kapasitas INT NOT NULL DEFAULT 2,
    deskripsi TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel Rooms (Unit Kamar & Status: VC, OCC, VD, OOO)
-- ----------------------------------------------------------------------------
CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_kamar VARCHAR(10) NOT NULL UNIQUE,
    room_type_id INT NOT NULL,
    lantai INT NOT NULL DEFAULT 1,
    ext_telepon VARCHAR(10) NOT NULL,
    status ENUM('VC', 'OCC', 'VD', 'OOO') NOT NULL DEFAULT 'VC',
    catatan VARCHAR(255) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rooms_type FOREIGN KEY (room_type_id) REFERENCES room_types(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel Guests (Data Identitas Tamu)
-- ----------------------------------------------------------------------------
CREATE TABLE guests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nik VARCHAR(30) NOT NULL,
    nama_lengkap VARCHAR(120) NOT NULL,
    no_hp VARCHAR(25) NOT NULL,
    email VARCHAR(120) NULL,
    alamat TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_guests_nik (nik)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel Reservations (Reservasi, Check-In, Check-Out & Tagihan)
-- ----------------------------------------------------------------------------
CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_booking VARCHAR(30) NOT NULL UNIQUE,
    guest_id INT NOT NULL,
    room_id INT NOT NULL,
    user_id INT NULL,
    tgl_checkin DATE NOT NULL,
    tgl_checkout DATE NOT NULL,
    jumlah_malam INT NOT NULL DEFAULT 1,
    harga_per_malam DECIMAL(12,2) NOT NULL,
    charge_telepon DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    charge_lainnya DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    catatan_charge VARCHAR(255) NULL,
    pajak DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_bayar DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('Booked', 'Checked-In', 'Checked-Out', 'Cancelled') NOT NULL DEFAULT 'Booked',
    sumber ENUM('Walk-In', 'Direct', 'Traveloka', 'Tiket.com', 'Booking.com', 'Agoda') NOT NULL DEFAULT 'Direct',
    catatan_tamu TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    checked_out_at DATETIME NULL,
    CONSTRAINT fk_res_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_res_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_res_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_res_overlap (room_id, status, tgl_checkin, tgl_checkout)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel Housekeeping Logs (Riwayat Pembersihan & Status Kamar)
-- ----------------------------------------------------------------------------
CREATE TABLE housekeeping_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    user_id INT NULL,
    status_sebelum ENUM('VC', 'OCC', 'VD', 'OOO') NOT NULL,
    status_sesudah ENUM('VC', 'OCC', 'VD', 'OOO') NOT NULL,
    catatan VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_hk_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_hk_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabel OTA Channels & Sync Logs
-- ----------------------------------------------------------------------------
CREATE TABLE ota_channels (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_channel VARCHAR(60) NOT NULL,
    kode_channel VARCHAR(20) NOT NULL UNIQUE,
    status_koneksi ENUM('Connected', 'Paused') NOT NULL DEFAULT 'Connected',
    komisi_persen DECIMAL(5,2) NOT NULL DEFAULT 15.00,
    api_endpoint VARCHAR(150) NOT NULL,
    last_sync DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ota_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    channel_id INT NOT NULL,
    ref_ota VARCHAR(40) NOT NULL,
    reservation_id INT NULL,
    nama_tamu VARCHAR(120) NOT NULL,
    room_id INT NOT NULL,
    tgl_checkin DATE NOT NULL,
    tgl_checkout DATE NOT NULL,
    status_sync ENUM('Tersinkron', 'Menunggu', 'Gagal') NOT NULL DEFAULT 'Tersinkron',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ota_channel FOREIGN KEY (channel_id) REFERENCES ota_channels(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ota_res FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_ota_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- DATA DUMMY & AKUN LOGIN (Password semua user: password)
-- ============================================================================

INSERT INTO users (id, nama, username, password, role, is_active) VALUES
(1, 'Made Wirawan', 'alana-administrator', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 1),
(2, 'Siti Rahma', 'alana-reception', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'resepsionis', 1),
(3, 'Agus Salim', 'alana-hk', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'housekeeping', 1),
(4, 'Ni Luh Putu Ayu', 'ayu.fo', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'resepsionis', 1),
(5, 'Dedi Kurniawan', 'dedi.hk', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'housekeeping', 1);

INSERT INTO room_types (id, nama_tipe, harga_per_malam, kapasitas, deskripsi) VALUES
(1, 'Alana Standard Twin', 550000.00, 2, '2 tempat tidur single, balkon taman tropis, Smart TV 43", Wi-Fi berkecepatan tinggi, rain shower.'),
(2, 'Alana Superior Queen', 720000.00, 2, '1 tempat tidur Queen, pemandangan kolam laguna, sarapan untuk 2 tamu, coffee & tea maker.'),
(3, 'Alana Deluxe Pool View', 950000.00, 2, '1 tempat tidur King, akses teras kolam renang, sofa santai, minibar, bathtub terpisah.'),
(4, 'Alana Executive Suite', 1650000.00, 4, 'Ruang tamu terpisah, King bed premium, pemandangan laut Seminyak, akses Alana Club Lounge.');

INSERT INTO rooms (id, nomor_kamar, room_type_id, lantai, ext_telepon, status, catatan) VALUES
(1, '101', 1, 1, '101', 'VC', NULL),
(2, '102', 1, 1, '102', 'OCC', NULL),
(3, '103', 2, 1, '103', 'VD', 'Tamu check-out pukul 11:00 WITA. Ganti sprei, handuk, dan cek minibar.'),
(4, '104', 2, 1, '104', 'VC', NULL),
(5, '201', 3, 2, '201', 'OCC', NULL),
(6, '202', 3, 2, '202', 'VC', NULL),
(7, '203', 3, 2, '203', 'OCC', NULL),
(8, '204', 1, 2, '204', 'VD', 'Pembersihan rutin pasca check-out. Isi ulang amenities kamar mandi.'),
(9, '301', 4, 3, '301', 'OCC', NULL),
(10, '302', 4, 3, '302', 'VC', NULL),
(11, '303', 3, 3, '303', 'OOO', 'Perbaikan unit AC & kebocoran pipa wastafel oleh tim engineering.'),
(12, '304', 2, 3, '304', 'VC', NULL);

INSERT INTO guests (id, nik, nama_lengkap, no_hp, email, alamat) VALUES
(1, '5171011205900001', 'Budi Santoso', '081234567890', 'budi.santoso@email.com', 'Jl. Sudirman No. 45, Jakarta'),
(2, '3273022408920003', 'Rina Kusuma', '081398765432', 'rina.kusuma@email.com', 'Jl. Dago Pakar No. 12, Bandung'),
(3, '3578041503880002', 'Ahmad Fauzi', '081567891234', 'ahmad.fauzi@email.com', 'Jl. Dharmahusada No. 88, Surabaya'),
(4, '5103051911940005', 'Dewi Lestari', '081908761234', 'dewi.lestari@email.com', 'Jl. Raya Canggu No. 19, Badung, Bali'),
(5, '3174010506910007', 'Surya Darmawan', '082112345678', 'surya.darmawan@email.com', 'Jl. Kemang Raya No. 7, Jakarta'),
(6, '3374021107950004', 'Larasati Putri', '085643218765', 'larasati.putri@email.com', 'Jl. Pandanaran No. 31, Semarang'),
(7, '3171032209870009', 'Kevin Wijaya', '081876543210', 'kevin.wijaya@email.com', 'Jl. Pantai Indah Kapuk No. 5, Jakarta'),
(8, '5171020804850006', 'Hendra Gunawan', '081299887766', 'hendra.gunawan@email.com', 'Jl. Teuku Umar No. 101, Denpasar'),
(9, '3471011708930008', 'Maya Putri', '081744556677', 'maya.putri@email.com', 'Jl. Malioboro No. 22, Yogyakarta');

-- Reservasi aktif (Checked-In -> sesuai kamar OCC: 102, 201, 203, 301)
-- Reservasi terjadwal (Booked -> OTA & Direct untuk tanggal mendatang)
-- Reservasi selesai (Checked-Out -> untuk laporan pendapatan & okupansi)
INSERT INTO reservations (id, kode_booking, guest_id, room_id, user_id, tgl_checkin, tgl_checkout, jumlah_malam, harga_per_malam, charge_telepon, charge_lainnya, catatan_charge, pajak, total_bayar, status, sumber, catatan_tamu, checked_out_at) VALUES
(1, 'ALN-261202-01', 1, 2, 2, '2026-12-02', '2026-12-05', 3, 550000.00, 35000.00, 0.00, '7 pulsa PABX Ext. 102', 168500.00, 1853500.00, 'Checked-In', 'Direct', 'Minta kamar dekat lift lantai 1', NULL),
(2, 'ALN-261203-02', 2, 5, 2, '2026-12-03', '2026-12-06', 3, 950000.00, 15000.00, 120000.00, '3 pulsa PABX + Welcome Spa Drink', 298500.00, 3283500.00, 'Checked-In', 'Traveloka', 'Honeymoon setup', NULL),
(3, 'ALN-261203-03', 3, 7, 4, '2026-12-03', '2026-12-05', 2, 950000.00, 0.00, 0.00, NULL, 190000.00, 2090000.00, 'Checked-In', 'Walk-In', 'Check-in pagi', NULL),
(4, 'ALN-261202-04', 4, 9, 2, '2026-12-02', '2026-12-05', 3, 1650000.00, 25000.00, 250000.00, 'Floating Breakfast & Laundry', 522500.00, 5747500.00, 'Checked-In', 'Booking.com', 'VIP Guest — Alana Club Access', NULL),

-- Booked (Reservasi mendatang, untuk uji anti-double-booking)
(5, 'ALN-261205-05', 5, 6, 2, '2026-12-05', '2026-12-08', 3, 950000.00, 0.00, 0.00, NULL, 285000.00, 3135000.00, 'Booked', 'Traveloka', 'Late check-in pukul 19:00 WITA', NULL),
(6, 'ALN-261205-06', 6, 4, 4, '2026-12-05', '2026-12-07', 2, 720000.00, 0.00, 0.00, NULL, 144000.00, 1584000.00, 'Booked', 'Tiket.com', 'Non-smoking room', NULL),
(7, 'ALN-261206-07', 7, 10, 2, '2026-12-06', '2026-12-09', 3, 1650000.00, 0.00, 0.00, NULL, 495000.00, 5445000.00, 'Booked', 'Booking.com', 'Airport pickup request', NULL),

-- Checked-Out (Data historis untuk laporan & invoice)
(8, 'ALN-261125-01', 8, 9, 2, '2026-11-25', '2026-11-28', 3, 1650000.00, 40000.00, 150000.00, 'PABX + Airport Shuttle', 514000.00, 5654000.00, 'Checked-Out', 'Direct', NULL, '2026-11-28 11:30:00'),
(9, 'ALN-261128-02', 9, 6, 4, '2026-11-28', '2026-12-01', 3, 950000.00, 20000.00, 0.00, '4 pulsa PABX Ext. 202', 287000.00, 3157000.00, 'Checked-Out', 'Agoda', NULL, '2026-12-01 10:45:00'),
(10, 'ALN-261129-03', 5, 1, 2, '2026-11-29', '2026-12-02', 3, 550000.00, 10000.00, 75000.00, 'Minibar & PABX', 173500.00, 1908500.00, 'Checked-Out', 'Traveloka', NULL, '2026-12-02 12:00:00'),
(11, 'ALN-261201-04', 6, 3, 2, '2026-12-01', '2026-12-04', 3, 720000.00, 15000.00, 0.00, '3 pulsa PABX Ext. 103', 217500.00, 2392500.00, 'Checked-Out', 'Direct', NULL, '2026-12-04 11:00:00'),
(12, 'ALN-261201-05', 7, 8, 4, '2026-12-01', '2026-12-04', 3, 550000.00, 0.00, 50000.00, 'Late check-out snack', 170000.00, 1870000.00, 'Checked-Out', 'Tiket.com', NULL, '2026-12-04 11:20:00');

INSERT INTO housekeeping_logs (room_id, user_id, status_sebelum, status_sesudah, catatan, created_at) VALUES
(1, 3, 'VD', 'VC', 'Pembersihan menyeluruh & sanitasi selesai', '2026-12-04 08:30:00'),
(4, 5, 'VD', 'VC', 'Sprei diganti, minibar terisi penuh', '2026-12-04 09:15:00'),
(6, 3, 'VD', 'VC', 'Siap untuk tamu VIP mendatang', '2026-12-04 10:05:00'),
(12, 5, 'VD', 'VC', 'Deep cleaning selesai', '2026-12-04 10:45:00');

INSERT INTO ota_channels (id, nama_channel, kode_channel, status_koneksi, komisi_persen, api_endpoint, last_sync) VALUES
(1, 'Traveloka', 'TRV', 'Connected', 15.00, 'https://partner-api.traveloka.com/v2/alana-bali', '2026-12-04 11:45:00'),
(2, 'Tiket.com', 'TKT', 'Connected', 14.50, 'https://extranet-api.tiket.com/v1/alana-bali', '2026-12-04 11:45:00'),
(3, 'Booking.com', 'BDC', 'Connected', 17.00, 'https://supply-xml.booking.com/hotels/alana-bali', '2026-12-04 11:45:00'),
(4, 'Agoda', 'AGD', 'Paused', 16.00, 'https://ycs.agoda.com/api/v3/alana-bali', '2026-12-03 18:20:00');

INSERT INTO ota_logs (channel_id, ref_ota, reservation_id, nama_tamu, room_id, tgl_checkin, tgl_checkout, status_sync) VALUES
(1, 'TRV-9981204', 5, 'Surya Darmawan', 6, '2026-12-05', '2026-12-08', 'Tersinkron'),
(2, 'TKT-4421098', 6, 'Larasati Putri', 4, '2026-12-05', '2026-12-07', 'Tersinkron'),
(3, 'BDC-7710533', 7, 'Kevin Wijaya', 10, '2026-12-06', '2026-12-09', 'Tersinkron'),
(1, 'TRV-9980912', 2, 'Rina Kusuma', 5, '2026-12-03', '2026-12-06', 'Tersinkron');
