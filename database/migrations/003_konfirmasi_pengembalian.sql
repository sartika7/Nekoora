-- Migration: persist both parties' return confirmations.
-- Requires 002_fitur_interaksi.sql to have been applied.
-- Run once. MariaDB DDL performs implicit commits; review and back up first.
-- Execution order:
-- 1. Run this migration to alter the table and create the replacement trigger.
-- 2. Run the verification query at the end; it must show both trigger names.
-- 3. Separately run the DROP TRIGGER statement shown there.
-- 4. Run the final verification query; it must show only the _v2 trigger.
-- Do not enable return confirmations until the old trigger has been dropped.
-- This migration intentionally does not drop the old trigger automatically.

ALTER TABLE klaim_barang
    DROP INDEX uq_klaim_satu_diterima_per_laporan,
    MODIFY COLUMN status
        ENUM('Menunggu', 'Diterima', 'Ditolak', 'Dibatalkan', 'Selesai')
        NOT NULL DEFAULT 'Menunggu',
    MODIFY COLUMN laporan_diterima_id INT(11)
        GENERATED ALWAYS AS (
            CASE WHEN status IN ('Diterima', 'Selesai') THEN laporan_barang_id ELSE NULL END
        ) PERSISTENT,
    ADD COLUMN konfirmasi_pengklaim_pada DATETIME DEFAULT NULL,
    ADD COLUMN konfirmasi_pemilik_pada DATETIME DEFAULT NULL,
    ADD UNIQUE KEY uq_klaim_satu_diterima_per_laporan (laporan_diterima_id);

DELIMITER $$

CREATE TRIGGER trg_klaim_barang_before_update_v2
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

    IF OLD.status = 'Menunggu' THEN
        IF NEW.status <> OLD.status
            AND NEW.status NOT IN ('Diterima', 'Ditolak', 'Dibatalkan') THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Transisi status klaim tidak valid.';
        END IF;

        IF NEW.konfirmasi_pengklaim_pada IS NOT NULL
            OR NEW.konfirmasi_pemilik_pada IS NOT NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Konfirmasi pengembalian hanya dapat diberikan pada klaim yang diterima.';
        END IF;

        IF NEW.status = 'Diterima' AND OLD.status <> 'Diterima' THEN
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
    ELSEIF OLD.status = 'Diterima' THEN
        IF NEW.status NOT IN ('Diterima', 'Selesai') THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Klaim yang diterima hanya dapat tetap diterima atau diselesaikan.';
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
                SET MESSAGE_TEXT = 'Klaim yang sudah ditutup tidak dapat diubah.';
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
            SET MESSAGE_TEXT = 'Status klaim harus Selesai setelah kedua pihak mengonfirmasi.';
    END IF;
END$$

DELIMITER ;

-- Step 2: verify the replacement exists before removing the old trigger.
-- Expected: exactly these two trigger names.
-- SELECT TRIGGER_NAME
-- FROM information_schema.TRIGGERS
-- WHERE TRIGGER_SCHEMA = DATABASE()
--   AND EVENT_OBJECT_TABLE = 'klaim_barang'
--   AND TRIGGER_NAME IN (
--       'trg_klaim_barang_before_update',
--       'trg_klaim_barang_before_update_v2'
--   );
--
-- Step 3: only after Step 2 returns both names, run this statement separately.
-- DROP TRIGGER `trg_klaim_barang_before_update`;
--
-- Step 4: verify the old trigger is gone and the replacement remains.
-- Expected: exactly trg_klaim_barang_before_update_v2.
-- SELECT TRIGGER_NAME
-- FROM information_schema.TRIGGERS
-- WHERE TRIGGER_SCHEMA = DATABASE()
--   AND EVENT_OBJECT_TABLE = 'klaim_barang'
--   AND TRIGGER_NAME IN (
--       'trg_klaim_barang_before_update',
--       'trg_klaim_barang_before_update_v2'
--   );
