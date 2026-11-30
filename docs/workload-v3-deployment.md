# Pengurusan Beban V3 — deployment

## Scope
V3 provides a committee-first workspace: bidang → jawatankuasa → jawatan → guru. A role has responsibility (0–5) and frequency (0–4); zero responsibility requires zero frequency. A role's score is their sum. The legacy scoring catalog is not the authority for enabled V3 sessions. Existing historical assignment scores are preserved.

## Upgrade
1. Export a full backup of the current MySQL database and archive the current deployed files.
2. In phpMyAdmin, select the existing Jawatankuasa database. Import only php/migrations/2026-11-30_workload_v3.sql. It targets the MariaDB schema in the supplied dump; it adds one table and four nullable columns and an internal FK-compatible catalog entry.
3. Upload/replace index.html, workload-v3.html, php/api.php and php/workload-v3.php in the existing application directory. Do not replace php/config.local.php or php/_lib.php. Do not upload the SQL dump or migration to public web storage.
4. Login normally. If 2027 does not exist, use the existing session planner to clone 2026 into DRAFT 2027.
5. Open Pentadbiran → Pengurusan Beban V3 (or workload-v3.html on the same origin). Select 2027 DRAFT and click Aktifkan V3. This transaction links existing active appointments to their matching role names, creates missing roles and does not change existing points. 2026 cannot be enabled.
6. Open a committee, verify role rubrics and apply them explicitly. Saving a role updates active appointments in that same editable session. Use Tambah Guru, Pindah, Tukar jawatan and Padam to rearrange. Move assignments away from duplicates before deleting empty roles/committees. The audit flags suspected duplicates; it does not automatically merge them. Low points alone do not establish spare capacity.
7. Use Audit & rumusan to review points by field, unlinked records, inactive individuals and duplicate appointments; use the existing session planning dashboard for vacancies and capacity. Publish only after human review. Publishing blocks active assignments without confirmed and consistent rubrics.

## Data changes
- workload_v3_sessions: enabled session marker, timestamp, actor.
- committee_role_templates: nullable base_points and frequency_points.
- pelantikan: nullable base_points and frequency_points as assignment snapshots.
- point_rules: reserved __V3_ROLE__ row (internal FK compatibility only).
- No existing rows are deleted by SQL migration. No automatic recalc on migration or V3 activation.
- Legacy editing routes are blocked for enabled V3 sessions. Existing 2026 functionality remains.

## Verification and rollback
PHP and JS syntax checks passed against the packaged files. A production MySQL migration, authenticated browser flow and end-to-end transaction test have not been performed. Test on a copy first. If the rollout fails before activation, restore the previous application files; additive schema can remain. If V3 was activated and data was edited, restore from the verified database backup only after evaluating any newer changes; simply removing the marker would not restore old scores.

The role suggestions are a local planning rubric, not an official KPM scoring standard. Committee merging, review of actual work intensity, and distinguishing automatic from operational membership remain explicit human decisions. No production database or cPanel changes are made by the GitHub commits.
