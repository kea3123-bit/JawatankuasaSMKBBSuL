# Manual 2027 and Sync Guru

## Deployment order

1. Back up the existing Jawatankuasa and eKeberadaan databases. Use the current MySQL/PHP eKeberadaan backend branch `refactor/performance-v2` and deploy its updated `php/api.php` first.
2. Deploy the Jawatankuasa Rebuild PHP files (`php/api.php`, `php/rebuild.php`, `php/roster-sync.php`, `php/rebuild-seed.php`). Use the Rebuild frontend (`rebuild/index.html` on main, `index.html` on the Rebuild branch).
3. The Rebuild database must already have the role catalog (Nilai Mata) installed and be seeded; unlock the session to DRAF. Import the **private full** `Jawatankuasa_2027_Migration.sql` supplied separately to the administrator using phpMyAdmin. Do not upload it to a public repository. The public `php/migrations/2026-12-30_manual_2027_structure.sql` includes structure only, not teacher assignments; it is not required when importing the full migration.
4. Sign in as system administrator or Pengurusan in eKeberadaan. Open **Pentadbir → Sync Guru**, preview the roster, review conflicts, then apply. This preserves local IDs and appointments. Missing source rows are reported, not deleted. Confirmed inactive rows may be deactivated only when explicitly selected. The server refuses conflicts or stale previews.
5. Review unresolved staff, vacant roles, missing point values and obsolete appointments before publishing. The draft publish guard blocks active appointments to inactive or missing teachers and roles without a valid Nilai Mata. No new points are invented; equivalent catalog points are reused.

## Coverage and limitations

- Manual coverage: Pentadbiran, Kurikulum and supplied HEM manual (its header is 2026); 38 classes in the 2027 document. Kokurikulum is untouched because its current manual was not supplied.
- Unidentified teachers are staged inactive without fake email addresses; Sync Guru reactivates matched identities.
- Verified spelling aliases are stored in the private SQL database, not in public source.
- Unspecified appointments are retained where the manual lacks sufficient detail; confirm them locally.
- The full migration records a unique ledger entry and is transactional; a repeat import skips completed work. Any mismatch against the vetted snapshot aborts instead of resetting data.
- PHP unit test: `php php/tests/roster-sync-test.php`. No database/API required.
