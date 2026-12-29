# Khung chuẩn năng lực mở

Phần B của lộ trình. Khung dùng lại được cho tỉnh, ngành khác: mã trung tính, có phiên bản, nhập/xuất bằng file, tra cứu công khai.

## Cấu trúc

`Khung (phiên bản) → Nhóm → Bộ chuẩn → Kỹ năng → Tiêu chí theo cấp độ L1–L5`. Tiêu chí cũng gắn thẳng vào Bộ chuẩn được.

| Khái niệm | Bảng | Mã |
|---|---|---|
| Khung | `competency_frameworks`, mỗi dòng là một phiên bản | `code` + `version` |
| Bộ chuẩn | `competencies`, nội dung ở `competency_versions` | `open_code` (`BC-…`) bất biến; `code` (`PT-1.01`) để hiển thị |
| Kỹ năng | `skills`, nội dung ở `skill_versions` | `open_code` (`KN-…`) bất biến; `ref_code` để hiển thị |
| Tiêu chí | `criteria`, `skill_version_id` trống = của Bộ chuẩn | không có mã |

- Mã bất biến không chứa mã tỉnh, số nhóm hay số thứ tự; trigger chặn đổi. Mã ngẫu nhiên để hai tỉnh cấp mã độc lập không trùng. Riêng 56 Bộ chuẩn nguồn có mã
  tính từ nhóm và mã tham chiếu, nên giống nhau trên mọi máy.
- Bảng khác vẫn trỏ vào `competencies.id`, nên 8 vị trí `MAU-`, nhu cầu mẫu và dữ liệu chấm điểm không đổi.
- Đề án không có danh sách kỹ năng, nên `PT-KNL` chưa có kỹ năng và tiêu chí. Không tự đặt thay Sở.

## Vòng đời

`Bản nháp → Chờ duyệt → Đang hiệu lực → Hết hiệu lực`, trả lại được từ Chờ duyệt về nháp kèm lý do.

- Gửi duyệt cần căn cứ ban hành, ngày hiệu lực, ít nhất một Bộ chuẩn, đủ L1–L5. Quyền gửi: `cfm.full`.
- Duyệt cần quyền `cfm.approve`, và **người duyệt khác người gửi** (kiểm tra ở model và `CHECK`), kể cả super-admin. Quyền này tạm giao `business_admin`;
  Sở chốt vai trò nào thì chuyển quyền, không sửa code.
- Chỉ duyệt được từ ngày hiệu lực trở đi. Duyệt xong, phiên bản cũ cùng mã hết hiệu lực từ hôm trước và ghi `replaced_by_code`.
- Không còn là nháp thì khóa ở model và bằng trigger: khung, danh sách Bộ chuẩn, cấp độ, kỹ năng, tiêu chí, quy tắc chấm điểm. Muốn sửa thì tạo phiên bản mới.
- Phiên bản mới dùng chung Bộ chuẩn với bản cũ; sửa Bộ chuẩn nào thì Bộ chuẩn đó được nhân bản, bản cũ không đổi.
- Kỹ năng thôi dùng: giữ dòng, ghi `replaced_by_code` trỏ tới kỹ năng đang dùng trong cùng khung.

## Tinh gọn (29/12/2026)

- Khung chỉ nói **có những Bộ chuẩn nào và nội dung ra sao**. Cần mức mấy, bắt buộc hay không là của **hồ sơ vị trí** (`role_profile_competencies`).
- Đã bỏ `required_level_id`, `weight`, `is_mandatory` ở `framework_competencies`: không phép tính nào đọc. Định nghĩa, phạm vi chỉ còn ở `competency_versions`.
- Bỏ ô "Thêm năng lực từ Từ điển": nó chỉ liệt kê năng lực đã ban hành của khung khác. Thêm, sửa Bộ chuẩn bằng nhập file; gỡ ngay trên trang khung.
- Trang khung và trang xem nội dung gộp làm một.
- Thang L1–L5 giải thích một lần đầu danh sách. Trong từng Bộ chuẩn chỉ hiện cấp độ có mô tả hoặc tiêu chí riêng. CSDL, file xuất và API vẫn đủ 5 cấp độ.

## Nhập, xuất

`/dashboard/competency-frameworks/import`, JSON hoặc CSV, tối đa 2 MB. Mẫu: `docs/mau-khung-nang-luc/khung-nang-luc.json` (CSV sinh từ file này).

- Xem trước chạy đúng phần nhập thật rồi hủy giao dịch. Còn một lỗi thì không ghi gì.
- Nạp lại cùng file không đổi gì. File xuất ra nạp lại được nguyên vẹn.
- Chỉ ghi vào nháp; phiên bản chưa có thì tạo nháp mới; các trạng thái khác bị từ chối.
- Trường trống và Bộ chuẩn không có trong file: giữ nguyên. Danh sách kỹ năng, tiêu chí có trong file: thay toàn bộ; phần bị gỡ hiện ở bước xem trước.

## Tra cứu công khai

Không cần đăng nhập, chỉ đọc, chỉ khung **đã qua duyệt và đang trong thời gian hiệu lực**. Khung demo (`TCF-01`, `AGRI-01`, `TECH-01`) nạp thẳng trạng thái hiệu lực,
không qua duyệt, nên không hiện. Hiện chưa có khung nào được công bố.

| Địa chỉ | Lọc |
|---|---|
| `GET /tra-cuu/khung-nang-luc` | `framework`, `group`, `q` |
| `GET /api/v1/open-frameworks` | `code`, `version`, `page`, `per_page` |
| `GET /api/v1/open-frameworks/{mã khung}/standards` | `version`, `group`, `code` (mã Bộ chuẩn hoặc kỹ năng), `q`, `page`, `per_page` (tối đa 100) |

Giới hạn mỗi phút: API 30 lần theo IP (120 khi đăng nhập), trang web 60 lần. Không trả người gửi, người duyệt, hay bất cứ dữ liệu nào về người lao động và đánh giá.

Xem thử trên máy dev: `php artisan sample:open-framework`, gỡ bằng `--remove`.

## Đề xuất, chưa làm: kỹ năng của người lao động

Chưa sửa `labor_profiles`. Nếu duyệt, thêm một bảng riêng `labor_profile_skills`: `labor_profile_id`, `skill_id`, `level_code` (L1–L5), `source` (tự khai, cơ sở đào tạo
xác nhận, đánh giá), `declared_on`, `period_id` kèm trigger khóa kỳ. Cần Sở quyết trước: có thu thập không, và mục đích đồng ý mới trong phiếu đồng ý.

## Chờ Sở quyết định

- Ai giữ quyền `cfm.approve`; danh sách kỹ năng và tiêu chí của 56 Bộ chuẩn; mã tham chiếu chính thức.
