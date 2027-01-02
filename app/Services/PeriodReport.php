<?php

namespace App\Services;

use App\Enums\AreaType;
use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\QualificationLevel;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SocialInsurance;
use App\Models\IndicatorValue;
use App\Models\ReportingPeriod;
use DomainException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Báo cáo của một kỳ đã chốt, xuất ra file. Excel và PDF dùng chung sections() nên không lệch số nhau.
 * Chỉ ghép số đã công bố trên Trang điều hành và bảng Cung – cầu, đã ẩn nhóm ít người; không đọc hồ sơ lao động.
 */
class PeriodReport
{
    public const HIDDEN = 'Ẩn';

    public const NONE = '–';

    public function __construct(private readonly ExecutiveOverview $overview, private readonly SupplyDemandReport $report, private readonly IndicatorBoard $board) {}

    public static function available(ReportingPeriod $period): bool
    {
        return $period->status === ReportingPeriodStatus::Locked;
    }

    /** @return list<array{sheet: string, title: string, note: ?string, columns: list<string>, rows: list<list<int|float|string>>}> số thực là tỷ lệ % */
    public function sections(ReportingPeriod $period): array
    {
        $report = self::available($period) ? $this->report->forPeriod($period, null) : ['frozen' => false];
        if (! $report['frozen']) {
            throw new DomainException('Chỉ xuất được báo cáo của kỳ đã chốt.');
        }
        $data = $this->overview->for($period, $this->overview->periods());
        $now  = $data['now'];

        return [
            $this->section('Tổng hợp', 'Số liệu chính', 'Mọi số đã lưu lúc chốt kỳ, kể cả đơn đặt hàng đào tạo; đơn gửi hoặc hoàn thành sau đó không tính vào đây.', ['Nội dung', 'Số liệu'], [
                ['Hồ sơ lao động đã xác nhận', $this->people($now['total'])],
                ...($report['entered'] === null ? [] : [['Hồ sơ đã nhập, gồm cả hồ sơ chờ xác nhận không tính vào báo cáo', $report['entered']]]),
                ['Đang làm việc', $this->people($report['status'][EmploymentStatus::Employed->value])],
                ['Đang tìm việc', $this->people($now['seeking'])],
                ['Tỷ lệ tìm việc trong số người làm việc và tìm việc (%)', $this->known($now['rate'])],
                ['Lao động qua đào tạo, trong lực lượng lao động đã khai trình độ (%)', $this->known($now['trained_rate'])],
                ['Có bằng cấp, chứng chỉ, trong lực lượng lao động đã khai trình độ (%)', $this->known($report['certified_rate'])],
                ['Cần tuyển', $now['demand']],
                ['Cần tuyển, đã xác nhận', $now['confirmed']],
                ['Còn thiếu, cộng các nghề đang thiếu', $this->known($now['shortage'])],
                ['Số nghề đang thiếu', $this->known($now['short_jobs'])],
                ['Số nghề bị ẩn số nên không tính vào phần thiếu', $now['hidden_jobs']],
                ['Chỉ tiêu tuyển sinh đã xác nhận', $this->known($now['quota'])],
                ['Doanh nghiệp đã đặt hàng đào tạo', $this->known($now['orders']['ordered'] ?? null)],
                ['Cơ sở đào tạo đã nhận', $this->known($now['orders']['taken'] ?? null)],
                ['Đã đào tạo xong theo đơn', $this->known($now['orders']['trained'] ?? null)],
            ]),
            $this->section('So sánh các kỳ', 'So sánh giữa các kỳ đã chốt', 'Số hồ sơ thay đổi theo mức độ thu thập, nên tăng giảm chưa chắc là biến động của thị trường lao động.',
                ['Kỳ', 'Hồ sơ', 'Đang tìm việc', 'Cần tuyển', 'Còn thiếu', 'Tỷ lệ tìm việc (%)', 'Qua đào tạo (%)', 'Chỉ tiêu đào tạo', 'Đã đào tạo theo đơn'],
                array_map(fn ($row) => [$row['period']->code, $this->people($row['total']), $this->people($row['seeking']), $row['demand'], $this->known($row['shortage']),
                    $this->known($row['rate']), $this->known($row['trained_rate']), $this->known($row['quota']), $this->known($row['orders']['trained'] ?? null)], array_values(array_filter($data['history'], fn ($row) => $row['frozen'])))),
            $this->indicators($period),
            ...$this->laborSections($report),
            $this->supplyDemand('Theo nhóm nghề', 'Cung – cầu theo nhóm nghề', 'Người đang tìm việc tính theo nghề họ muốn làm.', 'Nhóm nghề', $report['jobs'], true),
            ...($report['matches'] === null ? [] : [
                $this->supplyDemand('Theo nghề', 'So khớp theo nghề', 'Chỉ gồm nghề đang có nhu cầu tuyển. So về số người, chưa xét trình độ hay năng lực.', 'Nghề', $report['matches'], false),
                $this->section('Năng lực yêu cầu', 'Năng lực được yêu cầu', 'Một người cần tuyển có thể tính ở nhiều năng lực. "Nháp" là bộ chuẩn chưa được duyệt.', ['Năng lực', 'Số người cần tuyển', 'Yêu cầu từ cấp Thành thạo'],
                    array_map(fn ($row) => [$row['name'], $row['needed'], $row['advanced']], $report['skills'])),
            ]),
            ...$this->trainingSections($report),
            ...$this->corrections($report['corrections']),
            $this->supplyDemand('Theo xã, phường', 'Cung – cầu theo xã, phường', 'Người lao động tính theo nơi ở, nhu cầu tuyển tính theo nơi làm việc.', 'Xã, phường', $report['wards'], true),
        ];
    }

    /** @return list<string> ghi chú bắt buộc đi kèm mọi file */
    public function notes(ReportingPeriod $period): array
    {
        return [
            'Số liệu thử nghiệm: hồ sơ lao động trong hệ thống hiện là dữ liệu giả lập, không dùng làm số liệu chính thức.',
            'Số đã lưu lúc chốt kỳ ' . $period->locked_at->format('d/m/Y H:i') . '.',
            '"' . self::HIDDEN . '" là nhóm dưới ' . config('reporting.min_cell_size') . ' người, hoặc nhóm ẩn thêm để không suy ngược ra được. "' . self::NONE . '" là chưa tính được hoặc kỳ đó không lưu số.',
            'Trừ bảng Chỉ số, đây là số vận hành, chưa phải chỉ tiêu HPI chính thức. Bảng Chỉ số chỉ gồm chỉ số có công thức đã phê duyệt lúc chốt kỳ.',
        ];
    }

    public function writeExcel(ReportingPeriod $period, string $path): void
    {
        $sections = $this->sections($period);
        $bold     = (new Style())->setFontBold();
        $writer   = new Writer();
        $writer->openToFile($path);
        foreach ($sections as $i => $section) {
            $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($section['sheet']);
            $sheet->setColumnWidth(60, 1);
            $sheet->setColumnWidthForRange(18, 2, 10);
            $lines = $i === 0 ? ["Báo cáo {$period->name} ({$period->code})", ...$this->notes($period), ''] : [];
            foreach ([...$lines, $section['title'], ...array_filter([$section['note']])] as $line) {
                $writer->addRow(new Row([$this->cell($line)], $line === $section['title'] || $line === ($lines[0] ?? null) ? $bold : null));
            }
            $writer->addRow(new Row(array_map($this->cell(...), $section['columns']), $bold));
            foreach ($section['rows'] as $row) {
                $writer->addRow(new Row(array_map($this->cell(...), $row)));
            }
        }
        $writer->close();
    }

    /** Chữ luôn ghi thành ô chữ: để thư viện tự đoán thì chữ bắt đầu bằng "=" sẽ thành công thức. */
    private function cell(int|float|string $value): Cell
    {
        return is_string($value) ? new StringCell($value, null)
            : new NumericCell($value, (new Style())->setFormat(is_float($value) ? '0.0' : '#,##0'));
    }

    /** Chỉ lấy chỉ số có công thức đã phê duyệt lúc chốt kỳ; số theo dõi chỉ xem được trên trang Chỉ số. */
    private function indicators(ReportingPeriod $period): array
    {
        $items    = $this->board->system($period);
        $approved = array_filter($items, fn ($item) => $item['status'] === IndicatorValue::APPROVED && $item['state'] !== IndicatorBoard::MISSING);
        $note     = match (true) {
            array_column($items, 'state', 'state') === [IndicatorBoard::MISSING => IndicatorBoard::MISSING] => 'Kỳ này chốt trước khi có phần chỉ số: chưa lưu đủ chi tiết để tính.',
            $approved === [] => 'Chưa có chỉ số nào được phê duyệt công thức lúc chốt kỳ. Số theo dõi xem ở trang Chỉ số.',
            default          => 'Chỉ gồm chỉ số có công thức đã phê duyệt lúc chốt kỳ.',
        };

        return $this->section('Chỉ số', 'Chỉ số có công thức đã phê duyệt', $note, ['Chỉ số', 'Giá trị', 'Đơn vị tính', 'Độ phủ (%)', 'Loại số liệu', 'Văn bản phê duyệt'], array_map(fn ($item) => [
            "{$item['name']} ({$item['code']})", $item['value'] === null ? match ($item['state']) { IndicatorBoard::HIDDEN => self::HIDDEN, IndicatorBoard::NOT_DUE => 'Chưa có đơn tới hạn', default => self::NONE } : (float) $item['value'], $item['unit'], $this->known($item['coverage']),
            $item['sample'] ? 'Số mẫu' : 'Số thật', $item['approval_ref'] ?? self::NONE], array_values($approved)));
    }

    private function laborSections(array $report): array
    {
        $groups = ['Tình trạng việc làm' => [$report['status'], EmploymentStatus::cases()], 'Hình thức việc làm của người đang làm' => [$report['formality'], EmploymentFormality::cases()]];
        if ($report['profile'] !== null) {
            $groups += [
                'Trình độ chuyên môn' => [$report['profile']['qualification'], QualificationLevel::cases()],
                'Kỹ năng số'          => [$report['profile']['digital'], DigitalSkillLevel::cases()],
                'Bảo hiểm xã hội'     => [$report['profile']['insurance'], SocialInsurance::cases()],
                'Nhu cầu học nghề'    => [$report['profile']['wants'], ['yes' => 'Có nhu cầu', 'no' => 'Không có nhu cầu']],
            ];
            // Kỳ chốt trước khi có các cách chia này thì không có số.
            $groups += array_filter([
                'Giới tính'               => [$report['profile']['gender'], Gender::cases()],
                'Thành thị, nông thôn'    => [$report['profile']['area'], AreaType::cases()],
                'Có tay nghề nhưng không có văn bằng, từ ' . config('reporting.skilled_min_years') . ' năm làm nghề' => [$report['profile']['skilled'], ['yes' => 'Có', 'no' => 'Không']],
            ], fn (array $group) => $group[0] !== null);
        }
        $rows = [];
        foreach ($groups as $group => [$counts, $names]) {
            $names = is_object(reset($names)) ? array_combine(array_column($names, 'value'), array_map(fn ($case) => $case->label(), $names)) : $names;
            foreach ($names + [SupplyDemandReport::UNKNOWN => 'Chưa có thông tin'] as $key => $name) {
                if (array_key_exists($key, $counts) && ($key !== SupplyDemandReport::UNKNOWN || $counts[$key] !== 0)) {
                    $rows[] = [$name, $group, $this->people($counts[$key])];
                }
            }
        }

        return [$this->section('Lao động', 'Cơ cấu lao động', $report['profile'] === null ? 'Kỳ này chốt trước khi hệ thống lưu số về trình độ, kỹ năng số, BHXH.' : 'Theo thông tin người lao động khai.' . ($report['labor_force'] ? ' Trình độ và kỹ năng số chỉ tính người đang làm việc hoặc đang tìm việc.' : ''), ['Nhóm', 'Cách chia', 'Số người'], $rows)];
    }

    /** Số gốc luôn đi cùng số sau đính chính, để người đọc bản cũ đối chiếu được. */
    private function corrections(array $cells): array
    {
        return $cells === [] ? [] : [$this->section('Đính chính', 'Các số đã đính chính sau khi chốt', 'Mọi bảng trong báo cáo này dùng số sau đính chính.', ['Con số', 'Số gốc', 'Số sau đính chính', 'Chênh lệch'],
            array_map(fn ($cell) => [PublishedFigures::label($cell->dimension, $cell->item_key, $cell->metric, $cell->item_name), $this->people($cell->original), $this->people($cell->value),
                $cell->value === null || $cell->original === null ? self::HIDDEN : $cell->value - $cell->original], $cells))];
    }

    private function trainingSections(array $report): array
    {
        if ($report['training_jobs'] === null) {
            return [];
        }
        $note = $report['offerings'] === null ? 'Số do cơ sở đào tạo tự khai, chưa qua xác nhận.' : "Chỉ tính ngành đào tạo đã xác nhận ({$report['offerings_confirmed']}/{$report['offerings']} ngành).";
        $name = fn (array $row, string $unknown) => $row['key'] === SupplyDemandReport::UNKNOWN ? $unknown : $row['name'];

        return [
            $this->section('Đào tạo theo nghề', 'Nhu cầu đã xác nhận và đào tạo, theo nhóm nghề', $note, ['Nhóm nghề', 'Cần tuyển, đã xác nhận', 'Chỉ tiêu tuyển sinh', 'Tốt nghiệp trong kỳ'],
                array_map(fn ($row) => [$name($row, 'Ngành chưa gắn nghề'), $row['confirmed'], $this->known($row['quota']), $this->known($row['graduates'])], $report['training_jobs'])),
            $this->section('Học nghề', 'Nhu cầu học nghề và chỉ tiêu, theo lĩnh vực đào tạo', "Từ sơ cấp đến cao đẳng. {$note}", ['Lĩnh vực', 'Người muốn học', 'Chỉ tiêu tuyển sinh'],
                array_map(fn ($row) => [$name($row, 'Chưa chọn nghề muốn học'), $this->people($row['wants']), $this->known($row['quota'])], $report['training_fields'])),
        ];
    }

    private function supplyDemand(string $sheet, string $title, string $note, string $column, array $rows, bool $employed): array
    {
        return $this->section($sheet, $title, $note . ' Chênh lệch dương là thiếu người, âm là dư.', [$column, ...($employed ? ['Đang làm việc'] : []), 'Đang tìm việc', 'Cần tuyển', 'Chênh lệch'],
            array_map(fn ($row) => [$row['name'], ...($employed ? [$this->people($row['employed'])] : []), $this->people($row['unemployed']), $row['demand'], $this->known($row['gap'])], $rows));
    }

    private function section(string $sheet, string $title, ?string $note, array $columns, array $rows): array
    {
        return compact('sheet', 'title', 'note', 'columns', 'rows');
    }

    private function people(?int $n): int|string
    {
        return $n ?? self::HIDDEN;
    }

    private function known(int|float|null $n): int|float|string
    {
        return $n ?? self::NONE;
    }
}
