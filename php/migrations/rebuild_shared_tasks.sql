-- Rebuild catalogue only; back up before importing. No existing assignment or weight is changed.
ALTER TABLE rb_assignments ADD COLUMN IF NOT EXISTS shared_task_id INT UNSIGNED NULL;
CREATE INDEX IF NOT EXISTS idx_rb_shared_task ON rb_assignments(shared_task_id);
