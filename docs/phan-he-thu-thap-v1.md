# Đặc tả Phân hệ Thu thập v1 (evidence_sources/evidences/evidence_files/evidence_security_scans)

> Đối chiếu đoạn "Phân hệ Thu thập (Intake)" trong `mvp.md` (dòng 949–1065, thuộc **Module 3: EVM**) với
> codebase hiện tại. Đây là phân hệ đầu tiên của Module 3 — `evidence_mappings.evidence_id`
> (`Modules/RulesEngine`) đã để sẵn cột treo "chờ bảng minh chứng thật ở Module 3 EVM, chưa FK" đúng như
> dự đoán trong `docs/phan-he-phien-ban-quy-tac-v1.md` §1.4. Chưa implement — tài liệu này dừng ở bước phân
> tích + đề xuất, chờ chốt trước khi viết migration.

## 0. Phạm vi

Đúng nghĩa mvp.md dòng 105: tiếp nhận minh chứng thô — upload tệp, xác thực định dạng thật (MIME/magic
bytes), quét mã độc, sinh checksum, cách ly (quarantine) trước khi coi là "sạch". Kèm khái niệm "nguồn gốc"
(Provenance — ai/hệ thống nào cung cấp minh chứng) mà mvp.md xếp chung vào phân hệ này (dòng 957, 976–989).

**Không bao gồm** (2 phân hệ liền kề trong mvp.md, dòng 1066+ và sau đó):
- **Phân hệ Workflow Minh chứng** — vòng đời *nghiệp vụ* (`chờ xác minh → đã xác minh/từ chối/thu hồi`), ai
  duyệt, trao đổi bổ sung — mvp.md tách bạch rõ (dòng 1069): Intake lo "file có an toàn không", Workflow lo
  "minh chứng có thật không".
- **Phân hệ Ánh xạ (Mapping)** — nối `evidences` với `criteria`/`competencies`. **Đã có sẵn khung** ở
  `Modules/RulesEngine` (`evidence_mappings`/`evidence_mapping_params`) — cột `evidence_id` ở đó hiện chưa
  FK, đợt này xây xong `evidences` xong cũng **chưa vội nối FK** (xem §4).

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng riêng cho Evidence — xác nhận cụ thể

Grep toàn bộ `render_migration_file.json` + `Modules/*/database/migrations/`: **0/4 bảng** mvp.md đề xuất
tồn tại (`evidence_sources`, `evidences`, `evidence_files`, `evidence_security_scans`). Không có module
`Modules/Evidence` hay tương đương. `PermissionEnum` đã provision sẵn 2 quyền chờ đúng phân hệ này:
`EVIDENCE_CRUD` ("Quản lý minh chứng của bản thân", đã gán cho role `Individual`) và
`RESTRICTED_EVIDENCE_VIEW` ("Xem minh chứng được phân công — giới hạn", đã gán cho role `Assessor`) — cả
hai đều **chưa được dùng ở đâu** vì chưa có Policy/Controller nào tham chiếu tới.

### 1.2 Có hạ tầng upload TỔNG QUÁT sẵn — nhưng khác bản chất, không thể dùng thẳng

> Cụm này đã gỡ ngày 31/12/2026 vì không màn hình nào dùng; minh chứng có đường nộp riêng (`evidence_files`).

Hệ thống đã có pipeline upload file dùng chung: Spatie MediaLibrary + `App\Traits\HasTenantMedia` +
`FilePondDraft`/`JoditDraft` (holder tạm trước khi gắn vào entity thật) + `MediaUploadController`
(`api/v1/media/upload`) + `config/media.php` (khai báo `allowed_mime`/`max_size_kb` theo từng "collection"
như `avatar`, `logo`, `attachments`).

Đối chiếu với yêu cầu SEC-05 của Intake:

| Yêu cầu SEC-05 | Hạ tầng Media hiện có | Đủ dùng cho Evidence Intake? |
|---|---|---|
| Kiểm tra MIME thật (magic bytes) | `$file->getMimeType()` (Symfony `UploadedFile`, dùng `finfo` — đọc nội dung thật, **không** tin `Content-Type` client gửi lên). Extension `fileinfo` đã bật trên server. | **Đủ** — cơ chế đúng đã có sẵn, chỉ cần khai allowlist MIME cho evidence. |
| Giới hạn dung lượng | `max_size_kb` theo collection trong `config/media.php` | Đủ, tái dùng được pattern. |
| Quét mã độc (malware scan) | **Không có** — composer.json không có bất kỳ thư viện/tích hợp antivirus nào (không ClamAV, không API quét 3rd-party) | **Thiếu hoàn toàn** — gap thật, không phải điểm tái dùng được. |
| Checksum (dấu vân tay dữ liệu) | Bảng `media` (Spatie) **không có cột hash/checksum** — chỉ `size`, `mime_type` | **Thiếu** — cần cột riêng. |
| Cách ly tạm thời (quarantine) trước khi công nhận "sạch" | Không có khái niệm quarantine — `MediaUploadController` lưu thẳng vào disk đích ngay khi upload xong | **Thiếu** — model hiện tại không có bước "chờ quét xong mới move". |
| Nguồn gốc (Provenance: ai/hệ thống nào cung cấp) | Không có — `media` chỉ biết `model_type`/`model_id` (gắn vào entity nào), không phân biệt "tự khai" vs "tổ chức cấp" vs "hệ thống sinh ra" | **Thiếu** — khái niệm nghiệp vụ hoàn toàn mới. |

**Kết luận:** hạ tầng Media hiện tại được xây cho use case khác (avatar/logo/tài liệu đính kèm nội bộ, độ
tin cậy thấp, không cần audit trail bảo mật) — tái dùng đúng 1 phần kỹ thuật (MIME check qua `finfo`,
`max_size_kb` allowlist), nhưng **không đủ** cho yêu cầu SEC-05 vốn cần: quarantine workflow, checksum bất
biến, nhật ký quét mã độc dạng bảng riêng (audit), và ngữ nghĩa "nguồn gốc" hoàn toàn khác Media. mvp.md tự
đề xuất đúng hướng: 4 bảng chuẩn hoá riêng, không tái dùng bảng `media`.

### 1.3 Quét mã độc — chưa có ClamAV/dịch vụ 3rd-party nào trong môi trường hiện tại

Kiểm tra trực tiếp: không có binary `clamscan`/`clamdscan` trên máy dev hiện tại, không có package PHP nào
cho antivirus trong `composer.json`. `symfony/process` có sẵn (dependency gián tiếp của Laravel) — đủ để gọi
CLI `clamscan` qua `Process` **nếu** server đích có cài ClamAV daemon, nhưng đây là phần mềm hệ thống
(system-level), không thể "code" ra được — cần bạn xác nhận môi trường triển khai thật (VPS/server) đã có
hoặc sẽ cài ClamAV chưa. Nếu chưa, Phase 0 cần một lựa chọn tạm không giả vờ đã quét (xem §5.2).

### 1.4 Quarantine disk — chưa có disk riêng, nhưng disk `local` hiện tại đã đúng tính chất "private"

`config/filesystems.php` hiện chỉ có `local` (root `storage_path('app/private')`, **không** serve công khai),
`public`, `s3`. Không có disk tên `quarantine`/`local_quarantine` như mvp.md gợi ý đặt tên (dòng 1028). Không
cần tạo disk driver mới — disk `local` đã đúng bản chất "riêng tư, không lộ URL trực tiếp"; chỉ cần dùng một
prefix path riêng (`evidence-quarantine/...`) trên chính disk đó làm vùng cách ly tạm, rồi move sang `s3`
(hoặc giữ `local` với prefix khác) sau khi quét sạch — khớp đúng luồng mvp.md mô tả (dòng 1058) mà không cần
thêm cấu hình disk.

### 1.5 `persons` là bảng global (không `organization_id`) — khớp đúng, không phải lỗ hổng

`evidences.person_id` trỏ tới `persons.id`. `Person` hiện là `Model` thuần (không `TenantAwareModel`) — chủ
đích, vì một người có thể thuộc nhiều tổ chức qua `memberships` theo thời gian (đã xác nhận ở đợt UUID
migration trước). mvp.md cũng không đặt `organization_id` trực tiếp lên `evidences`/`evidence_files` — tổ
chức cung cấp minh chứng (nếu có) được nắm qua `evidence_sources.provider_org_id` (nullable, đúng vì minh
chứng có thể do cá nhân tự khai, không qua tổ chức nào). **Khác với quyết định đã chốt cho
`evidence_mappings.organization_id`** (denormalize để tối ưu RLS) — ở đây mvp.md không đề xuất tương tự,
và không có lý do bắt buộc phải thêm ngay (chỉ cần khi có yêu cầu lọc "báo cáo minh chứng theo tổ chức" ở
tầng Intake — hiện chưa có). Để ở §5 hỏi bạn có muốn thêm ngay hay để dành khi thật sự cần.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm mvp.md | Hạ tầng đã có | Việc cần làm |
|---|---|---|
| `evidences.person_id` → `persons.id` | Bảng `persons` đã tồn tại, `HasUuids`, PK uuidv7 | Dùng thẳng, không đổi gì |
| Khóa chính UUIDv7 cho 4 bảng mới | Generator (`GenerateMigration.php`) mặc định sinh `uuid('id')->primary()` | Dùng thẳng, không cần quyết định lại (giống 2 phân hệ trước) |
| Kiểm tra MIME/magic bytes | `finfo` qua Symfony `UploadedFile::getMimeType()`, pattern `allowed_mime` ở `config/media.php` | Tái dùng cơ chế, khai allowlist riêng cho evidence (không dùng chung `config/media.php`) |
| Giới hạn dung lượng | Pattern `max_size_kb` | Tái dùng pattern, hằng số riêng cho evidence |
| Vùng lưu tạm trước khi "sạch" | Disk `local` (`app/private`), chưa có khái niệm quarantine | Tạo prefix path riêng, không cần disk mới |
| Quét mã độc | Không có gì | Xây mới hoàn toàn — cần chốt provider ở §5.2 |
| Checksum SHA-256 | Không có ở bảng `media` | Cột mới `evidence_files.checksum`, tự tính bằng `hash_file('sha256', ...)` (PHP core, không cần thư viện) |
| Quyền truy cập | `EVIDENCE_CRUD` (Individual), `RESTRICTED_EVIDENCE_VIEW` (Assessor) đã có sẵn trong `PermissionEnum`/`config/permissions.php`, chưa dùng | Dùng thẳng cho Policy mới, không cần thêm permission (đủ cho phạm vi Intake — xem §3.4) |
| Queue chạy nền quét file | `QUEUE_CONNECTION=database` đã cấu hình | Dùng thẳng `ShouldQueue` Job, không cần đổi driver |

## 3. Thiết kế đề xuất

### 3.1 Vị trí module: `Modules/Evidence` mới

Theo đúng tiền lệ đã dùng cho `CompetencyFramework`/`RulesEngine` (mỗi phân hệ độc lập trong sơ đồ blueprint
→ 1 module NWIDART riêng, dù cùng nằm chung 1 "Module" đánh số trong mvp.md). Đặt tên `Modules/Evidence`
(không phải `Modules/Intake`) vì 2 phân hệ kế tiếp (Workflow, Mapping-phía-Evidence) đều thao tác trên cùng
nhóm bảng `evidence_*` này — nối tiếp thêm bảng/cột vào module này ở các đợt sau, thay vì tách 3 module nhỏ
cho cùng 1 nhóm bảng.

### 3.2 4 bảng theo đúng mvp.md, không đổi cấu trúc

**`evidence_sources`** (nguồn gốc):
```
id (uuid, pk)
source_category      (string, enum-string: self_declared|organization_provided|system_generated)
provider_org_id       (uuid, nullable, FK organizations, nullOnDelete)
provider_person_id    (uuid, nullable, FK persons, nullOnDelete)
external_reference_id (string, nullable)
timestamps, softDeletes
```

**`evidences`** (minh chứng logic):
```
id (uuid, pk)
person_id          (uuid, FK persons, cascadeOnDelete)
evidence_source_id (uuid, FK evidence_sources, restrictOnDelete)
title               (string)
evidence_category   (string)
intake_status       (string, default 'received': received|unchecked|format_checked|quarantined|rejected_malware)
received_at         (datetime)
effective_from       (datetime, nullable)
effective_to         (datetime, nullable)
timestamps, softDeletes
index(person_id), index(intake_status)
```

**`evidence_files`** (tệp vật lý — 1 evidence có thể nhiều file):
```
id (uuid, pk)
evidence_id       (uuid, FK evidences, cascadeOnDelete)
original_file_name (string)
storage_disk       (string — 'local' khi quarantine, 's3' khi đã sạch; dùng path prefix riêng, không cần disk driver mới — xem §1.4)
file_path          (string)
mime_type          (string, nullable cho tới khi kiểm tra xong)
file_size_bytes    (unsignedBigInteger)
checksum           (string(64), nullable cho tới khi kiểm tra xong — SHA-256 hex)
timestamps, softDeletes
index(evidence_id), index(checksum)
```

**`evidence_security_scans`** (nhật ký quét — audit trail, nhiều dòng/1 file theo thời gian):
```
id (uuid, pk)
evidence_file_id (uuid, FK evidence_files, cascadeOnDelete)
scan_provider     (string)
scan_result       (string: pending|clean|infected|error)
threat_signature   (string, nullable)
scanned_at         (datetime, nullable)
timestamps
index(evidence_file_id)
```

Không dùng JSON ở bất kỳ cột nào — khớp yêu cầu xuyên suốt dự án.

### 3.3 Luồng xử lý (Quarantine Workflow) — theo đúng mvp.md §3 dòng 1058

1. `POST` upload → tạo `evidence_files` với `storage_disk='local'`, path prefix `evidence-quarantine/`,
   `mime_type`/`checksum` = null, `evidences.intake_status = 'unchecked'`.
2. Job `ScanEvidenceFileJob` (queued) chạy: đọc magic bytes thật qua `finfo`, so khớp allowlist MIME riêng
   cho evidence; tính `checksum = hash_file('sha256', ...)`; gọi scan provider (xem §5.2); ghi 1 dòng vào
   `evidence_security_scans`.
3. Nếu `scan_result = clean` **và** MIME hợp lệ: move file sang path `evidence-verified/` (vẫn disk `local`
   hoặc sang `s3` tuỳ cấu hình), cập nhật `evidence_files.mime_type`/`checksum`,
   `evidences.intake_status = 'format_checked'`.
4. Nếu `infected`: xoá file cứng ngay, `evidences.intake_status = 'rejected_malware'`.
5. Nếu MIME không khớp allowlist (dù scan sạch): `evidences.intake_status = 'rejected_malware'` cũng (dùng
   chung trạng thái từ chối kỹ thuật, không cần thêm enum riêng — mvp.md không tách 2 lý do từ chối).

### 3.4 Quyền — dùng thẳng permission đã provision sẵn, không thêm mới

- `EVIDENCE_CRUD` (`Individual`): tự upload/xem/xoá minh chứng của chính mình (`evidences.person_id` khớp
  `auth()->user()->person->id`).
- `RESTRICTED_EVIDENCE_VIEW` (`Assessor`): xem minh chứng được phân công — **thuộc phạm vi Workflow** (cần
  bảng phân công chấm điểm chưa tồn tại), Intake đợt này chỉ cần đảm bảo Policy không chặn nhầm, chưa cần
  hiện thực đầy đủ luồng phân công.
- Không cấp `create`/`update`/`delete` cho `BusinessAdmin`/`OrgManager` ở phân hệ này — đúng bản chất
  "minh chứng của ai, người đó tự quản" (owner-scoped), khác hẳn CFM/RulesEngine (catalog dùng chung).

### 3.5 Kiến trúc: theo đúng AVSA + CQRS-lite + Laravel Actions

Data class validate upload (`UploadEvidenceFileData`), Action tạo `evidences`/`evidence_files`
(`UploadEvidenceFileAction`), Job riêng cho quét nền (`ScanEvidenceFileJob`, không phải Action vì chạy async
ngoài request-response), Query+Handler cho listing minh chứng theo person, Policy theo owner-scoped ở §3.4.

## 4. Ngoài phạm vi đợt này

- **Nối FK `evidence_mappings.evidence_id` → `evidences.id`** (`Modules/RulesEngine`): xây xong `evidences`
  ở đợt này **chưa vội đổi cột treo đó** — để dành khi Mapping thực sự cần dùng (tránh FK ràng buộc sớm
  trước khi luồng Assessment thật gọi tới), giữ nguyên tinh thần "không phá vỡ cái đã chốt" của
  `docs/phan-he-phien-ban-quy-tac-v1.md`.
- **Phân hệ Workflow Minh chứng** (duyệt/từ chối nghiệp vụ, trao đổi bổ sung) — mvp.md dòng 1066+, phân hệ
  kế tiếp riêng.
- **`organization_id` denormalized trên `evidences`** — chưa thêm (xem §1.5), chỉ thêm nếu có yêu cầu lọc
  báo cáo theo tổ chức ở tầng Intake.
- **Dedup theo `checksum`** (chặn upload trùng file y hệt) — mvp.md không yêu cầu, không tự thêm unique
  constraint.

## 5. Câu hỏi cần bạn chốt trước khi implement

**5.1 Vị trí module:** Xác nhận `Modules/Evidence` (không phải `Modules/Intake` hay gộp vào
`Modules/RulesEngine`)?

**5.2 Quét mã độc ở Phase 0 — đây là quyết định quan trọng nhất:** hiện không có ClamAV/dịch vụ quét nào cài
sẵn trên môi trường. 3 hướng:
- (a) **Tích hợp ClamAV thật** qua `symfony/process` gọi `clamscan` CLI — yêu cầu bạn xác nhận server triển
  khai sẽ cài ClamAV daemon (tôi không thể tự cài phần mềm hệ thống).
- (b) **Dùng API quét 3rd-party** (VD: VirusTotal) — cần API key, có giới hạn rate/chi phí.
- (c) **Phase 0 tạm thời**: Job chỉ làm MIME + checksum thật, ghi `scan_result = 'pending'` (không giả vờ đã
  quét sạch), `intake_status` dừng ở `format_checked` nhưng có cờ riêng đánh dấu "chưa quét mã độc thật" —
  minh bạch về giới hạn thay vì tạo cảm giác an toàn giả. Bổ sung ClamAV thật ở đợt sau khi có hạ tầng.

Tôi khuyến nghị **(c)** cho Phase 0 (giống cách đã chốt `rule_template_code` đóng thay vì free-form
`rule_expression` — ưu tiên không giả vờ có bảo mật khi chưa thật có), nhưng đây là quyết định về rủi ro bảo
mật thật nên cần bạn xác nhận, không tự ý chọn.

**5.3 Disk lưu file sau khi "sạch":** giữ trên `local` (private, cần signed URL để xem — khớp §3 điểm 3 mvp.md
dòng 1064) hay chuyển hẳn sang `s3` nếu đã có cấu hình AWS thật? (`config/filesystems.php` đã có sẵn disk
`s3` nhưng cần biến môi trường `AWS_*` thật để dùng được).

**5.4 `evidence_category`/`source_category`** — mvp.md để dạng string tự do (không phải bảng danh mục riêng
như `job_categories`). Giữ string tự do (đơn giản, đúng MVP) hay chuẩn hoá thành bảng lookup ngay từ đầu?
