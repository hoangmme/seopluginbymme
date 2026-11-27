# MME SEO Connector

WordPress plugin that shows MME's **monthly SEO report** inside wp-admin: results for the month, the work done, and the plan for next month.

The plugin **does not fetch data**. Each month MME pulls the numbers from mmeseo (seo.mme.vn), writes one report JSON per calendar month, and pushes it into the site with WP-CLI over SSH. The plugin validates the JSON, stores it as a **draft**, and clients only see it once it is **published**. It makes no outbound requests and stores no third-party tokens. It runs alongside Rank Math (free) and Polylang.

Spec: `docs/MME-SEO-PLUGIN-SPEC.md` (in the apt project). This repo is **phase 1 (MVP)**: dashboard (F1), freshness bar (F7), WP-CLI import/publish, settings. Phases 2–3 (per-post panel, change log, site checks, suggestions, REST) are not built yet.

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
sudo -H -u $U -- wp --path=$WP plugin install /tmp/mme-seo-connector-0.2.1.zip --activate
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

Required: `schema`, `period` (YYYY-MM), `data_through` (a date inside the period), `totals` (`clicks`, `impressions`, optional `ctr` 0–1, `position`). Optional: `next_update_eta`, `prepared_by`, `note` (minimal HTML, filtered with `wp_kses_post`), `prev_totals`, `daily`, `top_pages` (with `change_clicks` for the gainers/losers list), `top_queries`, `keywords` (`start`/`end` position, `null` = not ranked), `by_url`, `work_log` (`type`: `technical`, `onpage`, `content`, `redirect`, `link`, `report`), `plan` (`priority` 1–5), `suggestions`.

Unknown fields are rejected, so typos are caught at import. Besides the schema, the plugin checks that every `daily` date is inside the period and not after `data_through`, and that `next_update_eta` is after `data_through`.

`examples/report-2026-11.json` uses aptrubber.com's real Search Console numbers for 1–26 November 2026 (totals, daily, top pages and queries) and October 2026 for `prev_totals`. Its `keywords` positions are approximated from page averages and only illustrate the format; the real November report is written in early December with data through 30/11.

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

- Charts: `assets/js/mme-seo-charts.js`, a small bundled SVG line chart (no CDN, no build step).
- UI strings are Vietnamese source strings in the `mme-seo-connector` text domain.
- Lint: `for f in $(git ls-files '*.php'); do php -l "$f"; done`.
- Release: bump `Version` in `mme-seo-connector.php` and `MME_SEO_VERSION`, commit, then run `bin/build-zip.sh`.
