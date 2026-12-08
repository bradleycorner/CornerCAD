# WordPress / WooCommerce — Operating Protocol (via the `cornercad-com` MCP)

**Applies to:** cornercad.com, now running **WordPress + WooCommerce** (migrated off Concrete CMS,
2026-07-25). Supersedes `concrete-cms-api-protocol.md`.

**Verified:** 2026-07-25 — `mcp_ping` returned `cornercad.com`, and a full write round-trip
(create draft product → set meta → assign term → force-delete → confirm gone) completed cleanly.

---

## 0. Tooling rule
Operate the site **only** through the `mcp__cornercad-com__*` MCP tools. No curl/WP-CLI/PHP wrappers.
The MCP exposes WordPress core functions directly (`wp_insert_post`, `update_post_meta`, `wp_set_object_terms`,
`update_option`, …), so it is far less restrictive than the old Concrete REST API — most of the
"Dashboard-only" limits recorded for Concrete simply do not exist here.

Tools are **deferred** in this harness — load them with a single batched `ToolSearch`:
`select:mcp__cornercad-com__wp_get_post,mcp__cornercad-com__wp_update_post,...`

### 0.1 Write-confirmation rule (enforced in `.claude/settings.json`)
cornercad.com is **live**. Per `CLAUDE.md`, every mutating call must be confirmed by Bradley first:
show the **tool name, exact target (ID + name), and a plain-language summary**, then wait for an
explicit yes. Never batch or chain writes silently — lay out the whole plan and get it approved before
the first write.

This is backed by config, not just convention:
- `.claude/settings.json` → `permissions.ask` lists **every** `cornercad-com` write tool, so each one
  raises a prompt.
- `.claude/settings.local.json` → `permissions.allow` holds **read-only tools only**. If a write tool
  ever reappears there (the harness adds entries when you approve "always allow"), it silently defeats
  the rule — **remove it**.

Read-only tools (`wp_get_*`, `wp_count_*`, `wp_list_*`, `mcp_ping`) run freely.

### 0.2 The two MCP servers
Both are registered at **project scope in `~/.claude.json`** (project `.mcp.json` still holds only the
dead `concretecms` server — ignore it).

| Server | Backing | Purpose |
|---|---|---|
| `cornercad-com` | AI Engine WP plugin | General WordPress: posts, pages, meta, terms, media, options. 43 tools, inventoried below. |
| `woocommerce` | `@automattic/mcp-wordpress-remote` v0.3.5 → `https://cornercad.com/wp-json/woocommerce/mcp` | WooCommerce's own native MCP endpoint. Auth via `CUSTOM_HEADERS` → `X-MCP-API-Key`. |

`woocommerce` is a **proxy** — it forwards `tools/call` to the Woo MCP endpoint, so its tool names come
from **WooCommerce on the site**, not from the npm package. `WOO_CUSTOMER_KEY` / `WOO_CUSTOMER_SECRET`
are not set; they are only needed for `wc_reports_*` tools (Basic Auth). Everything else authenticates
through the `X-MCP-API-Key` header.

### 0.3 `woocommerce` tool inventory (9 tools — **verified from the live server 2026-07-25**)
Naming is `woocommerce-<resource>-<verb>`:

| Read (auto-allowed) | Write (gated by `permissions.ask`) |
|---|---|
| `woocommerce-products-list` | `woocommerce-products-create` |
| `woocommerce-products-get` | `woocommerce-products-update` |
| `woocommerce-orders-list` | `woocommerce-products-delete` |
| `woocommerce-orders-get` | `woocommerce-orders-create` |
| | `woocommerce-orders-update` |

**This corrects an earlier error:** the original rules in `.claude/settings.json` guessed
`product-create` / `products-query` / `order-update-status` / `order-add-note`. **None of those names
exist**, so none of them gated anything. They have been replaced with the verified names above.
Lesson: never assume a permission rule protects you until the tool name is confirmed against the
running server.

### 0.4 Which server to use for what
- **Products and orders → `woocommerce`.** It speaks the Woo REST model (prices, stock, line items,
  order status) instead of raw post meta, so it validates input and can't leave a half-written product.
  It is also the only way to read **orders** at all.
- **Everything else → `cornercad-com`.** Pages, Gutenberg blocks, media, terms, options, users.
- **Mixed cases:** create the product via `woocommerce`, then use `cornercad-com` for anything Woo's
  REST shape doesn't expose (arbitrary meta, featured-image wiring, block content on the product page).

## 0.5 AI Engine **Pro** — 94 tools (staging 2026-07-27; **production too, as of 2026-07-30**)

> **Count corrected 2026-09-11.** A direct `tools/list` handshake against all three Pro endpoints
> (`fcmc-dev`, `cornercad-com`, `uclc`) returns **94**, not 93: 42 Core + 25 WooCommerce +
> **14 Plugins** + 13 Themes. The plugin group has 14 members —
> `wp_activate_plugin`, `wp_deactivate_plugin`, `wp_delete_plugin`, `wp_rename_plugin`,
> `wp_copy_plugin`, `wp_create_plugin`, `wp_list_plugins`, `wp_list_plugins_detailed`, plus the six
> `wp_plugin_*` file tools. The older "13 Plugins" figure was an undercount; the live server is
> authoritative. The `93` figures left below are historical.

AI Engine Pro 3.6.2 is now installed on **both** staging and production — `wp_list_plugins` on
production reports "AI Engine (Pro) 3.6.2" (verified 2026-07-30). The earlier note that production
still ran the free plugin is **obsolete**.

| Server | Tools registered on the site | Tools a session sees |
|---|---|---|
| `cornercad-staging` | **94** — 42 Core + 25 WooCommerce + 14 Plugins + 13 Themes | 94 |
| `cornercad-com` (production) | **94** (Pro installed) | **94** ✅ |

✅ **Resolved 2026-07-30 (post-restart).** Production now serves the full Pro set. Verified live, not
just by schema load: `mcp_ping` → `cornercad.com` @ 05:38 GMT, and `wc_list_products {status: any}`
returned real data. All **25 `wc_*`** tools are present and match the inventory below exactly; the 13
theme and 13 plugin lifecycle tools are present too. The raw `wp_create_post` +
`wp_update_post_meta` fallback path is no longer required on production — it remains the escape
hatch for meta the Woo shape doesn't expose (§3).

**A restart is mandatory after installing Pro.** MCP negotiates its tool list at connection time,
so an existing session cannot see newly registered functions no matter how many times you retry.
Verified twice: ToolSearch immediately after the install returned only the original 43; a restart
returned all 93. Retrying within a session never works — restart is the only fix.

⚠️ **A Pro upgrade silently widens the ungated write surface.** `permissions.ask` was authored
against the free 43, so the ~32 Pro write tools (`wc_*` writers, plugin/theme lifecycle + file
tools) arrived **completely ungated on the live store** — including `wc_create_refund`, which moves
real money, and `wp_switch_theme` / `wp_delete_plugin`, which can take the site down. Closed
2026-07-30: `.claude/settings.json` → `permissions.ask` now carries **61** rules (29 → +32), each
name cross-checked against the running server's advertised list rather than guessed (see §0.3).
**Whenever the tool count changes, re-audit `permissions.ask` — a rule file that looks
comprehensive but names nothing real gates nothing.**

### WooCommerce (25) — use these for Spec B
`wc_list_products` · `wc_get_product` · `wc_create_product` · `wc_update_product` ·
`wc_alter_product` · `wc_delete_product` · `wc_update_stock` · `wc_bulk_update_stock` ·
`wc_get_low_stock_products` · `wc_get_stock_report` · `wc_list_orders` · `wc_get_order` ·
`wc_update_order_status` · `wc_add_order_note` · `wc_create_refund` · `wc_get_orders_by_customer` ·
`wc_list_customers` · `wc_get_customer` · `wc_update_customer` · `wc_list_reviews` ·
`wc_approve_review` · `wc_delete_review` · `wc_get_sales_report` · `wc_get_revenue_stats` ·
`wc_get_top_sellers`

This supersedes the raw `wp_create_post` + `wp_update_post_meta` product path in §3 **and** largely
supersedes the separate `woocommerce` proxy server's 9 tools. `wc_create_product` takes attributes,
variations and pricing in one call.

### Plugins (14) and Themes (13)
Lifecycle works: `wp_list_plugins_detailed`, `wp_list_themes`, `wp_activate_plugin`,
`wp_deactivate_plugin`, `wp_switch_theme`, `wp_delete_plugin`, `wp_rename_theme`, etc.

⚠️ **The file tools are scoped to AI Engine themes/plugins, not installed ones.** This is a scope
limit, not a permissions one — an earlier note in this file wrongly blamed `DISALLOW_FILE_EDIT`.

Tested: `wp_theme_list_dir {slug: "sellany"}` → **`Dir not found`**. The `wp_theme_*` and
`wp_plugin_*` file tools (`get_file`, `put_file`, `alter_file`, `mkdir`, `delete_path`, `list_dir`)
address only themes/plugins that AI Engine itself created. Their descriptions say "of an AI Engine
theme" — read that literally.

✅ **CORRECTION 2026-09-11 — there IS an opt-in, and this doc previously missed it.** The refusal
message (surfaced by calling `wp_plugin_list_dir {slug: "social-engine"}` on fcmc-dev) spells it out:

> *"The plugin "social-engine" is not managed by AI Engine, so its files cannot be listed, read or
> written over MCP. Only plugins created through AI Engine can be, which is a deliberate safety
> boundary. To opt this one in, create an empty mwai.log file at the root of its folder
> (wp-content/plugins/social-engine/mwai.log). AI Engine treats that file as the marker and will
> append a record of its own edits to it."*

`wp_list_plugins_detailed`'s own schema says the same. So "AI Engine themes/plugins only" is a
**default, not a hard limit** — an admin opts a plugin in with one empty marker file.

⚠️ **Recommended: do NOT use this for hand-written PHP.** We have a logged incident of MCP
Markdown-mangling PHP — `<p>` tags and HTML entities injected into WPCode snippet 4796, **reported
as success**. Routing PHP through a write path that converts Markdown is the exact failure already
paid for. Use SSH for PHP files. (See the `mcp-create-post-mangles-php` memory.)

🚫 **mu-plugins are invisible to MCP entirely, and the marker does not apply.** `mwai.log` is a
`wp-content/plugins/<slug>/` mechanism; `mu-plugins` are loaded as bare files with no slug folder.
Verified on fcmc-dev 2026-09-11: `wp_list_plugins_detailed` returned 18 plugins and listed **none**
of the 7 custom mu-plugins (~125 KB) that implement the FCMC membership system. Anything touching
those is SSH-only.

| Tool group | Operates on |
|---|---|
| `wp_list_themes` · `wp_switch_theme` · `wp_delete_theme` · `wp_rename_theme` | any installed theme |
| `wp_copy_theme` | duplicates an installed theme **into** an AI Engine theme |
| `wp_theme_*` file tools | AI Engine themes only |

**So theme file editing IS possible** — via `wp_copy_theme` (SellAny → AI Engine theme), edit,
then `wp_switch_theme`. That is effectively a child-theme workflow and is *safer* than editing
SellAny in place, since theme updates cannot clobber it.

The `editable: false` reported by `wp_list_themes` / `wp_list_plugins_detailed` for all 20 plugins
and 9 themes is consistent with this, but is not the mechanism — do not cite it as the reason.

SSH remains the right tool for arbitrary file work; Bradley has it.

### 🐛 `wp_count_media` is BROKEN — do not trust it (confirmed on two sites)
It returns **`5`** regardless of the real attachment count:

| Site | `wp_count_media` | Actual (`SELECT COUNT(*) ... WHERE post_type='attachment'`) |
|---|---|---|
| cornercad.com | 5 | **346** |
| fcmc-dev | 5 | **70** |

The identical `5` on two sites with wildly different media libraries means it is not an off-by-some
— it looks like it counts a default page rather than the table. **Always verify a media count
against the database.** This is the clearest instance of the broader pattern: these tools sometimes
return plausible-but-wrong values without erroring (see also `show_on_front` needing `raw: true`,
and `wp_create_post` mangling PHP while reporting success).

### Database module — `wp_db_query` (fcmc-dev ONLY, enabled 2026-09-11)

AI Engine Pro ships an optional **Database** MCP module (Settings → MCP → Database, "Execute SQL
queries on the WordPress database"). Enabled on **fcmc-dev only**; `cornercad-com` and `uclc` remain
at 94 tools deliberately — they handle real money.

| Endpoint | Tools |
|---|---|
| `fcmc-dev` | **95** (Database on) |
| `cornercad-com` | 94 |
| `uclc` | 94 |

It registers exactly **one** tool, `wp_db_query`, implemented in
`ai-engine-pro/premium/mcp-database.php` (124 lines). Read before enabling, not assumed:

- **Read-only by default.** `SELECT / SHOW / DESCRIBE / DESC / EXPLAIN / WITH` run freely.
- **All other SQL is blocked** — DML *and* DDL — unless `confirm_write: true` is passed. It throws
  rather than silently no-op'ing, and the source says why: *"Silently no-op'ing writes is the worst
  outcome (the caller assumes success and the data is unchanged), so be loud."* Same fail-loudly
  principle as keeping production's Square sandbox fields empty.
- It strips a leading SQL comment before classifying, so `/* x */ UPDATE ...` is still a write.
- Annotations: `readOnlyHint: false`, `destructiveHint: true`, `accessLevel: admin`.
- **fcmc-dev's table prefix is `fcmc_`** — not cornercad's `awF_`.

⚠️ **Two soft spots in the gate** — know them, don't lean on the gate alone:
1. `WITH` is classified as read, but MySQL 8 allows `WITH cte AS (...) UPDATE ...`. A CTE-led write
   bypasses `confirm_write`.
2. The handler **escalates rather than denies**:
   `if ( !current_user_can( 'administrator' ) ) { wp_set_current_user( 1 ); }`
   Benign given bearer-token auth already implies site owner, but it is not a check.

**Gated before first use** (the §0.5 lesson applied rather than repeated):
`mcp__fcmc-dev__wp_db_query` was added to `permissions.ask` *before* the restart that made the tool
visible. Rules now total **118**.

**Use it for verification, not mutation.** Its value is ground-truthing MCP reads that silently lie
(`wp_count_media` above). For post/meta changes use the typed tools, which validate input and bust
caches — the module's own description says so.

**It does not replace SSH.** SQL cannot touch mu-plugins or plugin/theme PHP, which is where FCMC
work actually lives.

**2026-09-27 — `uclc` gated too.** Lisa's store had **no** `permissions.ask` rules at all, so every
`mcp__uclc__*` write (incl. `wc_create_refund`, `wp_switch_theme`) ran unprompted. Added all 56 `uclc`
write tools plus the 5 `woocommerce-uclc` writers, each name checked against the live server's
advertised list; the 38 ungated `uclc` tools are all reads. Rules now total **179**.

**2026-10-04 — `uclc` grew 4 tools, gated.** `uclc` now advertises `wp_install_plugin`,
`wp_install_theme`, `wp_update_plugin`, `wp_update_theme` (not present on `cornercad-com` or
`fcmc-dev`). All four arrived ungated and were added to `permissions.ask`.

**2026-10-04 — `fcmc-dev` grew 8 Social Engine tools (95 → 103), writers gated.** Enabling Social
Engine's MCP option in AI Engine registers `sclegn_*` tools (visible only after a session restart).
Reads, ungated: `sclegn_list_accounts`, `sclegn_get_account`, `sclegn_get_posts`, `sclegn_get_post`.
Writes, added to `permissions.ask` before first use: `sclegn_post` (**defaults to
`status: "publish"` = posts to the social network immediately**), `sclegn_publish_now`,
`sclegn_update_post`, `sclegn_delete_post`. These act on Social Engine's `social_post` queue, not
WordPress posts. At gating time `sclegn_list_accounts` returned `[]` — no network connected yet.
Rules now total **187**.

**2026-11-28 — AI Engine Pro 3.9.x added 35 tools; 21 writers gated on `fcmc-dev` + `cornercad-com`.**
After updating FCMC to AI Engine Pro 3.9.7 and restarting, `fcmc-dev` advertised 35 new tools, **none
gated**. `cornercad-com` already had the same set (seen in the pre-restart tool list) — so cornercad.com,
the live store, had been running them **ungated** since its own update.
- Gated (writes): `mcp_undo_change`, `wc_delete_coupon`, `wc_save_coupon`, `wc_save_variation`,
  `wc_set_product_attributes`, `wp_create_note`, `wp_update_note`, `wp_delete_note`, `wp_edit_blocks`,
  `wp_edit_menu`, `wp_edit_widgets`, `wp_install_plugin`, `wp_install_theme`, `wp_update_plugin`,
  `wp_update_theme`, `wp_update_site_style`, `wp_moderate_comments`, `wp_restore_revision`,
  `wp_site_maintenance` (flush cache/permalinks, run cron), `wp_open_template` (copies a theme template
  into the DB), `wp_preview_link` (`share: true` mints a public no-login link).
- Ungated (reads, schemas checked): `mcp_list_changes`, `wc_list_coupons`, `wc_list_variations`,
  `wp_db_autoload`, `wp_db_describe`, `wp_db_tables`, `wp_get_blocks`, `wp_get_diagnostics`,
  `wp_get_menus`, `wp_get_rendered`, `wp_get_revisions`, `wp_get_site_style`, `wp_get_templates`,
  `wp_get_widgets`.
- ⚠️ **`uclc` NOT done** — its live list did not show these tools this session, so the names are
  unverified there. Re-audit when Lisa's AI Engine updates.

Rules now total **229**.

**2026-11-28 (later) — direct `tools/list` on all three, every writer checked.**
| Server | Tools | Notes |
|---|---|---|
| `fcmc-dev` | **138** | full 3.9.7 set + Social Engine (8) + Database module (`wp_db_query`/`_autoload`/`_describe`/`_tables`); no `wp_*_seo` (no Yoast) |
| `cornercad-com` | **126** | no Database module (deliberate), no widgets tools (block theme); Social Engine 0.9.8 IS installed+active (verified 2026-12-07), only its MCP option is off |
| `uclc` | **98** | AI Engine Pro still **3.8.3** — lacks the 35 tools added in 3.9.x; has `wp_get_seo`/`wp_update_seo` (Yoast) |
| `cornercad-staging` | — | 404, install dismantled; Bradley will delete the entry |

Result: **no ungated write tool on any server** after adding `mcp__cornercad-com__wp_update_seo` (was
missed). No write tool in `settings.local.json` `allow`. Note `fcmc-dev`'s MCP URL still uses
`fcmc-dev.cornerfamily.com` and `uclc`'s still uses `.store` — both work. Rules now total **230**.
**When uclc updates to 3.9.x, re-run this audit** — its 21 new writers need gating then.

**2026-11-28 — uclc updated to AI Engine Pro 3.9.7; 17 writers gated.** The WP updater failed ("The
plugin is at the latest version", while the update offer said 3.9.7). Installed by hand over SSH from
the meowapps.com download zip (version checked inside the zip first; 3.8.3 moved to
`~/backups/ai-engine-pro-3.8.3-20261128`). uclc now advertises **126** tools — the same set as
`cornercad-com`. Gated before restart: `mcp_undo_change`, `wc_delete_coupon`, `wc_save_coupon`,
`wc_save_variation`, `wc_set_product_attributes`, `wp_create_note`, `wp_update_note`, `wp_delete_note`,
`wp_edit_blocks`, `wp_edit_menu`, `wp_moderate_comments`, `wp_open_template`, `wp_preview_link`,
`wp_restore_revision`, `wp_site_maintenance`, `wp_update_site_style`, `wp_update_seo`. Re-verified:
**no ungated write tool on any of the three servers.** Rules now total **247**.

### Standing rule
Prefer typed tools. **Treat direct database/SQL access as a last resort for WRITES** — raw SQL
bypasses draft → verify → publish, post revisions, and the git-mirrored block markup in
`content/blocks/`, on a live store. Same principle as global `CLAUDE.md` rule #7 (typed FreeCAD
tools before `execute_python`).

**Reads go through typed tools too (Bradley, 2026-10-04).** Check for a typed tool before reaching for
`wp_db_query` or SSH — they exist for most questions:

| Question | Tool |
|---|---|
| Installed / active plugins | `wp_list_plugins_detailed` |
| Users and roles | `wp_get_users` (no registration date, but IDs only increase) |
| Pages, posts, which page holds a form | `wp_get_posts` (`search`) / `wp_get_post` |
| Settings | `wp_get_option` (`raw: true` where caching misleads) |

**SQL and SSH need Bradley's permission, every time, and only when there is no other choice.** Before
any `wp_db_query` or SSH command, say why no typed tool can do it and show the exact query/command,
then wait for a yes. Why: Bradley has to read each query to judge whether it could load the shared
account, and multi-join or nested lookups are hard to vet at a glance — "it was quicker" is never the
reason. Legitimate cases: no typed tool answers the question; cross-checking a typed tool suspected of
returning a plausible-but-wrong value (e.g. `wp_count_media`); mu-plugin files and WP-CLI commands
(SSH only); MCP down. Keep any approved query as simple as the question allows. Two disciplines apply, because the
2026-07-28 account-wide outage was caused by request/process volume on the shared CloudLinux cage
and this module makes issuing queries frictionless:
- **Batch.** Fold multiple checks into one statement (`UNION ALL`) rather than looping.
- **Always bound.** Use `LIMIT`; never `SELECT *` on `*_posts` / `*_postmeta` — it also dumps
  enormous payloads into context.

### SSH connection reuse (fixed 2026-09-11)
`~/.ssh/config` for `Host cornerfa` now sets `ControlMaster auto` / `ControlPath ~/.ssh/cm-%r@%h:%p`
/ `ControlPersist 10m`, after Bluehost rate-limited short-lived connections to "Connection refused"
(~50 sites share this UID in one cage). Every `ssh cornerfa` now rides one authenticated channel —
verified with `ssh -O check cornerfa` → `Master running`. Note `ControlPersist 10m` closes the
master after 10 min idle; an occasional reconnect is normal, not the rate limit returning.

## 1. Tool inventory — free tier (43 tools, recorded 2026-07-25)

### Connectivity
| Tool | Purpose |
|---|---|
| `mcp_ping` | Connectivity check → GMT time + site name. **Call this first whenever any other tool errors or times out.** If ping also fails, the server is down — stop calling tools. |

### Read — posts / pages / CPTs
| Tool | Notes |
|---|---|
| `wp_get_posts` | List. Fields: ID, title, status, excerpt, link — **no body content**. Defaults to **10** if `limit` omitted. Filter: `post_type`, `post_status`, `search`, `author`/`author_name`, `before`/`after`, `offset`/`paged` (`paged` ignored when `offset` set). |
| `wp_get_post` | Single post, with content. |
| `wp_get_post_snapshot` | **Post data + all meta + terms in one call.** Prefer this over three separate reads. |
| `wp_get_post_meta` | One key, or all meta if `key` omitted. |
| `wp_get_post_terms` | Terms attached to a post. |
| `wp_count_posts` | Counts by status. |
| `wp_get_post_types` | Registered public post types. |

### Write — posts / pages / CPTs
| Tool | Notes |
|---|---|
| `wp_create_post` | `post_title` required. `post_status` defaults **draft**, `post_type` defaults **post** — pass `product` for WooCommerce. `post_content` takes HTML / Gutenberg blocks / shortcodes **as-is**; plain prose with no markup is auto-converted from Markdown. `meta_input` sets custom fields at creation. |
| `wp_update_post` | Full-body update. |
| `wp_alter_post` | **Surgical edit** — insert/replace a paragraph or shortcode without resending the whole body. Use this for small changes. |
| `wp_delete_post` | Trash by default **for posts and pages only**. 🚨 On **products** (and other CPTs) it deleted permanently even without `force` (2026-11-21) — see §4. |
| `wp_update_post_meta` | Pass a `meta` object to set **many keys at once** — the workhorse for WooCommerce products. |
| `wp_delete_post_meta` | Remove a meta key. |
| `wp_add_post_terms` | `append: false` (default) **replaces** all terms in that taxonomy; `append: true` adds. Also used for Woo attributes (`pa_color`, `pa_size`). |
| `wp_set_featured_image` | Set post thumbnail. |

### Taxonomies
`wp_get_taxonomies` · `wp_get_terms` · `wp_count_terms` · `wp_create_term` · `wp_update_term` · `wp_delete_term`

### Media
`wp_upload_media` · `wp_upload_request` · `wp_get_media` · `wp_update_media` · `wp_delete_media` · `wp_count_media`

### Blocks (Gutenberg)
`wp_write_blocks` · `wp_list_block_patterns` · `wp_insert_block_pattern`

### Options / site config
`wp_get_option` (has a `raw: true` flag to bypass object cache + `option_*` filters) · `wp_update_option`
— **this is how WooCommerce settings are read and written**, since Woo stores nearly everything in options.

### Users & comments
`wp_get_users` · `wp_create_user` · `wp_update_user` · `wp_get_comments` · `wp_create_comment` · `wp_update_comment` · `wp_delete_comment`

### Plugins & AI
`wp_list_plugins` (name + version only — no activate/deactivate) · `mwai_image` · `mwai_vision` (AI Engine plugin)

## 2. What this does NOT cover
- **Coupons, refunds, customers, reports, settings** — no tool on either server. Woo admin only.
  (`wc_reports_*` would need `WOO_CUSTOMER_KEY`/`WOO_CUSTOMER_SECRET`, which are not configured.)
- **No plugin install/activate/update**, no theme switching, no file writes. Bluehost/WP admin only.
- **No Square credential entry.** WooCommerce Square's OAuth connect flow is admin-UI only.

Note: products *can* still be driven the raw way through `cornercad-com`
(`wp_create_post` + `wp_update_post_meta` + `wp_add_post_terms`) — §3 documents that path, and it
remains the escape hatch for meta the Woo REST shape doesn't expose. But prefer the `woocommerce`
server for ordinary product work.

## 3. WooCommerce product meta cheat-sheet
Keys to set via `wp_update_post_meta` when creating a `product`:

| Key | Value |
|---|---|
| `_regular_price` | list price, e.g. `"20.00"` |
| `_sale_price` | optional |
| `_price` | **must be set too** — Woo's queryable price; mirror sale price if on sale, else regular |
| `_sku` | unique SKU |
| `_stock_status` | `instock` / `outofstock` |
| `_manage_stock` | `yes`/`no`; with `_stock` for the count |
| `_virtual` / `_downloadable` | `yes`/`no` — set `_virtual: yes` for download-only items so shipping is skipped |
| `_weight`, `_length`, `_width`, `_height` | shipping dims |
| `_visibility` / `product_visibility` terms | catalog visibility |

Product type is a **taxonomy**, not meta: set `product_type` to `simple` / `variable` / etc. via
`wp_add_post_terms`. Category = `product_cat`, tags = `product_tag`.

**Lesson carried over from Community Store:** a variation's own stock overrides the parent's. In Woo the
equivalent trap is a variable product whose variations lack `_price` — they render as unavailable.
For the coaster, prefer **variations on a Shape attribute (Round / Square)** over shape-in-the-description.

## 4. Fail-safe operations
- **Everything writes live.** WordPress has no unapproved-draft-version safety net like Concrete's, so the
  Concrete trick of "write → verify → delete the draft version to roll back" **does not apply**.
  Instead: create as `post_status: draft`, verify, then flip to `publish`.
- 🚨 **`wp_delete_post` without `force` trashes ONLY posts and pages.** On 2026-11-21 it was called on
  product 471 (orphaned Card Deck Box, `CAD-BOX-0001`) to "move it to Trash". Afterwards `wp_get_post`
  returned *Post not found* and a `post_status: trash` search returned nothing, so it was **permanently
  deleted**. The tool description promises Trash; it lies for CPTs. Our explanation (inferred, not yet
  read in this install's source): WP core's `wp_delete_post()` only routes `post`/`page` through
  `wp_trash_post()`. **To trash a product, use `wp_update_post` with `post_status: trash`** — that is
  recoverable — and treat `wp_delete_post` on any CPT as irreversible.
- Read back with `wp_get_post_snapshot` after any product write — it returns post + meta + terms together.
- Post IDs are **stable** across edits (unlike Concrete blockIDs, which changed on every update).
- `wp_update_post_meta` with a `meta` object **merges** — omitted keys are untouched.

**2026-12-07 — `meta-devtools` added (Meta Social Technologies MCP, Beta), 8 writers gated before first use.**
`claude mcp add --transport http meta-devtools https://mcp.facebook.com/devtools` (local scope, this project);
OAuth with a Meta developer login via `/mcp`. Manages Meta **apps** (create app, use cases, business portfolios,
App Review, webhooks); it does **not** post to Pages/Instagram, and never returns the App Secret. Gated:
`devtools_app_create`, `_app_use_cases_manage`, `_app_business_manage`, `_business_create`, `_app_review_manage`,
`_webhook_manage`, `_webhook_test`, `_feedback`. ⚠️ Names come from Meta's docs page, not yet from the live server —
**re-check against its tool list after the restart.** Rules now total **255**.
✅ **Verified after restart:** 20 tools, all 8 gated names match the live list. ⚠️ In Claude Code the
`*_manage`/`*_create` tools **act on the first call** — the documented `confirm_token` two-step is skipped for
"clients that are prompted directly", so the `permissions.ask` prompt is the ONLY confirmation. First write:
2026-12-07, `PAGES_API` added to CornerCAD App (4532120353774770); cannot be removed through this server.

**2026-12-07 — Social Engine MCP gated on `cornercad-com` before it is switched on.** Its MCP option (Meow Apps →
Social Engine → Settings → AI Engine → MCP) is still **off**, so these names are taken from fcmc-dev's live list, not
yet seen on cornercad-com. Gated: `mcp__cornercad-com__sclegn_post` (defaults to publish = posts immediately),
`_publish_now`, `_update_post`, `_delete_post`. ⚠️ cornercad.com's Social Engine also sees **Lisa's** Page and
Instagram through the same token (unticked) — re-check that only Corner CAD / cornercad.design are selected before
any `sclegn_post`. Re-verify the names after enabling + restart. Rules now total **259**.
✅ **Verified after restart (2026-12-07):** cornercad-com advertises the same 8 `sclegn_*` tools; all 4 gated names match.
`sclegn_list_accounts` returns exactly two: Corner CAD (facebook, account `1292186003968968`) and cornercad.design
(instagram, `17841447772627553`), service `6a93d0a683b02`. Lisa's accounts are not exposed.

**2026-12-08 — cornercad-com grew 21 AI Engine core tools (134 → 155); 8 writers gated, plus 2 old fcmc-dev gaps.**
Direct `tools/list` on all three: `cornercad-com` **155**, `fcmc-dev` **142**, `uclc` **126**. The new cornercad-com
tools are AI Engine's own `mwai_*` set (chatbots, Knowledge, settings, modules, usage). Annotations read from the live
server. Gated: `mwai_create_chatbot`, `mwai_update_chatbot`, `mwai_delete_chatbot`, `mwai_add_knowledge`,
`mwai_update_knowledge` (re-embeds; **not undoable**), `mwai_delete_knowledge` (deletes from the vector DB too),
`mwai_update_settings`, `mwai_set_module`. Ungated reads: `mwai_list_chatbots`, `_get_chatbot`, `_ask_chatbot`
(readOnly but spends tokens), `_list_discussions`, `_get_discussion`, `_get_usage`, `_list_query_logs`,
`_list_knowledge_envs`, `_list_knowledge`, `_get_knowledge`, `_search_knowledge` (an embeddings query, costs a
little), `_get_settings` (says secrets are masked — unverified), `_list_modules`.
The same audit found **`mcp__fcmc-dev__wp_update_core` and `wp_update_all` live and ungated** (they predate this
change); both gated now. `mcp__cornercad-com__wp_edit_widgets` is a stale rule (tool not live; block theme) — harmless.
Rules now total **269**.
