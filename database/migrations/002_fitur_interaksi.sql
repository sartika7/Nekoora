-- Migration: claim, messaging, meeting, and notification data.
-- Requires 001_lokasi_kampus.sql to have been applied.
-- Run once. MariaDB DDL performs implicit commits; review and back up first.

ALTER TABLE laporan_barang
    ADD UNIQUE KEY uq_laporan_barang_id_user (id, user_id);

CREATE TABLE klaim_barang (
    id INT(11) NOT NULL AUTO_INCREMENT,
    laporan_barang_id INT(11) NOT NULL,
    pengklaim_user_id INT(11) NOT NULL,
    pemilik_user_id INT(11) NOT NULL,
    status ENUM('Menunggu', 'Diterima', 'Ditolak', 'Dibatalkan') NOT NULL DEFAULT 'Menunggu',
    catatan_pengklaim TEXT DEFAULT NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    laporan_diterima_id INT(11)
        GENERATED ALWAYS AS (
            CASE WHEN status = 'Diterima' THEN laporan_barang_id ELSE NULL END
        ) PERSISTENT,
    PRIMARY KEY (id),
    UNIQUE KEY uq_klaim_satu_diterima_per_laporan (laporan_diterima_id),
    KEY idx_klaim_laporan_status_waktu (laporan_barang_id, status, dibuat_pada),
    KEY idx_klaim_pengklaim_status_waktu (pengklaim_user_id, status, dibuat_pada),
    KEY idx_klaim_pemilik_status_waktu (pemilik_user_id, status, dibuat_pada),
    CONSTRAINT fk_klaim_laporan_pemilik
        FOREIGN KEY (laporan_barang_id, pemilik_user_id)
        REFERENCES laporan_barang (id, user_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_klaim_pengklaim
        FOREIGN KEY (pengklaim_user_id)
        REFERENCES login (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pesan (
    id INT(11) NOT NULL AUTO_INCREMENT,
    klaim_barang_id INT(11) NOT NULL,
    pengirim_user_id INT(11) NOT NULL,
    penerima_user_id INT(11) NOT NULL,
    isi TEXT NOT NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dibaca_pada DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_pesan_klaim_waktu (klaim_barang_id, dibuat_pada, id),
    KEY idx_pesan_penerima_baca (penerima_user_id, dibaca_pada, dibuat_pada),
    CONSTRAINT fk_pesan_klaim
        FOREIGN KEY (klaim_barang_id)
        REFERENCES klaim_barang (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pesan_pengirim
        FOREIGN KEY (pengirim_user_id)
        REFERENCES login (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pesan_penerima
        FOREIGN KEY (penerima_user_id)
        REFERENCES login (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pertemuan (
    id INT(11) NOT NULL AUTO_INCREMENT,
    klaim_barang_id INT(11) NOT NULL,
    pengusul_user_id INT(11) NOT NULL,
    lokasi_usulan VARCHAR(255) NOT NULL,
    waktu_usulan DATETIME NOT NULL,
    status ENUM('Menunggu', 'Disetujui', 'Ditolak', 'Dibatalkan') NOT NULL DEFAULT 'Menunggu',
    disetujui_pengklaim_pada DATETIME DEFAULT NULL,
    disetujui_pemilik_pada DATETIME DEFAULT NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pertemuan_klaim_status (klaim_barang_id, status),
    KEY idx_pertemuan_waktu_status (waktu_usulan, status),
    CONSTRAINT fk_pertemuan_klaim
        FOREIGN KEY (klaim_barang_id)
        REFERENCES klaim_barang (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pertemuan_pengusul
        FOREIGN KEY (pengusul_user_id)
        REFERENCES login (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifikasi (
    id INT(11) NOT NULL AUTO_INCREMENT,
    penerima_user_id INT(11) NOT NULL,
    klaim_barang_id INT(11) DEFAULT NULL,
    jenis VARCHAR(50) NOT NULL,
    judul VARCHAR(150) NOT NULL,
    isi TEXT NOT NULL,
    dibaca_pada DATETIME DEFAULT NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifikasi_penerima_baca_waktu (penerima_user_id, dibaca_pada, dibuat_pada),
    KEY idx_notifikasi_klaim (klaim_barang_id),
    CONSTRAINT fk_notifikasi_penerima
        FOREIGN KEY (penerima_user_id)
        REFERENCES login (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_notifikasi_klaim
        FOREIGN KEY (klaim_barang_id)
        REFERENCES klaim_barang (id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$

CREATE TRIGGER trg_klaim_barang_before_insert
BEFORE INSERT ON klaim_barang
FOR EACH ROW
BEGIN
    DECLARE v_jenis_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_pemilik_user_id = NULL;

    IF NEW.status <> 'Menunggu' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Klaim baru harus berstatus Menunggu.';
    END IF;

    SELECT user_id, jenis_laporan, status
    INTO v_pemilik_user_id, v_jenis_laporan, v_status_laporan
    FROM laporan_barang
    WHERE id = NEW.laporan_barang_id
    FOR UPDATE;

    IF v_pemilik_user_id IS NULL
        OR v_jenis_laporan <> 'Temuan'
        OR v_status_laporan <> 'Aktif'
        OR NEW.pemilik_user_id <> v_pemilik_user_id
        OR NEW.pengklaim_user_id = v_pemilik_user_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Klaim hanya dapat dibuat untuk laporan Temuan Aktif oleh bukan pemiliknya.';
    END IF;
END$$

CREATE TRIGGER trg_klaim_barang_before_update
BEFORE UPDATE ON klaim_barang
FOR EACH ROW
BEGIN
    DECLARE v_jenis_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_status_laporan VARCHAR(20) DEFAULT NULL;
    DECLARE v_pemilik_user_id INT(11) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_pemilik_user_id = NULL;

    IF NEW.laporan_barang_id <> OLD.laporan_barang_id
        OR NEW.pengklaim_user_id <> OLD.pengklaim_user_id
        OR NEW.pemilik_user_id <> OLD.pemilik_user_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Laporan dan pihak dalam klaim tidak dapat diganti.';
    END IF;

    IF NEW.status <> OLD.status THEN
        IF OLD.status <> 'Menunggu'
            OR NEW.status NOT IN ('Diterima', 'Ditolak', 'Dibatalkan') THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Transisi status klaim tidak valid.';
        END IF;

        IF NEW.status = 'Diterima' THEN
            SELECT jenis_laporan, status, user_id
            INTO v_jenis_laporan, v_status_laporan, v_pemilik_user_id
            FROM laporan_barang
            WHERE id = NEW.laporan_barang_id
            FOR UPDATE;

            IF v_pemilik_user_id IS NULL
                OR v_jenis_laporan <> 'Temuan'
                OR v_status_laporan <> 'Aktif' THEN
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Klaim hanya dapat diterima untuk laporan Temuan Aktif.';
            END IF;
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_pesan_before_insert
BEFORE INSERT ON pesan
FOR EACH ROW
BEGIN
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
END$$

CREATE TRIGGER trg_pesan_before_update
BEFORE UPDATE ON pesan
FOR EACH ROW
BEGIN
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
END$$

CREATE TRIGGER trg_pertemuan_before_insert
BEFORE INSERT ON pertemuan
FOR EACH ROW
BEGIN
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
END$$

CREATE TRIGGER trg_pertemuan_before_update
BEFORE UPDATE ON pertemuan
FOR EACH ROW
BEGIN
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
END$$

DELIMITER ;
