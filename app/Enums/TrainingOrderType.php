<?php

namespace App\Enums;

enum TrainingOrderType: string
{
    /** Đào tạo người mới cho nhu cầu tuyển dụng; tính vào số thiếu người toàn tỉnh. */
    case Recruitment = 'recruitment';

    /** Đào tạo nâng cao cho người đang làm, theo bản tổng hợp khoảng cách; không liên quan số thiếu người. */
    case Upskilling = 'upskilling';
}
