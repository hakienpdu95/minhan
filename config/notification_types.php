<?php

/**
 * Notification type catalog — used by the preferences UI.
 *
 * Structure: [ 'Group Label' => [ 'event_type' => 'Human label' ] ]
 * Defaults when no preference record exists: channel_db=true, channel_mail=false, channel_push=false.
 */
return [
    'Kỳ số liệu' => [
        'period_opened'       => 'Mở kỳ mới',
        'period_due_soon'     => 'Sắp tới hạn nộp',
        'submission_returned' => 'Phần số liệu của đơn vị bị trả lại',
        'period_pending'      => 'Kỳ chờ duyệt',
        'period_returned'     => 'Kỳ bị trả lại',
        'period_locked'       => 'Kỳ đã chốt',
        'period_correction'   => 'Đính chính số liệu',
    ],
    'Kết nối đào tạo' => [
        'training_order_placed'   => 'Có đơn đặt hàng đào tạo',
        'training_order_answered' => 'Đơn đặt hàng được trả lời',
    ],
];
