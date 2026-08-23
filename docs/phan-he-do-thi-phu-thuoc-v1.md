# Đặc tả Phân hệ Đồ thị phụ thuộc v1 (đề xuất — chưa implement)

> Đối chiếu đoạn *"Phân hệ Đồ thị phụ thuộc (Dependency Graph)"* trong `mvp.md` (dòng 115, mô tả chi tiết ở
> dòng 1576–1699, phân hệ thứ 3/3 của **Module 4: TWE**) với codebase hiện tại. Cùng khuôn mẫu
> `docs/phan-he-danh-gia-v1.md`/`docs/phan-he-snapshot-v1.md`: nêu vấn đề → đối chiếu hạ tầng đã có → thiết
> kế đề xuất → câu hỏi cần chốt. **Chưa có dòng code nào được viết** cho phân hệ này.

## 0. Phạm vi

mvp.md mô tả phân hệ này là "hệ thần kinh trung ương": khi 1 minh chứng bị thu hồi hoặc 1 quy tắc tính điểm
đổi phiên bản, hệ thống phải tìm ra chính xác — không quét toàn bộ CSDL — tập `twin_state_nodes` bị ảnh
hưởng để tính lại. Phân hệ Snapshot (đã xây, `docs/phan-he-snapshot-v1.md`) mới chỉ giải quyết **1/3** bài
toán này: trigger duy nhất hiện có (`AppraisalForm` chuyển `completed`) tự biết chính xác nó ảnh hưởng tới
`(subject_person_id, competency_id)` nào — không cần tra đồ thị. Phạm vi tài liệu này: xác định phần còn
thiếu thật (2 loại trigger kia) và đề xuất hướng lấp — **không nhất thiết phải là đúng nguyên bản thiết kế
"đồ thị + hàng đợi" của mvp.md**.

## 1. Vấn đề cần giải quyết

### 1.1 Kết luận sớm: kịch bản "chu trình lặp" (lý do chính khiến mvp.md cần đồ thị+hàng đợi) hiện **không thể xảy ra** trong dữ liệu thật

mvp.md dòng 1590/1673-1676 dành phần lớn thiết kế (`recalculation_batches`, `recalculation_tasks`,
`iteration_count`, `last_snapshot_hash`, ngưỡng lặp 10 vòng) để xử lý trường hợp `dependency_type =
rollup_child` tạo chu trình (Nút A phụ thuộc Nút B, Nút B phụ thuộc Nút A). Kiểm tra `Competency` (CFM,
`Modules\CompetencyFramework\Models\Competency`): bảng `competencies` **hoàn toàn phẳng** — không có
`parent_id`, không có quan hệ cha-con giữa các năng lực. Tức là loại phụ thuộc duy nhất có khả năng tạo chu
trình (`rollup_child`, "năng lực cha phụ thuộc năng lực con") **không tồn tại trong dữ liệu**. Kết luận: xây
`recalculation_batches`/`recalculation_tasks`/cơ chế hội tụ ở đợt này là xây hạ tầng chống một tình huống
**không thể phát sinh** với schema hiện tại — đúng kiểu "hạ tầng chờ sẵn cho tính năng không tồn tại" đã bị
loại bỏ nhất quán ở mọi phân hệ trước (`ai_mapping_suggestions`, `dependency_links` polymorphic đầy đủ ở đợt
Mapping, event bus đầy đủ ở đợt Snapshot). Đề xuất: **không xây** 2 bảng này ở đợt này (xem §4).

### 1.2 "rule_changed" — trigger không tồn tại vì **hành động gây ra nó chưa tồn tại**, không chỉ thiếu Observer

mvp.md giả định có 1 hành động "THUCHOCVN cập nhật phiên bản quy tắc xử lý" kích hoạt sự kiện. Kiểm tra
`Modules\RulesEngine\Http\Controllers\ScoringRuleVersionController` (routes: `store`, `newVersion`,
`destroy`) — **không có** action `activate`/`publish` nào chuyển 1 `scoring_rule_version` sang trạng thái
`active`. Version tạo ra mặc định `draft` (`StoreScoringRuleVersionAction`), không có đường nào trong
UI/Action layer để kích hoạt nó. Vì vậy đây không đơn thuần là "thiếu Event Listener" như trường hợp Evidence
(§1.3) — **bản thân hành động sinh ra sự kiện còn chưa được xây**. Nằm ngoài phạm vi đợt này hoàn toàn (xem
§4).

### 1.3 "evidence_verified/evidence_expired" — đây là trigger **duy nhất có hành động thật đang chạy**, nhưng chưa ai lắng nghe

Khác với §1.2: `Modules\Evidence\Actions\VerifyEvidenceAction` (đã xây, đã có UI qua
`EvidenceVerificationController`) **thực sự** cho phép chuyển `EvidenceVerification.verification_status`
sang `revoked`/`expired`/`rejected` ngay hôm nay. Kiểm tra: không có Observer/Event nào lắng nghe thay đổi
này để báo cho `Modules\Twin`. Hệ quả thật, đang xảy ra ngay lúc này: nếu 1 Chuyên gia thu hồi minh chứng đã
từng được viện dẫn để tính ra 1 `twin_snapshots` đang `active`, **Bản sao số không hề biết** — vẫn hiển thị
mức năng lực dựa trên minh chứng đã bị thu hồi, vô thời hạn, cho tới khi có 1 phiếu đánh giá mới được chốt
(trigger duy nhất hiện có). Đây là gap thật, khác bản chất với §1.1/§1.2 — xứng đáng có giải pháp ở đợt này.

### 1.4 Có cần bảng `dependency_links` (đồ thị) để lấp §1.3, hay JOIN trực tiếp là đủ?

mvp.md dùng `dependency_links` làm **chỉ mục ngược** (reverse index) để trả lời "minh chứng X ảnh hưởng
`state_node` nào" mà "không cần quét toàn bộ CSDL" (dòng 1668) — hợp lý khi hệ thống có hàng triệu bản ghi.
Với dữ liệu thật hiện tại (Phase 0, quy mô pilot), chuỗi quan hệ đã đủ đầy để trả lời câu hỏi đó bằng JOIN
trực tiếp, không cần bảng chỉ mục riêng:

```
evidences.id
  → evidence_criterion_mappings.evidence_id (đã xây, EVM)
  → appraisal_result_evidences.mapping_id (đã xây, Appraisal)
  → appraisal_criterion_results.id (đã xây)
  → { competency_id, form.assignment.subject_person_id, form.assignment.cycle_id, form.framework_version_id }
```

4 bảng trong chuỗi này đều đã tồn tại thật (khác hẳn tình huống ở đợt Mapping, khi bảng đích còn chưa được
xây và phải dùng cột "treo"). Đề xuất: **không xây `dependency_links`** ở đợt này — dùng thẳng JOIN qua chuỗi
trên mỗi khi cần trả lời "minh chứng này ảnh hưởng ai". Chuyển sang bảng chỉ mục riêng (đúng thiết kế
mvp.md) khi JOIN trực tiếp thật sự chậm ở quy mô lớn hơn — không phải trước đó (xem §4, câu hỏi §5.1).

### 1.5 ULID/UUID v7 (mvp.md Mục 4) — đã tự động đúng chuẩn, KHÔNG cần hiệu chỉnh gì

mvp.md dành hẳn 1 mục dài khuyến nghị đổi khóa chính từ UUID v4 sang ULID/UUID v7 vì lý do hiệu năng
(index fragmentation, JOIN trên chuỗi 36 ký tự, tính cục bộ theo thời gian) — nhấn mạnh đặc biệt cho các bảng
lõi của phân hệ này. Kiểm tra trực tiếp: `HasUuids::newUniqueId()` trong Laravel **13.26.1** (phiên bản dự án
đang dùng) gọi thẳng `Str::uuid7()`, không phải `Str::uuid()`/`Str::orderedUuid()` cũ. Xác nhận bằng ID thật
đã sinh ra trong DB (`01a02c90-4ab6-7297-...` — ký tự thứ 15 là `7`, đúng version nibble của UUID v7 theo
RFC 9562). Vì **mọi model trong toàn bộ dự án** (không riêng Twin) đều dùng trait `HasUuids` chuẩn của
Laravel, khuyến nghị "Mục 4" của mvp.md **đã được thỏa mãn tự động từ trước, trên toàn hệ thống**, không cần
sửa bất kỳ dòng code nào. Ghi nhận rõ ở đây để không ai vô tình "sửa lại" một thứ đã đúng.

## 2. Đối chiếu bảng mvp.md ↔ hạ tầng đã có

| Bảng/khái niệm mvp.md | Trạng thái | Kết luận |
|---|---|---|
| `dependency_links` | Chưa có | Đề xuất **không xây** — JOIN trực tiếp đủ dùng ở quy mô hiện tại (§1.4) |
| `recalculation_batches`/`recalculation_tasks` | Chưa có | Đề xuất **không xây** — kịch bản chu trình lặp không thể xảy ra (§1.1) |
| Trigger `evidence_verified`/`evidence_expired` | Hành động thật đã có (`VerifyEvidenceAction`), chưa ai lắng nghe | **Gap thật cần lấp** — đề xuất ở §3 |
| Trigger `assessment_completed` | Đã xây (đổi tên `appraisal_form_completed`, xem `docs/phan-he-snapshot-v1.md`) | Không cần làm lại |
| Trigger `rule_changed` | Hành động sinh ra nó (activate rule version) còn chưa tồn tại | Ngoài phạm vi (§1.2) |
| ULID/UUID v7 (Mục 4) | Đã tự động đúng chuẩn qua Laravel 13 | Không cần làm gì (§1.5) |

## 3. Thiết kế đề xuất

### 3.1 Không tạo module/bảng mới — mở rộng trực tiếp `VerifyEvidenceAction` (Evidence) gọi sang `Modules\Twin`

Đúng khuôn mẫu đã chốt và đã implement ở phân hệ Snapshot (`docs/phan-he-snapshot-v1.md` §3.5 — "Trigger hook
trực tiếp, không qua Event bus" — quyết định đã được xác nhận: *"YAGNI... chỉ có đúng 1 điểm phát và 1 điểm
nhận... chuyển sang Event bus thật khi có ≥ 2 nguồn trigger"*): giờ đã có nguồn trigger thứ 2
(evidence revoked/expired) — nhưng vẫn hook trực tiếp, KHÔNG dựng Event bus, vì vẫn chỉ có 1 consumer
(`Modules\Twin`) cho cả 2 nguồn.

### 3.2 Luồng cụ thể — `HandleEvidenceRevocationAction` (Twin), gọi từ `VerifyEvidenceAction` (Evidence)

```
VerifyEvidenceAction::handle()
  → sau khi cập nhật verification_status
  → nếu status mới thuộc {revoked, expired} VÀ status cũ KHÔNG thuộc {revoked, expired}
      (tránh tính lại khi 1 minh chứng vốn đã revoked bị verify lại với cùng trạng thái)
  → gọi app(HandleEvidenceRevocationAction::class)->handle($evidence)
```

```
Modules\Twin\Actions\HandleEvidenceRevocationAction::handle(Evidence $evidence): Collection
  1. Tìm các appraisal_criterion_results đã viện dẫn minh chứng này (qua chuỗi JOIN ở §1.4),
     CHỈ TÍNH các dòng thuộc form đã `completed` (đúng quy tắc đã dùng ở RecalculateSnapshotAction).
  2. Với mỗi (subject_person_id, competency_id, cycle_id, framework_version_id) duy nhất tìm được,
     gọi lại app(RecalculateSnapshotAction::class)->handle(...) — TÁI SỬ DỤNG nguyên vẹn Action đã có,
     không viết lại logic tính toán/hash/chống ghi rác.
  3. RecalculateSnapshotAction tự động phát hiện: minh chứng bị revoked → EvidenceCriterionMapping tương
     ứng vẫn `confirmed` (không tự đổi trạng thái, đúng §4 `docs/phan-he-anh-xa-v1.md`) NHƯNG dòng
     assessor_notes/is_insufficient_data trong appraisal_criterion_results KHÔNG tự đổi theo — nghĩa là
     numeric_score đầu vào để tính lại VẪN GIỮ NGUYÊN giá trị cũ. Xem vấn đề cần chốt ở §3.3.
```

### 3.3 Vấn đề cần làm rõ: revoked evidence có tự động hạ `is_insufficient_data` không?

Đây là điểm chưa nhất quán nếu chỉ "gọi lại RecalculateSnapshotAction" một cách máy móc: bản thân
`appraisal_criterion_results.numeric_score`/`confidence_level` là do người chấm nhập tay, KHÔNG tự động thay
đổi chỉ vì minh chứng viện dẫn bị thu hồi sau đó — nên **gọi lại RecalculateSnapshotAction sẽ tính ra ĐÚNG
snapshot_hash CŨ** (vì input không đổi) và **tự bỏ qua, không tạo bản ghi mới** (đúng cơ chế chống ghi rác đã
xây) — tức là về mặt kỹ thuật, hook này sẽ *chạy nhưng không có tác dụng* với thiết kế Action hiện tại.

Để việc thu hồi minh chứng thực sự phản ánh vào Bản sao số, cần 1 trong 2 hướng — **cần bạn chốt ở §5**:

- **(a) Đánh dấu lại chính `appraisal_criterion_results` bị ảnh hưởng** — khi minh chứng bị revoked,
  tự động set `is_insufficient_data = true` cho các dòng đã viện dẫn nó (nếu đó là minh chứng viện dẫn DUY
  NHẤT của dòng đó), rồi mới gọi `RecalculateSnapshotAction`. Đây là thay đổi dữ liệu tự động vào 1 bảng vốn
  do con người nhập tay — cần cân nhắc có nên "âm thầm" sửa hay phải tạo thông báo cho người chấm biết điểm
  của họ vừa bị hệ thống điều chỉnh.
- **(b) Chỉ gắn cờ cảnh báo, không tự sửa điểm** — thêm 1 cột "cảnh báo" trên `twin_snapshots` (hoặc 1 bảng
  cảnh báo riêng) đánh dấu "snapshot này có input dựa trên minh chứng đã bị thu hồi — cần chuyên gia xem
  lại", hiển thị badge cảnh báo ở màn hình Bản sao số, nhưng không tự tính lại điểm cho tới khi có phiếu
  đánh giá mới. An toàn hơn (không tự ý sửa điểm người khác chấm) nhưng không "tự động hoá" hoàn toàn như
  tinh thần mvp.md.

## 4. Ngoài phạm vi đợt này

- **`dependency_links`** (bảng chỉ mục đồ thị đầy đủ, đa hình 5 loại nguồn) — JOIN trực tiếp đủ dùng ở quy
  mô hiện tại (§1.4). Cân nhắc lại khi có bằng chứng JOIN chậm thật ở dữ liệu quy mô lớn.
- **`recalculation_batches`/`recalculation_tasks`** (hàng đợi, đếm vòng lặp, phát hiện hội tụ) — kịch bản
  chu trình lặp không thể xảy ra vì `competencies` không có quan hệ cha-con (§1.1). Xây lại khi CFM có nhu
  cầu thật về năng lực phức hợp (rollup từ nhiều năng lực con).
- **Trigger `rule_changed`** — hành động "activate 1 scoring_rule_version" chưa tồn tại trong
  `Modules\RulesEngine`, phải xây action đó trước (§1.2).
- **`dependency_type = rollup_child`** — không áp dụng, không có phân cấp năng lực trong schema hiện tại.
- **ULID/UUID v7** — đã xong tự động, không có việc gì để làm (§1.5).

## 5. Câu hỏi cần bạn chốt trước khi implement

1. **Không xây `dependency_links`/`recalculation_batches`/`recalculation_tasks`, chỉ hook trực tiếp 1 trigger
   mới (evidence revoked/expired) vào `RecalculateSnapshotAction` có sẵn (§1.1, §1.4, §3.1)** — xác nhận
   hướng tối giản này thay vì xây đúng nguyên bản "đồ thị + hàng đợi" của mvp.md?
2. **Cách phản ánh việc thu hồi minh chứng vào điểm đã chấm (§3.3)** — chọn phương án (a) tự động đặt
   `is_insufficient_data = true` cho dòng bị ảnh hưởng, hay (b) chỉ gắn cờ cảnh báo trên snapshot, không tự
   sửa điểm?
3. **Điều kiện trigger — chỉ `revoked`/`expired`, hay gồm cả `rejected`?** (`EvidenceVerificationStatus` có
   4 giá trị "xấu": `rejected`, `revoked`, `expired`, và `partially_verified` không tính — cần xác nhận
   `rejected` có nên kích hoạt tính lại không, vì về logic 1 minh chứng "rejected" nghĩa là chưa từng được
   công nhận, khác với "revoked" là đã công nhận rồi mới rút lại).
