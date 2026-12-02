# MME SEO Connector – Spec plugin WordPress

_Bản 3 – 27/11/2026 (bổ sung A–C: 2 tầng số liệu có nguồn, thay bảng SEO trong theme). Bản 2 – 27/11/2026. Đã chốt: dữ liệu được **đẩy vào** WordPress mỗi kỳ (plugin không tự gọi mmeseo), kỳ theo tháng dương lịch, khách không thấy kỳ nháp, admin WP được áp dụng đề xuất, tên hiển thị lấy theo cấu hình WP._

---

## 1. Mục tiêu và phạm vi

**Mục tiêu:** khách thấy kết quả và công việc SEO hằng tháng ngay trong wp-admin; MME có một quy trình SEO thống nhất cho mọi site.

| Thành phần | Vai trò |
|---|---|
| **Rank Math (bản free)** | Title, meta, schema, sitemap, redirect, 404 monitor – giữ nguyên |
| **mmeseo (seo.mme.vn)** | Nơi MME lấy số liệu: GSC, từ khoá, rank tracking, audit. **Không đổi gì cho MVP.** |
| **MME SEO Connector (plugin)** | Lưu và hiển thị báo cáo đã xuất bản, ghi nhận thay đổi trên site, kiểm tra on-site, nhận đề xuất title/meta để admin áp dụng |

Ngoài phạm vi: plugin không gọi ra ngoài, không lưu token Google, không tự tính số liệu SEO. Đây là dịch vụ làm tay hằng tháng, không phải SaaS – khách chỉ thấy số liệu MME đã kiểm tra và xuất bản.

> Không dùng Rank Math Pro bản share/nulled: Analytics/Rank Tracker của Pro cần license thật để có số liệu, và plugin nulled là nguồn lây mã độc phổ biến (aptrubber.com từng bị chèn SEO spam).

---

## 2. Luồng dữ liệu hằng tháng

```
 đầu tháng (vd 03/12)
 ┌──────────────┐   1. lấy số liệu tháng 11      ┌──────────────────────┐
 │   mmeseo     │ ─────────────────────────────▶ │ MME (người + Claude) │
 │ GSC · rank · │   (MCP / giao diện như hiện tại)│ - soạn report JSON   │
 │ audit        │                                 │ - work log, kế hoạch │
 └──────────────┘                                 │ - ghi chú chuyên viên│
                                                  └──────────┬───────────┘
                         2. đọc nhật ký thay đổi + kết quả   │  3. đẩy kỳ (nháp) → xem lại → xuất bản
                            kiểm tra on-site của tháng       │     WP-CLI qua SSH  hoặc  REST (Application Password)
                                                  ┌──────────▼───────────┐
                                                  │ WordPress + plugin   │
                                                  │ lưu kỳ, hiển thị     │
                                                  │ dashboard cho khách  │
                                                  └──────────────────────┘
```

- Bước 2 giúp work log đầy đủ: các thay đổi title/meta/nội dung trong tháng đã được plugin ghi sẵn (F4).
- Kỳ được đẩy vào ở trạng thái **nháp** (khách không thấy), MME xem trước trong wp-admin bằng quyền `mme_seo_manage`, rồi **xuất bản**.
- Nếu tháng nào không có người làm → không có kỳ mới → thanh trạng thái tự chuyển vàng/xám (F7). Đúng bản chất dịch vụ làm tay.

---

## 3. Vai trò và quyền

| Ai | Capability | Thấy / làm |
|---|---|---|
| Tài khoản MME trên site | `mme_seo_manage` | Xem kỳ nháp, đẩy/xuất bản/xoá kỳ, cài đặt plugin, chạy kiểm tra |
| Administrator của khách | `mme_seo_view` + `mme_seo_apply` | Xem kỳ đã xuất bản, **áp dụng đề xuất title/meta**, chạy kiểm tra |
| Editor | `mme_seo_view` | Xem dashboard và bảng SEO trong bài |
| Author | – | Chỉ bảng SEO trong bài của mình |

`mme_seo_manage` không gán mặc định cho role nào – cấp riêng cho user MME khi cài (`wp mme-seo grant <user>`), để khách là administrator vẫn không thấy kỳ nháp.

---

## 4. Tính năng

### Giai đoạn 1 – MVP

**F1. Dashboard báo cáo tháng** (menu mang tên thương hiệu, xem §7). Thay thế bảng "Báo cáo SEO" đang nằm trong theme APT (`inc/class-seo-dashboard.php` + `seo-report.html` + `data/seo-data.json`).

**Nguyên tắc số liệu (bắt buộc):**
- Mọi khối số liệu có **nhãn nguồn + khoảng ngày đo**, vd "Google Search Console · 01/11–30/11/2026" hoặc "MMe SEO (DataForSEO) · đo 03/12/2026".
- Số GSC lấy **đúng tháng dương lịch**, phải khớp 100% khi mở GSC với cùng khoảng ngày.
- Không có dữ liệu thì hiện "Chưa đo" – không điền số ước lượng, không nội suy xu hướng.

**Tầng 1 – "Số liệu Google xác nhận"** (nguồn: GSC)
1. Thẻ tổng quan: click, hiển thị, CTR, vị trí TB, so với tháng trước.
2. Biểu đồ theo ngày trong tháng + **lịch sử theo tháng** (các kỳ đã xuất bản).
3. Truy vấn hàng đầu (có lọc theo nhóm), trang hàng đầu, quốc gia, thiết bị.
4. Nút **"Đối chiếu trên Google Search Console"** cạnh mỗi bảng – mở GSC đúng property, đúng khoảng ngày của kỳ (và bộ lọc tương ứng nếu có: truy vấn/trang). Link sinh từ `gsc_property` + `period_start`/`period_end`.
5. Gợi ý trong cài đặt: cấp cho khách **quyền xem GSC (người dùng hạn chế)** để tự kiểm chứng.

**Tầng 2 – "Chỉ số MMe bổ sung (Google không có)"** (nguồn ghi rõ từng mục)
1. **Từ khoá mục tiêu**: lượng tìm kiếm, độ khó, ý định (DataForSEO) + **thứ hạng theo dõi** theo quốc gia/ngôn ngữ, thay đổi so với kỳ trước, URL đang xếp hạng (rank tracking).
2. **Đối thủ trên SERP** cho nhóm từ khoá chính (tuỳ chọn).
3. **Hồ sơ backlink**: số backlink, domain trỏ về, mới/mất trong tháng, điểm spam, top domain (DataForSEO Backlinks).
4. **Sức khoẻ kỹ thuật**: kết quả audit/Lighthouse gần nhất (mmeseo) + kiểm tra on-site (F5, giai đoạn 3).
5. **Cụm nội dung trụ cột (pillars)**: các trang trụ cột, trạng thái, nút "Sửa trang ✎" (sinh từ URL → post ID trên site).
6. **Roadmap bài vệ tinh**: tiến độ (đã xuất bản / nháp / chưa viết), nút "Viết tiếp" / "Tạo bài mới".
7. **Content audit** các trang đang có (tuỳ chọn, theo kỳ).

**Tầng 3 – Công việc**
1. **Việc đã làm trong tháng** (work log / changelog).
2. **Kế hoạch tháng tới.**
3. **Việc khách hàng cần làm** (to-do, khách đánh dấu đã xong – lưu trên site).
4. Ghi chú của chuyên viên.

Widget trên Bảng tin wp-admin: tóm tắt kỳ mới nhất (click, hiển thị, số việc đã làm, việc khách cần làm còn mở) + nút mở dashboard.

Báo cáo HTML riêng (`seo-report.html`) **bỏ** – thay bằng tab "Chi tiết" trong dashboard và nút **In / Lưu PDF** (CSS in ấn).

**F7. Thanh trạng thái độ mới số liệu**

| Trạng thái | Điều kiện | Nội dung hiển thị |
|---|---|---|
| 🟢 Đang cập nhật | kỳ mới nhất là tháng trước, hoặc chưa quá hạn | "Báo cáo tháng 11/2026 · số liệu đến 30/11/2026 · cập nhật bởi … ngày 03/12 · kỳ tiếp theo dự kiến: 05/01/2027" |
| 🟡 Chờ kỳ mới | đã qua `next_update_eta` mà chưa có kỳ mới | "Báo cáo tháng 12 đang được chuẩn bị. Số liệu hiện có tính đến 30/11/2026." |
| ⚪ Gói tạm dừng | MME đặt `service_state = paused` | "Gói dịch vụ SEO đã tạm dừng – số liệu không còn được cập nhật kể từ 30/11/2026. Liên hệ … để tiếp tục." |

Ngày hiển thị là **ngày cuối của số liệu GSC trong kỳ** (`data_through`), không phải ngày bấm xuất bản. Nội dung liên hệ lấy từ cài đặt plugin.

### Giai đoạn 2

**F2. Bảng SEO trong từng bài/trang** (metabox, chạy cả Gutenberg và classic)
- Dữ liệu lấy từ khối `by_url` của kỳ mới nhất đã xuất bản: truy vấn chính, click/impression/vị trí, từ khoá mục tiêu, lịch sử vị trí qua các kỳ.
- Cảnh báo tức thời (tính tại chỗ): thiếu meta Rank Math, `noindex`, chưa có bản dịch Polylang, trang khác cùng nhắm từ khoá.
- Nút "Đặt làm focus keyword" → ghi `rank_math_focus_keyword`.

**F4. Nhật ký thay đổi**
- Ghi khi đổi: tiêu đề bài, nội dung (chỉ ghi "đã đổi" + số từ trước/sau), `rank_math_title`, `rank_math_description`, `rank_math_robots`, `rank_math_canonical_url`, `rank_math_focus_keyword`, trạng thái publish, redirect Rank Math thêm/xoá.
- Lưu ở bảng `{prefix}mme_seo_events`; MME đọc khi soạn kỳ (`wp mme-seo events --month=2026-11`) và chọn đưa vào work log.
- Biểu đồ F1 hiện chấm đánh dấu tại ngày có thay đổi quan trọng.

### Giai đoạn 3

**F5. Kiểm tra sức khoẻ on-site** (WP-Cron hằng tuần + nút "Kiểm tra ngay"), dùng dữ liệu nội bộ WP:
- Thiếu/trùng/dài title–meta (Rank Math); trang `noindex` vẫn trong sitemap.
- Trang publish **không có ngôn ngữ Polylang** (aptrubber: 14834, 14805 bị 404 vì lý do này); bài thiếu bản dịch; thiếu `x-default`.
- Ảnh thiếu alt; bài quá ngắn.
- 404 gần đây (404 Monitor của Rank Math); redirect trỏ tới 404 hoặc đi > 1 bước.
- robots.txt thực tế có dòng `Sitemap:` không (đúng lỗi nginx/Cloudflare đã gặp).

**F3. Từ khoá mục tiêu theo trang:** cột "Từ khoá mục tiêu" trong danh sách bài, cảnh báo 2 trang cùng nhắm 1 từ khoá (dữ liệu nằm trong kỳ báo cáo).

**F6. Đề xuất title/meta:** MME đẩy đề xuất kèm kỳ hoặc riêng; admin xem hiện tại vs đề xuất + xem trước SERP, bấm **Áp dụng** → ghi meta Rank Math (lưu bản cũ để hoàn tác) → sinh sự kiện F4.

---

## 5. Định dạng dữ liệu kỳ báo cáo (hợp đồng giữa MME và plugin)

File JSON, có version, plugin validate trước khi nhận. Lưu schema tại `schema/report-period.v1.json` trong repo plugin.

```json
{
  "schema": "mme-seo/report-period@1",
  "period": "2026-11",
  "data_through": "2026-11-30",
  "next_update_eta": "2027-01-05",
  "prepared_by": "MME SEO",
  "period_start": "2026-11-01",
  "period_end": "2026-11-30",
  "gsc_property": "sc-domain:aptrubber.com",
  "note": "Tháng 11 chuyển site sang Polylang…",
  "totals":      { "clicks": 158, "impressions": 5027, "ctr": 0.031, "position": 8.9 },
  "prev_totals": { "clicks": 134, "impressions": 2734, "ctr": 0.049, "position": 9.4 },
  "daily":       [ { "date": "2026-11-01", "clicks": 6, "impressions": 169, "position": 7.9 } ],
  "top_pages":   [ { "url": "https://aptrubber.com/vi/", "clicks": 110, "impressions": 685, "position": 5.4, "change_clicks": 12 } ],
  "top_queries": [ { "query": "apt rubber", "clicks": 31, "impressions": 87, "position": 1.3 } ],
  "keywords":    [ { "keyword": "tsr 10", "lang": "en", "start": 6.1, "end": 4.8, "url": "https://aptrubber.com/product/svr-10/" } ],
  "by_url": {
    "https://aptrubber.com/product/svr-10/": {
      "targets": ["svr 10", "tsr 10"],
      "queries": [ { "query": "tsr 10", "clicks": 0, "impressions": 28, "position": 4.8 } ],
      "history": [ { "period": "2026-10", "keyword": "tsr 10", "position": 6.1 } ]
    }
  },
  "countries":   [ { "country": "IND", "clicks": 34, "impressions": 533, "position": 11.2 } ],
  "devices":     [ { "device": "DESKTOP", "clicks": 311, "impressions": 8392 } ],
  "mme": {
    "keywords":  { "source": "DataForSEO + rank tracking", "measured_at": "2026-12-03",
                   "rows": [ { "keyword": "svr 10 rubber supplier vietnam", "group": "svr", "market": "US/en",
                               "volume": null, "difficulty": null, "intent": null,
                               "rank": 14, "prev_rank": null, "url": "https://aptrubber.com/product/svr-10/" } ] },
    "backlinks": { "source": "DataForSEO Backlinks", "measured_at": "2026-11-27",
                   "backlinks": 253, "referring_domains": 88, "spam_score": 19,
                   "new_domains": 22, "lost_domains": 2,
                   "top_domains": [ { "domain": "yellowpages.com.vn", "backlinks": 79 } ] },
    "technical": { "source": "MMe SEO audit", "measured_at": null, "score": null, "issues": [] },
    "pillars":   [ { "title": "SVR Hub", "url": "https://aptrubber.com/standard-vietnamese-rubber-svr/", "status": "live" } ],
    "roadmap":   [ { "title": "SVR 10 vs SVR 20", "pillar": "SVR", "lang": "en", "status": "planned", "url": null } ]
  },
  "client_todo": [ { "id": "gsc-access", "title": "Cấp quyền xem Google Search Console cho người phụ trách", "done": false } ],
  "work_log": [ { "date": "2026-11-27", "type": "technical", "title": "Thêm 9 redirect cho URL cũ", "url": null } ],
  "plan":     [ { "title": "Viết lại title 5 trang sản phẩm EN", "priority": 1 } ],
  "suggestions": [ { "url": "https://aptrubber.com/product/svr-10/", "lang": "en", "field": "title",
                     "proposed": "SVR 10 (TSR 10) Natural Rubber – Vietnam Factory Supply | APT Rubber" } ]
}
```

Loại việc (`type`): `technical`, `onpage`, `content`, `redirect`, `link`, `report`.

---

## 6. Cách đẩy dữ liệu vào site

**Cách chính – WP-CLI qua SSH** (giống cách đang làm với aptrubber):

```
wp mme-seo import report-2026-11.json            # tạo kỳ nháp (ghi đè nếu kỳ đó đang nháp)
wp mme-seo preview 2026-11                       # in tóm tắt để kiểm tra
wp mme-seo publish 2026-11                       # khách bắt đầu thấy
wp mme-seo unpublish 2026-11                     # rút lại nếu sai
wp mme-seo events --month=2026-11 --format=json  # nhật ký thay đổi để soạn work log
wp mme-seo checks --format=json                  # kết quả kiểm tra on-site gần nhất
wp mme-seo service paused|active                 # bật/tắt trạng thái gói
wp mme-seo grant <user>                          # cấp quyền mme_seo_manage
```

**Cách phụ – REST** cho site không có SSH: `POST /wp-json/mme-seo/v1/periods` (import nháp), `POST /periods/{period}/publish`, `GET /events`, `GET /checks`, `POST /service`. Xác thực bằng **Application Password** của user MME; mọi route yêu cầu `mme_seo_manage`.

**Cách dự phòng – giao diện:** trang cài đặt cho phép tải lên file JSON (chỉ `mme_seo_manage`).

Kỳ đã xuất bản là bản chụp: số liệu không đổi về sau, muốn sửa phải `unpublish` → import lại → `publish`.

---

## 7. Thương hiệu hiển thị

- Tên menu, tiêu đề dashboard: mặc định `get_bloginfo('name')` + " – SEO"; đổi được trong cài đặt plugin (option `mme_seo_brand_name`).
- Logo: mặc định site icon (`get_site_icon_url()`), đổi được.
- Dòng "Thực hiện bởi …" và thông tin liên hệ ở thanh trạng thái: cài đặt plugin, để trống thì ẩn.

---

## 8. Cấu trúc plugin

```
mme-seo-connector/
├── mme-seo-connector.php        # bootstrap, kiểm tra PHP ≥ 7.4, WP ≥ 6.2
├── schema/report-period.v1.json # hợp đồng dữ liệu
├── includes/
│   ├── class-install.php        # tạo bảng, capability, uninstall
│   ├── class-periods.php        # lưu/đọc kỳ, validate schema, draft/published
│   ├── class-dashboard.php      # F1 + F7
│   ├── class-post-panel.php     # F2
│   ├── class-change-log.php     # F4
│   ├── class-site-checks.php    # F5
│   ├── class-suggestions.php    # F6
│   ├── class-rest.php           # /wp-json/mme-seo/v1
│   ├── class-cli.php            # wp mme-seo …
│   └── integrations/
│       ├── rank-math.php        # đọc/ghi meta, 404 log, redirections
│       └── polylang.php         # ngôn ngữ, bản dịch (tự tắt nếu không có)
├── assets/                      # JS/CSS build sẵn, không dùng CDN
└── languages/                   # vi, en
```

Bảng: `{prefix}mme_seo_periods` (period, status, data_through, payload JSON, published_at/by), `{prefix}mme_seo_events`, `{prefix}mme_seo_checks`, `{prefix}mme_seo_suggestions` (kèm giá trị cũ để hoàn tác). Option: `mme_seo_brand_name`, `mme_seo_service_state`, `mme_seo_contact`.

---

## 9. Bảo mật

- Plugin không gọi ra ngoài, không lưu khoá/token của bên thứ ba.
- REST và màn hình quản trị: nonce + capability; import giới hạn kích thước (vd 2 MB) và validate schema.
- Dữ liệu in ra đều escape; `note` cho phép HTML tối giản qua `wp_kses_post`.
- Áp dụng đề xuất lưu giá trị cũ → hoàn tác được; ghi sự kiện F4.
- Gỡ plugin: `uninstall.php` xoá bảng, option, capability.

---

## 10. Repo và quan hệ với mmeseo

**Tách riêng**, không gộp vào mmeseo:
- Khác hẳn ngôn ngữ và vòng đời: mmeseo là app TypeScript chạy trên server MME; plugin là PHP chạy trên từng site khách, cập nhật theo nhịp WordPress.
- Gộp vào thì mỗi lần sửa plugin phải đụng repo app (và ngược lại), khó phát hành riêng.
- Thứ duy nhất hai bên dùng chung là **định dạng JSON ở §5** – giữ trong repo plugin, có version.

Repo đề xuất: `mme-seo-connector` (riêng). mmeseo không cần sửa gì cho MVP; sau này có thể thêm nút "Xuất report JSON" trên mmeseo để soạn kỳ nhanh hơn.

Phát hành: zip theo semver; cập nhật trong wp-admin qua endpoint tự host (giai đoạn sau – lúc đầu cài tay bằng zip là đủ).

---

## 11. Lộ trình

| Giai đoạn | Nội dung | Xong khi |
|---|---|---|
| 1 – MVP | F1 + F7, import/publish qua WP-CLI, cài đặt thương hiệu | Kỳ tháng 11/2026 của aptrubber hiện đúng trong wp-admin; khách (admin) không thấy kỳ nháp |
| 2 | F2 + F4 | Bảng SEO trong bài hiện số liệu theo URL; nhật ký tháng 12 được dùng để soạn work log |
| 3 | F5 + F3 + F6 + REST + upload JSON | Admin áp dụng được đề xuất title (có hoàn tác); kiểm tra on-site bắt được các lỗi đã gặp ở aptrubber |

Thử nghiệm trên **aptrubber.com** trước, sau đó mới cài cho khách khác.

---

## 12. Thay bảng SEO trong theme APT

Hiện trạng (27/11/2026): theme có menu "Báo cáo SEO" (`inc/class-seo-dashboard.php`), dữ liệu `data/seo-data.json` và báo cáo `seo-report.html`.
- Số liệu trong `seo-data.json` **không khớp GSC** (vd tháng 10 ghi 310 click/8.240 hiển thị, GSC thật 147/4.477; tháng 11 ghi 413/11.687 = tổng 3 tháng). Backlink ghi Authority 28 / 1.240 backlink – không có nguồn (DataForSEO thật: 253 backlink, 88 domain).
- Hai file từng **công khai** – đã chặn bằng nginx ngày 27/11, báo cáo HTML chỉ mở qua wp-admin.

Lộ trình chuyển:
1. Plugin dashboard v2 (2 tầng ở F1) chạy trên staging với các kỳ **07–10/2026 dựng lại bằng số GSC thật**.
2. Cài plugin lên aptrubber.com, xuất bản các kỳ đó; kỳ 11/2026 xuất bản đầu tháng 12 khi đủ số liệu.
3. Gỡ khỏi theme: `inc/class-seo-dashboard.php`, dòng `require` trong `functions.php`, `seo-report.html`, `data/seo-data.json`, bản `seo-report.html` ở thư mục gốc site, file nginx `mme-seo-private.conf` (không còn cần).
4. Trước khi có tầng 2 đầy đủ: cấu hình lại rank tracking trên mmeseo (thị trường mục tiêu: Ấn Độ, Mỹ, Indonesia, Hàn, Việt Nam/vi), chạy mỗi tháng; cập nhật số liệu cho 12 từ khoá đã lưu.
