-- Add Ketua Panitia as a separate category with Setiausaha's current points.
-- Run in the rebuild database while the catalogue is in DRAFT.
START TRANSACTION;
SELECT published INTO @rb_kp_published FROM rb_state WHERE id=1 FOR UPDATE;
INSERT INTO rb_weights(rank_no,label,points)
SELECT 8,'Ketua Panitia',points FROM rb_weights WHERE rank_no=5 AND @rb_kp_published=0
ON DUPLICATE KEY UPDATE label=VALUES(label),points=VALUES(points);
UPDATE rb_roles
SET rank_no=8
WHERE active=1 AND @rb_kp_published=0
AND UPPER(TRIM(title)) REGEXP '^KETUA[[:space:]]+PANITIA([[:space:]]|$)';
SET @rb_kp_changed=ROW_COUNT();
COMMIT;
SELECT @rb_kp_published=0 AS draft_ready,@rb_kp_changed AS roles_updated;
SELECT rank_no,label,points FROM rb_weights WHERE rank_no IN (5,8);
