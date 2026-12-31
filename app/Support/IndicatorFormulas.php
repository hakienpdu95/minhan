<?php

namespace App\Support;

/**
 * Công thức các chỉ số mà hệ thống tự tính, cùng cách đọc. Đây là nguồn duy nhất: màn hình, bản ghi phê duyệt và IndicatorCalculator dùng chung.
 * Phê duyệt công thức là phê duyệt đúng câu chữ ở đây; sửa câu chữ thì bản phê duyệt cũ hết hiệu lực (xem Indicator::isApproved()).
 */
final class IndicatorFormulas
{
    private const LABOR_FORCE = 'Lực lượng lao động (đang làm việc hoặc đang tìm việc) có hồ sơ đã xác nhận, mỗi người một lần';

    private const POSITIONS = 'Theo lượt đánh giá vị trí: người giữ hai vị trí được tính ở cả hai.';

    /** mã => multiplier, unit, numerator, denominator, coverage (tên của độ phủ), missing (phần còn lại), reading (cách đọc) */
    private const ALL = [
        'HPI06' => [100, '%', self::LABOR_FORCE . ', đã khai trình độ và không phải "chưa qua đào tạo"', self::LABOR_FORCE . ', đã khai trình độ', 'người đã khai trình độ', 'chưa khai', 'Gồm cả người học nghề mà không có văn bằng.'],
        'HPI07' => [100, '%', self::LABOR_FORCE . ', có văn bằng hoặc chứng chỉ', self::LABOR_FORCE . ', đã khai trình độ', 'người đã khai trình độ', 'chưa khai', 'Không gồm người học nghề mà không có văn bằng.'],
        'HPI09' => [100, '%', self::LABOR_FORCE . ', tự khai kỹ năng số từ mức cơ bản', self::LABOR_FORCE . ', đã khai kỹ năng số', 'người đã khai kỹ năng số', 'chưa khai', 'Người lao động tự khai, chưa qua kiểm tra.'],
        'HPI23' => [100, '%', 'Người đang tìm việc, hồ sơ đã xác nhận', self::LABOR_FORCE, 'hồ sơ đã khai tình trạng việc làm', 'chưa khai', 'Chỉ tính trong số hồ sơ thu thập được, không phải kết quả điều tra chọn mẫu.'],
        'HPI25' => [1, 'chỗ cần tuyển cho mỗi người tìm việc', 'Số người cần tuyển trong nhu cầu đã xác nhận', 'Người đang tìm việc, hồ sơ đã xác nhận', 'chỗ cần tuyển đã xác nhận', 'mới là dự kiến', 'Bằng 1 là cân bằng, trên 1 là thiếu người, dưới 1 là thiếu việc. Số chung có thể cân bằng trong khi từng nghề vẫn lệch.'],
        'HPI14' => [100, '%', 'Người đạt mức tối thiểu ở mọi năng lực bắt buộc của vị trí', 'Người giữ vị trí có kết quả dùng được ở mọi năng lực bắt buộc, theo bản tổng hợp khoảng cách đã chốt mới nhất của từng đơn vị và vị trí', 'người đủ kết quả ở mọi năng lực bắt buộc', 'chưa đủ', self::POSITIONS],
        'HPI31' => [100, '%', 'Tổng số cấp còn thiếu so với mục tiêu, cộng qua mọi người và mọi năng lực bắt buộc', 'Tổng số cấp mục tiêu của những người đó, theo bản tổng hợp khoảng cách đã chốt mới nhất của từng đơn vị và vị trí', 'lượt năng lực có kết quả dùng được', 'chưa có', 'Bằng 0% là mọi người đạt mục tiêu; càng cao càng thiếu. ' . self::POSITIONS],
        'DON-DT' => [100, '%', 'Người đã đào tạo trong các đơn hoàn thành', 'Người trong các đơn cơ sở đã nhận, đang học hoặc hoàn thành, có ngày cần nằm trong kỳ và đã tới hạn hoặc đã hoàn thành sớm', 'đơn có ghi ngày cần', 'chưa ghi', 'Xếp kỳ theo ngày cần. Đơn trễ hạn vẫn nằm trong mẫu số; đơn chưa tới hạn thì chưa tính.'],
    ];

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::ALL);
    }

    /** @return array{multiplier: int, unit: string, numerator: string, denominator: string, coverage: string, missing: string, reading: string}|null */
    public static function find(string $code): ?array
    {
        return isset(self::ALL[$code]) ? array_combine(['multiplier', 'unit', 'numerator', 'denominator', 'coverage', 'missing', 'reading'], self::ALL[$code]) : null;
    }
}
