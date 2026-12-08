-- Add independent Kokurikulum advisor categories. Run while the rebuild is DRAFT.
-- Existing weights are preserved on re-import; assignments and source role titles stay unchanged.
START TRANSACTION;
SELECT published INTO @rb_advisor_published FROM rb_state WHERE id=1 FOR UPDATE;
INSERT IGNORE INTO rb_weights(rank_no,label,points)
SELECT 9,'Ketua Penasihat',points FROM rb_weights WHERE rank_no=5 AND @rb_advisor_published=0
UNION ALL SELECT 10,'Penolong Ketua Penasihat',points FROM rb_weights WHERE rank_no=6 AND @rb_advisor_published=0
UNION ALL SELECT 11,'Guru Penasihat',points FROM rb_weights WHERE rank_no=7 AND @rb_advisor_published=0;
UPDATE rb_roles r JOIN rb_committees c ON c.id=r.committee_id
SET r.rank_no=CASE
 WHEN UPPER(TRIM(r.title)) IN ('KETUA','KETUA PENASIHAT','KETUA GURU PENASIHAT') THEN 9
 WHEN UPPER(TRIM(r.title)) IN ('PENOLONG','PENOLONG KETUA','PENOLONG KETUA PENASIHAT','PENOLONG KETUA GURU PENASIHAT') THEN 10
 WHEN UPPER(TRIM(r.title)) IN ('PENASIHAT','GURU PENASIHAT') THEN 11
 ELSE r.rank_no END
WHERE @rb_advisor_published=0 AND c.active=1 AND r.active=1
 AND c.field='Kokurikulum'
 AND c.group_name IN ('Badan Beruniform','Kelab dan Persatuan','Sukan dan Permainan','Rumah Sukan')
 AND UPPER(TRIM(r.title)) IN ('KETUA','KETUA PENASIHAT','KETUA GURU PENASIHAT','PENOLONG','PENOLONG KETUA','PENOLONG KETUA PENASIHAT','PENOLONG KETUA GURU PENASIHAT','PENASIHAT','GURU PENASIHAT');
SET @rb_advisor_changed=ROW_COUNT();
COMMIT;
SELECT @rb_advisor_published=0 AS draft_ready,@rb_advisor_changed AS roles_updated;
SELECT rank_no,label,points FROM rb_weights WHERE rank_no IN (5,6,7,9,10,11) ORDER BY rank_no;
SELECT r.rank_no,COUNT(*) AS active_roles FROM rb_roles r JOIN rb_committees c ON c.id=r.committee_id WHERE r.active=1 AND c.active=1 AND r.rank_no IN (9,10,11) GROUP BY r.rank_no;
