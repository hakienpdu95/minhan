# Đặc tả Kiến trúc Ánh xạ Kỹ năng (Skill Mapping) & Hồ sơ vị trí v2.1

> **Tài liệu này bổ sung và điều chỉnh cho `docs/phan-he-ho-so-vi-tri-v2.md`**, giải quyết lỗ hổng kiến trúc do sự nhầm lẫn giữa "Cấp độ kỹ năng hành chính (1-5)" trong Quyết định 34/2020/QĐ-TTg và "Thang đo mức độ thành thạo năng lực (M1-M5)" của nền tảng Digital Twin.

## 1. Vấn đề cốt lõi: Sự nhầm lẫn giữa 2 hệ quy chiếu "Cấp độ"

Qua quá trình phân tích chéo giữa tài liệu đính kèm (Quyết định 34/2020/QĐ-TTg - Phụ lục 1, Phần 1) và mô hình MVP gốc, chúng ta đã phát hiện một sự đánh đồng nghiêm trọng về mặt ngữ nghĩa:

1.  **Hệ quy chiếu 1: Cấp độ kỹ năng phân loại nghề (Quyết định 34/2020)**
    *   **Bản chất:** Là "Đầu vào học vấn/Trình độ chuyên môn chung" dùng để phân loại vĩ mô 10 nhóm nghề cấp 1.
    *   **Thang đo:** 5 cấp (1: Lao động giản đơn, 2: Sơ cấp, 3: Trung cấp/Cao đẳng, 4: Đại học, 5: Sau đại học).
    *   **Mục đích:** Phân loại hành chính nhà nước.

2.  **Hệ quy chiếu 2: Thang đo mức độ thành thạo (M1-M5) (Digital Twin/CFM)**
    *   **Bản chất:** Là "Mức độ biểu hiện hành vi" của một kỹ năng cụ thể (Ví dụ: Kỹ năng "Lập trình Java" hay "Giao tiếp").
    *   **Thang đo:** 5 mức (M1: Cơ bản/Bắt đầu -> M5: Chuyên gia/Xuất sắc).
    *   **Mục đích:** Đánh giá năng lực thực tế của nhân sự trong bối cảnh doanh nghiệp.

**Lỗ hổng:** Mô hình MVP gốc đã "bê" nguyên tháp 5 cấp độ của Quyết định 34 và mặc định nó là thang đo M1-M5 cho cấu trúc năng lực. Điều này là sai lầm vì Quyết định 34 không hề chứa bất kỳ từ điển năng lực (Competency Dictionary) hay chỉ báo hành vi (Behavioral Indicators) nào.

## 2. Giải pháp Kiến trúc: Tách bạch và Ánh xạ (Decoupling & Mapping)

Để hệ thống hoạt động đúng bản chất, chúng ta phải tách bạch hoàn toàn 2 hệ quy chiếu này trên Database, nhưng vẫn cung cấp cơ chế để chúng "nói chuyện" với nhau.

### 2.1. Lớp 1: Danh mục nghề nghiệp Quốc gia (Global Dictionary)
Bảng `job_categories` sẽ được bổ sung trường dữ liệu để lưu trữ chính xác quy định của Nhà nước.

**Cập nhật cấu trúc bảng `job_categories`:**
| Cột | Kiểu dữ liệu | Ghi chú |
| :--- | :--- | :--- |
| `id` | `bigint` | PK |
| `parent_id` | `bigint` | FK tự tham chiếu |
| `level_depth` | `tinyint` | Độ sâu của cây (1 đến 5). Tương ứng Cấp 1, Cấp 2... Cấp 5 của Quyết định 34. |
| `code` | `string` | Mã nghề (VD: 21110) |
| `name` | `string` | Tên nghề (VD: Nhà vật lý học) |
| **`administrative_skill_level`** | **`string`** | **[MỚI]** Lưu trữ cấp độ kỹ năng theo quy định. Cụ thể: Nhóm 2 -> "4,5", Nhóm 9 -> "1", Nhóm 1 -> "1,2,3,4,5". |
| `timestamps` / `softDeletes` | | |

*Tác dụng:* Khi một doanh nghiệp chọn nghề "Nhà vật lý học" (Thuộc nhóm 2), hệ thống biết ngay vị trí này theo chuẩn nhà nước đòi hỏi học vấn Cấp 4 hoặc Cấp 5 (Đại học/Sau đại học).

### 2.2. Lớp 2: Bộ Từ điển Năng lực (Competency Dictionary - CFM)
Phần này thuộc Phân hệ Cấu trúc năng lực (chưa xây dựng), nhưng cần đặc tả ranh giới ngay lúc này. Bảng `competencies` sẽ lưu trữ các kỹ năng đơn lẻ, KHÔNG dính dáng đến cấp bậc hành chính.

*   `competencies` (Khung năng lực): id, name, type (Core, Leadership, Functional).
*   `competency_levels` (Thang đo M1-M5): id, competency_id, level (1 đến 5), behavior_indicator (Mô tả hành vi).

### 2.3. Lớp 3: Bối cảnh Doanh nghiệp (Tenant Context) - Nơi hội tụ
Đây là nơi Lớp 1 và Lớp 2 giao nhau. Tại bảng `role_profile_competencies`, doanh nghiệp sẽ lấy chức danh từ Lớp 1, lấy kỹ năng từ Lớp 2, và ấn định mức độ thành thạo cần thiết.

**Cấu trúc bảng `role_profile_competencies` (Giữ nguyên, làm rõ ngữ nghĩa):**
| Cột | Kiểu dữ liệu | Ghi chú |
| :--- | :--- | :--- |
| `id` | `bigint` | PK |
| `role_profile_id` | `bigint` | FK trỏ về Hồ sơ vị trí của Doanh nghiệp |
| `competency_id` | `bigint` | Tạm thời không gán FK cứng (Chờ Lớp 2 ra đời) |
| **`target_level`** | **`tinyint`** | Thang đo độ thành thạo (M1-M5) của chức danh này tại doanh nghiệp này. KHÔNG PHẢI cấp học vấn của QĐ34. |
| `min_level` | `tinyint` | Mức tối thiểu chấp nhận được. |
| `is_mandatory`| `boolean` | |

## 3. Luồng nghiệp vụ (Workflow) sau khi chuẩn hóa

1.  **Setup Hệ thống (System Admin):**
    *   Chạy Seeder nạp 1.503 bản ghi từ `job_categories.json`.
    *   Hệ thống tự động map `administrative_skill_level` dựa trên mã Nhóm Cấp 1 (Ký tự đầu tiên của `code`). (VD: Code bắt đầu bằng '2' -> gán `administrative_skill_level` = "4,5").
2.  **Tạo Hồ sơ vị trí (OrgManager):**
    *   HR của doanh nghiệp A tạo một Vị trí mới.
    *   HR chọn Map với Danh mục quốc gia: Chọn "Lập trình viên ứng dụng" (`code`: 25140).
    *   *UI Hint:* Giao diện hiển thị tooltip: *"Vị trí này theo chuẩn QĐ34 yêu cầu Trình độ: Đại học/Sau đại học (Cấp 4-5)"*.
3.  **Gán Nhiệm vụ & Năng lực (OrgManager):**
    *   HR nhập danh sách Nhiệm vụ chủ yếu vào bảng `role_profile_tasks` (Có thể lấy từ file seed Nhiệm vụ mà ta đã trích xuất, hoặc tự gõ mới).
    *   HR chọn Kỹ năng "Viết mã sạch" (Từ bảng `competencies`).
    *   HR ấn định `target_level` = 4 (Mức độ M4: Chuyên gia).

## 4. Quyết định Hành động (Actionable Decisions)

Để giải quyết triệt để sự cố kiến trúc này, lập trình viên cần thực hiện các bước sau trong quá trình code Phân hệ Role Profile:

1.  **Migration:** Thêm cột `administrative_skill_level` (string, nullable) vào bảng `job_categories`.
2.  **Seeder Logic:** Cập nhật `JobCategorySeeder.php` để thêm một đoạn logic nhỏ:
    ```php
    // Xác định administrative_skill_level dựa vào ký tự đầu tiên của Mã nhóm cấp 1
    $firstChar = substr($item['code'], 0, 1);
    $adminSkillLevel = match ($firstChar) {
        '1', '0' => '1,2,3,4,5',
        '2' => '4,5',
        '3' => '3',
        '4', '5', '6', '7', '8' => '2',
        '9' => '1',
        default => null,
    };
    ```
3.  **Tài liệu hóa:** Tuyệt đối không dùng cụm từ "Cấp độ kỹ năng" một cách chung chung trong UI. Phải ghi rõ là "Yêu cầu Trình độ Quốc gia" (cho QĐ34) và "Mức độ thành thạo M1-M5" (cho đánh giá năng lực).

> **Kết luận:** Sự tách bạch này đảm bảo hệ thống Bản sao số vừa tuân thủ tuyệt đối quy định quản lý hành chính của Nhà nước, vừa giữ được tính linh hoạt, chuyên sâu của Khung năng lực hiện đại.