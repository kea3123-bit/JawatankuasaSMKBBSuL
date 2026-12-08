# Rebuild: Pemberatan Tugas Guru

This branch is a separate application version. It does not modify main or existing V3 committee/assignment records.

## Source catalogue

The initial catalogue contains 164 committee/unit records and 532 distinct committee-role combinations, extracted from the four supplied Word documents in Drive. The source files for Pentadbiran and Kurikulum are labelled 2027; HEM is labelled 2026 and Kokurikulum has 2016 in its filename. These are the supplied versions, not verified replacements for the later year.

Repeated table headings were consolidated. Panitia, individual classes, houses, sports, societies and uniform units have their own records. Two empty organizational headings are omitted. The seed contains committee and role titles only; it is not an authoritative transcription of individual appointments. No source staff names or email addresses are committed to the public repository. Review the extracted catalogue before publication.

## Seven categories

The default editable points are 7, 6, 5, 4, 3, 2, 1 for Pengerusi, Naib Pengerusi, Penyelaras, Penolong Penyelaras, Setiausaha, Penolong Setiausaha, AJK, respectively. These are proposed internal weights. Actual role names remain distinct (for example SU PBD). Titles that do not explicitly fit a category are initially unclassified. Use Rumusan & Audit to classify each role, or bulk classify matching unclassified titles. A specific appointment can be marked automatic (0 points) to avoid double counting; this is a manual decision.

## Deployment (test separately first)

1. Back up the existing application and MySQL database. Use the branch archive, not main.
2. Import php/migrations/rebuild_2027.sql in the existing database, or a staging copy containing the existing guru roster and authentication configuration. It adds rb_state, rb_weights, rb_committees, rb_roles, rb_assignments. It does not delete or overwrite the old tables.
3. For a separate cPanel staging folder, copy the existing root api.php wrapper, php/_lib.php, protected php/config.local.php and relevant .htaccess files privately from the working application. Upload the branch index.html, php/api.php, php/rebuild.php and php/rebuild-seed.php. Do not expose private configuration or upload it to GitHub.
4. Log in using the existing DELIMa email + six-digit PIN via eKeberadaan. The original first-PIN setup, session resume and existing server-side Pengurusan/Pentadbir Sistem access rules are retained.
5. In the admin view, choose Import katalog jawatankuasa once. The import is transactional and does not copy old appointments or assign teachers automatically. Classify special role titles, set the seven weights, and select teachers from the existing active roster.
6. Publish when ready. Normal users can view committee/teacher appointments without numerical points; admins can see points and edit only while the catalogue is in draft. Unlocking hides the draft from normal users.

On cPanel the interface calls the API relative to its own folder. On the GitHub Pages hostname it uses the existing production API URL. Do not deploy the branch frontend to the production Pages site until the matching API and migration are installed.

The rebuild represents one new catalogue, not multiple annual sessions. Existing sessions remain in the legacy system. No live database or hosting changes are made by the GitHub commits. Full live authentication, database and browser acceptance tests are required.
