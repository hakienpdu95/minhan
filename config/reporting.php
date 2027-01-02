<?php

return [

    /*
     * Mã tỉnh triển khai (hai chữ số, theo danh mục đơn vị hành chính), dùng cho danh sách xã và địa bàn khi nhập liệu. Để trống nếu không triển khai theo
     * một tỉnh: khi đó không có luồng theo xã và không chọn sẵn tỉnh. Chốt kỳ có lưu chỉ số nên vẫn phải khai trước lần chốt đầu tiên.
     */
    'province_code' => env('REPORTING_PROVINCE_CODE') ?: null,

    /* Nhóm có số người từ 1 tới dưới ngưỡng này bị ẩn khỏi bảng tổng hợp để không lộ danh tính. */
    'min_cell_size' => 5,

    /* Kỳ chưa chốt: số người đưa cho người ngoài đơn vị được làm tròn tới bội của số này; 1 = không làm tròn. */
    'open_period_rounding' => 5,

    /* Trang xem số toàn hệ thống của kỳ chưa chốt dùng chung kết quả trong bấy nhiêu giây; 0 = luôn tính lại. */
    'shared_seconds' => 60,

    /* Số năm làm nghề tối thiểu để người có tay nghề nhưng không có văn bằng được tính là lao động lành nghề. */
    'skilled_min_years' => 3,

    /* Tên gọi của số tổng hợp mọi đơn vị trên các trang: "Toàn hệ thống", "Toàn tỉnh", "Toàn doanh nghiệp"... */
    'scope_label' => env('REPORTING_SCOPE_LABEL', 'Toàn hệ thống'),

    /* Cơ quan kiểm tra và xác nhận số liệu các đơn vị nộp, ví dụ "Sở Nội vụ". Cũng là tên vai trò của cơ quan đó. */
    'reviewer_label' => env('REPORTING_REVIEWER_LABEL', 'Cơ quan quản lý lao động'),

    /* Tên vai trò của người thu thập và tra cứu số liệu theo địa bàn được gán, ví dụ "Cán bộ xã, phường". */
    'area_officer_label' => env('REPORTING_AREA_OFFICER_LABEL', 'Cán bộ địa bàn'),

    /* Chỉ số có độ phủ dưới bấy nhiêu phần trăm thì ghi là chưa đại diện. */
    'min_coverage' => 50,

    /* Nhắc nộp số liệu trước hạn bấy nhiêu ngày. */
    'remind_days_before' => [7, 1],

];
