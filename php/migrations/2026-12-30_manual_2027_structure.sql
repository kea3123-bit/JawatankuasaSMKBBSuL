-- MariaDB 10.11 / Rebuild: manual 2027 (Pentadbiran, Kurikulum, HEM).
-- Back up the existing database and select it in phpMyAdmin before importing.
-- This is NOT a database dump. Legacy tables, AKP, and uncovered Kokurikulum are retained.
-- PUBLIC structure-only migration: NO teacher names or appointments.
-- For production, use the separately supplied private full migration instead.
-- This public version only adds/renames catalog and structure; it does not retire or reassign existing appointments.

SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS rb_migrations (
    migration_key VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rb_roster_aliases (
    alias_name VARCHAR(255) PRIMARY KEY, canonical_name VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$
DROP PROCEDURE IF EXISTS rb_apply_manual_2027_structure$$
CREATE PROCEDURE rb_apply_manual_2027_structure()
main: BEGIN
    DECLARE v_published INT DEFAULT NULL;
    DECLARE v_seeded INT DEFAULT NULL;
    DECLARE v_max BIGINT DEFAULT 0;
    DECLARE v_missing INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT published,seeded INTO v_published,v_seeded FROM rb_state WHERE id=1 FOR UPDATE;
    IF EXISTS(SELECT 1 FROM rb_migrations WHERE migration_key='manual_2027_structure_20261230') THEN
        COMMIT;
        SELECT 'Sudah diaplikasi; tiada perubahan' AS migration_status;
        LEAVE main;
    END IF;
    IF v_seeded IS NULL OR v_seeded<>1 OR v_published<>0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Rebuild mesti sudah diimport dan berstatus DRAF (buka kunci).';
    END IF;
    IF EXISTS(SELECT 1 FROM rb_roles r LEFT JOIN rb_role_catalog c ON c.id=r.catalog_id WHERE c.id IS NULL) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Daftar induk Nilai Mata belum lengkap. Import migrasi katalog dahulu.';
    END IF;

    -- Rename the typo without creating a second point category.
    IF EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Penolung Setiausaha PBD') AND
       EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Penolong Setiausaha PBD') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Dua katalog Penolong Setiausaha PBD wujud; gabungkan secara manual dahulu.';
    END IF;
    UPDATE rb_role_catalog SET title='Penolong Setiausaha PBD' WHERE title='Penolung Setiausaha PBD';
    UPDATE rb_roles r JOIN rb_role_catalog c ON c.id=r.catalog_id
       SET r.title=c.title WHERE c.title='Penolong Setiausaha PBD' AND r.title<>c.title;

    -- New point categories inherit the existing equivalent role's value, not a hard-coded override.
    IF NOT EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Ketua Panitia Bahasa Melayu') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Katalog rujukan nilai mata tidak wujud.';
    END IF;
    INSERT INTO rb_role_catalog(title,points,needs_review)
      SELECT 'Ketua Panitia Bahasa Arab',points,needs_review FROM rb_role_catalog WHERE title='Ketua Panitia Bahasa Melayu'
      ON DUPLICATE KEY UPDATE title=VALUES(title);
    IF NOT EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Ketua Panitia Bahasa Melayu') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Katalog rujukan nilai mata tidak wujud.';
    END IF;
    INSERT INTO rb_role_catalog(title,points,needs_review)
      SELECT 'Ketua Panitia ASK',points,needs_review FROM rb_role_catalog WHERE title='Ketua Panitia Bahasa Melayu'
      ON DUPLICATE KEY UPDATE title=VALUES(title);
    IF NOT EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Ketua Panitia Bahasa Melayu') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Katalog rujukan nilai mata tidak wujud.';
    END IF;
    INSERT INTO rb_role_catalog(title,points,needs_review)
      SELECT 'Ketua Panitia Teknologi dan Digital',points,needs_review FROM rb_role_catalog WHERE title='Ketua Panitia Bahasa Melayu'
      ON DUPLICATE KEY UPDATE title=VALUES(title);
    IF NOT EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Setiausaha PBD') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Katalog rujukan nilai mata tidak wujud.';
    END IF;
    INSERT INTO rb_role_catalog(title,points,needs_review)
      SELECT 'Setiausaha Matrik Tingkatan 3',points,needs_review FROM rb_role_catalog WHERE title='Setiausaha PBD'
      ON DUPLICATE KEY UPDATE title=VALUES(title);
    IF NOT EXISTS(SELECT 1 FROM rb_role_catalog WHERE title='Penyelaras SPBT Tingkatan 4') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Katalog rujukan nilai mata tidak wujud.';
    END IF;
    INSERT INTO rb_role_catalog(title,points,needs_review)
      SELECT 'Penyelaras SPBT Tingkatan 5',points,needs_review FROM rb_role_catalog WHERE title='Penyelaras SPBT Tingkatan 4'
      ON DUPLICATE KEY UPDATE title=VALUES(title);

    -- Stage logical keys, never assume an auto-increment ID from the audit dump.
    DROP TEMPORARY TABLE IF EXISTS mig27_committees,mig27_roles,mig27_retired,mig27_names,mig27_wanted,mig27_resolved,mig27_removed;
    CREATE TEMPORARY TABLE mig27_committees (
        k INT PRIMARY KEY, old_field VARCHAR(80), old_name VARCHAR(255),
        field VARCHAR(80) NOT NULL, name VARCHAR(255) NOT NULL, group_name VARCHAR(100) NOT NULL,
        actual_id INT UNSIGNED NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    INSERT INTO mig27_committees (k,old_field,old_name,field,name,group_name) VALUES
      (1,'Pentadbiran','JAWATANKUASA INDUK PENGURUSAN DAN PENTADBIRAN SEKOLAH','Pentadbiran','JAWATANKUASA INDUK PENGURUSAN DAN PENTADBIRAN SEKOLAH',''),
      (2,'Pentadbiran','JAWATANKUASA PERANCANGAN STRATEGIK','Pentadbiran','JAWATANKUASA PERANCANGAN STRATEGIK',''),
      (3,'Pentadbiran','JAWATANKUASA PROGRAM KECEMERLANGAN SEKOLAH','Pentadbiran','JAWATANKUASA PROGRAM KECEMERLANGAN SEKOLAH',''),
      (4,'Pentadbiran','JAWATANKUASA MANUAL PENGURUSAN DAN TAKWIM SEKOLAH','Pentadbiran','JAWATANKUASA MANUAL PENGURUSAN DAN TAKWIM SEKOLAH',''),
      (5,'Pentadbiran','JAWATANKUASA PEMBANGUNAN DAN BAIKPULIH FIZIKAL SEKOLAH','Pentadbiran','JAWATANKUASA PEMBANGUNAN DAN BAIKPULIH FIZIKAL SEKOLAH',''),
      (6,'Pentadbiran','JAWATANKUASA PENGURUSAN BILIK KHAS','Pentadbiran','JAWATANKUASA PENGURUSAN BILIK KHAS',''),
      (7,'Pentadbiran','JAWATANKUASA DIGITAL SEKOLAH','Pentadbiran','JAWATANKUASA DIGITAL SEKOLAH',''),
      (8,'Pentadbiran','JAWATANKUASA PENGURUSAN MAJLIS DAN PROGRAM','Pentadbiran','JAWATANKUASA PENGURUSAN MAJLIS DAN PROGRAM',''),
      (9,'Pentadbiran','JAWATANKUASA PERHUBUNGAN LUAR','Pentadbiran','JAWATANKUASA PERHUBUNGAN LUAR',''),
      (10,'Pentadbiran','JAWATANKUASA DOKUMENTASI / LAPORAN','Pentadbiran','JAWATANKUASA DOKUMENTASI / LAPORAN',''),
      (11,'Pentadbiran','JAWATANKUASA PERKHIDMATAN KESELAMATAN DAN KEBERSIHAN','Pentadbiran','JAWATANKUASA PERKHIDMATAN KESELAMATAN DAN KEBERSIHAN',''),
      (12,'Pentadbiran','JAWATANKUASA PBPPP','Pentadbiran','JAWATANKUASA PBPPP',''),
      (13,'Pentadbiran','JAWATANKUASA STEM','Pentadbiran','JAWATANKUASA STEM',''),
      (14,'Pentadbiran','JAWATANKUASA PENGURUSAN MAKLUMAT SEKOLAH','Pentadbiran','JAWATANKUASA PENGURUSAN MAKLUMAT SEKOLAH',''),
      (15,'Pentadbiran','JAWATANKUASA PENGURUSAN SUMBER MANUSIA','Pentadbiran','JAWATANKUASA PENGURUSAN SUMBER MANUSIA',''),
      (16,'Pentadbiran','JAWATANKUASA KEWANGAN SEKOLAH','Pentadbiran','JAWATANKUASA KEWANGAN SEKOLAH',''),
      (17,'Pentadbiran','JAWATANKUASA PENGURUSAN ASET KERAJAAN (JKPAK) SEKOLAH','Pentadbiran','JAWATANKUASA PENGURUSAN ASET KERAJAAN (JKPAK) SEKOLAH',''),
      (18,'Pentadbiran','JAWATANKUASA SK@S SEKOLAH','Pentadbiran','JAWATANKUASA SK@S SEKOLAH',''),
      (19,'Pentadbiran','JAWATANKUASA TS25 / KBAT / PAK21','Pentadbiran','JAWATANKUASA TS25 / KBAT / PAK21',''),
      (20,'Pentadbiran','JAWATANKUASA PENGURUSAN BENCANA','Pentadbiran','JAWATANKUASA PENGURUSAN RISIKO DAN BENCANA',''),
      (21,'Pentadbiran','JAWATANKUASA PERSATUAN IBU BAPA DAN GURU (PIBG)','Pentadbiran','JAWATANKUASA PERSATUAN IBU BAPA DAN GURU (PIBG)',''),
      (22,'Pentadbiran','JAWATANKUASA KELAB WARGA BBSuL','Pentadbiran','JAWATANKUASA KELAB WARGA BBSuL',''),
      (23,'Kurikulum','JAWATANKUASA INDUK KURIKULUM SEKOLAH','Kurikulum','JAWATANKUASA INDUK KURIKULUM SEKOLAH',''),
      (24,'Kurikulum','JAWATANKUASA PERANCANGAN KURIKULUM – JADUAL WAKTU','Kurikulum','JAWATANKUASA PERANCANGAN KURIKULUM – JADUAL WAKTU',''),
      (25,'Kurikulum','BIDANG BAHASA','Kurikulum','BIDANG BAHASA','Panitia Mata Pelajaran'),
      (26,'Kurikulum','Panitia Bahasa Melayu','Kurikulum','Panitia Bahasa Melayu','Panitia Mata Pelajaran'),
      (27,'Kurikulum','Panitia Bahasa Inggeris','Kurikulum','Panitia Bahasa Inggeris','Panitia Mata Pelajaran'),
      (28,'Kurikulum','BIDANG SAINS DAN MATEMATIK','Kurikulum','BIDANG SAINS DAN MATEMATIK','Panitia Mata Pelajaran'),
      (29,'Kurikulum','Panitia Sains','Kurikulum','Panitia Sains','Panitia Mata Pelajaran'),
      (30,'Kurikulum','Panitia Matematik','Kurikulum','Panitia Matematik','Panitia Mata Pelajaran'),
      (31,'Kurikulum','Panitia Fizik','Kurikulum','Panitia Fizik','Panitia Mata Pelajaran'),
      (32,'Kurikulum','Panitia Kimia','Kurikulum','Panitia Kimia','Panitia Mata Pelajaran'),
      (33,'Kurikulum','Panitia Biologi','Kurikulum','Panitia Biologi','Panitia Mata Pelajaran'),
      (34,'Kurikulum','Panitia Matematik Tambahan','Kurikulum','Panitia Matematik Tambahan','Panitia Mata Pelajaran'),
      (35,'Kurikulum','Panitia Sains Sukan','Kurikulum','Panitia Sains Sukan','Panitia Mata Pelajaran'),
      (36,'Kurikulum','BIDANG TEKNIK DAN VOKASIONAL','Kurikulum','BIDANG TEKNIK DAN VOKASIONAL','Panitia Mata Pelajaran'),
      (37,'Kurikulum','Panitia RBT','Kurikulum','Panitia RBT','Panitia Mata Pelajaran'),
      (38,'Kurikulum','Panitia ASK/ Produksi Multimedia','Kurikulum','Panitia ASK/ Produksi Multimedia','Panitia Mata Pelajaran'),
      (39,'Kurikulum','Panitia Perniagaan','Kurikulum','Panitia Perniagaan','Panitia Mata Pelajaran'),
      (40,'Kurikulum','Panitia Prinsip Perakaunan','Kurikulum','Panitia Prinsip Perakaunan','Panitia Mata Pelajaran'),
      (41,'Kurikulum','Panitia SRT','Kurikulum','Panitia SRT','Panitia Mata Pelajaran'),
      (42,'Kurikulum','Panitia Reka Cipta','Kurikulum','Panitia Reka Cipta','Panitia Mata Pelajaran'),
      (43,'Kurikulum','Panitia Grafik Komunikasi Teknikal','Kurikulum','Panitia Grafik Komunikasi Teknikal','Panitia Mata Pelajaran'),
      (44,'Kurikulum','BIDANG KEMANUSIAAN','Kurikulum','BIDANG KEMANUSIAAN','Panitia Mata Pelajaran'),
      (45,'Kurikulum','Panitia Sejarah','Kurikulum','Panitia Sejarah','Panitia Mata Pelajaran'),
      (46,'Kurikulum','Panitia Geografi','Kurikulum','Panitia Geografi','Panitia Mata Pelajaran'),
      (47,'Kurikulum','Panitia Pendidikan Islam','Kurikulum','Panitia Pendidikan Islam','Panitia Mata Pelajaran'),
      (48,'Kurikulum','Panitia Pendidikan Seni Visual','Kurikulum','Panitia Pendidikan Seni Visual','Panitia Mata Pelajaran'),
      (49,'Kurikulum','Panitia Pendidikan Moral','Kurikulum','Panitia Pendidikan Moral','Panitia Mata Pelajaran'),
      (50,'Kurikulum','JAWATANKUASA KECEMERLANGAN AKADEMIK','Kurikulum','JAWATANKUASA KECEMERLANGAN AKADEMIK',''),
      (51,'Kurikulum','JAWATANKUASA KECEMERLANGAN AKADEMIK (SPM)','Kurikulum','JAWATANKUASA KECEMERLANGAN AKADEMIK (SPM)',''),
      (52,'Kurikulum','JAWATANKUASA PENTAKSIRAN','Kurikulum','JAWATANKUASA PENTAKSIRAN',''),
      (53,'Kurikulum','JAWATANKUASA PUSAT SUMBER SEKOLAH','Kurikulum','JAWATANKUASA PUSAT SUMBER SEKOLAH',''),
      (54,'Hal Ehwal Murid','JAWATANKUASA INDUK HAL EHWAL MURID','Hal Ehwal Murid','JAWATANKUASA INDUK HAL EHWAL MURID',''),
      (55,'Hal Ehwal Murid','PENGURUSAN KELAS (GURU KELAS)','Hal Ehwal Murid','PENGURUSAN KELAS (GURU KELAS)',''),
      (59,'Hal Ehwal Murid','Guru Kelas 1 AL-RAZI','Hal Ehwal Murid','Guru Kelas 1 AL-RAZI','Pengurusan Kelas'),
      (60,'Hal Ehwal Murid','Guru Kelas 1 AL-FARABI','Hal Ehwal Murid','Guru Kelas 1 AL-FARABI','Pengurusan Kelas'),
      (61,'Hal Ehwal Murid','Guru Kelas 1 AL-IDRISI','Hal Ehwal Murid','Guru Kelas 1 AL-IDRISI','Pengurusan Kelas'),
      (62,'Hal Ehwal Murid','Guru Kelas 1 AL-ZAHRAWI','Hal Ehwal Murid','Guru Kelas 1 AL-ZAHRAWI','Pengurusan Kelas'),
      (63,'Hal Ehwal Murid','Guru Kelas 1 AL-BIRUNI','Hal Ehwal Murid','Guru Kelas 1 AL-BIRUNI','Pengurusan Kelas'),
      (67,'Hal Ehwal Murid','Guru Kelas 2 AL-RAZI','Hal Ehwal Murid','Guru Kelas 2 AL-RAZI','Pengurusan Kelas'),
      (68,'Hal Ehwal Murid','Guru Kelas 2 AL-FARABI','Hal Ehwal Murid','Guru Kelas 2 AL-FARABI','Pengurusan Kelas'),
      (69,'Hal Ehwal Murid','Guru Kelas 2 AL-IDRISI','Hal Ehwal Murid','Guru Kelas 2 AL-IDRISI','Pengurusan Kelas'),
      (70,'Hal Ehwal Murid','Guru Kelas 2 AL-ZAHRAWI','Hal Ehwal Murid','Guru Kelas 2 AL-ZAHRAWI','Pengurusan Kelas'),
      (71,'Hal Ehwal Murid','Guru Kelas 2 AL-BIRUNI','Hal Ehwal Murid','Guru Kelas 2 AL-BIRUNI','Pengurusan Kelas'),
      (75,'Hal Ehwal Murid','Guru Kelas 3 AL-RAZI','Hal Ehwal Murid','Guru Kelas 3 AL-RAZI','Pengurusan Kelas'),
      (76,'Hal Ehwal Murid','Guru Kelas 3 AL-FARABI','Hal Ehwal Murid','Guru Kelas 3 AL-FARABI','Pengurusan Kelas'),
      (77,'Hal Ehwal Murid','Guru Kelas 3 AL-IDRISI','Hal Ehwal Murid','Guru Kelas 3 AL-IDRISI','Pengurusan Kelas'),
      (78,'Hal Ehwal Murid','Guru Kelas 3 AL-ZAHRAWI','Hal Ehwal Murid','Guru Kelas 3 AL-ZAHRAWI','Pengurusan Kelas'),
      (79,'Hal Ehwal Murid','Guru Kelas 3 AL-BIRUNI','Hal Ehwal Murid','Guru Kelas 3 AL-BIRUNI','Pengurusan Kelas'),
      (83,'Hal Ehwal Murid','Guru Kelas 4 AL-RAZI','Hal Ehwal Murid','Guru Kelas 4 AL-RAZI','Pengurusan Kelas'),
      (84,'Hal Ehwal Murid','Guru Kelas 4 AL-FARABI','Hal Ehwal Murid','Guru Kelas 4 AL-FARABI','Pengurusan Kelas'),
      (85,'Hal Ehwal Murid','Guru Kelas 4 AL-IDRISI','Hal Ehwal Murid','Guru Kelas 4 AL-IDRISI','Pengurusan Kelas'),
      (86,'Hal Ehwal Murid','JAWATANKUASA PEMBANGUNAN MODAL INSAN','Hal Ehwal Murid','JAWATANKUASA PEMBANGUNAN MODAL INSAN',''),
      (87,'Hal Ehwal Murid','JAWATANKUASA PENDAFTARAN DAN ENROLMEN MURID','Hal Ehwal Murid','JAWATANKUASA PENDAFTARAN DAN ENROLMEN MURID',''),
      (88,'Hal Ehwal Murid','JAWATANKUASA BANTUAN DAN KEBAJIKAN','Hal Ehwal Murid','JAWATANKUASA BANTUAN DAN KEBAJIKAN',''),
      (89,'Hal Ehwal Murid','JAWATANKUASA BIASISWA','Hal Ehwal Murid','JAWATANKUASA BIASISWA',''),
      (90,'Hal Ehwal Murid','JAWATANKUASA KANTIN','Hal Ehwal Murid','JAWATANKUASA KANTIN',''),
      (91,'Hal Ehwal Murid','JAWATANKUASA SKIM PINJAMAN BUKU TEKS','Hal Ehwal Murid','JAWATANKUASA SKIM PINJAMAN BUKU TEKS',''),
      (92,'Hal Ehwal Murid','JAWATANKUASA PENDIDIKAN PENCEGAHAN DADAH (PPDa)','Hal Ehwal Murid','JAWATANKUASA PENDIDIKAN PENCEGAHAN DADAH (PPDa)',''),
      (93,'Hal Ehwal Murid','JAWATANKUASA KESIHATAN DAN PENCEGAHAN DENGGI','Hal Ehwal Murid','JAWATANKUASA KESIHATAN, PENCEGAHAN DENGGI & HEPILi',''),
      (94,'Hal Ehwal Murid','JAWATANKUASA AMALAN GURU PENYAYANG','Hal Ehwal Murid','JAWATANKUASA AMALAN GURU PENYAYANG',''),
      (95,'Hal Ehwal Murid','JAWATANKUASA PENGURUSAN DISIPLIN MURID','Hal Ehwal Murid','JAWATANKUASA PENGURUSAN DISIPLIN MURID',''),
      (96,'Hal Ehwal Murid','JAWATANKUASA BADAN PENGAWAS','Hal Ehwal Murid','JAWATANKUASA BADAN PENGAWAS',''),
      (97,'Hal Ehwal Murid','JAWATANKUASA PERHIMPUNAN DAN SIAR RAYA','Hal Ehwal Murid','JAWATANKUASA PERHIMPUNAN DAN SIAR RAYA',''),
      (98,'Hal Ehwal Murid','JAWATANKUASA KELAB PENCEGAHAN JENAYAH','Hal Ehwal Murid','JAWATANKUASA KELAB PENCEGAHAN JENAYAH',''),
      (99,'Hal Ehwal Murid','JAWATANKUASA 3K (KEBERSIHAN, KESIHATAN DAN KESELAMATAN)','Hal Ehwal Murid','JAWATANKUASA 3K (KEBERSIHAN, KESIHATAN DAN KESELAMATAN)',''),
      (100,'Hal Ehwal Murid','JAWATANKUASA BIMBINGAN DAN KAUNSELING','Hal Ehwal Murid','JAWATANKUASA BIMBINGAN DAN KAUNSELING',''),
      (101,'Hal Ehwal Murid','JAWATANKUASA SAHSIAH UNGGUL MURID (SUMUR)','Hal Ehwal Murid','JAWATANKUASA SAHSIAH UNGGUL MURID (SUMUR)',''),
      (102,'Hal Ehwal Murid','JAWATANKUASA SURAU','Pentadbiran','JAWATANKUASA SURAU',''),
      (164,'Kurikulum','Panitia Pendidikan Jasmani dan Pendidikan Kesihatan','Kurikulum','Panitia Pendidikan Jasmani dan Pendidikan Kesihatan','Panitia Mata Pelajaran'),
      (165,NULL,NULL,'Pentadbiran','JAWATANKUASA PKL',''),
      (166,NULL,NULL,'Hal Ehwal Murid','JAWATANKUASA IDME & SSDM',''),
      (167,NULL,NULL,'Kurikulum','Panitia Bahasa Arab','Panitia Mata Pelajaran'),
      (168,NULL,NULL,'Kurikulum','Panitia ASK','Panitia Mata Pelajaran'),
      (169,NULL,NULL,'Kurikulum','Panitia Teknologi dan Digital','Panitia Mata Pelajaran'),
      (170,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 1 AL-GHAZALI','Pengurusan Kelas'),
      (171,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 1 AL-HAKIMI','Pengurusan Kelas'),
      (172,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 1 AL-JAZARI','Pengurusan Kelas'),
      (173,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 2 AL-GHAZALI','Pengurusan Kelas'),
      (174,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 2 AL-HAKIMI','Pengurusan Kelas'),
      (175,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 2 AL-JAZARI','Pengurusan Kelas'),
      (176,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 3 AL-GHAZALI','Pengurusan Kelas'),
      (177,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 3 AL-HAKIMI','Pengurusan Kelas'),
      (178,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 3 AL-JAZARI','Pengurusan Kelas'),
      (179,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 4 AL-BIRUNI','Pengurusan Kelas'),
      (180,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 4 AL-GHAZALI','Pengurusan Kelas'),
      (181,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 4 AL-HAKIMI','Pengurusan Kelas'),
      (182,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 4 AL-JAZARI','Pengurusan Kelas'),
      (183,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 4 AL-ZAHRAWI','Pengurusan Kelas'),
      (184,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 5 AL-BIRUNI','Pengurusan Kelas'),
      (185,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 5 AL-FARABI','Pengurusan Kelas'),
      (186,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 5 AL-GHAZALI','Pengurusan Kelas'),
      (187,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 5 AL-HAKIMI','Pengurusan Kelas'),
      (188,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 5 AL-IDRISI','Pengurusan Kelas'),
      (189,NULL,NULL,'Hal Ehwal Murid','Guru Kelas 5 AL-JAZARI','Pengurusan Kelas');

    -- Refuse ambiguous moves/renames rather than merge two existing committees.
    IF EXISTS(
      SELECT 1 FROM mig27_committees t
      JOIN rb_committees o ON o.field=t.old_field AND o.name=t.old_name
      JOIN rb_committees n ON n.field=t.field AND n.name=t.name
      WHERE o.id<>n.id
    ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Jawatankuasa asal dan baharu kedua-duanya wujud. Semak sebelum migrasi.'; END IF;
    -- Missing expected existing committees indicate a different database or manually changed keys.
    IF EXISTS(
      SELECT 1 FROM mig27_committees t
      LEFT JOIN rb_committees o ON o.field=t.old_field AND o.name=t.old_name
      LEFT JOIN rb_committees n ON n.field=t.field AND n.name=t.name
      WHERE t.old_name IS NOT NULL AND o.id IS NULL AND n.id IS NULL
    ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Struktur sedia ada berbeza daripada snapshot audit. Semak nama jawatankuasa dahulu.'; END IF;
    UPDATE mig27_committees t LEFT JOIN rb_committees o ON o.field=t.old_field AND o.name=t.old_name
      LEFT JOIN rb_committees n ON n.field=t.field AND n.name=t.name
      SET t.actual_id=COALESCE(n.id,o.id);
    UPDATE rb_committees c JOIN mig27_committees t ON t.actual_id=c.id
      SET c.field=t.field,c.name=t.name,c.group_name=t.group_name,c.active=1;
    INSERT INTO rb_committees(field,group_name,name,active)
      SELECT field,group_name,name,1 FROM mig27_committees WHERE actual_id IS NULL;
    UPDATE mig27_committees t JOIN rb_committees c ON c.field=t.field AND c.name=t.name SET t.actual_id=c.id;

    CREATE TEMPORARY TABLE mig27_roles (
      k INT NOT NULL, title VARCHAR(191) NOT NULL, mode ENUM('replace','merge','keep') NOT NULL,
      actual_id INT UNSIGNED NULL, PRIMARY KEY(k,title)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    INSERT INTO mig27_roles (k,title,mode) VALUES
      (1,'Pengetua','keep'),
      (1,'Penolong Kanan Hal Ehwal Murid','keep'),
      (1,'Penolong Kanan Kokurikulum','keep'),
      (1,'Guru Kanan Bahasa','keep'),
      (1,'Guru Kanan Sains dan Matematik','keep'),
      (1,'Guru Kanan Kemanusiaan','keep'),
      (1,'Guru Kanan Teknik dan Vokasional','keep'),
      (1,'Guru Bimbingan dan Kaunseling','keep'),
      (1,'Penolong Kanan Pentadbiran','keep'),
      (2,'Pengerusi','keep'),
      (2,'Naib Pengerusi','keep'),
      (2,'Setiausaha','keep'),
      (2,'AJK','keep'),
      (3,'Pengerusi','keep'),
      (3,'Naib Pengerusi','keep'),
      (3,'Setiausaha','keep'),
      (3,'Pen. Setiausaha','keep'),
      (3,'AJK','keep'),
      (4,'Pengerusi','keep'),
      (4,'Naib Pengerusi','keep'),
      (4,'Setiausaha','keep'),
      (4,'AJK','keep'),
      (5,'Pengerusi','keep'),
      (5,'Naib Pengerusi','keep'),
      (5,'Setiausaha','keep'),
      (5,'AJK','keep'),
      (6,'Pengerusi','keep'),
      (6,'Naib Pengerusi','keep'),
      (6,'Penyelaras','keep'),
      (7,'Pengerusi','keep'),
      (7,'Naib Pengerusi','keep'),
      (7,'Penyelaras','keep'),
      (7,'Setiausaha','keep'),
      (7,'AJK','keep'),
      (8,'Pengerusi','keep'),
      (8,'Naib Pengerusi','keep'),
      (8,'Penyelaras','keep'),
      (8,'Setiausaha','keep'),
      (8,'AJK','keep'),
      (9,'Pengerusi','keep'),
      (9,'Naib Pengerusi','keep'),
      (9,'Penyelaras','keep'),
      (9,'Setiausaha','keep'),
      (9,'Pen Setiausaha','keep'),
      (9,'AJK','keep'),
      (10,'Pengerusi','keep'),
      (10,'Naib Pengerusi','keep'),
      (10,'Penyelaras','keep'),
      (10,'Setiausaha','keep'),
      (10,'AJK','keep'),
      (11,'Pengerusi','keep'),
      (11,'Naib Pengerusi','keep'),
      (11,'Setiausaha','keep'),
      (11,'AJK','keep'),
      (12,'Pengerusi','keep'),
      (12,'AJK','keep'),
      (12,'Urusetia','keep'),
      (12,'Setiausaha','keep'),
      (13,'Pengerusi','keep'),
      (13,'Naib Pengerusi','keep'),
      (13,'Penyelaras','keep'),
      (13,'Setiausaha','keep'),
      (13,'Pen. Setiausaha','keep'),
      (13,'AJK','keep'),
      (14,'Pengerusi','keep'),
      (14,'Naib Pengerusi','keep'),
      (14,'Setiausaha EMIS / APDM','keep'),
      (14,'Setiausaha MOEIS','keep'),
      (14,'Setiausaha LDP/PLC','keep'),
      (14,'Setiausaha PBD','keep'),
      (14,'Setiausaha JK Aset','keep'),
      (14,'e-Operasi','keep'),
      (14,'AJK','keep'),
      (15,'Pengerusi','keep'),
      (15,'Naib Pengerusi','keep'),
      (15,'Penyelaras','keep'),
      (15,'Setiausaha','keep'),
      (15,'AJK','keep'),
      (15,'Latihan Personel/Profesional','keep'),
      (15,'Pembangunan Program Guru Baharu','keep'),
      (15,'Urusan Naik Pangkat/Perkhidmatan','keep'),
      (15,'HRMIS','keep'),
      (15,'ABM Perjawatan','keep'),
      (15,'Penilaian Prestasi','keep'),
      (15,'Pengurusan Kaunseling Staf Bermasalah','keep'),
      (15,'Pemimpin Pertengahan','keep'),
      (16,'Pengerusi','keep'),
      (16,'Naib Pengerusi','keep'),
      (16,'Ketua Pembantu Tadbir','keep'),
      (16,'Setiausaha','keep'),
      (16,'Juruaudit Dalam','keep'),
      (16,'AJK','keep'),
      (17,'Pengerusi','keep'),
      (17,'Naib Pengerusi','keep'),
      (17,'Setiausaha','keep'),
      (17,'Pegawai Aset','keep'),
      (17,'Pegawai Pemeriksa Aset Alih','keep'),
      (17,'Lembaga Pemeriksa Pelupusan Aset Alih','keep'),
      (17,'Lembaga Pemeriksa Pelupusan Stok','keep'),
      (17,'AJK Aset Sekolah','keep'),
      (18,'Pengerusi','keep'),
      (18,'Naib Pengerusi','keep'),
      (18,'Setiausaha','keep'),
      (18,'AJK','keep'),
      (19,'Pengerusi','keep'),
      (19,'Naib Pengerusi','keep'),
      (19,'Penyelaras','keep'),
      (19,'Setiausaha','keep'),
      (19,'Pen. Setiausaha','keep'),
      (19,'AJK','keep'),
      (20,'Pengerusi','keep'),
      (20,'Naib Pengerusi','keep'),
      (20,'Setiausaha','keep'),
      (20,'AJK','keep'),
      (21,'Penasihat','keep'),
      (21,'Setiausaha','keep'),
      (21,'Penolong Setiausaha','keep'),
      (21,'Bendahari','keep'),
      (21,'Penolong Bendahari','keep'),
      (21,'AJK (Guru)','keep'),
      (21,'Pemeriksa Kira-Kira','keep'),
      (21,'Yang Dipertua','keep'),
      (21,'Naib Yang Dipertua','keep'),
      (21,'AJK (Waris)','keep'),
      (22,'Pengerusi','keep'),
      (22,'Naib Pengerusi','keep'),
      (22,'Naib Pengerusi 2','keep'),
      (22,'Setiausaha','keep'),
      (22,'Pen. Setiausaha','keep'),
      (22,'AJK','keep'),
      (22,'Bendahari','keep'),
      (22,'Juru Audit','keep'),
      (22,'Naib Bendahari','keep'),
      (23,'Pengerusi','keep'),
      (23,'Naib Pengerusi','keep'),
      (23,'Setiausaha Kurikulum','keep'),
      (23,'Guru Kanan Mata Pelajaran','keep'),
      (23,'Setiausaha Peperiksaan Awam/ SPM','keep'),
      (23,'Guru Data','keep'),
      (23,'Setiausaha Peperiksaan Dalaman','keep'),
      (23,'Setiausaha Headcount','keep'),
      (23,'Setiausaha Matrik Tingkatan 3','keep'),
      (23,'Setiausaha PBS','keep'),
      (23,'Setiausaha PBD','keep'),
      (23,'Setiausaha STEM','keep'),
      (23,'Setiausaha LDP/PLC','keep'),
      (23,'Setiausaha UBBM/UMBM','keep'),
      (23,'Setiausaha UBBI/UMBI','keep'),
      (23,'Setiausaha PAJSK','keep'),
      (23,'Setiausaha SEGAK (Holistik)','keep'),
      (23,'Setiausaha HIP/MBMMBI','keep'),
      (23,'Setiausaha PAFA','keep'),
      (23,'Setiausaha Psikometrik/ PPDa','keep'),
      (23,'AJK','keep'),
      (24,'Pengerusi','keep'),
      (24,'Naib Pengerusi','keep'),
      (24,'Penyelaras','keep'),
      (24,'Setiausaha','keep'),
      (24,'AJK','keep'),
      (25,'Guru Kanan Bahasa','keep'),
      (26,'Ketua Panitia Bahasa Melayu','keep'),
      (27,'Ketua Panitia Bahasa Inggeris','keep'),
      (28,'Guru Kanan Sains dan Matematik','keep'),
      (29,'Ketua Panitia Sains','keep'),
      (30,'Ketua Panitia Matematik','keep'),
      (31,'Ketua Panitia Fizik','keep'),
      (32,'Ketua Panitia Kimia','keep'),
      (33,'Ketua Panitia Biologi','keep'),
      (34,'Ketua Panitia Matematik Tambahan','keep'),
      (35,'Ketua Panitia Sains Sukan','keep'),
      (36,'Guru Kanan Teknik dan Vokasional','keep'),
      (37,'Ketua Panitia RBT','keep'),
      (38,'Ketua Panitia ASK/ Produksi Multimedia','keep'),
      (39,'Ketua Panitia Perniagaan','keep'),
      (40,'Ketua Panitia Prinsip Perakaunan','keep'),
      (41,'Ketua Panitia SRT','keep'),
      (42,'Ketua Panitia Reka Cipta','keep'),
      (43,'Ketua Panitia Grafik Komunikasi Teknikal','keep'),
      (44,'Guru Kanan Kemanusiaan','keep'),
      (45,'Ketua Panitia Sejarah','keep'),
      (46,'Ketua Panitia Geografi','keep'),
      (47,'Ketua Panitia Pendidikan Islam','keep'),
      (48,'Ketua Panitia Pendidikan Seni Visual','keep'),
      (49,'Ketua Panitia Pendidikan Moral','keep'),
      (50,'Pengerusi','keep'),
      (50,'Naib Pengerusi','keep'),
      (50,'Setiausaha','keep'),
      (50,'Penyelaras','keep'),
      (50,'AJK','keep'),
      (51,'Pengerusi','keep'),
      (51,'Naib Pengerusi','keep'),
      (51,'Penyelaras','keep'),
      (51,'Setiausaha','keep'),
      (51,'AJK','keep'),
      (52,'Pengerusi','keep'),
      (52,'Naib Pengerusi','keep'),
      (52,'Penyelaras','keep'),
      (52,'Setiausaha','keep'),
      (52,'Penolong Setiausaha','keep'),
      (52,'Setiausaha Pentaksiran Dalaman/UASA','keep'),
      (52,'Setiausaha Matrik Tingkatan 3','keep'),
      (52,'Setiausaha PBD','keep'),
      (52,'Penolong Setiausaha PBD','keep'),
      (52,'Setiausaha Headcount','keep'),
      (52,'Setiausaha PPSi','keep'),
      (52,'Setiausaha SEGAK (Holistik)','keep'),
      (52,'Setiausaha PAJSK','keep'),
      (52,'AJK','keep'),
      (53,'Pengerusi','keep'),
      (53,'Naib Pengerusi','keep'),
      (53,'Penyelaras','keep'),
      (53,'Setiausaha','keep'),
      (53,'Penolong Setiausaha','keep'),
      (53,'Penyelaras NILAM','keep'),
      (53,'Penyelaras TVPSS','keep'),
      (53,'Penyelaras ICT','keep'),
      (53,'Guru Bahan Bantu Mengajar','keep'),
      (53,'AJK','keep'),
      (54,'Pengerusi','keep'),
      (54,'Naib Pengerusi','keep'),
      (54,'Setiausaha','keep'),
      (54,'Penolong Setiausaha','keep'),
      (54,'Ketua Guru Disiplin','keep'),
      (54,'Penolong Ketua Guru Disiplin','keep'),
      (54,'Ketua Guru Pengawas','keep'),
      (54,'Penolong Ketua Guru Pengawas','keep'),
      (55,'Penyelaras Tingkatan 1','keep'),
      (55,'Penyelaras Tingkatan 2','keep'),
      (55,'Penyelaras Tingkatan 3','keep'),
      (55,'Penyelaras Tingkatan 4','keep'),
      (55,'Penyelaras Tingkatan 5','keep'),
      (59,'Guru Kelas','keep'),
      (60,'Guru Kelas','keep'),
      (61,'Guru Kelas','keep'),
      (62,'Guru Kelas','keep'),
      (63,'Guru Kelas','keep'),
      (67,'Guru Kelas','keep'),
      (68,'Guru Kelas','keep'),
      (69,'Guru Kelas','keep'),
      (70,'Guru Kelas','keep'),
      (71,'Guru Kelas','keep'),
      (75,'Guru Kelas','keep'),
      (76,'Guru Kelas','keep'),
      (77,'Guru Kelas','keep'),
      (78,'Guru Kelas','keep'),
      (79,'Guru Kelas','keep'),
      (83,'Guru Kelas','keep'),
      (84,'Guru Kelas','keep'),
      (85,'Guru Kelas','keep'),
      (86,'Pengerusi','keep'),
      (86,'Naib Pengerusi','keep'),
      (86,'Setiausaha','keep'),
      (86,'AJK','keep'),
      (87,'Pengerusi','keep'),
      (87,'Naib Pengerusi','keep'),
      (87,'Setiausaha','keep'),
      (87,'AJK','keep'),
      (88,'Pengerusi','keep'),
      (88,'Naib Pengerusi','keep'),
      (88,'Setiausaha','keep'),
      (88,'Penolong Setiausaha','keep'),
      (88,'AJK','keep'),
      (89,'Pengerusi','keep'),
      (89,'Naib Pengerusi','keep'),
      (89,'Setiausaha','keep'),
      (89,'AJK','keep'),
      (90,'Pengerusi','keep'),
      (90,'Naib Pengerusi','keep'),
      (90,'Setiausaha','keep'),
      (90,'Pen. Setiausaha','keep'),
      (90,'AJK','keep'),
      (91,'Pengerusi','keep'),
      (91,'Naib Pengerusi','keep'),
      (91,'Setiausaha','keep'),
      (91,'Penyelaras SPBT Tingkatan 1','keep'),
      (91,'Penyelaras SPBT Tingkatan 2','keep'),
      (91,'Penyelaras SPBT Tingkatan 3','keep'),
      (91,'Penyelaras SPBT Tingkatan 4','keep'),
      (91,'Penyelaras SPBT Tingkatan 5','keep'),
      (92,'Pengerusi','keep'),
      (92,'Naib Pengerusi','keep'),
      (92,'Setiausaha','keep'),
      (92,'AJK','keep'),
      (93,'Pengerusi','keep'),
      (93,'Naib Pengerusi','keep'),
      (93,'Setiausaha','keep'),
      (93,'AJK','keep'),
      (94,'Pengerusi','keep'),
      (94,'Naib Pengerusi','keep'),
      (94,'Setiausaha','keep'),
      (94,'AJK','keep'),
      (95,'Pengerusi','keep'),
      (95,'Naib Pengerusi','keep'),
      (95,'Setiausaha','keep'),
      (95,'Penolong Setiausaha','keep'),
      (95,'AJK','keep'),
      (96,'Pengerusi','keep'),
      (96,'Naib Pengerusi','keep'),
      (96,'Setiausaha','keep'),
      (96,'AJK','keep'),
      (97,'Pengerusi','keep'),
      (97,'Naib Pengerusi','keep'),
      (97,'Setiausaha','keep'),
      (97,'AJK','keep'),
      (98,'Pengerusi','keep'),
      (98,'Naib Pengerusi','keep'),
      (98,'Setiausaha','keep'),
      (98,'AJK','keep'),
      (99,'Pengerusi','keep'),
      (99,'Naib Pengerusi','keep'),
      (99,'Setiausaha','keep'),
      (99,'AJK','keep'),
      (100,'Pengerusi','keep'),
      (100,'Naib Pengerusi','keep'),
      (100,'Setiausaha','keep'),
      (100,'AJK','keep'),
      (101,'Pengerusi','keep'),
      (101,'Naib Pengerusi','keep'),
      (101,'Setiausaha','keep'),
      (101,'AJK','keep'),
      (102,'Pengerusi','keep'),
      (102,'Naib Pengerusi','keep'),
      (102,'Penyelaras','keep'),
      (102,'Setiausaha','keep'),
      (102,'Penolong Setiausaha','keep'),
      (102,'AJK','keep'),
      (164,'Ketua Panitia Pendidikan Jasmani dan Pendidikan Kesihatan','keep'),
      (165,'Pengerusi','keep'),
      (165,'Naib Pengerusi','keep'),
      (165,'Penyelaras','keep'),
      (165,'Setiausaha','keep'),
      (165,'Penolong Setiausaha','keep'),
      (165,'AJK','keep'),
      (166,'Pengerusi','keep'),
      (166,'Naib Pengerusi','keep'),
      (166,'Setiausaha','keep'),
      (166,'Penolong Setiausaha','keep'),
      (166,'AJK','keep'),
      (167,'Ketua Panitia Bahasa Arab','keep'),
      (168,'Ketua Panitia ASK','keep'),
      (169,'Ketua Panitia Teknologi dan Digital','keep'),
      (170,'Guru Kelas','keep'),
      (171,'Guru Kelas','keep'),
      (172,'Guru Kelas','keep'),
      (173,'Guru Kelas','keep'),
      (174,'Guru Kelas','keep'),
      (175,'Guru Kelas','keep'),
      (176,'Guru Kelas','keep'),
      (177,'Guru Kelas','keep'),
      (178,'Guru Kelas','keep'),
      (179,'Guru Kelas','keep'),
      (180,'Guru Kelas','keep'),
      (181,'Guru Kelas','keep'),
      (182,'Guru Kelas','keep'),
      (183,'Guru Kelas','keep'),
      (184,'Guru Kelas','keep'),
      (185,'Guru Kelas','keep'),
      (186,'Guru Kelas','keep'),
      (187,'Guru Kelas','keep'),
      (188,'Guru Kelas','keep'),
      (189,'Guru Kelas','keep');

    IF EXISTS(SELECT 1 FROM mig27_roles t LEFT JOIN rb_role_catalog c ON c.title=t.title WHERE c.id IS NULL)
      THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Terdapat jawatan manual tanpa katalog Nilai Mata.'; END IF;
    INSERT INTO rb_roles(committee_id,title,rank_no,active,direct_points,catalog_id)
      SELECT tc.actual_id,t.title,NULL,1,cat.points,cat.id
      FROM mig27_roles t JOIN mig27_committees tc ON tc.k=t.k JOIN rb_role_catalog cat ON cat.title=t.title
      ON DUPLICATE KEY UPDATE active=1,catalog_id=VALUES(catalog_id);
    UPDATE mig27_roles t JOIN mig27_committees tc ON tc.k=t.k
       JOIN rb_roles r ON r.committee_id=tc.actual_id AND r.title=t.title SET t.actual_id=r.id;
    IF EXISTS(SELECT 1 FROM mig27_roles WHERE actual_id IS NULL)
      THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Gagal memadankan peranan jawatankuasa.'; END IF;

    INSERT INTO rb_migrations(migration_key) VALUES ('manual_2027_structure_20261230');
    COMMIT;
    SELECT 'Migrasi berjaya; sesi kekal DRAF' AS migration_status,
      (SELECT COUNT(*) FROM rb_committees WHERE active=1) AS committees_active,
      (SELECT COUNT(*) FROM rb_roles WHERE active=1) AS roles_active,
      (SELECT COUNT(*) FROM rb_assignments WHERE active=1) AS appointments_active;
    DROP TEMPORARY TABLE IF EXISTS mig27_committees,mig27_roles,mig27_retired,mig27_names,mig27_wanted,mig27_resolved,mig27_removed;
END$$
DELIMITER ;
CALL rb_apply_manual_2027_structure();
DROP PROCEDURE IF EXISTS rb_apply_manual_2027_structure;

-- Publication review: NULL is not zero. Existing unassigned point values are not overwritten.
SELECT rc.title,rc.points,rc.needs_review,COUNT(a.id) AS pelantikan_aktif
FROM rb_role_catalog rc JOIN rb_roles r ON r.catalog_id=rc.id AND r.active=1
JOIN rb_committees c ON c.id=r.committee_id AND c.active=1
JOIN rb_assignments a ON a.role_id=r.id AND a.active=1
WHERE rc.points IS NULL OR rc.needs_review=1 GROUP BY rc.id,rc.title,rc.points,rc.needs_review ORDER BY rc.title;
