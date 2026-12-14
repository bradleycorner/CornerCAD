# Go-Live Checklist — cornercad.com (WooCommerce)

**Production is the source of truth.** The one-time full DB sync (staging→prod) already ran 2026-08-13
and carried all content — pages, blog, policies, Yoast meta — to production. **No more full-DB syncs**
(see workflow below). Remaining launch work is done **directly on production**.

> ℹ️ **2026-12-14: the staging site was deleted.** Every mention of staging below is history. The
> "code → staging → files-only deploy" workflow has no staging to run on now — how code changes get
> tested before production is an open decision for Bradley.

Items marked **[admin]** need the WP/Woo admin UI (can't be done via MCP).
Legend: `[x]` done · `[ ]` pending · `[~]` partially done.

> ⚠️ **Two MCP servers:** `cornercad-com` = **production**, `cornercad-staging` = **staging**
> (`/staging/7680/`). Same `mcp_ping` name — tell them apart by permalink.
> 🔴 **Prod MCP (`cornercad-com`) is currently DOWN** — token expired around the 2026-08-13 sync.
> Re-authorize via `/mcp` in an interactive session to restore MCP access to production.

---

## 🧭 Dev workflow (decided 2026-08-13)

- **DB-touching work → PRODUCTION.** Pages, posts, blog, forms, content/config edits use WordPress's
  native **draft → review → publish** on prod. Content lives in the DB; there's no safe way to sync it.
- **Pure-file work → STAGING, then files-only deploy.** Plugin adds/updates, theme changes, custom code:
  test on a fresh staging cloned from prod, then deploy **files only** (`wp-content` + core — never the DB).
  Nuance: plugins/themes have a file part (staging) AND a DB part (activate + configure on **prod**).
- **No more full-DB staging→prod syncs** — they overwrite prod's DB (config + orders) and clobber the
  live Square connection. Staging is cloned **from** prod (clean prod first).
  Memory: `feedback_dev-workflow-content-prod-code-staging`.

---

## 🚦 Launch critical path (do in this order, all on PRODUCTION)

1. **[admin] Re-authorize the prod MCP** (`cornercad-com`, via `/mcp`) so config/content can be verified.
2. **[admin] Back up production** (DB + `wp-content`, **offsite**) before cleanup/import — see Backups.
3. **[admin] Clean prod test data** (rode the one-time sync over): the **12 "Sandbox sample" test
   products** + the **test order #142** (+ test customer). Products via MCP once re-authed; the order is
   admin-UI only (no MCP delete-order tool).
4. **[admin] Verify content landed on prod:** policy pages published, Terms + `woocommerce_terms_page_id`,
   homepage/Yoast meta. (Homepage confirmed live 2026-08-13 — Yoast title + content correct.)
5. **[admin] Finish prod config:**
   - **Square: already reconnected to LIVE** 2026-08-13 (Environment=Production, Location=CornerCAD
     `LS4SZ98SBX4F6`, OAuth re-done). Sync toggles are OFF right now (deliberate). ⚠️ **Never Disconnect.**
   - **Payments = Square-only** — Stripe + PayPal **OFF** (route to Lisa; PayPal Payments is installed on prod).
   - **Store base country = United States (FL).**
   - **Shipping = flat rate** on the zone.
   - **Email:** From address, order recipients, test send.
6. **[admin] Product import:** delete the old duplicate Vanta Vase (`CAD-VAS-0003`) in Square → flip Square
   sync toggles **ON** (Sync Inventory, **Override product images**, Fulfillment) + **Save** → run
   **"Import all Products from Square"** (~168). Verify: count ≈ 168, **zero non-`CAD`** at
   `LS4SZ98SBX4F6` (location scoping, not SKU — audit first), images came through, re-SKU Ribbed
   `UCL-PLA-0001`→`CAD-PLA-0070`. Then brands + weights (weights from slicer output).
7. **[admin] One small LIVE card transaction + refund** — the only proof the descriptor reads "CornerCAD"
   and the live path works end-to-end. Sandbox can't test this.
8. **[admin] Apple Pay** — confirm the `.well-known` domain file is deployed (tested a few days ago).
9. **[admin] Take prod OUT of Coming Soon / catalog mode** — deactivate the WPCode snippet + OptinMonster
   popup. **Store is live.**
10. **[admin] Create a fresh staging cloned FROM the clean, live prod** — for future code work. From here:
    content on prod (draft→publish), code via staging (files-only). No more full-DB syncs.

---

## 💾 Backups (set up before launch; critical once taking orders)

### ✅ Backups fixed 2026-11-23 — they had silently stopped in September

- **Symptom:** UpdraftPlus said weekly → Google Drive, but the last backup was **2026-09-02** and the
  Backup/Restore tab read "Nothing currently scheduled". The `updraft_backup` / `updraft_backup_database`
  cron events did not exist; WP-Cron itself was healthy (system cron runs `wp cron event run --due-now`
  every 21 min, 0 overdue). Cause of the events vanishing: **not found**. Saving Settings did NOT
  recreate them; calling the plugin's own `$updraftplus->schedule_backup()` /
  `schedule_backup_database()` did.
- **Schedule now:** database **daily, keep 14**; files **weekly, keep 4**. Remote = Google Drive
  (folder `UpdraftPlus`, 5 TB plan — size is not a concern). Drive auth is via updraftplus.com
  (`user_id` + `tmp_access_token`), so an empty `token` field does NOT mean disconnected.
- **Verified:** full backup 2026-11-23 05:51 UTC — 19 archives uploaded with "Google Drive: OK", 88 DB
  tables, no errors, local copies removed; recurring events present afterwards (db next 11-24, files 11-30).
- [ ] **Re-check in a week** that the daily DB backups are actually accumulating (Existing backups count),
      since the cause of the September stop is unknown.
- **Size:** `wp-content/uploads` is 5.6 GB, of which **4.4 GB is 20,770 Bluehost-generated `.webp`
  twins** — many larger than their originals (0.4 MB jpeg → 2.4 MB webp). Originals total 1.2 GB.
  Most storefront images are served via Jetpack Boost Image CDN (`i0.wp.com`, ~2,900 refs on /catalog/),
  so visitors probably don't get them — unverified. Post-launch: fix or drop the Bluehost WebP module.

- **The prod DB is the irreplaceable part** — orders + content + config live only there. Files
  (themes/plugins/code) are reproducible and mostly in staging; media (`wp-content/uploads`) matters too.
- **Two candidates under evaluation (2026-08-13):**
  1. **Cron'd shell script** — Bluehost gives SSH **and cron access**, so a scheduled
     `mysqldump | gzip` + `rsync` of `wp-content`/uploads to offsite storage: free, leanest, gentlest on
     the shared cage, fully controlled. *TODO if chosen:* write the script (`scripts/`), parameterize DB
     creds + offsite target, cron for low-traffic hours, dated retention (e.g. 7 daily + 4 weekly).
  2. **UpdraftPlus (free) → Google Drive** — plugin with scheduled backups, **offsite to Google Drive
     built in**, and one-click restore. Easiest option; satisfies the offsite rule out of the box.
     Trade-off: a plugin zipping the full site is heavier on the shared cage than a lean `mysqldump` —
     schedule for low-traffic hours; consider splitting DB vs files if load becomes an issue.
  - (Other plugins: **Duplicator** / **WPvivid**. **Skip the $60 Jetpack Backup.**)
- **Rules:** store **offsite** (off the server); **before every change + automated daily** once live;
  **test a restore** on staging once (an untested backup isn't a backup); schedule for low-traffic hours
  (the shared CloudLinux cage is load-sensitive — a heavy full-site backup plugin can spike it).

---

## Store & products

- [x] Static homepage (`page_on_front=49`), page tree, `product_cat` tree (3D Printed · Automotive ·
      Coasters · Lamps · Laser Engraved · Signage · Vases & Planters).
- [x] 168-item product line in the **Square** catalog; 2,480 photos in Square (flow to Woo on import when
      `override_product_images`=yes).
- [x] **Cleaned the 12 "Sandbox sample" test products off prod** 2026-08-13 (0 active products now).
- [x] **Test order trashed** — verified via MCP 2026-08-13 (0 orders on prod). Test customer is Bradley's
      own admin account — left in place.
- [x] 🎉 **Square → Woo import DONE 2026-08-14 — 179 published products**, **176 clean `CAD-` SKUs**,
      **zero `UCL-`/Lisa bleed**, **346 images**, descriptions imported for the h3li0 line, categories
      auto-created (Vases · Planters · Lamps · Gardening · Home Decor · 3D Printed · Coasters).
      🚨 **The browser "Import all Products" button CANNOT complete on this host** — LiteSpeed kills every
      request at ~80s (overrides PHP's `max_execution_time`) and breaks the plugin's loopback chain. It
      must be run via **WP-CLI with `--user=1`** (userless CLI silently imports 0 — fails
      `current_user_can('publish_products')` and breaks on the first item). Full method + the OOM-restart
      loop: memory `project_square-woo-import-cli-method`, script `~/square-import.php` on the server.
- [x] **Trashed Woo test product #91** (2026-08-13).
- [ ] **Post-import cleanup:**
  - [x] **Images backfilled 2026-08-14** — re-ran the CLI loop with `start_product_import( true )`;
        **378 attachments, 178/179 products have a featured image.** (The first pass left 17 gaps, one per
        OOM-restart batch; the update pass closed all but one.)
  - [x] **Hive Vase (335) — was an EMPTY SHELL, trashed 2026-08-14.** Not a Square data problem: the post
        had **zero meta** (no SKU, price, image, or Square link) — wreckage from an OOM kill that created
        the post then died before writing meta. The real one is **336** (`CAD-VAS-0021`, $45). Scan
        confirmed it was the only orphan: **178 products, 0 with no Square link.**
  - [ ] **Reclaim the clean slugs.** Both real products sit at `-2` URLs because duplicates squatted the
        good ones: **Hive Vase 336** → `/product/hive-vase-2/`, **Vanta Vase 265** → `/product/vanta-vase-2/`.
        Needs a **permanent** delete of 335 + 203 (trash still holds the slug), then update each slug.
        Do it **before launch** — URLs are painful to change once indexed.
  - [ ] **Ribbed Planter Large (217)** — re-SKU `UCL-PLA-0001` → `CAD-PLA-0070`.
  - [ ] **Delete old duplicate Vanta Vase** — Woo post **203** (blank SKU, variable) + Square
        `CAD-VAS-0003`; superseded by `CAD-VAS-0009` (Woo 265).
  - [ ] **Empty Trash (8 old test products)** — trashed products are **permanently ignored** by future
        imports, so leaving them there creates silent gaps.
  - [x] **Square Debug Mode → Off** — set via MCP 2026-08-14 and verified by re-read. Sandbox fail-safe
        confirmed still intact (all three `sandbox_*` fields empty); sync settings preserved
        (`system_of_record=square`, inventory on, override images on, 24h).
  - [~] **Product galleries — WooCommerce Square syncs ONE image per product, by design.** Confirmed via
        WooCommerce's own docs + long-standing open feature requests: only the main/featured image syncs;
        every other Square image is ignored. So "add photos in Square → nightly sync" **will never** bring
        galleries over. Custom puller written: **`~/square-gallery.php`** (WP-CLI, `--user=1`) — maps
        Square item → Woo product via `_square_item_id`, sideloads all non-featured images, writes
        `_product_image_gallery`; per-image resume so OOM restarts don't duplicate. **Started 2026-08-14
        for all 179; re-run it any time images are added in Square.** No template change needed — Woo
        renders the gallery automatically once the meta exists (Meow Lightbox handles enlarge).
- [ ] **Filament color/type options won't survive import** (Square modifiers don't sync) → Product Add-ons
      plugin if the storefront needs the dropdowns.
- [ ] **Size options → build as Square VARIATIONS, not modifiers** (decided 2026-08-14). Several designs
      ship in multiple heights and we're selling all of them.
  - 🚨 **Modifiers do NOT sync to Woo; variations DO.** Built as modifiers, the sizes exist in Square and
        are invisible on the website — the same trap that lost the filament colour pickers.
  - 🚨 **Every variation needs its own SKU or the WHOLE product fails to import** — this is what the
        Aug 6 alerts were (*"Variations with missing SKUs cannot be imported"*). Pattern:
        **`CAD-VAS-0025-160` / `-180` / `-200`** (base SKU + height in mm).
  - 🚨 **Every variation needs a price in Square.** A Woo variable product whose variations lack `_price`
        renders as *unavailable* (carried over from the Community Store lesson).
  - **Pricing direction: price UP from the smallest.** Woo shows a range ("$40.00 – $50.00") and the
        catalog grid leads with the low number, so a low entry price wins clicks; and upcharging for real
        extra material/time is more defensible than permanently "discounting" off an inflated top price
        (cf. the collections doc: don't make discounts the reason people return).
  - **Price from MakerOps, not by hand.** ⚠️ An earlier estimate here (~$40/$45/$50, from a raw slicer
        screenshot showing ~121g total) was **wrong — that data was ~4× too light**. Use MakerOps: it
        rolls in machine time and overhead, not just filament.

**📐 PRICING METHOD — MakerOps `True Cost` × 2.7 = SRP.** Established with Strata 2026-08-14; use this for
every multi-size design.

| Strata | Mass | Time | True cost | SRP @2.7× | **Listed** |
|---|---|---|---|---|---|
| 160mm | 129.0 g | 2.87 h | $10.39 | $28.06 | **$30** |
| 180mm | 163.8 g | 3.64 h | $13.20 | $35.63 | **$38** |
| 200mm | 206.8 g | 4.60 h | $16.66 | $44.98 | **$45** |

Source: `~/Documents/3dPrinting/Commercial License/h3liØ/Vases/Strata/strata_PLA_2h30m.gcode`
(0.4mm Standard; 63% margin, $6.16 profit/hr).

- **Cost tracks time almost exactly** (+60% time → +60% price), which is the right shape. Round up to
  clean price points; keep **$45** as the top-of-ladder anchor since it matches existing vase pricing.
- ⚠️ **Sanity-check two things before trusting 2.7×:** (a) does `True Cost` include **your labour**
  (setup, removal, inspection, packing, listing)? If not, $6.16/hr is the entire return on machine *and*
  time. (b) Is **failure rate** allowed for? A failed 200mm costs 4.6 hrs and 207 g, and tall vase-mode
  prints are the likeliest to fail.
- 💡 The 160mm at **$30** becomes the cheapest vase in the catalog (others are $45). That's a feature —
  a genuine entry price for first-time buyers, per the collections strategy — but expect it to become
  the volume seller.
  - **Affected (verify each is really offered):** Strata (160/180/200) plus the "two sizes" designs —
        Obscura · Quell · Lucid · Fractal · Influx · **Vellis (200mm/300mm)**.

### 🎯 The **reDesk series** is a ready-made collection — use it
h3li0 designed **drawer module · reDesk**, **organiser · reDesk** and a third as an intentional
**series of 3** sharing one design language. We already carry all three: **Redesk Drawer** ·
**Redesk Organiser** · **Redesk Headphone**. That is exactly the "Office Collection / design family"
concept in `docs/CornerCAD_Collections_and_Repeat_Business_Strategy.md` — **already built, no design
work needed.** Merchandise them as a set (bundle price, cross-sell on each product page, "complete your
desk"), and make it the pilot for the collections strategy rather than starting from scratch.
**Verified 2026-08-15:** reDesk is **complete** — Redesk Drawer (687) · Redesk Organiser (477) ·
Redesk Headphone (288). Merchandisable as a set today.

- [ ] **Nimbus series is incomplete — only the Vase (382) is in the catalog.** h3li0 designed Nimbus as
      a **vase + box + planter** sharing one aesthetic. We hold the commercial licence, so adding the two
      missing models turns an orphan vase into a sellable family for the cost of two SKUs. Grab the model
      files → add to Square → they sync down. Easy collection win.
- [ ] **Audit the rest of the catalog for other h3li0 families** we own only part of (Prismal Desk +
      Living Room is another; Wavy Vase + Wavy Planter and Odemira Vase + Planter are already complete
      pairs worth cross-selling).

⚠️ **Redesk Drawer is a 15.8 h print (3 plates)** — the longest item found so far, and another that
must go through MakerOps before listing.

### 💡 Lamps — printed parts only + sell our own UL-listed kits (decided 2026-08-14)
**Every lamp listing must state, prominently:** *"Supplied as printed parts only — no electrical
components included. Requires a standard E26 lamp kit with plug and switch, sold separately."*
Confirmed with Bradley: **all** lamps are printed parts only. A customer expecting a working lamp and
receiving a printed shade is the most likely refund on the whole catalog.

**Decision: sell the kits ourselves rather than Amazon-affiliate.** Associates pays ~3–4% (≈40¢ on a $12
kit); stocking cord sets keeps real margin, keeps the customer on-site instead of leaving mid-checkout,
and is exactly the "complete your collection" attach in
`docs/CornerCAD_Collections_and_Repeat_Business_Strategy.md`. *(If we ever do use affiliate links, FTC
rules + Amazon's terms require a clear on-page disclosure near the link.)*

🚨 **Buy UL/ETL-listed cord sets only.** Printed décor is low-risk; **electrical parts in someone's home
is real product liability.** Worth a call to the business insurer before the first kit ships.

⚠️ **Socket sizing — h3li0's models are specified in EUROPEAN sizes; the US differs.**
| Design spec | US equivalent | Interchangeable? |
|---|---|---|
| **E27** (Euro, 220–240V) | **E26** (US, 120V) | ✅ Same diameter (26.05–26.45mm) — the printed mount fits either. Only the internal insulation distance differs, so **stock E26** for correct 120V rating. |
| **E14** (Euro) | **E12** (US) | ❌ **NOT interchangeable** — 12mm vs 14mm. Loose contact, flickering, overheating. And the printed mount is sized for a 14mm body, so a US E12 socket sits loose. |

**✅ Resolution: standardize on the E27 plate + E26 kits.** Bradley confirmed at least one lamp ships
**both socket variants as separate plates**, so this is a which-plate-to-print choice, not CAD work.
Printing the E27 variant everywhere means **one kit SKU to stock (E26)** — much better for inventory and
packaging.

- [ ] **Audit the lamp model folders** and record which socket plates each design actually provides:
      both E14+E27 → print E27 · E27 only → fine · **E14 only → needs a decision** (source 120V-rated E14
      kits, remodel for E12, or ship an adapter). **Prismal Desk E14** is named for it, so it's the likely
      problem case. Also check whether the two plates differ *only* in the socket mount or in overall
      proportions — a lamp designed around a small socket may not look right with the large one.
**🔌 TWO lighting types across the lamp line — audit which lamp takes which.**
Not every lamp is a mains socket lamp. Discovered 2026-08-14 via Clarit.
1. **`LED Lamp Kit 001` (MH001)** — USB 5V puck light, for the small desk lamps (e.g. **Clarit**). This has
   become a **de-facto standard form factor** — every seller uses the "001 / MH001" designation and
   h3li0's own parts dropdown lists `LED Lamp Kit (1pcs) - MH001`, so kits are interchangeable across
   designs. Low voltage → **far lower product-liability exposure** than mains.
2. **E26 mains cord sets** — the larger table/pendant lamps (see the socket table above).

**LED kit tiers (prices seen 2026-08-14; h3li0 retails the kit at $13 — useful anchor):**
| Tier | Product | Cost | Sell | Notes |
|---|---|---|---|---|
| **Standard** | BambooSegD LED Lamp Kit 001 (MH001), **10-pack** | **$46.99 = $4.70/u** | ~$12–13 | 4.7★/403. **Dimmable + 3 selectable colour temps + power-off memory**, USB 5V. Worth 50¢/u over the $41.99 10-pack (=$4.20/u) which is single-temp 3000K — switchable removes the stocking decision entirely. |
| **Premium** | RGB + 24-key remote, 3-pack | $18.99 = $6.33/u | ~$18–20 | Remote is a real, demonstrable feature — a trade-up, not a cheaper option. |

~65% attach margin at those prices, mirroring the MakerOps margin on the prints. This is the
"complete your collection" attach from `docs/CornerCAD_Collections_and_Repeat_Business_Strategy.md`.

- [ ] ⚠️ **Buy the ~$22.99 mixed 4-pack FIRST** (2 warm + 2 RGB w/ remote) — fit-test in a printed Clarit
      base and evaluate both tiers before committing to a 10-pack. A kit that doesn't seat in the printed
      base is dead stock; this is the only real failure mode.
- [ ] ⚠️ Ignore the **$1.90/unit "LED lamp sheets"** unless verified — at half everyone else's price and
      described as *sheets*, they're likely bare boards with no USB cord or inline switch.
- [ ] **Sort all 9 lamps into LED-kit vs E26** — this determines stock AND a line of copy on every listing.
      A customer who buys an LED-kit lamp and gets E26 instructions is a support ticket.
**E26 mains cord set — candidate found 2026-08-14 (Amazon, Yubunt "Blow Mold Light Kit Replacement"):**
E26/E27 compatible · 26mm socket · **5 ft cord** · inline switch · **fused plug** · white · PC plastic +
copper wire · 3.5"W × 1.57"H panel · 4.8★ (40).
| Qty option | Price | Unit |
|---|---|---|
| 1 base | $9.49 | $9.49 |
| 2 base | $15.06 | $7.53 |
| **3 base** | **$16.91** | **$5.64** ← best value |

At ~$5.64/u it sells comfortably at $14–16 (mains kits reasonably carry more than the $12–13 LED kit).

- [ ] 🚨 **VERIFY UL/ETL LISTING BEFORE BUYING.** The listing does **not** mention it. This is mains
      voltage going into customers' homes — the single thing that matters legally. Unlisted cord sets are
      the difference between a defensible position and an uninsurable one. If it can't be confirmed, buy
      a listed set even at higher cost.
- [ ] ⚠️ **Check the 3.5" panel doesn't fight the printed base.** h3li0's lamps have their own printed
      bases; this kit ships the socket on a round lamp panel. Confirm the socket detaches or that the
      panel seats inside the print — same fit-test discipline as the LED kits.
- [ ] Confirm packaging + attach pricing once both kit types are in hand.
- [ ] 🚨 **Tejo Pendant is a THIRD kit type — a pendant/ceiling fixture, not a plug-in cord set.**
      h3li0's assembly says *"use a E27 ceiling light fixture kit and put the socket through the outer
      shade."* The Yubunt cord set found above is a **plug-in cord with a 3.5" base panel** — wrong part
      for a hanging lamp. Source an **E26 pendant kit** (cord + canopy, or a plug-in swag cord) separately.
- [ ] ⭐ **Umber is h3li0's standout lamp — 1,766 likes / 4,884 downloads / 395 makes.** Far ahead of the
      others (Tejo: 206 likes; Lucent: 784). Strong signal it'll be the lamp that sells — worth
      prioritising for photography and any featured placement. Print profiles: lamp 8.5 h + connectors
      2.5 h (2 plates) + shade 2 h ≈ **13 h**, so it's also badly underpriced at $60.
- [ ] 🚨 **Tejo is almost certainly UNDERPRICED at $60.** MakerWorld print profiles: **outer·mid 9.5 h** +
      inner·mid 1.4 h ≈ **11 h**; outer·small 6.7 h + inner·small 1.2 h ≈ **8 h**; large is longer still.
      For scale, the 200mm Strata vase is **4.6 h → $45**. Tejo mid is ~2.4× that print time, so the
      MakerOps number will land far above $60. **Run MakerOps on all three Tejo sizes before listing** —
      and re-check the other lamps, since all nine are currently $60 flat.
- [ ] **Tejo needs SIZE VARIATIONS too** — small / mid / large (same rules as the vases: variations not
      modifiers, SKU + price on each). Note it's a **two-part print** (inner + outer shade), so the
      MakerOps figure must combine both plates.
- [ ] 🔥 **"Low-heat LED bulbs only, 25W max" must go on EVERY socket lamp listing.** h3li0 states this
      for Prismal Living Room; it's a printed-plastic-near-a-hot-bulb melt/fire risk, so treat it as a
      required safety line, not marketing. Already written into the Prismal descriptions — add it to the
      rest as each is written, and to **Drift Lamp**'s existing copy in Square.
- [ ] **EU-only sockets → hide from the storefront for now** (Bradley's call 2026-08-14; decide later).
      Currently **Prismal Desk E14** and **Sines Lamp** (both E14). In Woo set *Catalog visibility →
      Hidden*, or unpublish; better still,
      handle it in **Square** (system of record) so a sync doesn't republish it. ⚠️ Note the two are
      different: hiding in Woo is cosmetic, and the 24h sync overwrites Woo content — so confirm the
      chosen method actually survives a sync.
- [x] 🎉 **87 product descriptions written and PUSHED TO SQUARE 2026-08-15** (planters, vases, all 9 lamps,
      Redesk Drawer). Source: h3li0's Patreon/MakerWorld/Printables copy, rewritten in CornerCAD voice
      (avoids lifting their marketing text verbatim) with near-duplicate phrasings deliberately varied so
      the storefront isn't 15 identical "sits elevated on a drip plate" listings. Master copy:
      `content/product-descriptions-batch1.csv`.
  - **Method that works — Square Catalog API, `batchUpdateObjects` with `sparse_update: true`.**
    Sends *only* `item_data.description`; everything else (SKU, price, images, modifiers, tax_ids,
    categories, **and `ecom_visibility: HIDDEN`**) is preserved — verified on the response. A full-object
    upsert would wipe omitted fields, so **always use sparse_update**. Square auto-generates
    `description_html` / `description_plaintext`. Needs each object's current `id` + `version`.
    Done in 3 batches of ~30, **0 errors**.
  - ⚠️ Responses exceed the context limit — they land in a file; parse with `jq`, don't try to read raw.
  - [ ] **NEXT: pull them into Woo** — run the CLI import loop (`~/square-import.php`, `--user=1`).
        Square is system-of-record, so descriptions flow down on sync. Nothing shows on the website
        until this runs.
  - [ ] **Drift Lamp still says "Requires an E14 lamp kit"** — it was skipped (already had copy) and now
        contradicts the E26 standard. Update it in Square once the socket audit confirms.
  - [ ] Still undescribed: the ~20 containers/boxes, bowls, desk/organiser line, gardening, Cova Coasters,
        seasonal — plus CornerCAD originals (Clocks, Wall/Desk Clock, Coasters, Baby Dragon, egg) and the
        ~11 planters with no usable h3li0 source.
- [ ] **Brands** re-assigned post-import (sync-safe: Square has no brand concept).

## Payments — Square only

- [x] **Square reconnected to LIVE on prod 2026-08-13** — Environment=Production, Location=CornerCAD
      (`LS4SZ98SBX4F6`), `system_of_record=square`, OAuth re-done after the sync clobbered it. Sync toggles
      currently OFF (deliberate; flip ON before import). ⚠️ **Never press Disconnect** (revokes the whole
      seller's token). *(Verified via MCP 2026-08-13.)*
- [x] **Cleared prod's sandbox fields** 2026-08-13 (via MCP) — the sync had re-populated
      `sandbox_application_id`/`sandbox_token`/`sandbox_location_id` with staging's creds; now empty again,
      so the fail-safe is restored (a stray `enable_sandbox=yes` breaks loudly, not silently). ⚠️ **Re-clear
      after any future full sync** — the sync re-fills them every time.
- [ ] **[admin] Only Square gateway enabled; Stripe + PayPal OFF** — route to **Lisa's** processor; PayPal
      Payments is installed on prod. Verify in the dashboard (reading gateway settings via API exposes keys).
- [ ] **[admin] Wallet button is Square's**, not leftover Stripe.
- [ ] **[admin] One small LIVE transaction + refund** — proves descriptor + live path.
- [ ] **[admin] Apple Pay** — `.well-known` file deployed (tested a few days ago; confirm live).
- [x] Full **sandbox** checkout PROVEN (order #142, Square charge captured).

## Shipping & tax

- **[admin] Shipping — two separate layers:**
  - [x] **Checkout price — DONE 2026-08-13 (blocker cleared).** **USA zone** (United States) with:
    - **Flat rate**, Taxable, base **$8**; shipping-class costs **Coasters $10**, **Heavy $20**, no-class $8;
      calc type **"Per class"**. **Rest-of-world = no methods** (US-only). ⚠️ **Two things to revisit:**
      (a) **"Per class" STACKS** — coaster + heavy in one order = $10+$20 = **$30**; switch to **"Per order:
      most expensive class"** ($20 cap) if you want mixed/bundle orders to be friendlier (recommended given
      the collections strategy). (b) **Coasters $10 > default $8 is INTENTIONAL** — the coaster line is dense
      **stone/slate** (heavy per volume vs. a mostly-hollow FDM print), so it genuinely costs more to ship.
      *Do not "fix" this down to match the default.*
  - [ ] **📏 FOLLOWUP — dial in real shipping amounts from the scale.** Current $8 / $10 / $20 are estimates.
    Bradley has a **shipping scale**; weigh representative items per class (default print, stone/slate coaster,
    heavy/two-part planter) to set data-backed flat-rate + class costs. This same weighing feeds the
    **product weights** task below (labels need real weight), so do them together post-import.
    - **Free shipping over $75** (min-amount OR coupon; "apply min before coupon discount" on). Paired with
      Shipping settings → *"hide rates when free shipping is available"* + *"hide costs until address
      entered."* This is the **intended** free-ship method (the strategy doc's next-order reward), not the
      staging leftover.
    - **Local pickup** enabled ("Pickup", free) at two Jacksonville spots (Starbucks Phillips Hwy · Jax Gem &
      Mineral Society). Uses store address for tax.
    - Minor: shipping destination = *billing address* (Woo default is *shipping*); low impact on flat rate.
  - [ ] **⚠️ Post-import — assign products to shipping classes.** "Coasters"/"Heavy" classes only apply to
    products tagged with them; the Square sync does NOT set shipping class, so until assigned **everything
    ships at the $8 no-class rate.** Same post-import pass as weights.
  - [x] **Label buying/printing (fulfillment) — WooCommerce Shipping installed + activated 2026-08-13.**
    Settings verified on-screen: **label size = 4"×6"** (thermal printer) ✅, **origin = 4531 Praver Dr N,
    Jacksonville FL** (default sender + return) ✅, card on file for postage ✅, receipt emails on ✅, **tax
    IDs IOSS/VOEC/PVA blank** (US-only, correct) ✅, international auto-returns off ✅, USPS SCAN form on,
    **address validation at checkout ON** ✅, auto-open print dialog ON. **Skip ShipStation** (paid
    multi-channel — revisit only if fulfilling across Etsy/Amazon/etc.). *(Shippo plugin also present but
    unused — WooCommerce Shipping is the active tool; deactivate Shippo later to avoid confusion.)*
  - [ ] **Post-import prerequisite:** add product **weights** (+ dims) from slicer output — the Square sync
    doesn't carry them, and buying live-rate labels needs them. (Not needed for flat-rate checkout.)
  - [ ] **Post-import:** buy + print one test **4"×6"** label from a real/test order to prove the thermal
    printer flow end-to-end.
- [x] **Store base country = `US:FL` (Florida)** — fixed 2026-08-13, verified via MCP. Drives both the
      shipping origin and the WooCommerce Tax nexus, so automated tax now configures for Florida (state rate
      + county surtax). *(UI check: Settings → Tax notice should read "…configured for Florida.")*
- [x] **[admin] Tax — WooCommerce Tax installed + enabled 2026-08-13**, nexus = **FL** (auto-calculates
      rates by location; handles FL state rate + variable county surtax). Settings verified correct: prices
      exclusive of tax, calc on shipping address, display excluding tax. ⚠️ It *calculates & collects* only —
      **you still file/remit** FL returns. Only add other states once you cross their economic-nexus
      thresholds. Confirm nexus/filing specifics with an accountant.
  - **Future / revisit when multi-state:** full-compliance services that also **file & remit** for you and
    monitor nexus across states — **TaxJar**, **Avalara**, **Anrok** (Anrok is SaaS-focused, priced for
    scaling businesses). All **paid**. Not needed at single-state (FL) launch; worth it once collecting
    across many states makes manual filing a real chore.
- [x] Store address set (4531 Praver Dr N); confirm timezone.
- [x] **Store locale (verified via MCP 2026-08-13):** selling to **US only** (`allowed_countries=specific`,
      `["US"]`); default customer location = **Geolocate (cache-safe / `geolocation_ajax`)** — correct choice
      since the site uses page caching (Jetpack Boost), so each visitor gets their own location, not a cached one.

## Legal & trust

- [x] **Privacy Policy** (page 3) — real content ("order-only, never sell"), **PUBLISHED on prod**
      (`/privacy-policy/`). *Verified via MCP 2026-08-13.*
- [x] **Refund and Returns Policy** (page 18) — real content, **PUBLISHED on prod** (`/refund_returns/`).
      Made-to-order = no change-of-mind returns, **exception: non-customized coasters** (14-day, unused);
      damage/defect 14 days; refunds 5–10 business days via Square; return shipping not included.
      *Verified via MCP 2026-08-13.*
- [x] **Terms and Conditions** (page 197) — **PUBLISHED on prod** (`/terms/`) + wired to checkout
      (`woocommerce_terms_page_id=197` ✅). Made-to-order acknowledgment, orders/pricing/IP/liability,
      FL governing law. *Verified via MCP 2026-08-13.*
- [~] **[admin] Review WooCommerce → Settings → Accounts & Privacy.** Spot-check 2026-08-13 looked
      good — guest checkout ON, password-setup-link ON, account-erasure options ON, 36-mo inactive-account
      retention. **Privacy-page IS set** (`wp_page_for_privacy_policy=3`, verified via MCP) so the
      `[privacy_policy]` shortcodes in the checkout/registration notices resolve to the published policy.
      **Pending + failed-order retention set to 60 days** 2026-08-13 (was blank/indefinite) — verified via
      MCP (`woocommerce_trash_pending_orders` / `woocommerce_trash_failed_orders` = `{number:60, unit:days}`).
      Final pass still to decide: leave all three "allow account creation" boxes on vs. simplify.
- [ ] SSL valid across the whole site.

## Email

- [x] **[admin]** "From" address `sales@cornercad.com` (2026-11-23); order-notification recipients
      (`sales@`, see routing below); a real test email received.
- [ ] **[admin]** Business info in receipts — check on the launch test transaction.

### ✅ Mail routing — who gets what (decided 2026-11-23)

Rule (Bradley): **`brad@` = proposals, `sales@` = sales, `info@` = everything else.**

| Mail | Goes to |
|---|---|
| Custom project requests (CF7 6283, /custom-work) | `brad@cornercad.com` |
| Woo **New / Cancelled / Failed order** admin notices | `sales@cornercad.com` |
| Woo low/out-of-stock notices (`woocommerce_stock_email_recipient`) | `sales@cornercad.com` |
| Contact form (CF7 37, /contact) | `info@cornercad.com` |
| WordPress admin email (`admin_email`: updates, security, new-user notices) | `info@cornercad.com` (was the personal Gmail) |

Woo "From" address set to `sales@cornercad.com` (was the personal Gmail). Previous values saved on the
server at `~/email-routing-before-20261123.txt`. Verified 2026-11-23: contact-form test landed in `info@`.
`admin_email` was changed with WP-CLI, so WordPress's usual confirm-the-new-address email was skipped.

- [x] **Sending address = `sales@cornercad.com`** (switched 2026-11-23). WP Mail SMTP (free) has ONE
      connection with Force From on, so **every** site email — order receipts, form notices, auto-replies —
      is sent **from `sales@`**. Recipients above are unaffected. Verified: test landed in `info@` with
      `From: CornerCAD <sales@cornercad.com>`. (Per-message From addresses would need WP Mail SMTP Pro.)
      - The **`brad@` SMTP token is kept in Proton as a fallback** — switching From + username + password
        back to `brad@` restores mail if the `sales@` token fails.
      - ⚠️ **From, SMTP username and the token must all be the same address.** During the switch the
        username briefly read `info@` (Proton: "Could not authenticate") and later the From read `brad@`
        (Proton: "Sender address rejected: not owned by user sales@") — both stop ALL site mail. Change
        the three together, and reload the settings page before saving so an old tab can't write back
        stale values.

### ✅ Outbound mail goes through Proton SMTP (set up 2026-11-22)

**Why:** before this, WordPress sent through Bluehost's local sendmail as `wordpress@cornercad.com`.
cornercad.com's SPF only authorises Proton (`include:_spf.protonmail.ch ~all`), DKIM is Proton's, and
DMARC is `p=quarantine` — so every site email failed authentication and **Gmail silently dropped it**.
CF7 returned `mail_sent` the whole time; nothing on the WordPress side showed a failure. A contact-form
test sent 2026-11-22 01:05 never arrived anywhere (inbox, spam, trash). Woo order/account emails
(registration password, resets, order notices) were affected the same way.

**Setup (live, prod):**
- Plugin **WP Mail SMTP** 4.10.4 (free), mailer **Other SMTP**.
- Host `smtp.protonmail.ch`, port **587**, TLS (STARTTLS), auth on, username `sales@cornercad.com`
  (was `brad@` until 2026-11-23).
- Password = a **Proton SMTP token** (Proton → Settings → IMAP/SMTP → SMTP tokens), entered by Bradley
  in WP admin — not in any repo or chat. Tokens are per-address; revoking it stops all site mail.
- **Force From Email ON** → `sales@cornercad.com` (was `brad@` until 2026-11-23). Required: Woo's own From was `BC80921@GMAIL.COM` and
  CF7's was `wordpress@cornercad.com`; Proton refuses to send as either. From *name* is not forced, so
  each sender keeps its own name. CF7 keeps `Reply-To: [your-email]`, so replying reaches the visitor.
- Return Path set to match From.
- DNS needed no change — Proton's SPF, DKIM (`protonmail`, `protonmail2`, `protonmail3` CNAMEs) and
  DMARC were already published.
- Bluehost allows outbound 587 and 465 (checked from the host 2026-11-22).
- Previous plugin options saved at `~/wp_mail_smtp-before-20261122.json` on the server.

**Verified 2026-11-22:** WP Mail SMTP's own test email succeeded, and a CF7 submission from /contact
("CornerCAD contact form test 20261122-030605") arrived in Gmail from `brad@cornercad.com`, not in spam.
**Verified 2026-11-23:** Woo account registration ("Your CornerCAD.com account has been created!") and
lost-password ("Reset your password for CornerCAD.com") emails both arrived (throwaway customer
`brad+formtest@`, deleted afterwards). Product search returns results.
**Not yet verified:** Woo order emails — do these during the launch test transaction (critical path step 7).

**Testing forms with curl:** don't combine `-X POST` with `-L` — curl re-POSTs to the redirect target and
Bluehost ModSecurity answers **406 Not Acceptable**. Looks like a site bug; it isn't (the browser GET is 200).

**If site mail stops:** check WP Mail SMTP → Tools → Email Test first. The free plugin logs only failures,
in the `awF_wpmailsmtp_debug_events` table. Most likely causes: the Proton token was revoked/rotated, or
From / username / token no longer name the same address.

### ✅ Newsletter signup (2026-11-22)

- The header banner ("Get 10% off your first order ・ Just sign up for our Newsletter", template part
  `header`, ID 98) now links to **`/newsletter/`** (page 6279, template `page-no-title` so no post date).
  Banner backup: `~/part98-before-20261122.html`.
- Form = **Jetpack Subscribe block**. Subscribers live on WordPress.com (Jetpack → Newsletter); the
  confirmation email comes from WordPress.com, not our SMTP. End-to-end tested by Bradley: confirm link
  worked, subscribed.
- Coupon **`WELCOME10`** (ID 6281): 10 % off, 1 use per customer, individual use. Woo cannot restrict
  to a customer's *first* order natively — per-customer limit is the closest. Unusable until catalog
  mode is off.
- [x] **[admin]** Code is in the Jetpack welcome message (Jetpack → Newsletter → Settings): "Thanks for
      subscribing! Use code WELCOME10 for 10% off your first order." (option `subscription_options.welcome`)
- **Floating Subscribe button ON** site-wide (`jetpack_subscribe_floating_button_enabled` = 1; Jetpack →
  Newsletter → "Add a subscribe form"). Verified on home, `/catalog/` (the shop — `/shop/` is a 404),
  a product page, `/contact/`, `/newsletter/`. Pop-up deliberately NOT used (cookie banner + OptinMonster).
- OptinMonster is still installed but unconnected, no campaigns — not used for the newsletter.
- 💡 **Later, maybe: unique per-subscriber codes.** `WELCOME10` is one shared code (Jetpack's welcome
  message is static), so it can leak to coupon sites — the 1-use-per-customer limit is keyed on billing
  email, not on being a subscriber. Options, none chosen (Bradley, 2026-11-22: "a possibility for later"):
  1. **MailPoet** (free, by WooCommerce) — reportedly has an email coupon block that generates a unique
     single-use Woo coupon per subscriber, sent by a welcome automation. **Unverified — check the current
     version first.** Means replacing Jetpack Newsletter (list + form move into WordPress; mail goes out
     via the Proton SMTP setup above). Leading candidate.
  2. Paid coupon plugin (Smart Coupons / Advanced Coupons) — generates codes, still needs a way to email them.
  3. Hosted ESP (Klaviyo / Mailchimp + Woo integration) — does this well; another account, cost scales.
  4. Custom snippet creating a coupon on signup — not possible with Jetpack (signups happen on
     WordPress.com, the site never sees them).

### ✅ Custom project request form (2026-11-22)

The Custom Work page (`/custom-work/`, page 68) used to be a `mailto:` button. It is now CF7 form
**6283** "Custom project request" (shortcode hash `e806214`). Page backup: `~/page68-before-20261122.html`.

- **Fields:** name, email, phone (opt), project type, description, what it must fit/attach to (opt),
  quantity (1 / 2-10 / 11-50 / 50+, with a note sending 50+ to CornerCADWorks.com), material, need-by
  date (opt), budget range (opt), 3 file uploads (8 MB each: jpg png heic pdf step stp stl 3mf dxf),
  **NDA checkbox**, **portfolio-OK checkbox**. Akismet on name/email.
- **NDA approach (decided 2026-11-22):** a "Confidential by default" note above the form + the NDA
  checkbox. Ticking it tells the customer to send a general description only, no files; Bradley sends a
  **mutual NDA** before details. No click-through "blanket NDA" on the site (would bind us one-way and
  block portfolio use).
  - [ ] **[Bradley]** Get one standard mutual NDA template reviewed by a lawyer, keep it ready to send.
- **Mail 1** → `brad@cornercad.com`, subject `Custom project: [type] - [name]`, Reply-To the customer,
  files attached. **Mail 2** (auto-reply to customer) echoes **no** visitor text, so it can't relay spam.
- **Gotcha fixed:** CF7 renames any upload not on its safelist (image/audio/video/pdf/txt) to
  `name.ext_.txt` — `part.stl` arrived as `part.stl_.txt`. WPCode snippet **6285** (source:
  `snippets/wpcode-cf7-cad-file-uploads.php`) adds stl/step/stp/3mf/dxf to `wpcf7_file_extension_safelist`.
  `.php` etc. are still renamed.
- **Verified 2026-11-22** end-to-end in Proton (himalaya `-a cornercad`): request + auto-reply arrived,
  all fields correct, NDA flag shown, attachment arrives as `test-part.stl`.
- Materials line on the page now lists the **Prusa Core One L** (large parts) beside the K2 Plus.

## Site hygiene

### ✅ Site Health pass 2026-11-23

- **Every page 307-redirected to `?v=34f435c6b599`** (`X-Redirect-By: WordPress`), Googlebot included.
  Cause: WooCommerce → Default customer location = *Geolocate (with page caching support)*, which appends
  a location hash (`class-wc-cache-helper.php`). Geolocation never worked anyway (no MaxMind key).
  **Fixed:** `woocommerce_default_customer_address` = `base` (shop country). Pages now 200 directly.
  Also clears the MaxMind and "uploads directory protection" Site Health items (that check was getting
  the 307). Payment endpoints, wc-ajax, REST and the Apple Pay `.well-known` file were never redirected,
  so this was **not** the Apple Pay failure cause.
- **Critical: "Cache engine is not loading".** Boost page cache was on and `advanced-cache.php` was
  Boost's, but `WP_CACHE` was missing from `wp-config.php`. **Fixed:** `define('WP_CACHE', true)`.
  Backup: `~/wp-config-before-wpcache-20261123.php`. Verified `X-Jetpack-Boost-Cache: hit` on /catalog/,
  `miss` on /cart/. ⚠️ **On launch day, clear the Boost cache** after leaving catalog mode.
- **`cron-test.log` was public** (`cornercad.com/cron-test.log`, 3.7 MB, 52k lines). Crontab now logs to
  `~/logs/cornercad-cron.log`; old file archived to `~/logs/`. Crontab backup `~/crontab-before-20261123.txt`.
- **Cleanup (Bradley):** OptinMonster deactivated (never connected, no campaigns — the cookie banner is
  **WPConsent**, not OptinMonster). Unused plugins deleted; kept inactive for later: Afterpay,
  wp-plugin-payments-shipping, TikTok, WPForms Lite. Only theme left: **Sellany** (no fallback theme —
  reinstall Twenty Twenty-Five sometime).
- **Left as-is:** MySQL 5.7 (host's call), persistent object cache (not on shared hosting), Bluehost
  browser-cache / Cloudflare / concatenation / critical-CSS suggestions (Boost covers most),
  MonsterInsights ecommerce (paid).
- ~~**Found, not touched:** a second WordPress install at `public_html/website_14e4a69e`… Decide whether to
  delete.~~ 🚨 **WRONG — that IS the live site.** `public_html/cornercad` is a **symlink** to
  `website_14e4a69e/`, and cPanel's docroot for cornercad.com and cornercadworks.com is `website_14e4a69e`
  (verified over SSH 2026-12-07). There is only one install. **Never delete `website_14e4a69e`.**
- [ ] **No HTTP→HTTPS redirect** (found 2026-12-07). `.htaccess` has no rule and cPanel's `ssl_redirect`
  is unset for cornercad.com (also uniquecreationsbylisac.com and firstcoastmiataclub.org; it IS set on
  cornerfamily.com, genealogy, blog.bradleycorner.com). WordPress only redirects some URLs (home with a
  query, wp-login), so `http://cornercad.com/catalog/`, `/cart/` and static files answer **200 over http**,
  and Boost caches the http copy. Fix: cPanel → Domains → **Force HTTPS Redirect** per domain (preferred
  over a hand rule in `.htaccess`, which the Newfold manager rewrites). Verify with
  `curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' http://cornercad.com/catalog/` → `301 https://…`.
- uniquecreationsbylisac.com is a separate install (`public_html/website_b895229c`, different IP) —
  theme/plugin changes here cannot affect it.

- [x] **Search-engine visibility ON** (`blog_public=1`).
- [ ] **Re-authorize the prod MCP** (`cornercad-com`) — token expired around the sync.
- [ ] Admin password secure; unused admin accounts removed.
- [ ] Unused plugins deactivated (Hello Dolly, InstaWP Connect, WPForms Lite, OptinMonster if unused).
- [x] Yoast titles + meta on the 6 main pages (on prod via sync); **sitemap submit to Search Console** post-launch.
- [ ] AI Engine Anthropic content-gen key present (Settings → AI → Environments → Claude) — gets wiped by
      restores/syncs; re-paste if blank. (Separate from the MCP bearer token.)

- **Blog menu link hidden until the first post** (2026-11-23): WPCode snippet **6286**
  (`snippets/wpcode-hide-empty-blog-link.php`) drops nav links to the posts page (`page_for_posts` 76,
  `/blog/`) from the header and footer Quick Links while there are 0 published posts. It reappears on its
  own after the first post; the menus themselves were not edited. Delete the snippet once posts exist.

## Content (buildout — not launch blockers)

- [~] **Build Log** (Daytona Coupe): 16 drafts + a "Build Log" category. Paste the real opening into
      "The Kit Arrives"; finish videos; build the `/daytona-coupe/` hub page. Templates in `content/blog-templates.md`.
- [~] **Maker Blog**: ⚠️ gear/technique posts from the first run were generated **without** the
      settings-placeholder guardrail (the Context wasn't pasted) — re-run those with the corrected Context
      before publishing; product posts are fine. File into the Maker Blog category.

---

## Backlog (post-launch projects)

### 🔌 Build the gallery puller into a real plugin — `cornercad-square-galleries`
**Why:** WooCommerce Square syncs **only the featured image** (documented limitation, years of open
feature requests). Our working fix currently lives at **`~/square-gallery.php`** — a loose file in the
server home dir: not in git, not on staging, invisible to future-us, and easy to lose. Making it a plugin
fixes all of that *and* fits the decided workflow (code → staging → **files-only deploy**;
[[feedback_dev-workflow-content-prod-code-staging]]). It also stays cleanly separate from WooCommerce
Square, so plugin updates can't clobber it (we deliberately never patched that plugin).

**Scope:**
```
cornercad-square-galleries/
  cornercad-square-galleries.php   # plugin header + hooks
  includes/Gallery_Sync.php        # the working pull logic
  includes/CLI.php                 # wp cad-gallery sync [--product=<id>] [--all]
```
- **WP-CLI command** — the reliable path on this LiteSpeed host; replaces the ad-hoc bash restart loop.
- **Hook the Square sync completion** → auto-pull galleries for changed items. This restores the workflow
  Bradley actually wants: *add photos in Square → they show up on the site*, no manual step.
- Keep the **per-image resume** (`_cad_gallery_done` meta + cursor option) so OOM restarts never
  duplicate or lose work. Keep the wp-admin includes (`file.php`/`media.php`/`image.php`) — required for
  `media_sideload_image` outside the browser.
- Settings: **none at first.** Fewer knobs, less to break.

**Known bugs in `~/square-gallery.php` — fix these in the plugin (found 2026-11-22):**
- 🐛 **It skips items at the end of a page.** It reads Square 5 items per page and stops after
  `$MAX = 2` products that needed work, then saves the cursor for the **next** page — so anything left
  on the current page is never visited that run. On the last page it then logs `ALLDONE`. The Oversized
  Deck Box (5th item on the last page, behind LED Lamp Kit-001 and MTG Deck Box) was skipped by every
  run until those two were finished. Fix: finish the page before stopping, or keep an in-page offset.
  A clean `ALLDONE` from the current script does **not** prove every product was reached.
- 🐛 **No lock — two copies corrupt each other.** On 2026-11-22 a "dead" loop was still running on the
  server (it did not show in `ps` there) when a second was started. Together they re-downloaded galleries
  for 42 products, creating **1,170** attachments. 224 unused ones were deleted (DB backup
  `~/db-backup-before-dupe-cleanup-20261122.sql`, files in `~/dupe-backup-20261122/`, IDs in
  `~/gallery-dupes-final-20261122.txt`); 7 were kept because the race made two attachments share one
  file (deleting either removes the other's file). Fix: take a lock (`flock`, or a WP option/transient)
  and refuse to run if it's held. Until then, run it only as
  `nohup flock -n ~/gallery.lock bash -c '<loop>' > ~/gallery-run.log 2>&1 &`.
- ⚠️ **A WooCommerce Square re-sync appears to wipe gallery state.** After a manual re-sync with
  *Override product images* on, products the sync touched came back with no `_cad_gallery_done` record,
  so the puller re-downloaded their whole gallery as new attachments, orphaning the previous ones
  (inferred from the data — every rebuilt gallery is all-new IDs — not proven). If confirmed, the
  plugin must key "already pulled" on something the sync doesn't touch (e.g. the source Square image
  ID stored on the attachment) and reuse existing attachments instead of re-sideloading.
- Each sideloaded JPEG also gets a **WebP twin attachment** (`post_parent` 0) from the Bluehost
  performance module (`newfold-labs/wp-module-performance` `ImageRewriteHandler`). Expected — never
  treat parent-0 WebP attachments as orphans to delete.
- Leftovers, not fixed: `egg` (200) lists the same image twice; `Adrift Planter` (641) has 19 gallery
  images but 20 marked done.

**Public release = separate decision, deliberately deferred.** Demand is obviously real, but shipping to
wordpress.org means support tickets, cross-host compatibility, and maintenance on every WooCommerce
Square API change. Run it privately for a few weeks first, then decide with battle-tested code.

Full technical background: memory `project_square-woo-import-cli-method`.

---

## Standing cautions (see CLAUDE.md + memory)

- 🚨 **No more full-DB staging→prod syncs.** They overwrite prod's DB (config + orders) and clobber the
  live Square connection — confirmed 2026-08-13: the sync flipped prod Square to sandbox (forced a live
  OAuth re-auth) **and re-populated prod's `sandbox_*` fields, defeating the empty-fields fail-safe**
  (clear them after any sync). Content→prod (draft/review/publish), code→staging (files-only deploy).
- **Never press "Disconnect" in Square** — revokes the OAuth token for the whole seller → kills live checkout.
- **Staging is cloned FROM prod** — clean prod first; never staging→prod as a full-DB deploy.
- **Staging is not isolated** — ~50 sites share one hosting cage; high request/process volume has caused
  account-wide outages. Pace bulk operations; don't fire many writes in parallel.
- **The store's base is Florida** (Jacksonville), not California — fix `woocommerce_default_country`.
