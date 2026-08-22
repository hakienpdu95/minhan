# Đặc tả Phân hệ Workflow Minh chứng v1 (evidence_verifications/evidence_state_transitions/evidence_clarification_requests/evidence_clarification_replies)

> Đối chiếu đoạn "Phân hệ Workflow Minh chứng (Evidence Verification & Workflow)" trong `mvp.md` (dòng
> 1067–1185, phân hệ thứ 2 của **Module 3: EVM**) với codebase hiện tại. Nối tiếp
> `docs/phan-he-thu-thap-v1.md` (đã build xong `Modules/Evidence`: `evidence_sources/evidences/
> evidence_files/evidence_security_scans`, form upload multi-file + FilePond, danh sách minh chứng có
> checksum/trạng thái trực quan). Chưa implement — dừng ở phân tích + đề xuất.

## 0. Phạm vi

Đúng nghĩa mvp.md dòng 1069: Intake trả lời "file có an toàn không", Workflow trả lời **"minh chứng có thật
không, ai xác nhận, còn hạn không, có cần bổ sung không"**. 4 bảng theo mvp.md: `evidence_verifications`
(hồ sơ kết quả xác minh hiện hành), `evidence_state_transitions` (nhật ký chuyển trạng thái, append-only),
`evidence_clarification_requests` + `evidence_clarification_replies` (luồng trao đổi 2 chiều Chuyên gia ↔
Cá nhân, kiểu mini-ticket).

**Không bao gồm**: Đồ thị phụ thuộc/tính toán lại T_n (mvp.md tự nhận là phân hệ riêng, dòng 1178 chỉ nói
"kích hoạt tính toán lại", không định nghĩa schema ở đây — đã xác nhận tương tự ở
`docs/phan-he-phien-ban-quy-tac-v1.md`); Phân hệ Ánh xạ (Mapping — nối evidence với criteria, phân hệ kế
tiếp trong mvp.md); cơ chế "phân công" (assignment) Assessor↔Evidence cụ thể (xem §1.4 — mvp.md cũng không
định nghĩa bảng này ở đây).

## 1. Vấn đề cần giải quyết

### 1.1 Hoàn toàn chưa có hạ tầng — xác nhận cụ thể

Grep toàn bộ `render_migration_file.json` + `Modules/Evidence/database/migrations/`: **0/4 bảng** tồn tại.
`Evidence` model hiện tại chỉ có `intake_status` (kỹ thuật: `received/unchecked/format_checked/quarantined/
rejected_malware`) — đúng như mvp.md dòng 1077 cảnh báo trước: **chưa có khái niệm trạng thái nghiệp vụ**
tách biệt (`pending/verified/rejected/revoked`...). Một minh chứng `format_checked` (file sạch) hiện đang bị
hiểu lầm là "xong" trên UI danh sách — thực ra mới chỉ qua được cửa kỹ thuật.

### 1.2 Có sẵn package generic approval — nhưng KHÔNG phù hợp, không dùng

Phát hiện quan trọng: `composer.json` đã cài **`ringlesoft/laravel-process-approval` (^1.1)**, migration đã
publish vào `database/migrations/vendor/` (4 bảng: `process_approval_flows`, `process_approval_flow_steps`,
`process_approval_statuses`, `process_approvals`), có `config/process_approval.php` cấu hình đầy đủ. Đây là
hệ thống multi-step approval polymorphic (`approvable_type`/`approvable_id`) tổng quát, gắn được vào bất kỳ
model nào.

**Nhưng đang không được dùng ở bất kỳ đâu trong codebase** (grep `HasApproval`/`Approvable`/
`LaravelProcessApproval` trong `app/`, `Modules/` → 0 kết quả) — chỉ là hạ tầng có sẵn, chưa gắn vào model
nào. Đối chiếu với yêu cầu của Workflow phân hệ này:

| Yêu cầu mvp.md | `ringlesoft/laravel-process-approval` | Đánh giá |
|---|---|---|
| Không dùng JSON | `process_approval_statuses.steps` là cột **JSON** | Vi phạm trực tiếp nguyên tắc xuyên suốt dự án (đã giữ nghiêm ở CFM/RulesEngine/Evidence Intake) |
| `verifier_person_id` → `persons.id` (tách bạch định danh nội bộ) | `process_approvals.user_id` → `users.id` | Sai lớp — phá vỡ nguyên tắc pseudonymization của Module 1 IAM |
| 5 trạng thái nghiệp vụ cụ thể (`pending/verified/partially_verified/rejected/revoked`) + `expiry_date` | `ApprovalStatusEnum` chỉ có trạng thái chung chung (created/pending/approved/rejected...), không có "partially_verified", không có khái niệm hết hạn | Thiếu, phải tự mở rộng ngoài package mới đủ |
| Luồng trao đổi 2 chiều (clarification request/reply, EV-06) | Không có khái niệm tương đương | Hoàn toàn không hỗ trợ |

**Kết luận**: không dùng package này cho lõi nghiệp vụ Workflow — build 4 bảng riêng đúng theo mvp.md, nhất
quán với toàn bộ các phân hệ đã xây (không JSON, FK tới `persons`, trạng thái domain-specific). Package vẫn
nằm im trong `composer.json`/`vendor/`, không cần gỡ, có thể để dành cho pha khác (không thuộc phạm vi đợt
này để quyết định gỡ hay giữ).

### 1.3 Quyền hành động "xác minh" — chưa có, chỉ có quyền xem và quyền yêu cầu bổ sung

`PermissionEnum` hiện có sẵn `RESTRICTED_EVIDENCE_VIEW` ("Xem minh chứng được phân công — giới hạn") và
`CLARIFICATION_REQUEST` ("Gửi yêu cầu làm rõ minh chứng") — cả hai đã gán cho role `Assessor`
(`config/permissions.php:35-39`). Nhưng **không có quyền nào cho hành động "duyệt/từ chối/thu hồi xác
minh"** (tạo/sửa `evidence_verifications`, ghi `evidence_state_transitions`) — `RESTRICTED_EVIDENCE_VIEW`
chỉ là quyền đọc. Cần quyết định: thêm permission mới (VD `evidence.verify`) hay tái dùng permission đã có
theo hướng mở rộng ý nghĩa? (xem §5.2)

### 1.4 "Phân công" (assignment) Assessor ↔ Evidence — chưa có bảng, và mvp.md cũng không định nghĩa ở đây

Nhãn permission `RESTRICTED_EVIDENCE_VIEW` gợi ý "được phân công" nhưng không có bảng `evidence_assignments`
nào trong codebase, và **mvp.md ở đúng đoạn Workflow này cũng không đề xuất bảng đó** — 4 bảng mvp.md đưa ra
không có khái niệm assignment, `verifier_person_id` chỉ được set khi ai đó THỰC SỰ hành động (tạo record ở
Bảng 1), không phải một hàng đợi phân công trước. Giữ đúng theo mvp.md — không tự thêm bảng assignment ngoài
đặc tả (xem thêm hệ quả ở §4).

### 1.5 `EvidencePolicy::view()` hiện đang cho Assessor xem MỌI minh chứng — giới hạn có sẵn, không phải bug mới

`Modules/Evidence/app/Policies/EvidencePolicy.php:18-23`: bất kỳ user nào có `RESTRICTED_EVIDENCE_VIEW` xem
được TẤT CẢ minh chứng (không lọc theo "được phân công" vì chưa có cơ chế đó — xem §1.4). Đây là giới hạn đã
tồn tại từ đợt Intake, không phát sinh mới ở đây, và mvp.md ở đúng phân hệ Workflow cũng không yêu cầu sửa —
ghi nhận để không lặp lại nhầm lẫn sau này, không tự ý "vá" ngoài phạm vi được giao.

## 2. Đối chiếu & ánh xạ vào hạ tầng đã có

| Khái niệm mvp.md | Hạ tầng đã có | Việc cần làm |
|---|---|---|
| `evidence_verifications.evidence_id` → `evidences.id` | Bảng `evidences` đã tồn tại (`Modules/Evidence`) | Dùng thẳng |
| `verifier_person_id`/`requester_id`/`sender_id` → `persons.id` | Bảng `persons` đã tồn tại, `MembershipSyncService::ensurePerson()` đã có tiền lệ tái dùng (Evidence Intake đã dùng) | Dùng thẳng; Assessor cũng cần `Person` khi hành động lần đầu — gọi `ensurePerson()` giống Intake |
| Khóa chính UUIDv7 | Generator mặc định `uuid('id')->primary()` | Dùng thẳng, không cần quyết định lại |
| `transitioned_by` → `users.id` | Bảng `users` | Dùng thẳng — đây là FK duy nhất trỏ `users` thay vì `persons` trong cả 4 bảng, đúng ý mvp.md (ai — tài khoản đăng nhập — thao tác, khác `verifier_person_id` là vai trò nghiệp vụ) |
| `attached_evidence_file_id` → `evidence_files.id` | Bảng `evidence_files` đã tồn tại | Dùng thẳng, nhưng **cần mở rộng Action** — xem §1.4 mvp.md yêu cầu "cá nhân upload file bổ sung" ngay trong luồng trả lời, trong khi `UploadEvidenceFileAction` hiện tại chỉ hỗ trợ tạo **Evidence mới kèm file**, chưa hỗ trợ "thêm file vào Evidence đã tồn tại" (xem §3.4) |
| Quyền `Assessor` xác minh | `RESTRICTED_EVIDENCE_VIEW` (view), `CLARIFICATION_REQUEST` (yêu cầu bổ sung) đã có | Thiếu quyền ghi cho hành động verify/reject/revoke — xem §5.2 |
| Job quét hạn (`expiry_date`) | Tiền lệ `Modules\Assessment\Jobs\AutoSuspendExpiredMembershipsJob` (chạy daily 01:00, tương tự bài toán) | Theo đúng pattern này cho `evidence_verifications` hết hạn — xem §3.5 |

## 3. Thiết kế đề xuất

### 3.1 Vị trí: mở rộng `Modules/Evidence` (không tách module mới)

Đúng tiền lệ đã chốt ở `docs/phan-he-thu-thap-v1.md` §3.1: Intake/Workflow/Mapping đều thao tác trên cùng
domain `Evidence`, không tách 3 module nhỏ cho cùng 1 nhóm bảng.

### 3.2 4 bảng theo đúng mvp.md

**`evidence_verifications`** (hồ sơ hiện hành — 1 dòng/1 evidence, `unique(evidence_id)`):
```
id (uuid, pk)
evidence_id          (uuid, FK evidences, cascadeOnDelete, unique)
verifier_person_id    (uuid, nullable, FK persons, nullOnDelete)
verification_method   (string 20: manual_review|system_auto|ai_assisted)
verification_status   (string 20, default 'pending': pending|verified|partially_verified|rejected|revoked)
verified_at            (dateTime, nullable)
expiry_date            (date, nullable)
internal_notes         (text, nullable)
timestamps, softDeletes
index(evidence_id), index(verification_status)
```

**`evidence_state_transitions`** (nhật ký, append-only, KHÔNG softDeletes — đúng nguyên tắc §3 điểm 2 mvp.md):
```
id (uuid, pk)
evidence_id       (uuid, FK evidences, cascadeOnDelete)
from_status        (string 20, nullable — dòng đầu tiên không có "từ" trạng thái nào)
to_status           (string 20)
transitioned_by      (uuid, FK users, nullOnDelete)
transition_reason    (string 255, nullable — bắt buộc ở tầng validation khi to_status = rejected|revoked, không ở DB)
transitioned_at       (dateTime)
timestamps
index(evidence_id)
```

**`evidence_clarification_requests`**:
```
id (uuid, pk)
evidence_id     (uuid, FK evidences, cascadeOnDelete)
requester_id     (uuid, FK persons, cascadeOnDelete)
request_type      (string 30: missing_file|unreadable|need_more_context)
title              (string 255)
status              (string 20, default 'open': open|answered|resolved|closed)
due_date             (dateTime, nullable)
timestamps, softDeletes
index(evidence_id), index(status)
```

**`evidence_clarification_replies`**:
```
id (uuid, pk)
request_id                  (uuid, FK evidence_clarification_requests, cascadeOnDelete)
sender_id                    (uuid, FK persons, cascadeOnDelete)
content                       (text)
attached_evidence_file_id      (uuid, nullable, FK evidence_files, nullOnDelete)
sent_at                         (dateTime)
timestamps
index(request_id)
```

Không dùng JSON ở bất kỳ cột nào — khớp nguyên tắc xuyên suốt dự án, và khác hẳn cách
`ringlesoft/laravel-process-approval` làm (xem §1.2).

### 3.3 Luồng nghiệp vụ chính

1. Evidence đạt `intake_status = format_checked` (Intake xong) → tự động tạo 1 dòng
   `evidence_verifications` với `verification_status = pending` (qua Observer trên `Evidence` model, lắng
   nghe khi `intake_status` đổi thành `format_checked`) → đồng thời ghi 1 dòng
   `evidence_state_transitions` (`from_status = null, to_status = pending`).
2. Assessor xem, quyết định:
   - **Duyệt** → `StoreEvidenceVerificationAction`: update `evidence_verifications`
     (`verification_status = verified`, `verified_at = now()`, `expiry_date` nếu có), ghi
     `evidence_state_transitions` mới (`from = pending, to = verified`).
   - **Từ chối/Thu hồi** → tương tự, bắt buộc `transition_reason`.
   - **Yêu cầu bổ sung** → `StoreClarificationRequestAction`: tạo `evidence_clarification_requests`
     (`status = open`), KHÔNG đổi `verification_status` (vẫn `pending` — đúng §3 điểm 3 mvp.md: 2 luồng độc
     lập).
3. Cá nhân trả lời qua `evidence_clarification_replies` (có thể đính kèm file mới — xem §3.4). Assessor đóng
   request (`status = resolved`) rồi mới quyết định lại ở bước 2.

### 3.4 Mở rộng bắt buộc: cho phép thêm file vào Evidence đã tồn tại

`UploadEvidenceFileAction::handle(Person $person, UploadEvidenceFileData $data): Evidence` hiện tại LUÔN tạo
`Evidence` mới. Cần thêm 1 Action riêng (`AttachEvidenceFileAction::handle(Evidence $evidence, UploadedFile
$file): EvidenceFile`) tái dùng logic lưu quarantine + dispatch `ScanEvidenceFileJob` (đã có), nhưng gắn vào
`evidence_id` có sẵn thay vì tạo evidence mới — dùng khi cá nhân trả lời `evidence_clarification_replies`
kèm file bổ sung.

### 3.5 Job quét hạn `expiry_date`

Theo đúng pattern `AutoSuspendExpiredMembershipsJob` (`Modules/Assessment/app/Jobs/`, chạy daily 01:00):
thêm `Modules\Evidence\Jobs\ExpireEvidenceVerificationsJob` — quét `evidence_verifications` có
`verification_status = verified` và `expiry_date < today()`, chuyển sang trạng thái hết hạn, ghi
`evidence_state_transitions` tương ứng. **Lưu ý**: mvp.md liệt kê trạng thái workflow gồm cả "hết hiệu lực"
(dòng 1080: `hết hiệu lực`/`expired`) nhưng bảng `evidence_verifications` (dòng 1112) không liệt kê
`expired` trong enum `verification_status` 5 giá trị — đây là điểm chưa nhất quán trong chính mvp.md, cần
bạn chốt ở §5.5.

## 4. Ngoài phạm vi đợt này

- **Đồ thị phụ thuộc / tính toán lại T_n** — phân hệ riêng, mvp.md tự xác nhận (dòng 1178).
- **Phân hệ Ánh xạ (Mapping)** — nối `evidences` với `criteria`, phân hệ kế tiếp.
- **Bảng "phân công" (assignment) Assessor↔Evidence** — mvp.md không đề xuất ở đây; nếu cần lọc
  "minh chứng được phân công cho tôi" đúng nghĩa đen (khác với "mọi minh chứng" như hiện tại), đó là một
  quyết định bổ sung ngoài 4 bảng đã đặc tả, cần bàn riêng khi thực sự cần.
- **UI danh sách hàng chờ xác minh cho Assessor** (kanban/queue) — đợt này chỉ xây schema + Action, UI có
  thể làm tối giản (list + nút hành động) trước, làm đẹp sau.

## 5. Câu hỏi cần bạn chốt trước khi implement

**5.1 Xác nhận KHÔNG dùng `ringlesoft/laravel-process-approval`** cho lõi nghiệp vụ (lý do đã nêu ở §1.2:
JSON, sai lớp person/user, thiếu trạng thái domain-specific) — xây 4 bảng riêng theo đúng mvp.md?

**5.2 Permission cho hành động xác minh**: hiện chưa có quyền ghi (`verified`/`rejected`/`revoked`) cho
role nào. Đề xuất thêm permission mới `evidence.verify` ("Xác minh/thẩm định minh chứng"), gán cho
`Assessor` — đồng ý hướng này, hay có ý khác (VD tái dùng `ASSESSMENT_EXECUTE` đã có sẵn thay vì thêm
permission mới)?

**5.3 Tự động khởi tạo `evidence_verifications` khi Intake xong** (qua Observer, §3.3 bước 1) — đồng ý, hay
để Assessor chủ động "nhận" minh chứng vào hàng chờ xác minh (cần thêm 1 hành động thủ công)?

**5.4 `AttachEvidenceFileAction`** (§3.4) — làm luôn trong đợt build Workflow này (vì
`evidence_clarification_replies.attached_evidence_file_id` cần nó để hoạt động đầy đủ), hay tạm để
`attached_evidence_file_id` luôn `null` ở phiên bản đầu (chỉ trao đổi text, bổ sung file sau)?

**5.5 Trạng thái `expired`**: mvp.md không nhất quán giữa dòng 1080 (liệt kê `hết hiệu lực` trong vòng đời)
và dòng 1112 (enum `verification_status` không có `expired`). Đề xuất: thêm `expired` vào enum
`verification_status` (6 giá trị thay vì 5) để `ExpireEvidenceVerificationsJob` (§3.5) có nơi ghi kết quả —
đồng ý bổ sung, hay xử lý khác (VD dùng `revoked` chung cho cả 2 trường hợp)?
