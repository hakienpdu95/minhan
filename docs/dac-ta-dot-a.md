# Đặc tả Đợt A: Bản sao số chạy thông trên 3 vị trí

Chốt Q1–Q11 ngày 31/12/2026. Trạng thái: G1–G12 đã làm, đã migrate và nạp vào CSDL `minhan`. `KNL-LOI` và 3 vị trí `LOI-VT-*` (ở tổ chức `demo`) vẫn là **nháp**.
Nạp: `php artisan import:core-framework` (nội dung lõi, chạy lại được khi còn nháp) và `php artisan sample:core-twin` (17 người mẫu, `--remove` để gỡ). 17 người dùng bản sao `MAU-KNL-LOI`, không dùng `KNL-LOI`.
Test: `CoreTwinSampleTest`, `CoreTwinConsentTest`. HPI14 (P08) thuộc Đợt C, hiện mới kiểm phần "chưa đủ dữ liệu".
Q12: người duyệt phải khác người gửi. Chưa chỉ định người duyệt thì chỉ thử trên CSDL test, không ban hành.

| File | Nội dung |
|---|---|
| `datafiles/dot-a/khung-loi.json` | G2, G4: khung `KNL-LOI` v0.1, 8 bộ chuẩn, 40 tiêu chí, đúng định dạng nhập khung |
| `datafiles/dot-a/ho-so-vi-tri.json` | G1: 3 vị trí, min/target, căn cứ từng mức |
| `datafiles/dot-a/bang-ghep-nguon.csv` | G3: ghép với `PT-KNL`, QĐ 1089 |
| `datafiles/dot-a/goi-y-minh-chung.csv` | G5: gợi ý minh chứng hai khối |
| `docs/dot-a-noi-dung-de-duyet.md` | Bản đọc của cả bốn file |

## 1. Khung và vị trí

- `KNL-LOI` là khung dùng chung, trung lập. Đơn vị cần thêm thì lập khung riêng. Nội dung không nhắc tên địa phương, văn bản hay phần mềm cụ thể.
- Một phiếu đánh giá dùng một khung, và khung phải chứa mọi năng lực bắt buộc của vị trí.
- Bảng ghép là file, mỗi cặp một dòng, nên nhiều-một là nhiều dòng cùng mã lõi. "Chưa có tương đương" ghi theo từng khung nguồn. Không dùng bảng ghép để đổi điểm giữa các khung.
- Khung thiếu tiêu chí: cảnh báo khi ban hành, chặn khi giao đánh giá. `TECH-01` (0 tiêu chí, chưa có phiếu nào) giữ nguyên.

## 2. Quy tắc viết tiêu chí và minh chứng

1. Mỗi cấp một tiêu chí: một câu hành vi có mức tự chủ, và 3 chỉ báo quan sát được.
2. Đạt cấp khi đủ **3/3** chỉ báo của cấp đó. Đạt 2/3 của L3 thì xếp L2, ghi chỉ báo còn thiếu vào ghi chú người chấm.
3. `L3 ⊇ L2 ⊇ L1`: đạt cấp cao là đã đạt cấp thấp, không phải nộp lại minh chứng cho cấp dưới.
4. Chưa đạt L1: điểm 0, không gắn cấp độ. "Chưa đủ dữ liệu" chỉ dùng khi không có căn cứ để chấm. Hai trường hợp không được gộp.
5. Loại và thời hạn minh chứng không viết trong tiêu chí.
6. Minh chứng hết hạn hoặc bị thu hồi: kết quả chuyển "Cần xác minh lại", không tự hạ cấp.
7. Cờ "quan trọng" để trống và ẩn khỏi biểu mẫu soạn, vì không ảnh hưởng điểm.

Minh chứng kép dùng 4 loại hệ thống đang có. Gợi ý không phải danh sách bắt buộc: loại khác vẫn được nếu người xác minh chấp nhận.

| Loại | Khối công | Doanh nghiệp | Hạn đề xuất |
|---|---|---|---|
| Chứng chỉ `certificate` | Chứng chỉ bồi dưỡng | Chứng chỉ nghề, chứng nhận nội bộ | Theo ngày ghi trên giấy; không ghi thì 36 tháng |
| Sản phẩm `product` | Hồ sơ, báo cáo đã xử lý | Báo cáo, phiếu, quy trình đã lập | 12 tháng |
| Nhật ký `log` | Nhật ký hệ thống xử lý công việc | Nhật ký hệ thống kho, sản xuất, bán hàng | 12 tháng |
| Phản hồi `360_review` | Nhận xét của đơn vị phối hợp, người dân | Nhận xét của đồng nghiệp, khách hàng | 12 tháng |

G5 cần thêm hai cột ở `baseline_evidence_rules`: khối áp dụng (dùng lại giá trị `public_sector`, `private_sector`, `common` của vị trí việc làm) và số tháng hiệu lực.

## 3. Tính điểm và khoảng cách

- Trọng số Đợt A: tự đánh giá 0, quản lý 1, chuyên gia 1. Nhiều người cùng một nguồn thì chia đều phần của nguồn đó.
- Thiếu một nguồn: chia cho các nguồn thực có, không chặn.
- **Số lẻ làm tròn xuống:** quản lý L2, chuyên gia L3 ra 2,5, xếp **L2**. Vẫn lưu và hiện điểm 2,5. Điểm được làm tròn 2 chữ số trước khi xếp cấp. Code hiện đã làm đúng vậy.
- **Chỉ có phiếu tự đánh giá:** phiếu vẫn nộp và chốt được, nhưng không ra cấp độ; màn hình ghi "Chờ quản lý hoặc chuyên gia chấm".
  Phải sửa trong G7: hiện hệ thống vẫn tạo bản chụp mới với điểm trống. Nếu người đó đã có kết quả từ đợt trước, bản trống sẽ thay kết quả cũ. Luật đúng: không tạo bản chụp mới, giữ kết quả đang có.
- "Đạt chuẩn" là đạt `min`. `target` là đích đào tạo. QĐ 1089 ghi "2-3" thì min 2, target 3.

| Kết quả | Nhãn | Đạt chuẩn | Ưu tiên đào tạo |
|---|---|---|---|
| Từ `target` | Đã đáp ứng | Có | – |
| Từ `min` tới dưới `target` | Cần củng cố | Có | 2 |
| Dưới `min`, gồm chưa đạt L1 | Chưa đáp ứng | Không | 1 |

Năng lực không bắt buộc không vào phân tích khoảng cách.

## 4. Đồng ý, tài khoản, cô lập đơn vị (Q7–Q9, G9, G10)

**Phiếu đồng ý** cho mục đích "Bản sao số năng lực" có ô ký và phiên bản điều khoản riêng, không gộp với phần thống kê lao động. Nội dung: nhóm dữ liệu "Thông tin năng lực" (minh chứng, kết quả chấm, cấp độ, khoảng cách), đơn vị nhận, ai được xem, thời hạn, cách rút và hệ quả, câu nói rõ từ chối không ảnh hưởng phần thống kê.

**Rút đồng ý** có hiệu lực ngay:

| Đối tượng | Sau khi rút |
|---|---|
| Cán bộ đơn vị, chuyên gia chấm | Không xem được. Phiếu đang mở không nộp, không chốt được |
| Chính chủ có tài khoản | Xem được lịch sử của mình, không có cập nhật mới từ đơn vị đó |
| Đầu mối quản trị quyền dữ liệu | Chỉ thấy **trạng thái**: người, đơn vị, mục đích, ngày rút, mã phiếu, người ghi nhận. Không thấy điểm, cấp độ, tên hay nội dung minh chứng |
| Số đang tính | Loại khỏi tử số và mẫu số |
| Số của kỳ đã chốt | Giữ nguyên |

- Quyền của đầu mối là **quyền mới** (đề xuất `consent.status_view`). Không dùng `consent.manage`: quyền này đang cấp cho mọi tài khoản cá nhân để tự quản lý đồng ý của mình. Mỗi lần xem ghi nhật ký.
- Vẫn được làm sau khi rút: rút, xóa minh chứng, hủy phiếu, đánh dấu minh chứng hết giá trị.

**Người chưa có tài khoản (461/466)** rút bằng phiếu giấy:

1. Người đó ký phiếu yêu cầu rút, ghi rõ đơn vị và mục đích. Đợt A chưa nhận giấy ủy quyền.
2. Cán bộ có quyền ghi phiếu, đúng đơn vị và địa bàn, đối chiếu giấy tờ rồi mở phiếu đồng ý gốc và nhập **mã phiếu yêu cầu**.
3. Hệ thống ghi thời điểm, người ghi nhận, mã phiếu; có hiệu lực ngay. Rút Bản sao số không kéo theo rút thống kê, và ngược lại.
4. Muốn xem kết quả của mình thì yêu cầu bằng giấy tại đơn vị, vì không có tài khoản để tự xem.

Màn hình "Phiếu đồng ý giấy" đã có bước 2 và 3, nhưng chỉ cho mục đích thống kê lao động. G9 mở thêm mục đích Bản sao số.

**Vào tổ chức khi chưa có tài khoản:** thêm lối riêng chỉ tạo tư cách thành viên, từng người một, khi đơn vị xác nhận. Không đưa hàng loạt. Nộp thay theo thiết lập `evidence.submission_policy` của đơn vị, mặc định `owner`.

**Cô lập theo đơn vị:**

- Kết quả thuộc đơn vị của đợt đánh giá. Đơn vị chỉ thấy kết quả từ đợt của mình.
- Minh chứng thêm `evidences.organization_id`. Đơn vị B không thấy và không viện dẫn được minh chứng nộp cho A. Muốn dùng ở B thì nộp lại cho B, có đồng ý cấp cho B.
- Đã kiểm tra dòng cũ: có **2 minh chứng**, cả hai của người thuộc và được đánh giá tại Công ty Nông sản Sạch AgroViet. Migration điền theo đơn vị của đợt đánh giá, không có thì theo tổ chức duy nhất đang thuộc; còn dòng không xác định được thì **dừng và liệt kê**, không đoán. Xong mới đặt NOT NULL.
- Hệ quả của NOT NULL: cá nhân độc lập, không thuộc tổ chức nào, chưa nộp được minh chứng trong Đợt A. Người thuộc nhiều tổ chức phải chọn nộp cho nơi nào.
- Kiểm tra đồng ý ở 4 module luôn kèm đơn vị. `Person::assertAllows` hiện không nhận tham số này, phải bổ sung.

**Người đã gộp dòng:** xét đồng ý theo dòng đang giữ dữ liệu, không lan giữa các dòng. Bị chặn vì dòng phụ thì báo:

> Dòng hồ sơ gốc chưa cấp đồng ý cho Bản sao số tại đơn vị này. Dữ liệu của dòng này chưa dùng được cho tới khi ghi phiếu đồng ý cho đúng dòng đó.

Kèm mã dòng, và liên kết tới màn hình ghi phiếu nếu người xem có quyền. **Còn thiếu lối xử lý:** phiếu giấy tìm người theo số định danh nên luôn gắn vào dòng chính, chưa có cách cấp cho dòng phụ. G9 phải cho chọn dòng khi người đó đã gộp.

## 5. Khóa dữ liệu thật (Q10, G11)

- Dùng tên cột `is_synthetic`, trùng với `labor_profiles` và `person_identifiers` đang có, thay cho `is_simulated`. Một khái niệm chỉ nên có một tên.
- Thêm cờ gốc ở `persons` và `organizations`, mặc định 0 (coi là thật, nên bị chặn). Cờ chỉ được đặt bởi lệnh nạp mẫu và migration; không nằm trong `$fillable`, không có ô trên màn hình.
- Bốn bảng `evidences`, `appraisal_assignments`, `twin_state_nodes`, `gap_analyses` có cờ riêng và `CHECK (is_synthetic = 1)`.
- `RealDataGate` tự tính cờ từ người và đơn vị gốc: cả hai là giả lập thì mới là 1. Giá trị gửi từ request bị bỏ qua. Có test gửi `is_synthetic=1` cho người thật và phải bị từ chối.
- Phần mềm không nhận ra nội dung thật trong file tải lên, nên màn hình tải lên có cảnh báo.
- Cách mở khi dùng dữ liệu thật: `docs/deploy.md`, mục "Mở dữ liệu thật".

## 6. Dữ liệu giả lập (G12): 17 người, 2 đơn vị

Doanh nghiệp đặt `staff`, cơ quan đặt `owner`. Thêm 2 quản lý và 1 chuyên gia chấm.

| Mã | Vị trí | Tài khoản | Tình huống | Kết quả phải có |
|---|---|---|---|---|
| P01 | Kho | Có | Đạt đủ | Mọi năng lực bắt buộc "Đã đáp ứng" |
| P02 | Kho | Có | T0: quản lý L2, chuyên gia L3; T1 đều L3 | T0 điểm 2,5, xếp L2, "Cần củng cố"; T1 "Đã đáp ứng" |
| P03 | Dữ liệu | Có | Dưới `min` | "Chưa đáp ứng" |
| P04 | Trưởng phòng | Có | Thiếu quản lý, có chuyên gia | Tính theo chuyên gia |
| P05 | Kho | Không | Chưa đạt L1; T1 lên L1 | T0 điểm 0, "Chưa đáp ứng", không phải "Chưa đủ dữ liệu" |
| P06 | Kho | Không | Minh chứng hết hạn | "Cần xác minh lại" |
| P07 | Kho | Không | Năng lực không bắt buộc thấp | Không xuất hiện trong khoảng cách |
| P08 | Kho | Không | Một năng lực bắt buộc chưa đủ dữ liệu | Không tính vào HPI14 |
| P09 | Kho | Không | Đơn vị `owner` | Từ chối nộp thay |
| P10 | Dữ liệu | Không | Đơn vị `owner` | Từ chối nộp thay |
| P11 | Trưởng phòng | Có | Tự chấm cao hơn quản lý | Bằng điểm quản lý |
| P12 | Trưởng phòng | Có | Thuộc hai đơn vị, rút ở A | A không thấy gì; B vẫn thấy kết quả của B |
| P13 | Dữ liệu | Có | Chỉ đồng ý thống kê | Bị chặn ở cả 4 module |
| P14 | Dữ liệu | Có | Rút sau T0 | Không có T1; ẩn với cán bộ |
| P15 | Dữ liệu | Có, hai dòng đã gộp | Minh chứng ở dòng phụ chưa có đồng ý | Báo đúng câu ở mục 4; cấp cho dòng phụ thì qua; chỉ đếm một lần |
| P16 | Kho | Có | Minh chứng bị thu hồi | "Cần xác minh lại" |
| **P17** | Kho | Có | **Chỉ có phiếu tự đánh giá** | Không ra cấp độ. Test riêng: đã có kết quả từ đợt trước thì kết quả cũ còn nguyên |

- P11 và P12 không có hồ sơ lao động; 15 người còn lại có.
- Kho: 7 người có kết quả (P01, P02, P05–P08, P16), đủ ngưỡng 5 để hiện số tổng. Trưởng phòng: 3 người, phải bị ẩn.
- Nhóm kho dùng lại lao động mẫu nghề 4321. Vị trí dữ liệu đề xuất nghề 2529, nên không dùng lại lao động mẫu nghề 2512 (phát triển phần mềm) mà tạo người mới. Danh mục nghề không có mã chung cho trưởng phòng, để trống.

## 7. Đợt B: trường nội dung

| Nội dung | Trường |
|---|---|
| Tổng hợp khoảng cách | Đơn vị, vị trí và phiên bản hồ sơ, nghề, năng lực, phiên bản khung, min/target, ngày tính; số người đã đánh giá, đạt `target`, đạt `min`, dưới `min`, chưa đủ dữ liệu, cần xác minh lại |
| Dòng năng lực trong đơn | Loại đơn (tuyển mới, nâng cao), năng lực và phiên bản khung, từ cấp, tới cấp, số người, ưu tiên, ngày cần, bảng tổng hợp làm căn cứ. Không gửi danh tính |
| Đầu ra khóa đào tạo | Năng lực, cấp đầu vào, cấp đầu ra, thời lượng, cách đánh giá cuối khóa, loại minh chứng được cấp |

Nhóm dưới `reporting.min_cell_size` (đang là 5) bị ẩn, kèm ẩn bổ sung để không trừ ngược ra được.

## 8. Đợt C: công thức dự kiến (G14), chờ chuyên môn duyệt

| Chỉ số | Nhãn trên màn hình | Tử số | Mẫu số |
|---|---|---|---|
| HPI14 | Tỷ lệ người đạt mức **tối thiểu** của vị trí | Người có mọi năng lực bắt buộc đạt từ `min` | Người đã có kết quả ở **mọi** năng lực bắt buộc |
| HPI31 | Mức thiếu so với mức **mục tiêu** (càng thấp càng tốt) | Σ `MAX(0, target − achieved)` theo từng cặp (người, năng lực) | Σ `target` của các cặp đó |
| Hoàn thành đơn đào tạo | Tỷ lệ hoàn thành đơn đào tạo tới hạn | Σ `MIN(số đã đào tạo, số đặt)` theo từng đơn | Σ số đặt của các đơn **đã nhận và tới hạn trong kỳ** |
| HPI09 | Kỹ năng số, **tự khai qua điều tra** | Người khai "Cơ bản" hoặc "Nâng cao" | Người đã khai kỹ năng số, hồ sơ đã xác nhận |

**Dữ liệu thiếu:**

| Trường hợp | HPI14 | HPI31 |
|---|---|---|
| Năng lực "chưa đủ dữ liệu" hoặc "cần xác minh lại" | Loại **cả người** khỏi tử và mẫu | Chỉ loại **cặp đó**; các năng lực khác của người này vẫn tính |
| Chưa đạt L1 | Tính là không đạt | `achieved = 0`, thiếu trọn `target` |
| Vượt `target` | Đạt | Thiếu 0, không bù cho năng lực khác |
| Đã rút đồng ý | Loại | Loại |

- Hai chỉ số luôn hiện cùng độ phủ: số người đủ kết quả trên số người thuộc diện đánh giá.
- Chú thích trên màn hình: "Đạt tối thiểu không có nghĩa là hết khoảng cách". Ví dụ mọi người đều ở đúng `min` 2, `target` 3: HPI14 là 100%, HPI31 là 33%.
- Đơn đào tạo: "đã nhận" gồm cả đơn đã nhận rồi hoàn thành, nếu bỏ ra thì tử số lớn hơn mẫu số. Tới hạn tính theo ngày cần. Loại đơn chờ duyệt, từ chối, hủy; số đơn hủy và số đơn không ghi ngày cần hiện riêng.
- Phần mềm đã từ chối số đã đào tạo lớn hơn số đặt khi ghi nhận; `MIN` là lớp chặn thứ hai khi tính.
- HPI09 và LOI-01 không thay nhau: một bên tự khai, một bên chấm có minh chứng.
- HPI06, 07, 23, 25 lấy từ số liệu điều tra, chỉ thiếu công thức được duyệt.
