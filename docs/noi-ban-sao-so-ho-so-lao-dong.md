# Nối Bản sao số với hồ sơ lao động (B8)

Trạng thái 31/12/2026: đề xuất, chưa code. Menu Giai đoạn 2 vẫn ẩn.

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

## Đề xuất

Dùng luôn `person_id` làm cầu nối, không thêm khóa giữa `labor_profiles` và `twin_*`, không chép dữ liệu qua lại.

| Phần | Việc | Khi nào |
|---|---|---|
| 1. Ghép người | Thêm `persons.primary_person_id` (trống được): dòng phụ trỏ về dòng chính là dòng đang giữ số định danh. Không dời dữ liệu, vì bản chụp và kỳ đã chốt đều bị khóa. Chỉ một cấp, có nhật ký, gỡ được | Trước khi mở Giai đoạn 2 |
| 2. Đọc chung | Một lớp chỉ đọc: hồ sơ kỳ mới nhất + bản chụp hiện hành từng bộ chuẩn, tìm qua dòng chính và dòng phụ | Cùng phần 1 |
| 3. Đồng ý | Thêm mục đích `competency_profile`. Người khác xem hồ sơ gộp thì phải có đồng ý này; chính chủ xem của mình thì không cần | Cùng phần 1 |

Quy tắc:

- **Không tự ghép** theo họ tên, hay chỉ vì tài khoản tự nhập số định danh: người khác có thể nhập số của người ta để xem hồ sơ. Cán bộ đối chiếu giấy tờ rồi xác nhận.
- Bản sao số **không** ghi ngược vào hồ sơ lao động, không đi vào số thống kê. `digital_skill_level` vẫn là số tự khai.
- Quyền xem hồ sơ lao động không kéo theo quyền xem Bản sao số, và ngược lại.
- Xóa danh tính (`IdentityEraser`) và rút đồng ý phải xét cả dòng chính lẫn dòng phụ.

## Không chọn

- Thêm `labor_profile_id` vào Bản sao số: hồ sơ theo kỳ còn Bản sao số theo suốt một người, mỗi kỳ lại phải nối lại.
- Gộp hai dòng `persons` thành một: phải sửa dữ liệu đã khóa.
- Bảng `labor_profile_skills`: để sau, chỉ cần nếu muốn có kỹ năng của người chưa nộp minh chứng.

## Cần quyết

1. Dùng cột trỏ về dòng chính như trên. Đề xuất: có.
2. Người không có tài khoản: để ngoài Bản sao số trong giai đoạn này, hay cho cán bộ nộp minh chứng thay. Đề xuất: để ngoài, vì nộp thay cần thêm ủy quyền.
