-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3307
-- Generation Time: Dec 08, 2026 at 05:45 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_sartika`
--

-- --------------------------------------------------------

--
-- Table structure for table `klaim_barang`
--

CREATE TABLE `klaim_barang` (
  `id` int(11) NOT NULL,
  `laporan_barang_id` int(11) NOT NULL,
  `pengklaim_user_id` int(11) NOT NULL,
  `pemilik_user_id` int(11) NOT NULL,
  `jenis_pengajuan` enum('klaim_temuan','respons_kehilangan') NOT NULL DEFAULT 'klaim_temuan',
  `status` enum('Menunggu','Diterima','Ditolak','Dibatalkan','Selesai') NOT NULL DEFAULT 'Menunggu',
  `catatan_pengklaim` text DEFAULT NULL,
  `lokasi_ditemukan` varchar(255) DEFAULT NULL,
  `waktu_ditemukan` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diperbarui_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `laporan_diterima_id` int(11) GENERATED ALWAYS AS (case when `status` in ('Diterima','Selesai') then `laporan_barang_id` else NULL end) STORED,
  `konfirmasi_pengklaim_pada` datetime DEFAULT NULL,
  `konfirmasi_pemilik_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `klaim_barang`
--

INSERT INTO `klaim_barang` (`id`, `laporan_barang_id`, `pengklaim_user_id`, `pemilik_user_id`, `jenis_pengajuan`, `status`, `catatan_pengklaim`, `lokasi_ditemukan`, `waktu_ditemukan`, `dibuat_pada`, `diperbarui_pada`, `konfirmasi_pengklaim_pada`, `konfirmasi_pemilik_pada`) VALUES
(1, 5, 7, 10, 'respons_kehilangan', 'Selesai', NULL, 'depan galeri', '2026-11-30 18:04:00', '2026-11-30 11:04:29', '2026-11-30 13:52:45', '2026-11-30 21:47:04', '2026-11-30 21:52:45');

--
-- Triggers `klaim_barang`
--
DELIMITER $$
CREATE TRIGGER `trg_klaim_barang_before_insert_v2` BEFORE INSERT ON `klaim_barang` FOR EACH ROW BEGIN
    DECLARE v_jenis_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_pemilik_user_id = NULL;

    IF NEW.status <> 'Menunggu' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengajuan baru harus berstatus Menunggu.';
    END IF;

    IF NEW.jenis_pengajuan IS NULL
        OR NEW.jenis_pengajuan NOT IN ('klaim_temuan', 'respons_kehilangan') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Jenis pengajuan tidak valid.';
    END IF;

    SELECT user_id, jenis_laporan, status
    INTO v_pemilik_user_id, v_jenis_laporan, v_status_laporan
    FROM laporan_barang
    WHERE id = NEW.laporan_barang_id
    FOR UPDATE;

    IF v_pemilik_user_id IS NULL
        OR v_status_laporan <> 'Aktif'
        OR NEW.pemilik_user_id <> v_pemilik_user_id
        OR NEW.pengklaim_user_id = v_pemilik_user_id
        OR (NEW.jenis_pengajuan = 'klaim_temuan' AND v_jenis_laporan <> 'Temuan')
        OR (NEW.jenis_pengajuan = 'respons_kehilangan' AND v_jenis_laporan <> 'Kehilangan')
        OR (
            NEW.jenis_pengajuan = 'klaim_temuan'
            AND (NEW.lokasi_ditemukan IS NOT NULL OR NEW.waktu_ditemukan IS NOT NULL)
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Jenis pengajuan harus sesuai dengan laporan Aktif dan pihaknya.';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_klaim_barang_before_update_v3` BEFORE UPDATE ON `klaim_barang` FOR EACH ROW BEGIN
    DECLARE v_jenis_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_pemilik_user_id = NULL;

    IF NEW.laporan_barang_id <> OLD.laporan_barang_id
        OR NEW.pengklaim_user_id <> OLD.pengklaim_user_id
        OR NEW.pemilik_user_id <> OLD.pemilik_user_id
        OR NEW.jenis_pengajuan <> OLD.jenis_pengajuan
        OR NOT (NEW.lokasi_ditemukan <=> OLD.lokasi_ditemukan)
        OR NOT (NEW.waktu_ditemukan <=> OLD.waktu_ditemukan) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Laporan, jenis pengajuan, pihak, dan informasi temuan tidak dapat diganti.';
    END IF;

    IF OLD.status = 'Menunggu' THEN
        IF NEW.status <> OLD.status
            AND NEW.status NOT IN ('Diterima', 'Ditolak', 'Dibatalkan') THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Transisi status pengajuan tidak valid.';
        END IF;

        IF NEW.konfirmasi_pengklaim_pada IS NOT NULL
            OR NEW.konfirmasi_pemilik_pada IS NOT NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Konfirmasi pengembalian hanya dapat diberikan pada pengajuan yang diterima.';
        END IF;

        IF NEW.status = 'Diterima' AND OLD.status <> 'Diterima' THEN
            SELECT jenis_laporan, status, user_id
            INTO v_jenis_laporan, v_status_laporan, v_pemilik_user_id
            FROM laporan_barang
            WHERE id = NEW.laporan_barang_id
            FOR UPDATE;

            IF v_pemilik_user_id IS NULL
                OR v_status_laporan <> 'Aktif'
                OR v_pemilik_user_id <> NEW.pemilik_user_id
                OR (NEW.jenis_pengajuan = 'klaim_temuan' AND v_jenis_laporan <> 'Temuan')
                OR (NEW.jenis_pengajuan = 'respons_kehilangan' AND v_jenis_laporan <> 'Kehilangan') THEN
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Pengajuan hanya dapat diterima untuk jenis laporan yang sesuai dan masih Aktif.';
            END IF;
        END IF;
    ELSEIF OLD.status = 'Diterima' THEN
        IF NEW.status NOT IN ('Diterima', 'Selesai') THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Pengajuan yang diterima hanya dapat tetap diterima atau diselesaikan.';
        END IF;

        IF (OLD.konfirmasi_pengklaim_pada IS NOT NULL
                AND NOT (NEW.konfirmasi_pengklaim_pada <=> OLD.konfirmasi_pengklaim_pada))
            OR (OLD.konfirmasi_pemilik_pada IS NOT NULL
                AND NOT (NEW.konfirmasi_pemilik_pada <=> OLD.konfirmasi_pemilik_pada)) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Konfirmasi yang sudah diberikan tidak dapat diubah atau dihapus.';
        END IF;
    ELSE
        IF NEW.status <> OLD.status
            OR NOT (NEW.konfirmasi_pengklaim_pada <=> OLD.konfirmasi_pengklaim_pada)
            OR NOT (NEW.konfirmasi_pemilik_pada <=> OLD.konfirmasi_pemilik_pada) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Pengajuan yang sudah ditutup tidak dapat diubah.';
        END IF;
    END IF;

    IF NEW.status = 'Selesai'
        AND (
            NEW.konfirmasi_pengklaim_pada IS NULL
            OR NEW.konfirmasi_pemilik_pada IS NULL
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pengembalian hanya selesai setelah kedua pihak mengonfirmasi.';
    END IF;

    IF NEW.status = 'Diterima'
        AND NEW.konfirmasi_pengklaim_pada IS NOT NULL
        AND NEW.konfirmasi_pemilik_pada IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Status pengajuan harus Selesai setelah kedua pihak mengonfirmasi.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `laporan_barang`
--

CREATE TABLE `laporan_barang` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `jenis_laporan` enum('Kehilangan','Temuan') NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `kategori` varchar(50) NOT NULL,
  `deskripsi` text NOT NULL,
  `tanggal_kejadian` date NOT NULL,
  `provinsi` varchar(100) NOT NULL,
  `kabupaten` varchar(100) NOT NULL,
  `kecamatan` varchar(100) DEFAULT NULL,
  `desa` varchar(100) DEFAULT NULL,
  `lokasi_umum` varchar(200) NOT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `status` enum('Menunggu','Aktif','Diproses','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `lokasi_kampus_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `laporan_barang`
--

INSERT INTO `laporan_barang` (`id`, `user_id`, `jenis_laporan`, `nama_barang`, `kategori`, `deskripsi`, `tanggal_kejadian`, `provinsi`, `kabupaten`, `kecamatan`, `desa`, `lokasi_umum`, `foto`, `status`, `created_at`, `updated_at`, `lokasi_kampus_id`) VALUES
(4, 10, 'Kehilangan', 'pulpen', 'Perlengkapan', 'merek kokoro warna biru', '2026-11-26', 'Gorontalo', 'Bone Bolango', NULL, NULL, 'ruang kelas A1', NULL, 'Ditolak', '2026-11-26 17:56:31', '2026-11-26 18:02:28', 1),
(5, 10, 'Kehilangan', 'binder', 'Perlengkapan', 'sampul putih transparan', '2026-11-25', 'Gorontalo', 'Bone Bolango', NULL, NULL, 'depan galeri', NULL, 'Selesai', '2026-11-26 18:29:54', '2026-11-30 13:52:45', 2);

-- --------------------------------------------------------

--
-- Table structure for table `login`
--

CREATE TABLE `login` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `provinsi` varchar(100) DEFAULT NULL,
  `kabupaten` varchar(100) DEFAULT NULL,
  `kecamatan` varchar(100) DEFAULT NULL,
  `desa` varchar(100) DEFAULT NULL,
  `foto_profil` varchar(255) DEFAULT NULL,
  `role` varchar(10) DEFAULT 'user',
  `status` varchar(10) DEFAULT 'Aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `login`
--

INSERT INTO `login` (`id`, `username`, `password`, `provinsi`, `kabupaten`, `kecamatan`, `desa`, `foto_profil`, `role`, `status`) VALUES
(1, 'sartika', '$2y$10$6hXDY3WoMt7YpXgX4v1O4.uHPY9eNRjcNlvflMrmXNv87HUyn3y/u', 'Gorontalo', 'Kota Gorontalo', 'Kota Barat', 'Tenilo', NULL, 'admin', 'Aktif'),
(2, 'miki', '$2y$10$tNA8cZnRPRh8/CMzEYWWWO1t2ByFfQfJ9tyydes7PM1UR5uV/1Qkq', 'Aceh', 'Kabupaten Aceh Selatan', 'Bakongan', 'Keude Bakongan', NULL, 'user', 'Aktif'),
(6, 'naru', '$2y$10$NdmkoKTje9KhLGoyT7.yl.Psuw6EiZYwM34vke9HmrzM3LBmNziYK', 'Jambi', 'Kota Jambi', 'Jelutung', 'Jelutung', NULL, 'user', 'Aktif'),
(7, 'enjel', '$2y$10$1F0Qh1Xv0SIiZ58T65g7MekBO04SAsslw8aKL5EOa3LUz3MG/Ds3e', 'Lampung', 'Kabupaten Lampung Selatan', 'Natar', 'Hajimena', NULL, 'user', 'Aktif'),
(8, 'lili', '$2y$10$GXi4lxBMllUh24lxYf0uWOzUGWc.CgvxSG5vlW8keiqabq2Ydp9Cq', 'Jawa Tengah', 'Kabupaten Cilacap', 'Maos', 'Mernek', NULL, 'user', 'Aktif'),
(9, 'cici', '$2y$10$5MUEiQvU7/vslRBOsKMOkONPmlxbtoDLh0ZVUIUTO7/BmdMc1vwpK', 'DKI Jakarta', 'Kabupaten Administrasi Kepulauan Seribu', 'Kepulauan Seribu Utara', 'Pulau Panggang', NULL, 'user', 'aktif'),
(10, 'kiki', '$2y$10$cFPyJYClVfiZqBfR6us.reMf95RJLYtYyTZgpmrSVVic1dfxLh8Jq', 'Sulawesi Utara', 'Kota Manado', 'Bunaken', 'Molas', 'profile_10_0e836df924ea06f6f0039dbbdd34f302.jpg', 'user', 'aktif');

-- --------------------------------------------------------

--
-- Table structure for table `lokasi_kampus`
--

CREATE TABLE `lokasi_kampus` (
  `id` int(11) NOT NULL,
  `nama_lokasi` varchar(150) NOT NULL,
  `jenis_lokasi` varchar(50) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `lokasi_kampus`
--

INSERT INTO `lokasi_kampus` (`id`, `nama_lokasi`, `jenis_lokasi`, `deskripsi`, `latitude`, `longitude`, `status`) VALUES
(1, 'Fakultas Teknik', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
(2, 'Fakultas Matematika dan Ilmu Pengetahuan Alam (FMIPA)', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
(3, 'Fakultas Pertanian', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
(4, 'Fakultas Sastra dan Budaya', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
(5, 'Perpustakaan Kampus 4', 'Fasilitas', NULL, NULL, NULL, 'Aktif'),
(6, 'Gerbang Kampus 4', 'Gerbang', NULL, NULL, NULL, 'Aktif');

-- --------------------------------------------------------

--
-- Table structure for table `notifikasi`
--

CREATE TABLE `notifikasi` (
  `id` int(11) NOT NULL,
  `penerima_user_id` int(11) NOT NULL,
  `klaim_barang_id` int(11) DEFAULT NULL,
  `jenis` varchar(50) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `isi` text NOT NULL,
  `dibaca_pada` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifikasi`
--

INSERT INTO `notifikasi` (`id`, `penerima_user_id`, `klaim_barang_id`, `jenis`, `judul`, `isi`, `dibaca_pada`, `dibuat_pada`) VALUES
(1, 10, 1, 'respons_baru', 'Respons penemuan barang baru', 'Seseorang melaporkan telah menemukan barang pada laporan \"binder\".', '2026-11-30 21:49:10', '2026-11-30 11:04:29'),
(2, 7, 1, 'keputusan_respons', 'Keputusan respons', 'Pengajuan respons penemuan Anda untuk laporan \"binder\" telah diterima.', '2026-11-30 21:07:16', '2026-11-30 11:15:04'),
(3, 10, 1, 'pesan_baru', 'Pesan baru', 'Ada pesan baru terkait laporan \"binder\".', '2026-12-01 13:42:49', '2026-11-30 13:30:04'),
(4, 10, 1, 'pertemuan_diusulkan', 'Usulan pertemuan baru', 'Ada usulan pertemuan di Fakultas Matematika dan Ilmu Pengetahuan Alam (FMIPA) untuk laporan \"binder\".', '2026-12-01 13:42:59', '2026-11-30 13:33:57'),
(5, 7, 1, 'persetujuan_pertemuan', 'Persetujuan pertemuan tercatat', 'Satu pihak telah menyetujui usulan pertemuan untuk laporan \"\". Persetujuan pihak lainnya masih diperlukan.', NULL, '2026-11-30 13:40:18'),
(6, 10, 1, 'pertemuan_disetujui', 'Pertemuan disetujui kedua pihak', 'Kedua pihak menyetujui pertemuan untuk laporan \"\".', '2026-12-01 13:45:04', '2026-11-30 13:45:22'),
(7, 7, 1, 'pertemuan_disetujui', 'Pertemuan disetujui kedua pihak', 'Kedua pihak menyetujui pertemuan untuk laporan \"\".', NULL, '2026-11-30 13:45:22'),
(8, 10, 1, 'konfirmasi_pengembalian', 'Konfirmasi pengembalian', 'Pihak lainnya telah mengonfirmasi pengembalian \"binder\".', '2026-12-03 01:27:13', '2026-11-30 13:47:04'),
(9, 7, 1, 'pengembalian_selesai', 'Pengembalian dikonfirmasi', 'Kedua pihak telah mengonfirmasi pengembalian \"binder\".', NULL, '2026-11-30 13:52:45'),
(10, 10, 1, 'pengembalian_selesai', 'Pengembalian selesai', 'Kedua pihak telah mengonfirmasi pengembalian \"binder\".', NULL, '2026-11-30 13:52:45');

-- --------------------------------------------------------

--
-- Table structure for table `pertemuan`
--

CREATE TABLE `pertemuan` (
  `id` int(11) NOT NULL,
  `klaim_barang_id` int(11) NOT NULL,
  `pengusul_user_id` int(11) NOT NULL,
  `lokasi_usulan` varchar(255) NOT NULL,
  `waktu_usulan` datetime NOT NULL,
  `status` enum('Menunggu','Disetujui','Ditolak','Dibatalkan') NOT NULL DEFAULT 'Menunggu',
  `disetujui_pengklaim_pada` datetime DEFAULT NULL,
  `disetujui_pemilik_pada` datetime DEFAULT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `diperbarui_pada` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pertemuan`
--

INSERT INTO `pertemuan` (`id`, `klaim_barang_id`, `pengusul_user_id`, `lokasi_usulan`, `waktu_usulan`, `status`, `disetujui_pengklaim_pada`, `disetujui_pemilik_pada`, `dibuat_pada`, `diperbarui_pada`) VALUES
(1, 1, 7, 'Fakultas Matematika dan Ilmu Pengetahuan Alam (FMIPA)', '2026-12-01 20:33:00', 'Disetujui', '2026-11-30 21:45:22', '2026-11-30 21:40:18', '2026-11-30 13:33:57', '2026-11-30 13:45:22');

--
-- Triggers `pertemuan`
--
DELIMITER $$
CREATE TRIGGER `trg_pertemuan_before_insert` BEFORE INSERT ON `pertemuan` FOR EACH ROW BEGIN
    DECLARE v_status_klaim VARCHAR(20) DEFAULT NULL;
    DECLARE v_pengklaim_user_id INT(11) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status_klaim = NULL;

    SELECT status, pengklaim_user_id, pemilik_user_id
    INTO v_status_klaim, v_pengklaim_user_id, v_pemilik_user_id
    FROM klaim_barang
    WHERE id = NEW.klaim_barang_id
    FOR UPDATE;

    IF v_status_klaim <> 'Diterima'
        OR NEW.pengusul_user_id NOT IN (v_pengklaim_user_id, v_pemilik_user_id)
        OR NEW.status <> 'Menunggu'
        OR NEW.disetujui_pengklaim_pada IS NOT NULL
        OR NEW.disetujui_pemilik_pada IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Usulan pertemuan harus berasal dari pihak pada klaim yang diterima dan menunggu persetujuan.';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_pertemuan_before_update` BEFORE UPDATE ON `pertemuan` FOR EACH ROW BEGIN
    DECLARE v_status_klaim VARCHAR(20) DEFAULT NULL;
    DECLARE v_pengklaim_user_id INT(11) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status_klaim = NULL;

    IF NEW.klaim_barang_id <> OLD.klaim_barang_id
        OR NEW.pengusul_user_id <> OLD.pengusul_user_id
        OR OLD.status <> 'Menunggu' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Identitas atau usulan pertemuan yang sudah diputuskan tidak dapat diganti.';
    END IF;

    SELECT status, pengklaim_user_id, pemilik_user_id
    INTO v_status_klaim, v_pengklaim_user_id, v_pemilik_user_id
    FROM klaim_barang
    WHERE id = NEW.klaim_barang_id
    FOR UPDATE;

    IF v_status_klaim <> 'Diterima'
        OR NEW.pengusul_user_id NOT IN (v_pengklaim_user_id, v_pemilik_user_id) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pertemuan hanya dapat diperbarui oleh pihak pada klaim yang diterima.';
    END IF;

    IF NEW.status = 'Disetujui'
        AND (
            NEW.disetujui_pengklaim_pada IS NULL
            OR NEW.disetujui_pemilik_pada IS NULL
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pertemuan memerlukan persetujuan kedua pihak.';
    END IF;

    IF NEW.status <> 'Disetujui'
        AND NEW.disetujui_pengklaim_pada IS NOT NULL
        AND NEW.disetujui_pemilik_pada IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Status pertemuan harus Disetujui setelah kedua pihak menyetujui.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `pesan`
--

CREATE TABLE `pesan` (
  `id` int(11) NOT NULL,
  `klaim_barang_id` int(11) NOT NULL,
  `pengirim_user_id` int(11) NOT NULL,
  `penerima_user_id` int(11) NOT NULL,
  `isi` text NOT NULL,
  `dibuat_pada` timestamp NOT NULL DEFAULT current_timestamp(),
  `dibaca_pada` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pesan`
--

INSERT INTO `pesan` (`id`, `klaim_barang_id`, `pengirim_user_id`, `penerima_user_id`, `isi`, `dibuat_pada`, `dibaca_pada`) VALUES
(1, 1, 7, 10, 'halo', '2026-11-30 13:30:04', '2026-11-30 21:37:36');

--
-- Triggers `pesan`
--
DELIMITER $$
CREATE TRIGGER `trg_pesan_before_insert` BEFORE INSERT ON `pesan` FOR EACH ROW BEGIN
    DECLARE v_status_klaim VARCHAR(20) DEFAULT NULL;
    DECLARE v_pengklaim_user_id INT(11) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status_klaim = NULL;

    SELECT status, pengklaim_user_id, pemilik_user_id
    INTO v_status_klaim, v_pengklaim_user_id, v_pemilik_user_id
    FROM klaim_barang
    WHERE id = NEW.klaim_barang_id
    FOR UPDATE;

    IF v_status_klaim <> 'Diterima'
        OR NOT (
            (NEW.pengirim_user_id = v_pengklaim_user_id
                AND NEW.penerima_user_id = v_pemilik_user_id)
            OR
            (NEW.pengirim_user_id = v_pemilik_user_id
                AND NEW.penerima_user_id = v_pengklaim_user_id)
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pesan hanya dapat dikirim antar pihak pada klaim yang diterima.';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_pesan_before_update` BEFORE UPDATE ON `pesan` FOR EACH ROW BEGIN
    DECLARE v_status_klaim VARCHAR(20) DEFAULT NULL;
    DECLARE v_pengklaim_user_id INT(11) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_status_klaim = NULL;

    IF NEW.klaim_barang_id <> OLD.klaim_barang_id
        OR NEW.pengirim_user_id <> OLD.pengirim_user_id
        OR NEW.penerima_user_id <> OLD.penerima_user_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Klaim dan pihak dalam pesan tidak dapat diganti.';
    END IF;

    SELECT status, pengklaim_user_id, pemilik_user_id
    INTO v_status_klaim, v_pengklaim_user_id, v_pemilik_user_id
    FROM klaim_barang
    WHERE id = NEW.klaim_barang_id
    FOR UPDATE;

    IF v_status_klaim <> 'Diterima'
        OR NOT (
            (NEW.pengirim_user_id = v_pengklaim_user_id
                AND NEW.penerima_user_id = v_pemilik_user_id)
            OR
            (NEW.pengirim_user_id = v_pemilik_user_id
                AND NEW.penerima_user_id = v_pengklaim_user_id)
        ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Pesan hanya dapat diubah pada klaim yang diterima dan oleh para pihaknya.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `photo`
--

CREATE TABLE `photo` (
  `id` int(11) NOT NULL,
  `kategori` varchar(30) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reports`
--

CREATE TABLE `reports` (
  `id` int(11) NOT NULL,
  `isi` varchar(200) DEFAULT NULL,
  `status` varchar(10) DEFAULT 'Baru'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `klaim_barang`
--
ALTER TABLE `klaim_barang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_klaim_satu_diterima_per_laporan` (`laporan_diterima_id`),
  ADD KEY `idx_klaim_laporan_status_waktu` (`laporan_barang_id`,`status`,`dibuat_pada`),
  ADD KEY `idx_klaim_pengklaim_status_waktu` (`pengklaim_user_id`,`status`,`dibuat_pada`),
  ADD KEY `idx_klaim_pemilik_status_waktu` (`pemilik_user_id`,`status`,`dibuat_pada`),
  ADD KEY `fk_klaim_laporan_pemilik` (`laporan_barang_id`,`pemilik_user_id`);

--
-- Indexes for table `laporan_barang`
--
ALTER TABLE `laporan_barang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_laporan_barang_id_user` (`id`,`user_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_jenis_laporan` (`jenis_laporan`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_laporan_lokasi_kampus_id` (`lokasi_kampus_id`);

--
-- Indexes for table `login`
--
ALTER TABLE `login`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `lokasi_kampus`
--
ALTER TABLE `lokasi_kampus`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifikasi_penerima_baca_waktu` (`penerima_user_id`,`dibaca_pada`,`dibuat_pada`),
  ADD KEY `idx_notifikasi_klaim` (`klaim_barang_id`);

--
-- Indexes for table `pertemuan`
--
ALTER TABLE `pertemuan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pertemuan_klaim_status` (`klaim_barang_id`,`status`),
  ADD KEY `idx_pertemuan_waktu_status` (`waktu_usulan`,`status`),
  ADD KEY `fk_pertemuan_pengusul` (`pengusul_user_id`);

--
-- Indexes for table `pesan`
--
ALTER TABLE `pesan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pesan_klaim_waktu` (`klaim_barang_id`,`dibuat_pada`,`id`),
  ADD KEY `idx_pesan_penerima_baca` (`penerima_user_id`,`dibaca_pada`,`dibuat_pada`),
  ADD KEY `fk_pesan_pengirim` (`pengirim_user_id`);

--
-- Indexes for table `photo`
--
ALTER TABLE `photo`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `reports`
--
ALTER TABLE `reports`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `klaim_barang`
--
ALTER TABLE `klaim_barang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `laporan_barang`
--
ALTER TABLE `laporan_barang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `login`
--
ALTER TABLE `login`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `lokasi_kampus`
--
ALTER TABLE `lokasi_kampus`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `notifikasi`
--
ALTER TABLE `notifikasi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `pertemuan`
--
ALTER TABLE `pertemuan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `pesan`
--
ALTER TABLE `pesan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `photo`
--
ALTER TABLE `photo`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `reports`
--
ALTER TABLE `reports`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `klaim_barang`
--
ALTER TABLE `klaim_barang`
  ADD CONSTRAINT `fk_klaim_laporan_pemilik` FOREIGN KEY (`laporan_barang_id`,`pemilik_user_id`) REFERENCES `laporan_barang` (`id`, `user_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_klaim_pengklaim` FOREIGN KEY (`pengklaim_user_id`) REFERENCES `login` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `laporan_barang`
--
ALTER TABLE `laporan_barang`
  ADD CONSTRAINT `fk_laporan_lokasi_kampus` FOREIGN KEY (`lokasi_kampus_id`) REFERENCES `lokasi_kampus` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_laporan_user` FOREIGN KEY (`user_id`) REFERENCES `login` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD CONSTRAINT `fk_notifikasi_klaim` FOREIGN KEY (`klaim_barang_id`) REFERENCES `klaim_barang` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_notifikasi_penerima` FOREIGN KEY (`penerima_user_id`) REFERENCES `login` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `pertemuan`
--
ALTER TABLE `pertemuan`
  ADD CONSTRAINT `fk_pertemuan_klaim` FOREIGN KEY (`klaim_barang_id`) REFERENCES `klaim_barang` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pertemuan_pengusul` FOREIGN KEY (`pengusul_user_id`) REFERENCES `login` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `pesan`
--
ALTER TABLE `pesan`
  ADD CONSTRAINT `fk_pesan_klaim` FOREIGN KEY (`klaim_barang_id`) REFERENCES `klaim_barang` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pesan_penerima` FOREIGN KEY (`penerima_user_id`) REFERENCES `login` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pesan_pengirim` FOREIGN KEY (`pengirim_user_id`) REFERENCES `login` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
