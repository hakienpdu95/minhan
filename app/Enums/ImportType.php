<?php

namespace App\Enums;

use App\Services\Import\LaborProfileImporter;
use App\Services\Import\RecruitmentDemandImporter;
use App\Services\Import\TrainingDataImporter;

/** Các loại file CSV nạp được trên web. */
enum ImportType: string
{
    case Demands   = 'demands';
    case Offerings = 'offerings';
    case Equipment = 'equipment';
    case Labor     = 'labor';

    public function label(): string
    {
        return match ($this) {
            self::Demands   => 'Nhu cầu tuyển dụng',
            self::Offerings => 'Ngành đang dạy',
            self::Equipment => 'Thiết bị thực hành',
            self::Labor     => 'Hồ sơ lao động',
        };
    }

    public function permission(): PermissionEnum
    {
        return match ($this) {
            self::Demands                    => PermissionEnum::DEMAND_MANAGE,
            self::Offerings, self::Equipment => PermissionEnum::TRAINING_DATA_MANAGE,
            self::Labor                      => PermissionEnum::LABOR_MANAGE,
        };
    }

    /** File mẫu trong docs/mau-nap-csv. */
    public function template(): string
    {
        return match ($this) {
            self::Demands   => 'nhu-cau-tuyen-dung.csv',
            self::Offerings => 'nganh-dang-day.csv',
            self::Equipment => 'thiet-bi-thuc-hanh.csv',
            self::Labor     => 'ho-so-lao-dong.csv',
        };
    }

    /** Nguồn ghi cho số liệu nạp từ web, trùng với nguồn của form nhập tay. */
    public function sourceCode(): string
    {
        return $this === self::Labor ? 'KHAO-SAT' : 'DOANH-NGHIEP';
    }

    /** Mẫu LIKE cho cột import_batches.dataset. */
    public function dataset(): string
    {
        return match ($this) {
            self::Demands   => RecruitmentDemandImporter::DATASET,
            self::Offerings => 'training_offerings',
            self::Equipment => 'training_equipment',
            self::Labor     => 'labor:%',
        };
    }

    /** @return array{0: list<string>, 1: list<string>} cột bắt buộc phải có trong file, cột có thể bỏ */
    public function columns(): array
    {
        return match ($this) {
            self::Demands => [RecruitmentDemandImporter::COLUMNS, RecruitmentDemandImporter::OPTIONAL],
            self::Labor   => [LaborProfileImporter::COLUMNS, LaborProfileImporter::OPTIONAL],
            default       => array_slice(TrainingDataImporter::TYPES[$this->value], 1),
        };
    }

    /** @return array<string, string> cột => cách điền */
    public function guide(): array
    {
        $values = fn (string $enum) => implode('; ', array_map(fn ($case) => "{$case->value} = {$case->label()}", $enum::cases()));
        $flag   = '1 = có, 0 = không';
        $tax    = 'Mã số thuế của tổ chức';
        $job    = 'Mã nghề cấp 4–5 trong Danh mục nghề nghiệp, ví dụ 2511';
        $ward   = 'Mã xã đủ 5 chữ số, kể cả số 0 ở đầu';
        $province = 'Mã tỉnh đủ 2 chữ số của xã trên, ví dụ 25 = Phú Thọ. Bỏ trống được; nếu ghi thì phải khớp với ward_code';
        $major  = 'Mã ngành trong Danh mục ngành đào tạo';
        $count  = 'Số nguyên, không có dấu phân cách';

        return match ($this) {
            self::Demands => [
                'tax_code' => $tax, 'job_category_code' => $job, 'ward_code' => $ward . ' (nơi làm việc)', 'province_code' => $province, 'quantity' => 'Số người cần tuyển, từ 1 trở lên',
                'salary_min' => 'Đồng/tháng, chỉ gồm chữ số', 'salary_max' => 'Đồng/tháng, chỉ gồm chữ số',
                'min_qualification_level' => $values(QualificationLevel::class), 'required_skills' => 'Mô tả ngắn, tối đa 500 ký tự',
                'needed_by' => 'Năm-tháng-ngày, ví dụ 2027-06-30', 'competency_codes' => 'Mã năng lực, cách nhau bằng dấu chấm phẩy',
            ],
            self::Offerings => [
                'tax_code' => $tax, 'education_level' => $values(EducationLevel::class), 'major_code' => $major, 'job_category_code' => $job,
                'enrollment_quota' => $count, 'graduates' => $count,
            ],
            self::Equipment => [
                'tax_code' => $tax, 'name' => 'Tên thiết bị', 'quantity' => $count, 'usable_quantity' => $count . ', không lớn hơn quantity',
                'education_level' => 'Bắt buộc khi có major_code. ' . $values(EducationLevel::class), 'major_code' => $major . '; bỏ trống nếu dùng chung',
            ],
            self::Labor => [
                'national_id' => 'Số định danh 12 chữ số của người đã có phiếu đồng ý. Hiện chỉ nhận số giả lập bắt đầu bằng 9999',
                'birth_year' => 'Bốn chữ số', 'employment_status' => $values(EmploymentStatus::class), 'formality' => $values(EmploymentFormality::class),
                'is_grassroots_official' => $flag, 'is_disabled' => $flag . '. Cần có đồng ý riêng cho thông tin này', 'job_category_code' => $job, 'ward_code' => $ward, 'province_code' => $province,
                'qualification_level' => $values(QualificationLevel::class), 'major_code' => $major . ', theo qualification_level',
                'digital_skill_level' => $values(DigitalSkillLevel::class), 'social_insurance' => $values(SocialInsurance::class), 'wants_training' => $flag,
                'training_level' => 'Bắt buộc khi có training_major_code. ' . $values(EducationLevel::class), 'training_major_code' => $major . ' muốn học',
                'gender' => $values(Gender::class), 'trade_experience_years' => 'Số năm làm nghề, tính tới ngày cuối kỳ, từ 0 đến 70',
                'is_skilled_uncertified' => 'Có tay nghề dù không có bằng cấp, chỉ ghi khi trình độ là untrained hoặc trained_uncertified. ' . $flag,
            ],
        };

    }

    /** @return list<string> cột phải có giá trị ở mọi dòng */
    public function required(): array
    {
        return match ($this) {
            self::Demands   => ['tax_code', 'job_category_code', 'ward_code', 'quantity'],
            self::Offerings => ['tax_code', 'education_level', 'major_code'],
            self::Equipment => ['tax_code', 'name', 'quantity'],
            self::Labor     => ['national_id'],
        };
    }
}
