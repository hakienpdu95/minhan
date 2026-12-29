<?php

namespace App\Models;

use App\Enums\EducationLevel;
use App\Models\Concerns\IsTrainingData;
use DomainException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Normalizer;

/** Thiết bị thực hành của cơ sở đào tạo trong kỳ. Mỗi tên thiết bị một dòng; chưa có danh mục thiết bị chuẩn nên tên là chữ tự do. */
class TrainingEquipment extends Model
{
    use IsTrainingData;

    public const DETAILS = ['name', 'academic_major_id', 'quantity', 'usable_quantity'];

    protected $table = 'training_equipment';

    protected $fillable = [
        'organization_id', 'period_id', 'name', 'academic_major_id', 'quantity', 'usable_quantity',
        'data_source_id', 'import_batch_id', 'entered_by',
    ];

    protected $attributes = ['academic_major_id' => null, 'usable_quantity' => null, 'import_batch_id' => null, 'entered_by' => null];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'usable_quantity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $equipment) {
            if ($equipment->share()->exists()) {
                throw new DomainException('Thiết bị đã đăng ký chia sẻ, không xóa được.');
            }
        });
        static::saving(function (self $equipment) {
            if ($equipment->name === '' || mb_strlen($equipment->name) > 255) {
                throw new DomainException('Tên thiết bị phải có từ 1 đến 255 ký tự.');
            }
            $equipment->assertCounts(['quantity' => 'Số lượng thiết bị', 'usable_quantity' => 'Số còn sử dụng được']);
            if ($equipment->usable_quantity !== null && $equipment->usable_quantity > $equipment->quantity) {
                throw new DomainException('Số còn sử dụng được không được lớn hơn số lượng hiện có.');
            }
            if ($equipment->academic_major_id !== null && $equipment->isDirty('academic_major_id')) {
                self::assertMajor($equipment->academic_major_id, EducationLevel::cases(), 'Chọn ngành, nghề cụ thể đang có hiệu lực trong danh mục.');
            }
        });
    }

    public function share(): HasOne
    {
        return $this->hasOne(EquipmentShare::class);
    }

    /** Cùng một tên gõ khác khoảng trắng, chữ đầu hoặc bộ gõ dấu thì vẫn là một thiết bị. */
    public static function normalizeName(string $name): string
    {
        return Str::ucfirst(Str::squish(Normalizer::normalize($name) ?: $name));
    }

    protected function name(): Attribute
    {
        return Attribute::set(fn (?string $value) => self::normalizeName((string) $value));
    }
}
