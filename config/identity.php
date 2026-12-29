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

];
