# Nối Bản sao số với hồ sơ lao động (B8)

Trạng thái 31/12/2026: đã làm phần gộp, hoàn tác, gắn tài khoản và đọc theo nhóm dòng (`PersonMerger`, `AccountLinker`, `Person::groupOf`). Chưa có màn hình gộp tay. Menu Giai đoạn 2 vẫn ẩn.

## Hiện trạng

```
                 persons
          person_id │ person_id
        ┌───────────┴───────────┐
labor_profiles            twin_state_nodes (người + bộ chuẩn)
một dòng mỗi kỳ                 └─ twin_snapshots (T0…Tn)
```

- Hai bên **cùng khóa `person_id`**, không có liên kết trực tiếp và không đọc dữ liệu của nhau. Hai bảng `twin_*` chưa có khóa ngoại tới `persons`.
- CSDL hiện có 1 người có Bản sao số, 461 người có hồ sơ lao động, **không ai có cả hai**.

Ba lý do chưa nối được trong thực tế:

1. **Một người có thể thành hai dòng `persons`.** Phiếu giấy tìm theo số định danh rồi tạo người không có tài khoản; tài khoản mới thì `ensurePerson` tạo người khác theo `user_id`.
   Người được điều tra trước, lập tài khoản sau sẽ có hai dòng. Chưa có cách ghép.
2. **Người không có tài khoản không có đường vào Bản sao số**, vì chỉ chủ tài khoản nộp được minh chứng của mình.
3. **Đồng ý hiện chỉ cho mục đích thống kê lao động** (`labor_statistics`), không gồm hồ sơ năng lực.

## Nguyên tắc

- `person_id` là cầu nối duy nhất. Không thêm khóa giữa `labor_profiles` và `twin_*`, không chép dữ liệu qua lại, không dời dữ liệu đã khóa.
- Dòng phụ trỏ về dòng chính bằng `persons.merged_into_person_id`. Sổ cái `person_merges` giữ ai gộp, căn cứ, lý do và cho phép hoàn tác.
- Bản sao số không ghi ngược vào hồ sơ lao động, không đi vào số thống kê.
- Quyền xem hồ sơ lao động không kéo theo quyền xem Bản sao số, và ngược lại.

## Chặn trùng từ gốc

1. Cán bộ có quyền nhập số định danh đã đối chiếu giấy tờ khi tạo tài khoản. Tra `person_identifiers.value_hash`: có người thì gắn `user_id` vào đúng dòng đó.
2. Tài khoản đã lỡ có dòng `persons` riêng thì đi qua luồng gộp, dòng giữ số định danh là dòng chính.
3. Dòng chính đã có tài khoản khác thì từ chối.
4. Người dùng **không tự nối** bằng cách gõ số định danh: ai biết số của người khác cũng xem được hồ sơ của họ.

## Luật gộp

- Dòng chính là dòng giữ số định danh. Hai dòng có hai số khác nhau thì từ chối: đó là hai người. Hai dòng đều không có số thì người gộp tự chọn.
- Khóa cả hai dòng, theo thứ tự `id`, trong một giao dịch. Con của dòng phụ được trỏ thẳng về dòng chính (`A→B→C` thành `A→C`).
- `user_id`: đặt trống ở dòng phụ **trước**, rồi mới ghi vào dòng chính, nên không đụng khóa duy nhất. Cả hai cùng có tài khoản thì từ chối.
- Tư cách thành viên đang hiệu lực đi theo tài khoản. Cả hai cùng đang thuộc một tổ chức thì từ chối.
- Dòng phụ còn phiếu đánh giá chưa xong hoặc minh chứng chờ xác minh thì từ chối, xử lý xong rồi gộp.
- Hoàn tác: trả `user_id`, tư cách thành viên và các dòng con theo `moved_refs`, ghi `unmerged_at`. Từ chối và nêu lý do nếu dòng chính đã bị gộp tiếp, tài khoản đã đổi, hoặc tư cách thành viên đã thay đổi. Sổ cái không xóa.

| Xung đột | Xử lý |
|---|---|
| Cùng có hồ sơ, kỳ **đang nhập** | Từ chối gộp. Cán bộ xóa một hồ sơ trước, hệ thống không tự chọn |
| Cùng có hồ sơ, kỳ **chờ duyệt** | Từ chối gộp. Trả kỳ về, xử lý như trên |
| Cùng có hồ sơ, kỳ **đã chốt** | Cho gộp, giữ nguyên hai hồ sơ và số đã đóng băng. Sổ cái ghi mã kỳ bị trùng để làm bản đính chính (C6). Truy vấn mới chỉ lấy một hồ sơ: ưu tiên của dòng chính |
| Chỉ dòng phụ có hồ sơ trong kỳ | Tính hồ sơ đó cho dòng chính |
| Cùng có Bản sao số, **khác** bộ chuẩn | Đọc gộp |
| Cùng có Bản sao số, **cùng** bộ chuẩn | Chuỗi của dòng chính là chuỗi chính thức. Chuỗi của dòng phụ chỉ để xem lịch sử, không trộn điểm |

## Chống đếm trùng

- Danh sách, tìm kiếm **người**: chỉ lấy `merged_into_person_id IS NULL`.
- Đếm trên **hồ sơ, Bản sao số**: quy về dòng chính bằng `COALESCE(merged_into_person_id, id)`. Không lọc `IS NULL` ở đây: người chỉ có hồ sơ ở dòng phụ sẽ biến mất khỏi số liệu.
- Mỗi người mỗi kỳ một hồ sơ. Lối ghi, nạp file và chép kỳ trước kiểm tra trên cả nhóm dòng đã gộp.

## Đồng ý

- Mục đích tách riêng: `labor_statistics`, `competency_twin`, `recruitment_matching`. Cột `consents.purpose` đã có, chỉ thêm giá trị.
- Gộp **không đụng** vào bảng đồng ý. Dữ liệu ở dòng nào xét đồng ý của chính dòng đó, đúng mục đích đó. Không có đường nào từ thống kê sang Bản sao số.
- Rút đồng ý thì rút trên cả nhóm dòng đã gộp, cùng tổ chức, cùng mục đích. Trang "Đồng ý của tôi" hiện đủ các phiếu của nhóm.
- Người được gắn tài khoản vẫn ghi được phiếu giấy. 
- Xóa danh tính chỉ chạy khi cả nhóm đã rút hết.

## Người không có tài khoản

- Chính sách thí điểm: chưa nhận minh chứng của người không có tài khoản, chưa làm giấy ủy quyền.
- Lõi không khóa cứng: `evidences`, `appraisal_assignments`, `twin_state_nodes` đều neo vào `person_id` và CSDL không đòi `user_id`. Thêm `evidences.submitted_by` để tách người nộp khỏi
  chủ minh chứng (`evidences.person_id`). Cho phép ai nộp là thiết lập theo tổ chức (`organization_settings`, khóa `evidence.submission_policy`: `owner` hoặc `staff`), mặc định chỉ chính chủ. Người nộp không được tự xác minh.

## Không chọn

- Thêm `labor_profile_id` vào Bản sao số: hồ sơ theo kỳ còn Bản sao số theo suốt một người.
- Dời dữ liệu để chỉ còn một dòng: phải sửa dữ liệu đã khóa.
- Giao diện gộp tay: chưa làm đợt này.
