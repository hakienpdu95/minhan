<?php

return [

    /*
     * Khóa HMAC cho person_identifiers.value_hash. Số định danh chỉ có 12 chữ số nên băm không khóa
     * sẽ bị dò ngược dễ dàng. Tách khỏi APP_KEY để đổi APP_KEY không làm mất khả năng chặn trùng.
     */
    'hash_key' => env('IDENTIFIER_HASH_KEY'),

    /*
     * Phiên bản mẫu điều khoản đồng ý đang dùng. Mẫu chính thức chưa được duyệt; khi có thì đổi giá trị này,
     * các bản ghi cũ vẫn giữ phiên bản đã ký.
     */
    'consent_policy_version' => 'mau-tam-chua-duyet',

    /* Điều khoản riêng của phiếu đồng ý Bản sao số, ký tách khỏi phiếu thống kê lao động. Cũng đang là mẫu tạm. */
    'twin_consent_policy_version' => 'ban-sao-so-mau-tam-chua-duyet',

    /*
     * Số ngày chờ sau khi người dân rút toàn bộ đồng ý thì xóa họ tên, số định danh (lệnh identity:erase-withdrawn, chạy hằng đêm).
     * Để trống = tắt. Chỉ đặt khi đơn vị triển khai đã duyệt thời hạn: xóa rồi không khôi phục được.
     */
    'erase_after_withdrawal_days' => env('IDENTITY_ERASE_AFTER_DAYS'),

];
