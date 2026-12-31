<?php

return [
    'name' => 'Evidence',

    /* Máy quét mã độc: none = chưa quét. Tên lạ thì báo lỗi, không âm thầm bỏ qua việc quét. */
    'scanner' => env('EVIDENCE_SCANNER', 'none'),
];
