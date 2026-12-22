# MME SEO Connector

WordPress plugin that shows MME's **monthly SEO report** inside wp-admin: results for the month, the work done, and the plan for next month.

The plugin **does not fetch data**. Each month MME pulls the numbers from mmeseo (seo.mme.vn), writes one report JSON per calendar month, and pushes it into the site with WP-CLI over SSH. The plugin validates the JSON, stores it as a **draft**, and clients only see it once it is **published**. It makes no outbound requests and stores no third-party tokens. It runs alongside Rank Math (free) and Polylang.

Spec: [`docs/SPEC.md`](docs/SPEC.md) (Bản 3). Monthly process and the report-building tools: repo `hoangmme/mme-playbook` (`04-seo-hang-thang.md`, `06-cong-cu-seo.md`, `tools/`). Built so far: dashboard v2 (F1, three tiers), freshness bar (F7), monthly history, client to-do, wp-admin Dashboard widget, print/PDF, WP-CLI import/publish, settings. Not built yet: per-post panel (F2), change log (F4), site checks (F5), suggestions (F6), REST and JSON upload. The plugin replaces the theme's own SEO board (`inc/class-seo-dashboard.php`, `seo-report.html`, `data/seo-data.json`) – see spec §12.

Requirements: PHP ≥ 7.4, WordPress ≥ 6.2, WP-CLI on the server.

## Install

The repo root is the plugin (`mme-seo-connector/` inside the zip).

```bash
bin/build-zip.sh                      # → dist/mme-seo-connector-<version>.zip (from committed HEAD)
```

Then upload the zip in **Plugins → Add New → Upload**, or over SSH:

```bash
WP=/var/www/example.com/htdocs
U=$(stat -c %U $WP/wp-load.php)       # run wp as the owner of the files
sudo -H -u $U -- wp --path=$WP plugin install /tmp/mme-seo-connector-0.4.3.zip --activate
sudo -H -u $U -- wp --path=$WP mme-seo grant <mme-user>   # MME's own account only
```

On activation the plugin creates the table `{prefix}mme_seo_periods` and grants:

| Capability | Who gets it by default | Allows |
|---|---|---|
| `mme_seo_view` | administrator, editor | See published periods |
| `mme_seo_apply` | administrator | Apply title/meta suggestions (phase 3) |
| `mme_seo_manage` | **nobody** – use `wp mme-seo grant <user>` | See drafts, change the Active/Inactive status |

A client administrator therefore never sees a draft. `mme_seo_manage` also implies `mme_seo_view`.

Uninstalling (delete in wp-admin) removes the table, the options and the capabilities.

## Monthly workflow

1. **Early in the month** (e.g. 3 December for November), export the previous month's numbers from mmeseo and write `report-YYYY-MM.json` following [`schema/report-period.v1.json`](schema/report-period.v1.json). See [`examples/report-2026-11.json`](examples/report-2026-11.json).
2. Copy the file to the server and validate it:
   ```bash
   scp report-2026-11.json root@server:/tmp/
   wp mme-seo import /tmp/report-2026-11.json --dry-run
   ```
3. Import it as a draft and check it, both in the terminal and in wp-admin (logged in as the MME user, the dashboard shows the draft with a **BẢN NHÁP** banner):
   ```bash
   wp mme-seo import /tmp/report-2026-11.json
   wp mme-seo preview 2026-11
   ```
   Re-importing the same period overwrites it while it is still a draft.
4. Publish it. Clients see it from now on:
   ```bash
   wp mme-seo publish 2026-11
   ```
5. To fix a published period: `unpublish` → re-`import` → `publish`. A published period is a snapshot and cannot be overwritten directly.

(`wp` above is short for `sudo -H -u $U -- wp --path=$WP`.)

## Dashboard (F1)

**SEO menu → Báo cáo tháng**. Pick the month at the top right; **In / Lưu PDF** prints the current tab (print stylesheet hides wp-admin, buttons and filters). Two tabs:

- **Báo cáo tháng**, three tiers. Every block shows its source and date range, and says whose work it is: plain Google numbers read "Nguồn: Google Search Console · 01/11–30/11/2026" with no MMe SEO label; the **MMe SEO** chip (`MME_SEO_SYSTEM_NAME` in `includes/agency.php`) marks only what our system adds – the **Nhận định** column on queries/pages (`insight` in the JSON), month history and comparison, tracked ranks, backlinks, audits. A month whose data stops before its last day is marked "tạm tính"; anything not measured shows **"Chưa đo"**, never an estimate.
  1. **Số liệu Google xác nhận** (Google Search Console, exact calendar month): KPI tiles vs last month, daily charts, **monthly history** across published periods, top queries (group filter when `group` is set), top pages, pages gaining/losing clicks, countries, devices. Each block has an **Đối chiếu trên Google Search Console** button (see below), each query/page/country row a small ↗ link with that filter.
  Rank tracking (`mme.keywords`) is shown **above** the Google block when the period has a real rank check.
  2. **MMe SEO phân tích thêm (Google không có)** from `mme`: target keywords (volume, difficulty, intent, tracked rank vs previous, ranking URL, group filter), backlinks, technical health, SERP competitors (optional), pillar pages with **Sửa trang ✎**, satellite roadmap with **Viết tiếp / Sửa / Tạo bài mới**. Pillar/roadmap URLs are resolved to posts on this site when viewed (production host mapped onto the current site, Polylang language homes included), so the status shown ("Đã xuất bản", "Bản nháp", "Không tìm thấy trên site") is the real one.
  3. **Công việc**: work log, plan, **client to-do** (client administrators tick items done; stored on the site per period in option `mme_seo_todo_YYYY_MM`, kept when a draft is re-imported), specialist note.
- **Chi tiết**: full daily table, monthly history table (with a GSC link per month), every query and page in the report, and a live **content audit** of posts/pages/products (words, Rank Math description and focus keyword, featured image, edit link) computed when viewed.

The wp-admin **Dashboard widget** shows the latest published period: status line, clicks and impressions vs last month, number of work items, open client to-dos, and a button to the report.

### "Đối chiếu trên Google Search Console" links

Built in one place, [`includes/class-gsc-link.php`](includes/class-gsc-link.php), from `gsc_property` + the period's date range:

```
https://search.google.com/search-console/performance/search-analytics
  ?resource_id=sc-domain%3Aaptrubber.com
  &start_date=20261001&end_date=20261031      # custom range, YYYYMMDD, inclusive
  &breakdown=query|page|country|device        # which table tab opens
  &query=*<text>   &page=*<url>               # "contains" filters
  &country=vnm     &device=MOBILE
```

The range is `period_start`–`period_end`, but never past `data_through`, so a partial month (e.g. 01–24/11) opens GSC on exactly the days in the report. These are Search Console web-UI parameters, not a documented API; if Google changes them, fix `MME_SEO_GSC_Link::url()`. Opening them needs a Google account with access to the property – the settings page suggests asking MME for restricted ("người dùng hạn chế") access.

### Status bar (F7)

Calculated from the **latest published** period:

| State | When | Text |
|---|---|---|
| 🟢 Đang cập nhật | today ≤ `next_update_eta` | "Báo cáo tháng 11/2026 · số liệu đến 26/11/2026 · cập nhật bởi MME ngày 27/11/2026 · kỳ tiếp theo dự kiến: 05/01/2027" |
| 🟡 Chờ kỳ mới | today > `next_update_eta` and no newer period published | "Báo cáo tháng 12/2026 đang được chuẩn bị. Số liệu hiện có tính đến …" |
| ⚪ Không hoạt động | `wp mme-seo status inactive` | "Số liệu SEO không còn được cập nhật kể từ 26/11/2026. Liên hệ MME để tiếp tục." + MME phone/email/website links |

"Cập nhật bởi" is always MME (see [Agency](#agency-mme)), whatever `prepared_by` says in the JSON. The date shown is `data_through` (the last day of Search Console data), not the publish date. When `next_update_eta` is missing it defaults to the 10th of the month after next (2026-11 → 2027-01-10).

## CLI reference

| Command | What it does |
|---|---|
| `wp mme-seo import <file> [--dry-run]` | Validate and save as draft (`-` reads STDIN). Overwrites a draft; refuses a published period. Max 2 MB. |
| `wp mme-seo preview <period> [--format=text\|json]` | Print a summary (totals vs last month, counts, work log, plan) or the stored JSON. |
| `wp mme-seo publish <period>` | Make the period visible to clients. |
| `wp mme-seo unpublish <period>` | Return it to draft. |
| `wp mme-seo delete <period> [--yes]` | Delete a draft period. |
| `wp mme-seo list [--format=table\|json\|csv]` | All periods with status. |
| `wp mme-seo status [active\|inactive]` | Show or set the status (alias: `service`). |
| `wp mme-seo grant <user> [--revoke]` | Grant/revoke `mme_seo_manage` (ID, login or email). |

Use `--user=<mme-user>` to record who imported/published.

## Report JSON (`mme-seo/report-period@1`)

**Versioning decision:** the schema stays `mme-seo/report-period@1` and was extended **additively** in 0.3.0 – every new field is optional, so files written for 0.1/0.2 still import unchanged. A breaking change would get `@2` with `@1` still accepted.

Required: `schema`, `period` (YYYY-MM), `data_through` (a date inside the period), `totals` (`clicks`, `impressions`, optional `ctr` 0–1, `position`).

Optional, tier 1 (GSC): `period_start`, `period_end` (date range; default 1st of month → `data_through`), `gsc_property` (`sc-domain:…` or URL prefix), `prev_totals`, `daily`, `top_pages` (`change_clicks` drives the gainers/losers list), `top_queries` (optional `group`); `insight` {text, level action|watch|good|ignore} on `top_queries` and `top_pages`, `countries` (GSC alpha-3 code), `devices`, `by_url`.

Optional, tier 2 (`mme` object; each block has `source` and `measured_at`, `null` = not measured → "Chưa đo"):
`keywords` {rows: keyword, group, market, volume, difficulty, intent, rank, prev_rank, checked_depth, prev_checked_depth, rank_mobile, mobile_checked_depth, url – rank null + checked_depth shows "Ngoài top N"; the volume/difficulty/intent columns are hidden when no row has them}, `competitors` {rows: domain, keywords_shared, avg_position, note}, `backlinks` {backlinks, referring_domains, spam_score, new_domains, lost_domains, top_domains}, `technical` {score, issues: title, severity, count, status, url}, `pillars` [title, url, status live|needs_work|planned, role, keywords, note], `roadmap` [title, pillar, lang, keyword, status planned|writing|published, url, slug].

Optional, tier 3: `work_log` (`type`: `technical`, `onpage`, `content`, `redirect`, `link`, `report`), `plan` (`priority` 1–5), `client_todo` [id, title, detail, due, done], `note` (minimal HTML, `wp_kses_post`), `prepared_by`, `next_update_eta`, `suggestions`. The legacy v1 `keywords` list (`start`/`end`) is still shown in tier 2 when `mme.keywords` is absent.

Unknown fields are rejected, so typos are caught at import. Besides the schema, the plugin checks: `daily` dates inside the period, not before `period_start` and not after `data_through`; `period_start`/`period_end` inside the month and in order; unique `client_todo` ids; `next_update_eta` after `data_through`. GSC queries may be up to 2048 characters (real data contains bot-generated queries); the dashboard shortens them on screen.

`examples/report-2026-11.json` uses aptrubber.com's real Search Console data for 1–26/11/2026 (totals, daily, pages, queries, countries, devices; October as `prev_totals`), the 12 keywords saved in mmeseo (most metrics never measured, so `null`), DataForSEO backlink figures from 27/11, and the issues from the 26/11 audit. The real monthly files live in the apt project (`seo/reports/`).

## Settings

**SEO menu → Cài đặt**, for site administrators (`manage_options`) and users with `mme_seo_manage`:

- **Tên hiển thị** (`mme_seo_brand_name`): menu and dashboard title. Default: site name + " – SEO". Editable by site admins.
- **Logo** (`mme_seo_logo_url`): default is the Site Icon. Editable by site admins.
- **Trạng thái** (`mme_seo_status`): Đang hoạt động / Không hoạt động (active / inactive). Only users with `mme_seo_manage` or WP-CLI can change it; a client administrator sees it read-only, and a crafted POST cannot change it either.
- **Thực hiện bởi**: always MME, shown read-only.

The settings page also lists the periods the viewer can see (drafts only for `mme_seo_manage`).

## Agency (MME)

The performer name and contact are not settings. They are constants in [`includes/agency.php`](includes/agency.php): `MME_SEO_AGENCY_NAME` (`MME`), `MME_SEO_AGENCY_PHONE` (`0906 220 284`), `MME_SEO_AGENCY_PHONE_TEL` (`+84906220284`, for the tel: link), `MME_SEO_AGENCY_EMAIL` (`admin@mme.vn`), `MME_SEO_AGENCY_WEBSITE` (`https://mme.vn`). The status bar shows them as links in every state ("Thực hiện bởi MME · 0906 220 284 · admin@mme.vn · mme.vn"); an empty value is hidden. Edit them there and release a new version.

Upgrading from 0.1.0 converts `mme_seo_service_state` (`paused` → `inactive`) to `mme_seo_status` and deletes the old provider/contact options.

## Development

- Charts: `assets/js/mme-seo-charts.js`, a small bundled SVG line/bar chart (no CDN, no build step).
- Rendering: `includes/class-report-view.php` (tiers and detail tab), `class-dashboard.php` (menu, status bar, widget), `class-site-content.php` (URL → post, content audit), `class-client-todo.php`, `class-gsc-link.php`.
- UI strings are Vietnamese source strings in the `mme-seo-connector` text domain.
- Lint: `for f in $(git ls-files '*.php'); do php -l "$f"; done`.
- Release: bump `Version` in `mme-seo-connector.php` and `MME_SEO_VERSION`, commit, then run `bin/build-zip.sh`.
