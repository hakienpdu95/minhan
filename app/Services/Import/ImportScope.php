<?php

namespace App\Services\Import;

use DomainException;

/** Giới hạn của một lần nạp từ giao diện web. Lệnh import:* không truyền đối tượng này nên không bị giới hạn. */
final readonly class ImportScope
{
    /**
     * @param  string|null  $organizationId  tổ chức có số liệu trong file; null = file gồm nhiều tổ chức (super-admin)
     * @param  string|null  $taxCode  mọi dòng phải mang mã số thuế này; null = không giới hạn
     * @param  list<string>|null  $wardCodes  chỉ nhận hồ sơ thuộc các xã này; null = không giới hạn
     * @param  string|null  $key  tách lô của người nạp có phạm vi khác nhau dù file giống hệt nhau
     */
    public function __construct(
        public ?string $organizationId,
        public string $fileName,
        public ?string $taxCode = null,
        public ?array $wardCodes = null,
        public ?string $key = null,
    ) {}

    public function assertTaxCode(string $taxCode): void
    {
        if ($this->taxCode !== null && $taxCode !== $this->taxCode) {
            throw new DomainException('Mã số thuế không phải của tổ chức bạn.');
        }
    }

    /** @param  string|null  ...$wardCodes  xã đang lưu (nếu có hồ sơ) và xã sẽ ghi */
    public function assertWards(?string ...$wardCodes): void
    {
        foreach ($this->wardCodes === null ? [] : $wardCodes as $code) {
            if (! in_array($code, $this->wardCodes, true)) {
                throw new DomainException('Hồ sơ không thuộc xã bạn phụ trách, hoặc thiếu mã xã (ward_code).');
            }
        }
    }
}
