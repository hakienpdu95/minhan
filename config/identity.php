<?php

return [

    /*
     * Khóa HMAC cho person_identifiers.value_hash. Số định danh chỉ có 12 chữ số nên băm không khóa
     * sẽ bị dò ngược dễ dàng. Tách khỏi APP_KEY để đổi APP_KEY không làm mất khả năng chặn trùng.
     */
    'hash_key' => env('IDENTIFIER_HASH_KEY'),

];
