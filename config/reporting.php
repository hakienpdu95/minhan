<?php

return [

    /* Tỉnh triển khai (mã đơn vị hành chính), dùng cho danh sách xã khi nhập liệu. */
    'province_code' => '25',

    /* Nhóm có số người từ 1 tới dưới ngưỡng này bị ẩn khỏi bảng tổng hợp để không lộ danh tính. */
    'min_cell_size' => 5,

    /* Số năm làm nghề tối thiểu để người có tay nghề nhưng không có văn bằng được tính là lao động lành nghề. */
    'skilled_min_years' => 3,

    /* Nhắc nộp số liệu trước hạn bấy nhiêu ngày. */
    'remind_days_before' => [7, 1],

];
