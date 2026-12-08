-- Independent rebuild; existing V3 tables are not modified.
CREATE TABLE IF NOT EXISTS rb_state (
 id TINYINT UNSIGNED PRIMARY KEY,
 published TINYINT(1) NOT NULL DEFAULT 0,
 seeded TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO rb_state(id) VALUES (1);
CREATE TABLE IF NOT EXISTS rb_weights (
 rank_no TINYINT UNSIGNED PRIMARY KEY,
 label VARCHAR(80) NOT NULL,
 points SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO rb_weights VALUES
(1,'Pengerusi',7),(2,'Naib Pengerusi',6),(3,'Penyelaras',5),(4,'Penolong Penyelaras',4),(5,'Setiausaha',3),(6,'Penolong Setiausaha',2),(7,'AJK',1);
INSERT IGNORE INTO rb_weights(rank_no,label,points) SELECT 8,'Ketua Panitia',points FROM rb_weights WHERE rank_no=5;
INSERT IGNORE INTO rb_weights(rank_no,label,points)
SELECT 9,'Ketua Penasihat',points FROM rb_weights WHERE rank_no=5
UNION ALL SELECT 10,'Penolong Ketua Penasihat',points FROM rb_weights WHERE rank_no=6
UNION ALL SELECT 11,'Guru Penasihat',points FROM rb_weights WHERE rank_no=7;
CREATE TABLE IF NOT EXISTS rb_committees (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 field VARCHAR(80) NOT NULL,
 group_name VARCHAR(100) NOT NULL DEFAULT '',
 name VARCHAR(255) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY uniq_committee(field,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS rb_roles (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 committee_id INT UNSIGNED NOT NULL,
 title VARCHAR(191) NOT NULL,
 rank_no TINYINT UNSIGNED NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY uniq_role(committee_id,title),
 FOREIGN KEY(committee_id) REFERENCES rb_committees(id),
 FOREIGN KEY(rank_no) REFERENCES rb_weights(rank_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS rb_assignments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 role_id INT UNSIGNED NOT NULL,
 person_id VARCHAR(191) NOT NULL,
 automatic TINYINT(1) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY uniq_assignment(role_id,person_id),
 FOREIGN KEY(role_id) REFERENCES rb_roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
