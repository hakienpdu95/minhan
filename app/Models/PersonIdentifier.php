<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Support\RealDataGate;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/**
 * Số định danh cá nhân 12 chữ số. Gán số gốc vào value_encrypted; mã băm và cờ is_synthetic luôn do
 * model tính lại khi lưu nên không thể lệch với giá trị.
 */
class PersonIdentifier extends Model
{
    use HasUuids;

    public const TYPE_NATIONAL_ID = 'national_id';

    protected $fillable = ['value_encrypted'];

    protected $hidden = ['value_encrypted', 'value_hash'];

    protected $attributes = ['type' => self::TYPE_NATIONAL_ID];

    protected function casts(): array
    {
        return [
            'value_encrypted' => 'encrypted',
            'is_synthetic'    => 'boolean',
            'verified_at'     => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $identifier) {
            $value = (string) $identifier->value_encrypted;

            if (! preg_match('/^\d{12}$/D', $value)) {
                throw new DomainException('Số định danh cá nhân phải gồm đúng 12 chữ số.');
            }

            $identifier->is_synthetic = RealDataGate::isSynthetic($value);
            RealDataGate::assertAllowed($identifier->is_synthetic);
            Person::findOrFail($identifier->person_id)->assertAllows(DataCategory::NationalId, ConsentPurpose::LaborStatistics);
            $identifier->value_hash = self::hash($value);
        });
    }

    /** Gắn số định danh cho một người; báo lỗi nếu số này đã thuộc về hồ sơ khác. */
    public static function register(Person $person, string $value): self
    {
        try {
            return $person->identifiers()->create(['value_encrypted' => $value]);
        } catch (UniqueConstraintViolationException) {
            // Không nối ngoại lệ gốc và không nói hồ sơ nào đang giữ số này, để tránh lộ danh tính.
            throw new DomainException('Số định danh đã được đăng ký, hoặc người này đã có số định danh.');
        }
    }

    /** Luôn trả về dòng chính, kể cả khi số định danh nằm ở dòng đã gộp. */
    public static function findPersonByValue(string $value): ?Person
    {
        return self::where('value_hash', self::hash($value))->first()?->person->canonical();
    }

    public static function hash(string $value, string $type = self::TYPE_NATIONAL_ID): string
    {
        $key = (string) config('identity.hash_key');

        if (strlen($key) < 32) {
            throw new RuntimeException('Chưa cấu hình IDENTIFIER_HASH_KEY (tối thiểu 32 ký tự).');
        }

        return hash_hmac('sha256', $type . '|' . $value, $key);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function masked(): string
    {
        return str_repeat('•', 8) . substr($this->value_encrypted, -4);
    }
}
