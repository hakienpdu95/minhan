# Ứng viên và đối chiếu điều kiện đầu vào

Trả lời câu hỏi: ứng viên này đạt, thiếu điều kiện nào của vị trí, hay cần người xem. **Hiện chỉ nhận ứng viên giả lập.**

## Bốn phần dữ liệu

| Bảng | Nội dung |
|---|---|
| `role_profile_requirements` | Điều kiện của vị trí: trình độ và ngành, chứng chỉ, kinh nghiệm, điều kiện khác. Mức bắt buộc, ưu tiên, hoặc tương đương với một điều kiện gốc |
| `candidates` | Một dòng cho mỗi lần dự tuyển, gắn với một phiên bản hồ sơ vị trí |
| `candidate_qualifications` | Bằng cấp, chứng chỉ, quãng kinh nghiệm đã khai, có ngày cấp và ngày hết hạn |
| `candidate_reviews` | Kết luận của người xem cho từng điều kiện, bắt buộc có lý do |

Kết quả đối chiếu tính lúc mở trang (`App\Services\CandidateMatcher`), không lưu.

## Quy trình

1. Người phụ trách mở hồ sơ vị trí, nhập điều kiện theo văn bản và **xác nhận từng điều kiện**. Hệ thống không tự suy từ câu chữ. Điều kiện chưa xác nhận không được dùng.
2. Thêm ứng viên giả lập ở mục Ứng viên, khai bằng cấp, chứng chỉ, kinh nghiệm.
3. Hệ thống nêu kết quả từng điều kiện kèm lý do. Người xem kết luận những điều kiện máy không quyết được.

Không có điểm tổng, không xếp hạng, không tự loại ai.

## Tình trạng hồ sơ (`App\Support\CandidateStanding`)

Danh sách và trang ứng viên cùng lấy nhóm, câu kết luận và việc tiếp theo ở đây, chỉ xét điều kiện bắt buộc:

- **Chưa khai thông tin**: chưa khai gì và chưa có kết luận nào.
- **Còn thiếu điều kiện**: thiếu ít nhất một điều kiện.
- **Cần người xem**: không thiếu, nhưng còn điều kiện máy chưa kết luận được, hoặc vị trí còn điều kiện bắt buộc chưa xác nhận.
- **Đủ điều kiện**: đạt hết. Điều kiện ưu tiên không ảnh hưởng.

## Trang ứng viên

Bên trái là thông tin khai, bên phải là kết quả đối chiếu, để khai xong thấy ngay kết quả. Màn hình hẹp thì phần khai đứng trước.

- Ô ghi kết luận chỉ mở sẵn ở điều kiện đang chờ người xem. Chưa khai gì thì chưa mở, vì khai xong kết luận sẽ hết hiệu lực.
- Chỉ cảnh báo "phải xem lại" khi việc thêm hoặc xóa thật sự làm mất hiệu lực một kết luận đã ghi.
- Căn cứ hoặc lý do giống nhau chỉ nêu một lần.

## Quy tắc đối chiếu (tính tại ngày dự tuyển)

| Loại | Đạt | Cần người xem | Thiếu |
|---|---|---|---|
| Trình độ, ngành (cùng một bằng) | Đủ trình độ và đúng ngành hoặc nhóm ngành | Đủ trình độ, ngành cùng lĩnh vực hoặc chưa khai ngành | Còn lại |
| Chứng chỉ | Đúng chứng chỉ, còn hạn | Có chứng chỉ khác cùng ngoại ngữ, hoặc chứng chỉ ngoài danh mục khác tên | Không có, hết hạn |
| Kinh nghiệm | Đủ tháng ở đúng nghề; quãng chồng nhau tính một lần | Đủ tổng số tháng nhưng khác nghề | Còn lại |
| Điều kiện khác | | Luôn cần người xem | |

- Đạt một điều kiện tương đương là đạt điều kiện gốc.
- Đổi thông tin khai cùng loại thì kết luận cũ của người xem hết giá trị, phải xem lại.
- Điều kiện đã có kết luận thì không xóa được; muốn đổi hãy tạo phiên bản hồ sơ mới. Phiên bản mới chép theo các điều kiện.
- "Ngành gần" theo hai số đầu của mã ngành là quy ước tạm để nhắc người xem, không phải kết luận pháp lý.

## Rào chặn dữ liệu thật

- Không bảng nào có cột họ tên, liên hệ, số định danh. Mã `UV-MAU-…` do hệ thống cấp, CSDL từ chối mã khác (`candidates_synthetic_only`).
- Không liên kết với `persons` hay `labor_profiles`.
- Nhận người thật cần thiết kế riêng: đồng ý của ứng viên, thời hạn lưu, quyền xem, và quyết định của cơ quan có thẩm quyền.

## Quyền

`candidate.manage`: quản lý tổ chức (`org_manager`) và quản trị nghiệp vụ (`business_admin`) chỉ thấy vị trí của tổ chức mình; chỉ super-admin thấy tất cả. Sửa điều kiện theo quyền sửa hồ sơ vị trí.

## Dữ liệu mẫu

`php artisan sample:candidates` nạp 5 điều kiện và 5 ứng viên cho vị trí mẫu MAU-01; `--remove` để gỡ, gỡ trước `sample:pilot-positions`.
