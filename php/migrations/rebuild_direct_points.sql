-- Back up database first. Add direct role points without deleting historical categories or appointments.
-- Rerun safe: explicit direct edits clear the legacy rank on edited roles.
ALTER TABLE rb_roles ADD COLUMN IF NOT EXISTS direct_points SMALLINT UNSIGNED NULL;
UPDATE rb_roles r JOIN rb_weights w ON w.rank_no=r.rank_no
SET r.direct_points=w.points WHERE r.direct_points IS NULL;
ALTER TABLE rb_assignments ADD COLUMN IF NOT EXISTS shared_task_id INT UNSIGNED NULL;
CREATE INDEX IF NOT EXISTS idx_rb_shared_task ON rb_assignments(shared_task_id);
-- Existing conflicting values for identical titles are preserved until admin explicitly sets one value.
