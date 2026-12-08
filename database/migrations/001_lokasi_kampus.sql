-- Migration: add campus locations without changing existing location fields.
-- Run once after reviewing and backing up the database.

CREATE TABLE lokasi_kampus (
    id INT(11) NOT NULL AUTO_INCREMENT,
    nama_lokasi VARCHAR(150) NOT NULL,
    jenis_lokasi VARCHAR(50) NOT NULL,
    deskripsi TEXT DEFAULT NULL,
    latitude DECIMAL(10, 8) DEFAULT NULL,
    longitude DECIMAL(11, 8) DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Aktif',
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO lokasi_kampus (
    nama_lokasi,
    jenis_lokasi,
    deskripsi,
    latitude,
    longitude,
    status
) VALUES
    ('Fakultas Teknik', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
    ('Fakultas Matematika dan Ilmu Pengetahuan Alam (FMIPA)', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
    ('Fakultas Pertanian', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
    ('Fakultas Sastra dan Budaya', 'Fakultas', NULL, NULL, NULL, 'Aktif'),
    ('Perpustakaan Kampus 4', 'Fasilitas', NULL, NULL, NULL, 'Aktif'),
    ('Gerbang Kampus 4', 'Gerbang', NULL, NULL, NULL, 'Aktif');

ALTER TABLE laporan_barang
    ADD COLUMN lokasi_kampus_id INT(11) DEFAULT NULL,
    ADD INDEX idx_laporan_lokasi_kampus_id (lokasi_kampus_id),
    ADD CONSTRAINT fk_laporan_lokasi_kampus
        FOREIGN KEY (lokasi_kampus_id)
        REFERENCES lokasi_kampus (id)
        ON UPDATE CASCADE;
