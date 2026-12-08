-- Back up before running, and stop application edits during migration.
-- Includes prerequisites from direct points and shared-task migrations.
ALTER TABLE rb_roles ADD COLUMN IF NOT EXISTS direct_points SMALLINT UNSIGNED NULL;
UPDATE rb_roles r JOIN rb_weights w ON w.rank_no=r.rank_no SET r.direct_points=w.points WHERE r.direct_points IS NULL;
ALTER TABLE rb_assignments ADD COLUMN IF NOT EXISTS shared_task_id INT UNSIGNED NULL;
CREATE INDEX IF NOT EXISTS idx_rb_shared_task ON rb_assignments(shared_task_id);

CREATE TABLE IF NOT EXISTS rb_role_catalog (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(191) NOT NULL,
 points SMALLINT UNSIGNED NULL,
 needs_review TINYINT(1) NOT NULL DEFAULT 0,
 UNIQUE KEY uniq_rb_catalog_title(title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE rb_roles ADD COLUMN IF NOT EXISTS catalog_id INT UNSIGNED NULL;

-- Active roles determine the initial points; archived-only titles are also retained.
-- Conflicting old scores (including NULL versus a number) require manual review.
-- Never overwrite an existing master record on rerun.
INSERT INTO rb_role_catalog(title,points,needs_review)
SELECT MIN(r.title),
 CASE WHEN COUNT(DISTINCT COALESCE(r.direct_points,-1))=1 THEN MAX(r.direct_points) ELSE NULL END,
 CASE WHEN COUNT(DISTINCT COALESCE(r.direct_points,-1))>1 THEN 1 ELSE 0 END
FROM rb_roles r JOIN rb_committees c ON c.id=r.committee_id
WHERE r.active=1 AND c.active=1
GROUP BY r.title
ON DUPLICATE KEY UPDATE rb_role_catalog.id=rb_role_catalog.id;

INSERT INTO rb_role_catalog(title,points,needs_review)
SELECT MIN(r.title),
 CASE WHEN COUNT(DISTINCT COALESCE(r.direct_points,-1))=1 THEN MAX(r.direct_points) ELSE NULL END,
 CASE WHEN COUNT(DISTINCT COALESCE(r.direct_points,-1))>1 THEN 1 ELSE 0 END
FROM rb_roles r GROUP BY r.title
ON DUPLICATE KEY UPDATE rb_role_catalog.id=rb_role_catalog.id;

UPDATE rb_roles r JOIN rb_role_catalog rc ON rc.title=r.title
SET r.catalog_id=rc.id WHERE r.catalog_id IS NULL;
ALTER TABLE rb_roles MODIFY catalog_id INT UNSIGNED NOT NULL;
CREATE INDEX IF NOT EXISTS idx_rb_roles_catalog ON rb_roles(catalog_id);
-- MariaDB supports IF NOT EXISTS on named foreign keys.
ALTER TABLE rb_roles ADD CONSTRAINT IF NOT EXISTS fk_rb_roles_catalog FOREIGN KEY(catalog_id) REFERENCES rb_role_catalog(id);
-- No assignments are deleted. Old points remain in direct_points for review.
SELECT id,title FROM rb_role_catalog WHERE needs_review=1 ORDER BY title;
