# FCMC — RoadRunner newsletter backfill (task note)

Written 2026-12-07. Not started. Goal: find every RoadRunner issue we don't have yet, keep a master copy
in cloud storage, and put each one on firstcoastmiataclub.org.

## What's already true (checked 2026-12-07)

- **Offline copy = `~/Documents/RoadRunner Newsletter/`** (Bradley, 2026-12-07) — 61 files = 58 unique issues + 3 byte-identical
  duplicates (md5, found during the 2026-08-24 migration). Folder last changed 2026-06-14.
- **Website:** all 58 are in the WordPress Media Library and listed on the **Newsletters** page.
- **How the page works:** mu-plugin `fcmc-newsletter-display.php` (`[fcmc_latest_newsletter]`,
  `[fcmc_newsletter_archive]`) reads PDFs named `Vol-XX-Issue-YY-*.pdf` straight from the Media Library.
  **Uploading a correctly named PDF is the only step** — the page never needs editing
  (`fcmc/README.md`). A badly named file will silently not appear.
- **Numbering:** a volume runs July→June. Issue 01 = July, issue 12 = June
  (e.g. Vol 36 Issue 12 = June 2026), so **Vol 37 = July 2026 → June 2027**.

## Gaps in the local archive

Computed from the local file names on 2026-12-07. Some may be months the club never published
(e.g. summer or December breaks) — that's a guess; confirm with the editor before chasing them.

| Volume | Year span | Missing issues |
|---|---|---|
| 29 | 2018–19 | 1–8 (archive starts at issue 9, March 2019) |
| 30 | 2019–20 | 1, 6, 12 |
| **31** | 2020–21 | **the whole volume** |
| 32 | 2021–22 | 1–6 |
| 33 | 2022–23 | 6, 8, 9 |
| 34 | 2023–24 | none |
| 35 | 2024–25 | 6, 7 |
| 36 | 2025–26 | 5, 8, 9, 10 |
| **37** | 2026–27 | 2, 3, 4, 5 (Aug–Nov 2026). Issues **01 (Jul)** and **06 (Dec)** are in the local folder but **not yet on the website** |

Vol 37 is the priority: it's current, and members are looking for it.

**Local folder re-checked 2026-12-07 after a full iCloud download:** 64 files = **60 unique** issues
(4 duplicate pairs: the 3 known from August plus a second copy of Vol 36 Issue 12). The 2 new uniques are
`Vol_37_Issue_01_Jul_26.pdf` and `Vol_37_Issue_06_Dec_ 26.pdf` (note the space before `26`) — upload
both, renamed to the site format.

## Steps

1. **Scan for issues.** Sources, most likely first:
   - **Gmail** — search the newsletter emails, e.g. `RoadRunner has:attachment filename:pdf`,
     plus the editor's address once known. Download the PDF attachments.
   - **Google Drive** — anything already shared by the editor or Lisa.
   - **Ask** Lisa/the editor for the rest (old volumes, Vol 31, Vol 32 first half).
2. **Dedupe before anything else.** md5 each new PDF against the local archive and the Media Library.
   The 2026-08 migration found 3 duplicates this way; don't trust file names.
   ⚠️ `~/Documents` syncs to iCloud and most of the archive is cloud-only (53 of 61 files on
   2026-12-07). Reading one fails with "Resource deadlock avoided" — run
   `brctl download "<file>"` (or the whole folder) first, then md5.
3. **Name it the site's way:** `Vol-XX-Issue-YY-Month-YYYY.pdf` (two-digit issue number). The local
   archive uses spaces (`Vol 36 Issue 02 August 2025.pdf`); WordPress normally turns spaces into
   hyphens on upload, but rename first anyway rather than rely on that.
4. **Cloud master copy:** Google Drive folder — **location not decided yet** (suggest
   `FCMC / RoadRunner Newsletter / Vol NN /`). Also copy into **`~/Documents/RoadRunner Newsletter/`** (the offline copy).
5. **Upload to the website Media Library.** First check which upload tool the `fcmc-dev` MCP actually has
   (list its tools; don't assume one exists). If none fits, SSH `wp media import` — **ask Bradley first**
   (standing rule: MCP first, ask before SSH or `wp_db_query`).
6. **Verify:** open the Newsletters page — the newest issue shows as "latest", each new issue sits
   under its year, and the PDF link opens.

## Open questions for Bradley / Lisa

- Who edits the RoadRunner now, and which address sends it?
- Which Google Drive account and folder is the master copy?
- Were the missing months never published, or just never saved?
- Do any issues contain member-only details (phone numbers, addresses) that shouldn't be on the
  public page? The old GoDaddy site showed them publicly; worth a glance before uploading.

## Progress 2026-12-07 (evening) — steps 1–4 done, upload pending

New sources found (Bradley's Finder search): a **SiteSucker copy of the old GoDaddy site** at
`~/Desktop/temp/us.sitesucker.mac.sitesucker/img1.wsimg.com/.../downloads/` (~70 issues) and
**Dropbox `Mazda Miata Club Jacksonville/Road Runner/`**. Editor/sender = **ml_french@comcast.net**
(Colin & Mike); Gmail holds every issue from Apr 2023 on.

**32 issues staged, verified and renamed** (first page read for each; two image-only covers checked by
rendering; no duplicate md5s): Vol 30 01, 12 · **Vol 31 01–12** · Vol 32 01–06 · Vol 33 08 · Vol 35 07 ·
Vol 36 05, 08, 09, 10 · Vol 37 01–06. Staging (site names) in the session scratchpad `rr_staging/src/`.
**30 copied into `~/Documents/RoadRunner Newsletter/`** (64 → 94 files; Vol 37 01/06 were already there).
Kept the newer revision where two existed (Vol 31 11 "Rev1").

**Still missing:** Vol 29 01–08, Vol 30 06, Vol 33 06 + 09, Vol 35 06 (Dec 2024). Vol 33 06 probably
never existed — the old site has a combined "Vol 33 Issue 07 Dec 2022–Jan 2023". Ask Mike.

**✅ Uploaded 2026-12-07** via `wp_upload_request` (one-time links + curl, no SSH): attachment IDs **677–708**. Newsletters page now lists **90** issues (58 + 32), newest = Vol 37 Issue 06 Dec 2026. Upload links stayed valid for a batch of 8 (~1 min per file).
