<?php

namespace Modules\CompetencyFramework\Enums;

/** 05 cấp độ chuẩn năng lực dùng chung cho mọi bộ chuẩn, theo Phụ biểu 6 của Đề án. Chưa đủ dữ liệu thì không có cấp độ nào. */
enum ProficiencyScale: int
{
    case Aware      = 1;
    case Practicing = 2;
    case Proficient = 3;
    case Expert     = 4;
    case Leading    = 5;

    public function code(): string
    {
        return 'L' . $this->value;
    }

    /** Chữ hiển thị của mã trong file: "L3" thành "Thành thạo (3/5)". */
    public static function name(string $code): string
    {
        $level = self::from((int) substr($code, 1));

        return "{$level->label()} ({$level->value}/5)";
    }

    /**
     * Cách viết cấp độ duy nhất trên giao diện và báo cáo: "Thành thạo (3/5)". Mã L1–L5 chỉ dùng trong file nhập xuất và API.
     * 0 = đã chấm mà chưa đạt cấp thấp nhất; null = chưa đủ dữ liệu để chấm. Hai trường hợp không được gộp.
     */
    public static function text(?int $level): string
    {
        return match ($level) {
            null    => 'Chưa đủ dữ liệu',
            0       => 'Chưa đạt cấp nào',
            default => self::from($level)->shortLabel() . " ({$level}/5)",
        };
    }

    public function shortLabel(): string
    {
        return $this === self::Leading ? 'Dẫn dắt' : $this->label();
    }

    /** @return list<string> L1…L5 */
    public static function codes(): array
    {
        return array_map(fn (self $level) => $level->code(), self::cases());
    }

    /** Mô tả chung của cấp độ, dùng khi Bộ chuẩn chưa có mô tả riêng. @return array{behavior: string, autonomy: string} */
    public function defaults(): array
    {
        return ['behavior' => "{$this->label()}: {$this->standard()}", 'autonomy' => "Khả năng tham gia thị trường lao động: {$this->labourMarket()}"];
    }

    /** Cấp độ của một Bộ chuẩn có mô tả riêng, hay chỉ chép mô tả chung. @param array{level: string, behavior: ?string, autonomy: ?string} $level */
    public static function isGeneric(array $level): bool
    {
        return self::tryFrom((int) substr($level['level'], 1))?->defaults() === ['behavior' => $level['behavior'], 'autonomy' => $level['autonomy']];
    }

    public function label(): string
    {
        return match ($this) {
            self::Aware      => 'Nhận biết',
            self::Practicing => 'Thực hành',
            self::Proficient => 'Thành thạo',
            self::Expert     => 'Chuyên gia',
            self::Leading    => 'Dẫn dắt và đổi mới sáng tạo',
        };
    }

    /** Một dòng đủ nghĩa: "Thành thạo (3/5): Làm việc độc lập". */
    public function line(): string
    {
        return "{$this->label()} ({$this->value}/5): {$this->standard()}";
    }

    /** "2 đến 3" hoặc "2-3" thành "Thực hành đến Thành thạo"; không phải cấp độ thì giữ nguyên chữ. */
    public static function range(?string $text): ?string
    {
        if (! preg_match('/^\s*([1-5])(?:\s*(?:-|–|đến)\s*([1-5]))?\s*$/u', (string) $text, $m)) {
            return $text;
        }

        return collect([$m[1], $m[2] ?? $m[1]])->unique()->map(fn ($value) => self::from((int) $value)->label())->implode(' đến ');
    }

    public function standard(): string
    {
        return match ($this) {
            self::Aware      => 'Có kiến thức nền tảng',
            self::Practicing => 'Thực hiện được công việc cơ bản',
            self::Proficient => 'Làm việc độc lập',
            self::Expert     => 'Quản lý, hướng dẫn, giải quyết vấn đề phức tạp',
            self::Leading    => 'Lãnh đạo, kiến tạo và chuyển giao tri thức',
        };
    }

    /** Khả năng tham gia thị trường lao động ở cấp độ này. */
    public function labourMarket(): string
    {
        return match ($this) {
            self::Aware      => 'Học tập, định hướng nghề nghiệp',
            self::Practicing => 'Lao động sơ cấp, nhân viên mới',
            self::Proficient => 'Chuyên viên, kỹ thuật viên',
            self::Expert     => 'Chuyên gia, quản lý',
            self::Leading    => 'Lãnh đạo, chuyên gia cao cấp',
        };
    }
}
