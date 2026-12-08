-- Migration: support responses to lost-item reports without replacing existing claims.
-- Do not execute until separately approved. Back up the database first.
-- MariaDB DDL can implicitly commit. This migration is not transactional and must
-- not be treated as reversible by ROLLBACK; recover from a backup or an explicit
-- compensating migration if a later statement fails.
--
-- The preflight procedure reads metadata and claim/report types only. It signals
-- an error before the table ALTER when an expected pre-migration invariant fails.
-- This SQL file cannot force every client to stop after an error. Run it only
-- with a SQL client/batch runner configured to abort on the first failed
-- statement. Do not use a client that continues executing the script after a
-- failed CALL, CREATE, ALTER, or DROP statement.
-- If preflight signals an error, no table migration DDL has run; remove the
-- temporary routine manually if the client stopped before its DROP:
-- DROP PROCEDURE IF EXISTS nekoora_find_004_preflight;
--
DROP PROCEDURE IF EXISTS nekoora_find_004_preflight;

DELIMITER $$

CREATE PROCEDURE nekoora_find_004_preflight()
BEGIN
    DECLARE v_table_count INT DEFAULT 0;
    DECLARE v_innodb_count INT DEFAULT 0;
    DECLARE v_required_column_count INT DEFAULT 0;
    DECLARE v_report_required_column_count INT DEFAULT 0;
    DECLARE v_status_type VARCHAR(512) DEFAULT '';
    DECLARE v_status_default VARCHAR(64) DEFAULT '';
    DECLARE v_status_nullable VARCHAR(3) DEFAULT '';
    DECLARE v_confirmation_count INT DEFAULT 0;
    DECLARE v_new_column_count INT DEFAULT 0;
    DECLARE v_generated_key_count INT DEFAULT 0;
    DECLARE v_accepted_index_column_count INT DEFAULT 0;
    DECLARE v_accepted_index_unique_count INT DEFAULT 0;
    DECLARE v_report_owner_index_column_count INT DEFAULT 0;
    DECLARE v_report_owner_index_unique_count INT DEFAULT 0;
    DECLARE v_missing_foreign_key_count INT DEFAULT 0;
    DECLARE v_actual_foreign_key_column_count INT DEFAULT 0;
    DECLARE v_legacy_insert_count INT DEFAULT 0;
    DECLARE v_legacy_update_count INT DEFAULT 0;
    DECLARE v_conflicting_trigger_count INT DEFAULT 0;
    DECLARE v_misclassified_claim_count INT DEFAULT 0;

    SELECT COUNT(*), COALESCE(SUM(ENGINE = 'InnoDB'), 0)
    INTO v_table_count, v_innodb_count
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN (
          'login', 'laporan_barang', 'klaim_barang', 'pesan', 'pertemuan', 'notifikasi'
      );
    IF v_table_count <> 6 OR v_innodb_count <> 6 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: tabel wajib tidak lengkap atau bukan InnoDB.';
    END IF;

    SELECT COUNT(*)
    INTO v_required_column_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME IN (
          'id', 'laporan_barang_id', 'pengklaim_user_id', 'pemilik_user_id',
          'status', 'catatan_pengklaim', 'dibuat_pada', 'diperbarui_pada',
          'laporan_diterima_id', 'konfirmasi_pengklaim_pada', 'konfirmasi_pemilik_pada'
      );
    IF v_required_column_count <> 11 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: struktur dasar klaim atau konfirmasi tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_report_required_column_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'laporan_barang'
      AND COLUMN_NAME IN ('id', 'user_id', 'jenis_laporan', 'status');
    IF v_report_required_column_count <> 4 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: kolom laporan yang dibutuhkan trigger tidak lengkap.';
    END IF;

    SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE
    INTO v_status_type, v_status_default, v_status_nullable
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'status';
    IF LOWER(v_status_type) NOT LIKE '%''menunggu''%'
        OR LOWER(v_status_type) NOT LIKE '%''diterima''%'
        OR LOWER(v_status_type) NOT LIKE '%''ditolak''%'
        OR LOWER(v_status_type) NOT LIKE '%''dibatalkan''%'
        OR LOWER(v_status_type) NOT LIKE '%''selesai''%'
        OR v_status_nullable <> 'NO'
        OR v_status_default IS NULL
        OR LOWER(v_status_default) NOT IN ('''menunggu''', 'menunggu') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: enum status klaim tidak mendukung alur pengembalian.';
    END IF;

    SELECT COUNT(*)
    INTO v_confirmation_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME IN ('konfirmasi_pengklaim_pada', 'konfirmasi_pemilik_pada')
      AND DATA_TYPE = 'datetime'
      AND IS_NULLABLE = 'YES';
    IF v_confirmation_count <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: kolom konfirmasi nullable tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_new_column_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME IN ('jenis_pengajuan', 'lokasi_ditemukan', 'waktu_ditemukan');
    IF v_new_column_count <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: setidaknya satu kolom baru sudah ada.';
    END IF;

    SELECT COUNT(*)
    INTO v_generated_key_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'laporan_diterima_id'
      AND DATA_TYPE = 'int'
      AND IS_NULLABLE = 'YES'
      AND EXTRA LIKE '%STORED GENERATED%'
      AND LOWER(
          REPLACE(
              REPLACE(
                  REPLACE(
                      REPLACE(
                          REPLACE(GENERATION_EXPRESSION, '`', ''),
                          ' ', ''
                      ),
                      CHAR(9), ''
                  ),
                  '(', ''
              ),
              ')', ''
          )
      ) = 'casewhenstatusin''diterima'',''selesai''thenlaporan_barang_idelsenullend';
    IF v_generated_key_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: generated key penerimaan klaim tidak sesuai.';
    END IF;

    SELECT COUNT(*),
           COALESCE(SUM(NON_UNIQUE = 0 AND SEQ_IN_INDEX = 1
               AND COLUMN_NAME = 'laporan_diterima_id'), 0)
    INTO v_accepted_index_column_count, v_accepted_index_unique_count
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND INDEX_NAME = 'uq_klaim_satu_diterima_per_laporan';
    IF v_accepted_index_column_count <> 1 OR v_accepted_index_unique_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: indeks unik satu pengajuan diterima tidak sesuai.';
    END IF;

    SELECT COUNT(*),
           COALESCE(SUM(
               NON_UNIQUE = 0
               AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'id')
                   OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'user_id'))
           ), 0)
    INTO v_report_owner_index_column_count, v_report_owner_index_unique_count
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'laporan_barang'
      AND INDEX_NAME = 'uq_laporan_barang_id_user';
    IF v_report_owner_index_column_count <> 2 OR v_report_owner_index_unique_count <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: indeks unik pasangan laporan-pemilik tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_missing_foreign_key_count
    FROM (
        SELECT 'klaim_barang' AS table_name, 'fk_klaim_laporan_pemilik' AS constraint_name,
               'laporan_barang_id' AS column_name, 'laporan_barang' AS referenced_table,
               'id' AS referenced_column, 'CASCADE' AS update_rule, 'RESTRICT' AS delete_rule
        UNION ALL
        SELECT 'klaim_barang', 'fk_klaim_laporan_pemilik', 'pemilik_user_id',
               'laporan_barang', 'user_id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'klaim_barang', 'fk_klaim_pengklaim', 'pengklaim_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pesan', 'fk_pesan_klaim', 'klaim_barang_id',
               'klaim_barang', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pesan', 'fk_pesan_pengirim', 'pengirim_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pesan', 'fk_pesan_penerima', 'penerima_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pertemuan', 'fk_pertemuan_klaim', 'klaim_barang_id',
               'klaim_barang', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pertemuan', 'fk_pertemuan_pengusul', 'pengusul_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'notifikasi', 'fk_notifikasi_penerima', 'penerima_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'notifikasi', 'fk_notifikasi_klaim', 'klaim_barang_id',
               'klaim_barang', 'id', 'CASCADE', 'SET NULL'
    ) AS expected_fk
    LEFT JOIN information_schema.KEY_COLUMN_USAGE AS actual_fk
      ON actual_fk.TABLE_SCHEMA = DATABASE()
     AND actual_fk.TABLE_NAME = expected_fk.table_name
     AND actual_fk.CONSTRAINT_NAME = expected_fk.constraint_name
     AND actual_fk.COLUMN_NAME = expected_fk.column_name
     AND actual_fk.REFERENCED_TABLE_NAME = expected_fk.referenced_table
     AND actual_fk.REFERENCED_COLUMN_NAME = expected_fk.referenced_column
    LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS AS fk_rules
      ON fk_rules.CONSTRAINT_SCHEMA = DATABASE()
     AND fk_rules.TABLE_NAME = expected_fk.table_name
     AND fk_rules.CONSTRAINT_NAME = expected_fk.constraint_name
    WHERE actual_fk.CONSTRAINT_NAME IS NULL
       OR COALESCE(fk_rules.UPDATE_RULE, '') <> expected_fk.update_rule
       OR COALESCE(fk_rules.DELETE_RULE, '') <> expected_fk.delete_rule;

    SELECT COUNT(*)
    INTO v_actual_foreign_key_column_count
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND (
          (TABLE_NAME = 'klaim_barang'
              AND CONSTRAINT_NAME IN ('fk_klaim_laporan_pemilik', 'fk_klaim_pengklaim'))
          OR (TABLE_NAME = 'pesan'
              AND CONSTRAINT_NAME IN ('fk_pesan_klaim', 'fk_pesan_pengirim', 'fk_pesan_penerima'))
          OR (TABLE_NAME = 'pertemuan'
              AND CONSTRAINT_NAME IN ('fk_pertemuan_klaim', 'fk_pertemuan_pengusul'))
          OR (TABLE_NAME = 'notifikasi'
              AND CONSTRAINT_NAME IN ('fk_notifikasi_penerima', 'fk_notifikasi_klaim'))
      );
    IF v_missing_foreign_key_count <> 0 OR v_actual_foreign_key_column_count <> 10 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: foreign key atau aturan referensial wajib tidak sesuai.';
    END IF;

    SELECT
        COALESCE(SUM(TRIGGER_NAME = 'trg_klaim_barang_before_insert'), 0),
        COALESCE(SUM(TRIGGER_NAME = 'trg_klaim_barang_before_update_v2'), 0),
        COALESCE(SUM(TRIGGER_NAME IN (
            'trg_klaim_barang_before_update',
            'trg_klaim_barang_before_insert_v2',
            'trg_klaim_barang_before_update_v3'
        )), 0)
    INTO v_legacy_insert_count, v_legacy_update_count, v_conflicting_trigger_count
    FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE()
      AND EVENT_OBJECT_TABLE = 'klaim_barang';
    IF v_legacy_insert_count <> 1
        OR v_legacy_update_count <> 1
        OR v_conflicting_trigger_count <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: kombinasi trigger klaim sebelum migrasi tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_misclassified_claim_count
    FROM klaim_barang AS k
    INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
    WHERE COALESCE(lb.jenis_laporan, '') <> 'Temuan';
    IF v_misclassified_claim_count <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Migrasi 004 dihentikan: klaim lama tidak seluruhnya terkait laporan Temuan.';
    END IF;
END$$

DELIMITER ;

-- A failed CALL must abort the client script. The following ALTER is safe to
-- reach only after the preflight CALL succeeds.
CALL nekoora_find_004_preflight();
DROP PROCEDURE nekoora_find_004_preflight;

ALTER TABLE klaim_barang
    ADD COLUMN jenis_pengajuan
        ENUM('klaim_temuan', 'respons_kehilangan')
        NOT NULL DEFAULT 'klaim_temuan'
        AFTER pemilik_user_id,
    ADD COLUMN lokasi_ditemukan VARCHAR(255) DEFAULT NULL
        AFTER catatan_pengklaim,
    ADD COLUMN waktu_ditemukan DATETIME DEFAULT NULL
        AFTER lokasi_ditemukan;

DELIMITER $$

CREATE TRIGGER trg_klaim_barang_before_insert_v2
BEFORE INSERT ON klaim_barang
FOR EACH ROW
BEGIN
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
END$$

CREATE TRIGGER trg_klaim_barang_before_update_v3
BEFORE UPDATE ON klaim_barang
FOR EACH ROW
BEGIN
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
END$$

DELIMITER ;

-- The new triggers are in place before the legacy Temuan-only triggers are removed.
-- Existing claim data and all other indexes/foreign keys remain unchanged.
DROP TRIGGER trg_klaim_barang_before_insert;
DROP TRIGGER trg_klaim_barang_before_update_v2;

-- Postflight validates the resulting schema and essential trigger clauses.
-- A failure here means DDL has already run; do not assume ROLLBACK can undo it.
-- Inspect the metadata output below and recover from a backup or an explicit
-- compensating migration. If the client stopped on an error, remove the
-- temporary routine manually:
-- DROP PROCEDURE IF EXISTS nekoora_find_004_postflight;
DROP PROCEDURE IF EXISTS nekoora_find_004_postflight;

DELIMITER $$

CREATE PROCEDURE nekoora_find_004_postflight()
BEGIN
    DECLARE v_table_count INT DEFAULT 0;
    DECLARE v_innodb_count INT DEFAULT 0;
    DECLARE v_new_column_count INT DEFAULT 0;
    DECLARE v_report_required_column_count INT DEFAULT 0;
    DECLARE v_application_column_ok INT DEFAULT 0;
    DECLARE v_location_column_ok INT DEFAULT 0;
    DECLARE v_time_column_ok INT DEFAULT 0;
    DECLARE v_status_type VARCHAR(512) DEFAULT '';
    DECLARE v_status_default VARCHAR(64) DEFAULT '';
    DECLARE v_status_nullable VARCHAR(3) DEFAULT '';
    DECLARE v_confirmation_count INT DEFAULT 0;
    DECLARE v_generated_key_count INT DEFAULT 0;
    DECLARE v_accepted_index_column_count INT DEFAULT 0;
    DECLARE v_accepted_index_unique_count INT DEFAULT 0;
    DECLARE v_report_owner_index_column_count INT DEFAULT 0;
    DECLARE v_report_owner_index_unique_count INT DEFAULT 0;
    DECLARE v_missing_foreign_key_count INT DEFAULT 0;
    DECLARE v_actual_foreign_key_column_count INT DEFAULT 0;
    DECLARE v_new_insert_count INT DEFAULT 0;
    DECLARE v_new_update_count INT DEFAULT 0;
    DECLARE v_legacy_trigger_count INT DEFAULT 0;
    DECLARE v_insert_trigger_body LONGTEXT DEFAULT NULL;
    DECLARE v_update_trigger_body LONGTEXT DEFAULT NULL;
    DECLARE v_misclassified_claim_count INT DEFAULT 0;

    SELECT COUNT(*), COALESCE(SUM(ENGINE = 'InnoDB'), 0)
    INTO v_table_count, v_innodb_count
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN (
          'login', 'laporan_barang', 'klaim_barang', 'pesan', 'pertemuan', 'notifikasi'
      );
    IF v_table_count <> 6 OR v_innodb_count <> 6 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: tabel wajib tidak lengkap atau bukan InnoDB.';
    END IF;

    SELECT COUNT(*)
    INTO v_new_column_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME IN ('jenis_pengajuan', 'lokasi_ditemukan', 'waktu_ditemukan');
    IF v_new_column_count <> 3 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: tidak semua kolom baru ditemukan.';
    END IF;

    SELECT COUNT(*)
    INTO v_report_required_column_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'laporan_barang'
      AND COLUMN_NAME IN ('id', 'user_id', 'jenis_laporan', 'status');
    IF v_report_required_column_count <> 4 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: kolom laporan yang dibutuhkan trigger tidak lengkap.';
    END IF;

    SELECT COUNT(*)
    INTO v_application_column_ok
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'jenis_pengajuan'
      AND DATA_TYPE = 'enum'
      AND IS_NULLABLE = 'NO'
      AND LOWER(COLUMN_TYPE) LIKE '%''klaim_temuan''%'
      AND LOWER(COLUMN_TYPE) LIKE '%''respons_kehilangan''%'
      AND LOWER(COLUMN_DEFAULT) IN ('''klaim_temuan''', 'klaim_temuan');
    IF v_application_column_ok <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: enum/default jenis pengajuan tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_location_column_ok
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'lokasi_ditemukan'
      AND DATA_TYPE = 'varchar'
      AND CHARACTER_MAXIMUM_LENGTH = 255
      AND IS_NULLABLE = 'YES'
      AND (
          COLUMN_DEFAULT IS NULL
          OR UPPER(TRIM(COLUMN_DEFAULT)) = 'NULL'
      );
    IF v_location_column_ok <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: lokasi_ditemukan harus VARCHAR(255) nullable.';
    END IF;

    SELECT COUNT(*)
    INTO v_time_column_ok
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'waktu_ditemukan'
      AND DATA_TYPE = 'datetime'
      AND IS_NULLABLE = 'YES'
      AND (
          COLUMN_DEFAULT IS NULL
          OR UPPER(TRIM(COLUMN_DEFAULT)) = 'NULL'
      );
    IF v_time_column_ok <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: waktu_ditemukan harus DATETIME nullable.';
    END IF;

    SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE
    INTO v_status_type, v_status_default, v_status_nullable
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'status';
    IF LOWER(v_status_type) NOT LIKE '%''menunggu''%'
        OR LOWER(v_status_type) NOT LIKE '%''diterima''%'
        OR LOWER(v_status_type) NOT LIKE '%''ditolak''%'
        OR LOWER(v_status_type) NOT LIKE '%''dibatalkan''%'
        OR LOWER(v_status_type) NOT LIKE '%''selesai''%'
        OR v_status_nullable <> 'NO'
        OR v_status_default IS NULL
        OR LOWER(v_status_default) NOT IN ('''menunggu''', 'menunggu') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: enum status klaim berubah atau tidak lengkap.';
    END IF;

    SELECT COUNT(*)
    INTO v_confirmation_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME IN ('konfirmasi_pengklaim_pada', 'konfirmasi_pemilik_pada')
      AND DATA_TYPE = 'datetime'
      AND IS_NULLABLE = 'YES';
    IF v_confirmation_count <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: kolom konfirmasi pengembalian tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_generated_key_count
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND COLUMN_NAME = 'laporan_diterima_id'
      AND DATA_TYPE = 'int'
      AND IS_NULLABLE = 'YES'
      AND EXTRA LIKE '%STORED GENERATED%'
      AND LOWER(
          REPLACE(
              REPLACE(
                  REPLACE(
                      REPLACE(
                          REPLACE(GENERATION_EXPRESSION, '`', ''),
                          ' ', ''
                      ),
                      CHAR(9), ''
                  ),
                  '(', ''
              ),
              ')', ''
          )
      ) = 'casewhenstatusin''diterima'',''selesai''thenlaporan_barang_idelsenullend';
    IF v_generated_key_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: generated key klaim diterima/selesai tidak sesuai.';
    END IF;

    SELECT COUNT(*),
           COALESCE(SUM(NON_UNIQUE = 0 AND SEQ_IN_INDEX = 1
               AND COLUMN_NAME = 'laporan_diterima_id'), 0)
    INTO v_accepted_index_column_count, v_accepted_index_unique_count
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'klaim_barang'
      AND INDEX_NAME = 'uq_klaim_satu_diterima_per_laporan';
    IF v_accepted_index_column_count <> 1 OR v_accepted_index_unique_count <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: indeks unik klaim diterima tidak sesuai.';
    END IF;

    SELECT COUNT(*),
           COALESCE(SUM(
               NON_UNIQUE = 0
               AND ((SEQ_IN_INDEX = 1 AND COLUMN_NAME = 'id')
                   OR (SEQ_IN_INDEX = 2 AND COLUMN_NAME = 'user_id'))
           ), 0)
    INTO v_report_owner_index_column_count, v_report_owner_index_unique_count
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'laporan_barang'
      AND INDEX_NAME = 'uq_laporan_barang_id_user';
    IF v_report_owner_index_column_count <> 2 OR v_report_owner_index_unique_count <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: indeks unik pasangan laporan-pemilik tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_missing_foreign_key_count
    FROM (
        SELECT 'klaim_barang' AS table_name, 'fk_klaim_laporan_pemilik' AS constraint_name,
               'laporan_barang_id' AS column_name, 'laporan_barang' AS referenced_table,
               'id' AS referenced_column, 'CASCADE' AS update_rule, 'RESTRICT' AS delete_rule
        UNION ALL
        SELECT 'klaim_barang', 'fk_klaim_laporan_pemilik', 'pemilik_user_id',
               'laporan_barang', 'user_id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'klaim_barang', 'fk_klaim_pengklaim', 'pengklaim_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pesan', 'fk_pesan_klaim', 'klaim_barang_id',
               'klaim_barang', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pesan', 'fk_pesan_pengirim', 'pengirim_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pesan', 'fk_pesan_penerima', 'penerima_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pertemuan', 'fk_pertemuan_klaim', 'klaim_barang_id',
               'klaim_barang', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'pertemuan', 'fk_pertemuan_pengusul', 'pengusul_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'notifikasi', 'fk_notifikasi_penerima', 'penerima_user_id',
               'login', 'id', 'CASCADE', 'RESTRICT'
        UNION ALL
        SELECT 'notifikasi', 'fk_notifikasi_klaim', 'klaim_barang_id',
               'klaim_barang', 'id', 'CASCADE', 'SET NULL'
    ) AS expected_fk
    LEFT JOIN information_schema.KEY_COLUMN_USAGE AS actual_fk
      ON actual_fk.TABLE_SCHEMA = DATABASE()
     AND actual_fk.TABLE_NAME = expected_fk.table_name
     AND actual_fk.CONSTRAINT_NAME = expected_fk.constraint_name
     AND actual_fk.COLUMN_NAME = expected_fk.column_name
     AND actual_fk.REFERENCED_TABLE_NAME = expected_fk.referenced_table
     AND actual_fk.REFERENCED_COLUMN_NAME = expected_fk.referenced_column
    LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS AS fk_rules
      ON fk_rules.CONSTRAINT_SCHEMA = DATABASE()
     AND fk_rules.TABLE_NAME = expected_fk.table_name
     AND fk_rules.CONSTRAINT_NAME = expected_fk.constraint_name
    WHERE actual_fk.CONSTRAINT_NAME IS NULL
       OR COALESCE(fk_rules.UPDATE_RULE, '') <> expected_fk.update_rule
       OR COALESCE(fk_rules.DELETE_RULE, '') <> expected_fk.delete_rule;

    SELECT COUNT(*)
    INTO v_actual_foreign_key_column_count
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND (
          (TABLE_NAME = 'klaim_barang'
              AND CONSTRAINT_NAME IN ('fk_klaim_laporan_pemilik', 'fk_klaim_pengklaim'))
          OR (TABLE_NAME = 'pesan'
              AND CONSTRAINT_NAME IN ('fk_pesan_klaim', 'fk_pesan_pengirim', 'fk_pesan_penerima'))
          OR (TABLE_NAME = 'pertemuan'
              AND CONSTRAINT_NAME IN ('fk_pertemuan_klaim', 'fk_pertemuan_pengusul'))
          OR (TABLE_NAME = 'notifikasi'
              AND CONSTRAINT_NAME IN ('fk_notifikasi_penerima', 'fk_notifikasi_klaim'))
      );
    IF v_missing_foreign_key_count <> 0 OR v_actual_foreign_key_column_count <> 10 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: foreign key atau aturan referensial berubah.';
    END IF;

    SELECT
        COALESCE(SUM(
            TRIGGER_NAME = 'trg_klaim_barang_before_insert_v2'
            AND ACTION_TIMING = 'BEFORE'
            AND EVENT_MANIPULATION = 'INSERT'
        ), 0),
        COALESCE(SUM(
            TRIGGER_NAME = 'trg_klaim_barang_before_update_v3'
            AND ACTION_TIMING = 'BEFORE'
            AND EVENT_MANIPULATION = 'UPDATE'
        ), 0),
        COALESCE(SUM(TRIGGER_NAME IN (
            'trg_klaim_barang_before_insert',
            'trg_klaim_barang_before_update',
            'trg_klaim_barang_before_update_v2'
        )), 0)
    INTO v_new_insert_count, v_new_update_count, v_legacy_trigger_count
    FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE()
      AND EVENT_OBJECT_TABLE = 'klaim_barang';

    SELECT
        MAX(CASE WHEN TRIGGER_NAME = 'trg_klaim_barang_before_insert_v2'
                AND ACTION_TIMING = 'BEFORE'
                AND EVENT_MANIPULATION = 'INSERT'
            THEN ACTION_STATEMENT END),
        MAX(CASE WHEN TRIGGER_NAME = 'trg_klaim_barang_before_update_v3'
                AND ACTION_TIMING = 'BEFORE'
                AND EVENT_MANIPULATION = 'UPDATE'
            THEN ACTION_STATEMENT END)
    INTO v_insert_trigger_body, v_update_trigger_body
    FROM information_schema.TRIGGERS
    WHERE TRIGGER_SCHEMA = DATABASE()
      AND EVENT_OBJECT_TABLE = 'klaim_barang';

    SET v_insert_trigger_body = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
        LOWER(COALESCE(v_insert_trigger_body, '')),
        '`', ''), ' ', ''), CHAR(9), ''), CHAR(10), ''), CHAR(13), '');
    SET v_update_trigger_body = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(
        LOWER(COALESCE(v_update_trigger_body, '')),
        '`', ''), ' ', ''), CHAR(9), ''), CHAR(10), ''), CHAR(13), '');

    -- These checks require complete normalized critical predicates, not
    -- isolated keywords. They are textual checks, not SQL AST proofs.
    IF v_new_insert_count <> 1
        OR v_new_update_count <> 1
        OR v_legacy_trigger_count <> 0
        OR LOCATE(
            'ifnew.jenis_pengajuanisnullornew.jenis_pengajuannotin(''klaim_temuan'',''respons_kehilangan'')then',
            v_insert_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.jenis_pengajuanisnullornew.jenis_pengajuannotin(''klaim_temuan'',''respons_kehilangan'')thensignalsqlstate''45000''setmessage_text=''jenispengajuantidakvalid.'';endif;',
            v_insert_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.status<>''menunggu''thensignalsqlstate''45000''',
            v_insert_trigger_body
        ) = 0
        OR LOCATE(
            'selectuser_id,jenis_laporan,statusintov_pemilik_user_id,v_jenis_laporan,v_status_laporanfromlaporan_barangwhereid=new.laporan_barang_idforupdate',
            v_insert_trigger_body
        ) = 0
        OR LOCATE(
            'ifv_pemilik_user_idisnullorv_status_laporan<>''aktif''ornew.pemilik_user_id<>v_pemilik_user_idornew.pengklaim_user_id=v_pemilik_user_idor(new.jenis_pengajuan=''klaim_temuan''andv_jenis_laporan<>''temuan'')or(new.jenis_pengajuan=''respons_kehilangan''andv_jenis_laporan<>''kehilangan'')or(new.jenis_pengajuan=''klaim_temuan''and(new.lokasi_ditemukanisnotnullornew.waktu_ditemukanisnotnull))thensignalsqlstate''45000''',
            v_insert_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.jenis_pengajuanisnullornew.jenis_pengajuannotin(''klaim_temuan'',''respons_kehilangan'')then',
            v_insert_trigger_body
        ) > LOCATE(
            'selectuser_id,jenis_laporan,statusintov_pemilik_user_id,v_jenis_laporan,v_status_laporanfromlaporan_barangwhereid=new.laporan_barang_idforupdate',
            v_insert_trigger_body
        )
        OR LOCATE(
            'ifnew.laporan_barang_id<>old.laporan_barang_idornew.pengklaim_user_id<>old.pengklaim_user_idornew.pemilik_user_id<>old.pemilik_user_idornew.jenis_pengajuan<>old.jenis_pengajuanornot(new.lokasi_ditemukan<=>old.lokasi_ditemukan)ornot(new.waktu_ditemukan<=>old.waktu_ditemukan)thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifold.status=''menunggu''then',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.status<>old.statusandnew.statusnotin(''diterima'',''ditolak'',''dibatalkan'')thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.konfirmasi_pengklaim_padaisnotnullornew.konfirmasi_pemilik_padaisnotnullthensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.status=''diterima''andold.status<>''diterima''then',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'selectjenis_laporan,status,user_idintov_jenis_laporan,v_status_laporan,v_pemilik_user_idfromlaporan_barangwhereid=new.laporan_barang_idforupdate',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifv_pemilik_user_idisnullorv_status_laporan<>''aktif''orv_pemilik_user_id<>new.pemilik_user_idor(new.jenis_pengajuan=''klaim_temuan''andv_jenis_laporan<>''temuan'')or(new.jenis_pengajuan=''respons_kehilangan''andv_jenis_laporan<>''kehilangan'')thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'elseifold.status=''diterima''then',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.statusnotin(''diterima'',''selesai'')thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'if(old.konfirmasi_pengklaim_padaisnotnullandnot(new.konfirmasi_pengklaim_pada<=>old.konfirmasi_pengklaim_pada))or(old.konfirmasi_pemilik_padaisnotnullandnot(new.konfirmasi_pemilik_pada<=>old.konfirmasi_pemilik_pada))thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.status<>old.statusornot(new.konfirmasi_pengklaim_pada<=>old.konfirmasi_pengklaim_pada)ornot(new.konfirmasi_pemilik_pada<=>old.konfirmasi_pemilik_pada)thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.status=''selesai''and(new.konfirmasi_pengklaim_padaisnullornew.konfirmasi_pemilik_padaisnull)thensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0
        OR LOCATE(
            'ifnew.status=''diterima''andnew.konfirmasi_pengklaim_padaisnotnullandnew.konfirmasi_pemilik_padaisnotnullthensignalsqlstate''45000''',
            v_update_trigger_body
        ) = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: definisi atau predikat kritis trigger tidak sesuai.';
    END IF;

    SELECT COUNT(*)
    INTO v_misclassified_claim_count
    FROM klaim_barang AS k
    INNER JOIN laporan_barang AS lb ON lb.id = k.laporan_barang_id
    WHERE k.jenis_pengajuan IS NULL
       OR k.jenis_pengajuan NOT IN ('klaim_temuan', 'respons_kehilangan')
       OR (k.jenis_pengajuan = 'klaim_temuan'
            AND COALESCE(lb.jenis_laporan, '') <> 'Temuan')
       OR (k.jenis_pengajuan = 'respons_kehilangan'
            AND COALESCE(lb.jenis_laporan, '') <> 'Kehilangan');
    IF v_misclassified_claim_count <> 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Postflight 004 gagal: ditemukan jenis pengajuan yang tidak sesuai laporan.';
    END IF;
END$$

DELIMITER ;

CALL nekoora_find_004_postflight();
DROP PROCEDURE nekoora_find_004_postflight;

-- Read-only detail output for human verification after the automated checks pass.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('login', 'laporan_barang', 'klaim_barang', 'pesan', 'pertemuan', 'notifikasi')
ORDER BY TABLE_NAME;

SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, GENERATION_EXPRESSION
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'klaim_barang'
  AND COLUMN_NAME IN (
      'jenis_pengajuan', 'lokasi_ditemukan', 'waktu_ditemukan',
      'laporan_diterima_id', 'status', 'konfirmasi_pengklaim_pada', 'konfirmasi_pemilik_pada'
  )
ORDER BY ORDINAL_POSITION;

SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
      (TABLE_NAME = 'klaim_barang' AND INDEX_NAME = 'uq_klaim_satu_diterima_per_laporan')
      OR (TABLE_NAME = 'laporan_barang' AND INDEX_NAME = 'uq_laporan_barang_id_user')
  )
ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('klaim_barang', 'pesan', 'pertemuan', 'notifikasi')
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION;

SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION, ACTION_STATEMENT
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND EVENT_OBJECT_TABLE = 'klaim_barang'
ORDER BY TRIGGER_NAME;

SELECT jenis_pengajuan, COUNT(*) AS jumlah
FROM klaim_barang
GROUP BY jenis_pengajuan;
