<?php

namespace Modules\CompetencyFramework\Services;

/** Kết quả một lần nhập khung: những gì sẽ đổi, cảnh báo và lỗi. Có lỗi thì không ghi gì. */
final class FrameworkImportReport
{
    public string $reference = '';

    /** Chủ của khung, để hiện ở bước xem trước. */
    public string $owner = '';

    public bool $isNew = false;

    public ?string $frameworkId = null;

    public int $created = 0;

    public int $updated = 0;

    public int $unchanged = 0;

    /** @var list<string> */
    public array $changes = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @var list<array{where: string, message: string}> */
    public array $errors = [];

    public function error(string $where, string $message): void
    {
        $this->errors[] = compact('where', 'message');
    }

    public function hasChanges(): bool
    {
        return $this->changes !== [];
    }
}
