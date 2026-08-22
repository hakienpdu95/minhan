# Đặc tả Kiến trúc Vị trí việc làm & Danh mục Nghề nghiệp v2.2

> **Tài liệu này bổ sung và hoàn thiện cho `docs/phan-he-ho-so-vi-tri-v2-1-bo-sung.md`**, giải quyết bài toán phân định rạch ròi giữa "Danh mục vị trí việc làm khối Nhà nước (Nghị định)" và "Chức danh khối Tư nhân", đồng thời tối ưu hóa luồng UX/UI dựa trên bối cảnh tổ chức (Tenant Context).

## 1. Vấn đề cốt lõi: Ranh giới giữa Khối Công và Khối Tư

Trong thiết kế trước, chúng ta đã tách bạch thành công "Cấp độ học vấn QĐ34" và "Thang đo thành thạo M1-M5". Tuy nhiên, một khoảng trống mới xuất hiện khi áp dụng vào thực tế:

*   **Sự tồn tại của các Nghị định chuyên ngành:** Khối hành chính, sự nghiệp (Cơ quan nhà nước, Trường học công lập...) bị ràng buộc chặt chẽ bởi các danh mục Vị trí việc làm (ngạch, bậc) do Chính phủ quy định (Ví dụ: Kế toán viên, Thanh tra viên chính).
*   **Sự linh hoạt của thị trường:** Khối doanh nghiệp tư nhân sử dụng các chức danh tự do (Ví dụ: Chief Accountant, Senior Dev).
*   **Rủi ro nhầm lẫn:** Nếu đổ chung toàn bộ vào bảng `job_positions`, một công ty tư nhân có thể gõ nhầm chức danh "Vụ trưởng" hoặc cơ quan nhà nước lại chọn "Sale Manager", làm rác dữ liệu và sai lệch hệ thống báo cáo vĩ mô.

## 2. Giải pháp Kiến trúc: Lọc theo Bối cảnh (Contextual Filtering)

Để giải quyết, chúng ta không đẻ thêm bảng mới, mà **nâng cấp bảng `job_positions` (Lớp 2)** và thiết lập cơ chế lọc thông minh dựa trên thuộc tính `org_type` của bảng `organizations` (Lớp 3).

### 2.1. Cập nhật Bảng `job_positions` (Thêm cột phân loại)

| Cột | Kiểu dữ liệu | Ghi chú |
| :--- | :--- | :--- |
| `id` | `bigint` | PK |
| `organization_id` | `bigint` | Nullable. Null = Vị trí dùng chung toàn hệ thống. Có ID = Vị trí đặc thù của 1 Doanh nghiệp tự đẻ ra. |
| `job_category_id` | `bigint` | Nullable. Sợi dây kết nối về QĐ34 (Ví dụ: Dù là "Kế toán viên" hay "Chief Accountant" đều trỏ về ID của "24111 - Kế toán"). |
| `code` | `string` | Nullable. Mã ngạch viên chức (nếu là khối nhà nước) hoặc mã nội bộ (nếu là khối tư nhân). |
| `name` | `string` | Tên vị trí (Ví dụ: Kế toán viên chính). |
| **`sector_type`** | **`string` (Enum)** | **[MỚI]** Phân loại môi trường áp dụng: `public_sector` (Khối Nhà nước), `private_sector` (Khối Tư nhân), `common` (Dùng chung). |
| `status` | `string` | `active` / `inactive`. |
| `timestamps` / `softDeletes` | | |

### 2.2. Cơ chế Ánh xạ (Mapping Mechanism)

Sự kết nối giữa 3 lớp dữ liệu được quy định nghiêm ngặt:

1.  **Lớp 1 (Vĩ mô):** `job_categories` (QĐ 34) là bảng tham chiếu toàn cầu không thể thay đổi.
2.  **Lớp 2 (Chức danh):** `job_positions` chứa các chức danh chuẩn bị sẵn cho cả 2 khối (`public_sector` từ các Nghị định, `private_sector` từ khảo sát thị trường).
3.  **Lớp 3 (Bối cảnh):** Khi một Tổ chức (`organizations`) khởi tạo một Hồ sơ vị trí (`role_profiles`), họ phải chọn một `job_position_id`.

## 3. Luồng nghiệp vụ & Trải nghiệm người dùng (UX/UI Flow)

Giao diện "Thêm vị trí việc làm" (như trong Mockup) sẽ được lập trình logic động (Dynamic UI) để lọc dữ liệu dựa trên thuộc tính `org_type` của người dùng đang đăng nhập:

### Kịch bản 1: Tài khoản thuộc Cơ quan Nhà nước (`org_type` = `authority` hoặc `training_center` công lập)
*   **Dropdown "Tên vị trí":** Lọc (`WHERE`) bảng `job_positions` với điều kiện `sector_type IN ('public_sector', 'common') AND organization_id IS NULL`.
*   **Kết quả:** Danh sách gợi ý hoàn toàn sạch sẽ, chỉ chứa các ngạch/bậc chuẩn của Nghị định Chính phủ (như "Chuyên viên", "Chuyên viên chính").
*   **Mã ngạch (Code):** Sẽ tự động fill mã ngạch tương ứng (Ví dụ: `06.030`) và chuyển thành `readonly` để tránh sai sót.

### Kịch bản 2: Tài khoản thuộc Doanh nghiệp Tư nhân (`org_type` = `enterprise`)
*   **Dropdown "Tên vị trí":** Lọc (`WHERE`) bảng `job_positions` với điều kiện `sector_type IN ('private_sector', 'common') AND organization_id IS NULL`.
*   **Tạo mới hoàn toàn:** Nếu doanh nghiệp không tìm thấy chức danh phù hợp trong list gợi ý, họ được phép gõ tên mới tự do. Lúc này, hệ thống sẽ chèn một dòng mới vào `job_positions` với `organization_id` = ID của doanh nghiệp đó (Đảm bảo rác dữ liệu không lan ra hệ thống chung).

### Hiển thị Tooltip QĐ34 (Quyết định UI)
Sau khi User chọn một Vị trí, hệ thống sẽ tra ngược về `job_categories` (thông qua `job_category_id`) để in ra duy nhất 1-2 dòng text chuẩn xác về "Yêu cầu Trình độ Quốc gia", dựa trên cột `administrative_skill_level`. Tuyệt đối không in cả 5 cấp độ như lỗi UI cũ.

## 4. Hành động Triển khai (Implementation Steps)

1.  **Chạy Migration:** Cập nhật bảng `job_positions` bằng lệnh `php artisan make:migration add_sector_type_to_job_positions_table`.
2.  **Cập nhật DTO & Request:** Thêm trường `sector_type` vào validation rule của module `RoleProfile`.
3.  **Cập nhật Seeder:** Phân tách rõ ràng file `job_positions.json` thành các nhóm `public_sector` (lấy từ các Nghị định về ngạch viên chức) và `private_sector` trước khi import vào DB.
4.  **Cập nhật Controller/API:** Viết API `GET /api/job-positions` nhận tham số `org_type` để frontend lấy danh sách Dropdown động.

> **Tóm tắt:** Việc bổ sung `sector_type` đóng vai trò như một "màng lọc" thông minh, giúp giải quyết triệt để sự lộn xộn giữa Khối Nhà nước và Khối Tư nhân, trong khi vẫn duy trì một kiến trúc CSDL tinh gọn và nhất quán.