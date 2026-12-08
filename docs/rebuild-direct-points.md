# Direct role points — Rebuild
1. Back up production database and php/rebuild.php.
2. Import php/migrations/rebuild_direct_points.sql into the existing database. Includes the previous link migration. Do not reseed.
3. Replace only php/rebuild.php with this version. Keep config, API wrapper, seed and other files.
4. Open the GitHub Pages /rebuild/ app and refresh. Use Nilai Mata Jawatan to search and set points by actual title. Editing a title's points updates all active roles with that exact title (DB collation); no automatic deduplication. Existing different scores for matching titles are shown as conflicts until admin chooses a value. Blank is unassigned, zero is valid.
5. Confirm linked appointments still contribute only the primary role's points. Review totals before publishing.
Legacy ranks/weights retained in database for backup compatibility, not used for scoring after migration. The initial migration copies old effective weight to each existing role; no teacher assignment changes. If rolling back after new direct edits, restore backup or reconcile manually. Full production test pending.
