# Phân hệ: Mô hình Bối cảnh Tham gia (Participation Context) — v1

## 0. Phạm vi

Đối chiếu yêu cầu tái cấu trúc "Một hồ sơ — Đa bối cảnh" (bỏ `person_type` cứng, thêm `participation_contexts`/`organization_relationships`/`role_assignments`/`target_roles`, gắn bối cảnh vào `twin_snapshots`, siết Policy theo `organization_relationships` Active) với schema và code thật hiện có, trước khi viết migration.

## 1. Phát hiện quan trọng nhất: tiền đề của yêu cầu đã sai

Yêu cầu mở đầu bằng "TUYỆT ĐỐI KHÔNG ĐƯỢC dùng `person_type = INDEPENDENT/EMPLOYEE`". Đã grep toàn bộ codebase: **không có trường `person_type` nào tồn tại, ở bất kỳ đâu.** Thay vào đó `persons.is_independent` (boolean) đã được đồng bộ **động** bởi `Modules/Assessment/app/Services/MembershipSyncService.php` — bật `false` khi tham gia tổ chức (`join()`), bật lại `true` khi rời tổ chức (dòng 120) — tức là hệ thống **đã** áp dụng "một hồ sơ, đa bối cảnh" ở mức boolean-suy-ra-từ-membership, không phải type cứng gán 1 lần lúc đăng ký.

Kết luận: phần "xóa bỏ định danh cứng" không có gì để xóa. Vấn đề thật (nếu có) nằm ở việc bối cảnh hiện tại có đủ chi tiết để phục vụ UI (MH10/MH11) và Policy hay không — không phải ở việc tồn tại 1 field cấm kỵ.

## 2. Đối chiếu 4 bảng đề xuất với schema thật

| Bảng đề xuất | Bảng/cột thật tương đương | Đánh giá |
|---|---|---|
| `participation_contexts` | Không có bảng riêng — bối cảnh suy ra từ `persons.is_independent` + có/không `Membership` đang `Active` | ❌ Gap thật, nhưng **có thể không cần bảng riêng** — xem §3.1 |
| `organization_relationships` | `memberships` (`person_id`, `organization_id`, `role_id`, `position_id`, `effective_from`, `effective_to`, `status`) — đã đúng bản chất 1 bảng quan hệ Person↔Organization theo thời gian | ⚠️ **Trùng lặp lớn** với bảng đã có — không nên tạo bảng song song |
| `role_assignments` | 2 nguồn rời rạc: `appraisal_assignments.role_profile_id` (chỉ tồn tại trong phạm vi 1 đợt chấm điểm, không phải "đang giữ vị trí") và `memberships.position_id` (**chưa từng được ghi** — `MembershipSyncService::join()` không set field này, xác nhận lại từ phiên làm Gap Analysis trước) | ✅ Gap thật — đây chính là lý do `ResolvePersonRoleProfileHandler` (GapAnalysis) phải fallback qua 3 nguồn khác nhau |
| `target_roles` | `campaign_participants.target_position_id` — nhưng chỉ tồn tại **trong phạm vi 1 Campaign**, không dùng lại được ngoài Campaign (VD: "mục tiêu nghề nghiệp" ở MH2 Onboarding chưa có chỗ lưu) | ✅ Gap thật — đã ghi nhận ở `docs/MH/taicautruc.md` §5.B (MH10 Career Pathing, Phase E) |

## 3. Đối chiếu yêu cầu gắn bối cảnh vào `twin_snapshots`

`twin_snapshots` đã có `trigger_event_id` → `twin_update_events` (`event_type`, `source_object_type`, `source_object_id`) — cột `trigger_event` đề xuất **đã tồn tại**, chỉ khác tên. Nhưng đúng là **không có** cách rẻ để biết snapshot được sinh ra tại tổ chức nào/vai trò nào — muốn biết phải join sâu: `twin_snapshot_inputs → appraisal_criterion_results → form → assignment → cycle → organization_id`. Đây là gap thật, khớp với nhu cầu hiển thị "T2 — Tại Tổ chức A" ở MH10/MH11.

**Rủi ro trong đề xuất gốc:** thêm cột thẳng vào `twin_snapshots` là bảng **bất biến** — có guard `booted()` chặn `UPDATE` mọi cột trừ `status` (xem `TwinSnapshot::IMMUTABLE_ATTRIBUTES`). Thêm cột mới không phá guard, nhưng đề xuất gốc cũng tự đưa ra phương án 2 ("hoặc bảng `snapshot_context`") — nên chọn phương án này để tách rời khỏi bảng lõi, an toàn hơn khi rollback/migrate lại.

## 4. Đối chiếu `evidence_permissions` & Policy

- Permission `consent.manage` đã tồn tại trong `PermissionEnum`/`config/permissions.php` (gán cho `Individual`) nhưng **không có bảng backing nào** — chỉ có `campaign_participants.consented_at`/`consent_version`, tức đồng ý **toàn bộ 1 Campaign**, không phải per-evidence/per-snapshot. Gap thật.
- `TwinStateNodePolicy::view()` **đã** đúng tinh thần "chỉ xem theo quan hệ tổ chức đang Active":
  ```php
  if ($user->can(P::TWIN_MANAGE_OWN->value)) {
      $organizationId = $node->person->activeMembership()?->organization_id;
      return $organizationId !== null && $organizationId === $user->organization_id;
  }
  ```
  `activeMembership()` lọc đúng `status = Active`. Phần còn thiếu là nhánh "cá nhân chủ động chia sẻ thêm cho 1 tổ chức khác dù không phải Active Membership" — chính là `evidence_permissions` đề xuất.

## 5. Thiết kế đề xuất (điều chỉnh so với bản gốc)

1. **Không tạo `participation_contexts`.** Giữ nguyên `persons.is_independent` (đã đúng, đã tự động đồng bộ). Nếu cần nhãn hiển thị UI ("Cá nhân độc lập" / "Tại Tổ chức A"), suy ra tại tầng Query từ `is_independent` + `activeMembership()`, không lưu trùng.
2. **Không tạo `organization_relationships`.** Bổ sung trực tiếp vào `memberships` nếu thiếu field (VD: cột `relationship_type` nếu cần phân biệt nhân viên chính thức/thực tập/đào tạo — hiện chưa rõ có cần không, xem câu hỏi §7.1).
3. **`role_assignments`: xây bảng mới**, nhưng trước tiên **sửa gốc rễ**: `MembershipSyncService::join()` phải ghi `position_id` (bug tồn đọng, không phải tính năng mới). Bảng `role_assignments` sẽ là nguồn chính thức thay thế cho việc fallback 3 nguồn hiện tại của `ResolvePersonRoleProfileHandler`.
4. **`target_roles`: xây bảng mới**, tổng quát hóa từ `campaign_participants.target_position_id`, dùng được cả ngoài Campaign (phục vụ MH2 Onboarding + MH10 Career Pathing — đã xác nhận thuộc Phase E ở `taicautruc.md`).
5. **`twin_snapshot_contexts` (đổi tên so với đề xuất `snapshot_context`)**: bảng phụ, 1-1 nullable với `twin_snapshots`, chứa `organization_relationship_id` (FK `memberships`), `role_assignment_id`, `target_role_id`. Không đụng vào `twin_snapshots` gốc — giữ nguyên guard bất biến.
6. **`evidence_permissions`: xây bảng mới**, Person chọn chia sẻ 1 Evidence/Snapshot cụ thể cho 1 Organization cụ thể, có thời hạn. Policy (`TwinStateNodePolicy::view`, `EvidencePolicy::view`) thêm nhánh OR kiểm tra bảng này khi không có Active Membership cùng org.

## 6. Ngoài phạm vi

- Không sửa `TwinSnapshot::IMMUTABLE_ATTRIBUTES` hay guard bất biến hiện có.
- Không hồi tố (backfill) `twin_snapshot_contexts` cho các snapshot cũ đã tồn tại — chỉ áp dụng cho snapshot sinh ra sau khi có bảng mới (dữ liệu cũ hiển thị "Không rõ bối cảnh").
- Không đổi cấu trúc `memberships` liên quan đến Spatie `role_id` (Role/Permission).
- MH10 Career Pathing UI thật (đọc `twin_snapshot_contexts` để hiển thị label) đã được xếp vào **Phase E** ở `taicautruc.md` — doc này chỉ chuẩn bị schema, chưa xây UI.

## 7. Câu hỏi cần chốt trước khi viết migration

1. **`relationship_type` trên `memberships`:** có cần phân biệt "nhân viên chính thức / thực tập / đào tạo / cộng tác viên" ngay bây giờ, hay `role_id` (Spatie Role) hiện tại đã đủ dùng? Nếu chưa có nhu cầu nghiệp vụ cụ thể, đề xuất **không thêm** để tránh field chết.
2. **Thứ tự làm:** vá bug `MembershipSyncService::join()` không ghi `position_id` **trước**, hay làm song song với việc tạo `role_assignments`? (Khuyến nghị: vá trước — đây là bug nền tảng ảnh hưởng cả `ResolvePersonRoleProfileHandler` hiện tại, không phụ thuộc bảng mới.)
3. **`evidence_permissions` có cấp thiết ngay không?** Đây là phần duy nhất trong yêu cầu có tác động Policy thật (mở quyền xem xuyên tổ chức). Nếu không có nhu cầu nghiệp vụ cụ thể đang chờ (VD: một luồng "ứng tuyển sang công ty khác, chia sẻ Twin cho nhà tuyển dụng mới" đã được duyệt ở đâu đó), đề xuất **hoãn cùng Phase E** thay vì làm ngay — tránh mở thêm bề mặt tấn công (ai xem được gì) khi chưa có màn hình nào dùng đến.
4. **`twin_snapshot_contexts` có cần ngay không, hay gộp vào Phase B (đã xong `twin/history`)?** Nếu MH10/MH11 chưa cần hiển thị label bối cảnh ngay, có thể hoãn — `GetTwinHistoryMatrixHandler` hiện tại vẫn chạy đúng mà không cần bảng này.
5. **Phạm vi migration đợt này:** chốt làm **toàn bộ 3 bảng còn lại** (`role_assignments`, `target_roles`, `twin_snapshot_contexts`) hay chỉ bảng nào đang thực sự chặn một tính năng cụ thể sắp làm?

## 8. Đã phê duyệt & triển khai (2026-08-23)

1. `relationship_type` — không thêm (YAGNI).
2. Vá bug `position_id`: `MembershipSyncService::join()`/`upsertMembership()` nay nhận `positionId`; `StoreUserData`/`UpdateUserData` thêm field `position_id` (nullable, `exists:job_positions,id`); `StoreUserAction`/`UpdateUserAction` truyền qua `options`; UI thêm dropdown "Vị trí công việc" (TomSelect, lọc theo tổ chức đang chọn) ở `Modules/User/resources/views/create.blade.php`, `edit.blade.php`, `resources/assets/js/pages/user-form.js`. **Cần `npm run build` để JS có hiệu lực trên trình duyệt** (chưa chạy — chỉ verify qua tinker/render Blade).
3. `evidence_permissions` — hoãn, không code.
4. `twin_snapshot_contexts` — đã tạo (migration `2026_08_24_160000`, model `TwinSnapshotContext`, quan hệ `TwinSnapshot::snapshotContext()`). Chỉ có `organization_relationship_id` (FK `memberships`) — bỏ `role_assignment_id`/`target_role_id` vì 2 bảng đó chưa tồn tại (không tạo cột chờ FK tới bảng chưa có). `RecalculateSnapshotAction` ghi context ngay khi tạo snapshot mới. `GetTwinHistoryMatrixHandler`/`nodes/history.blade.php` (MH11) hiển thị nhãn "Tại {Tổ chức}" / "Cá nhân độc lập" theo đúng yêu cầu — **không backfill dữ liệu cũ**, snapshot có trước ngày này hiển thị không có nhãn.
5. `role_assignments`, `target_roles` — không tạo bảng đợt này, gác đúng theo quyết định.

Đã verify toàn bộ bằng tinker với dữ liệu thật (persist `position_id` qua `join()`, render `create`/`edit` form có dropdown vị trí, tạo/xóa thử `TwinSnapshotContext` và xác nhận `nodes/history.blade.php` hiển thị đúng nhãn, xóa dữ liệu test sau khi verify để không vi phạm quyết định "không backfill").
