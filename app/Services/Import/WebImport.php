<?php

namespace App\Services\Import;

use App\Enums\ImportType;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use App\Support\RealDataGate;
use Carbon\Carbon;
use DomainException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\ActivityLog\Core\ActivityLogger;

/**
 * Nạp file CSV từ web theo hai bước: xem trước rồi mới ghi.
 *
 * Xem trước chạy đúng phần nạp thật trong một transaction rồi hủy, nên kết quả không thể lệch với luật khi ghi.
 * Giữa hai bước, file được mã hóa trên đĩa riêng tư, chỉ người tải lên mở được, và bị xóa khi ghi, khi hủy hoặc khi hết hạn.
 */
class WebImport
{
    /** Để một lần xem trước hoặc ghi nằm gọn trong giới hạn thời gian của một yêu cầu web. */
    public const MAX_ROWS = 2000;

    public const TTL_MINUTES = 60;

    private const DIRECTORY = 'imports';

    public function __construct(
        private readonly ImportBatchRunner $runner,
        private readonly LaborProfileImporter $labor,
        private readonly RecruitmentDemandImporter $demands,
        private readonly TrainingDataImporter $training,
    ) {}

    /**
     * @param  string|null  $organizationId  tổ chức của người nạp; với super-admin là tổ chức được chọn, hoặc null
     * @return string mã của file đang chờ ghi
     */
    public function stage(ImportType $type, UploadedFile $file, ReportingPeriod $period, DataSource $source, string $cutoff, ?string $organizationId, User $user): string
    {
        $this->purge();
        $period->assertEditable();
        $this->scope($type, $organizationId, '', $user);

        $rows = $this->runner->read($file->getRealPath(), ...$type->columns());
        if ($rows === []) {
            throw new DomainException('File không có dòng dữ liệu nào.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new DomainException('File có ' . number_format(count($rows), 0, ',', '.') . ' dòng, tối đa ' . number_format(self::MAX_ROWS, 0, ',', '.') . ' dòng mỗi file. Hãy tách thành nhiều file.');
        }
        if ($type === ImportType::Labor) {
            // Chặn trước khi lưu: số định danh thật không được nằm trên đĩa, kể cả dạng mã hóa.
            foreach ($rows as $row) {
                RealDataGate::assertAllowed(! ctype_digit($row['national_id']) || RealDataGate::isSynthetic($row['national_id']));
            }
        }

        $token = (string) Str::uuid();
        $saved = $this->disk()->put($this->path($token), Crypt::encryptString(json_encode([
            'type' => $type->value, 'user' => $user->id, 'organization' => $organizationId, 'period' => $period->id, 'source' => $source->id,
            'cutoff' => $cutoff, 'name' => $file->getClientOriginalName(), 'content' => base64_encode($file->getContent()),
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)));

        return $saved ? $token : throw new DomainException('Không lưu tạm được file, hãy thử lại.');
    }

    /** Thông tin file đang chờ, hoặc null nếu đã hết hạn, đã ghi hay không phải của người này. */
    public function find(ImportType $type, string $token, User $user): ?array
    {
        $path = $this->path($token);
        if (! Str::isUuid($token) || ! $this->disk()->exists($path) || $this->expired($path)) {
            return null;
        }
        $staged = json_decode(Crypt::decryptString($this->disk()->get($path)), true, flags: JSON_THROW_ON_ERROR);

        return $staged['user'] === $user->id && $staged['type'] === $type->value ? $staged : null;
    }

    /** Kết quả nếu ghi ngay bây giờ. Bản ghi trả về không tồn tại trong CSDL. */
    public function preview(array $staged, User $user): ImportBatch
    {
        DB::beginTransaction();
        try {
            $batch = $this->run($staged, $user);
        } finally {
            DB::rollBack();
        }
        $this->log('previewed', $batch, $user);

        return $batch;
    }

    public function commit(array $staged, string $token, User $user): ImportBatch
    {
        $batch = $this->run($staged, $user);
        $this->discard($token);
        $this->log('committed', $batch, $user);

        return $batch;
    }

    public function discard(string $token): void
    {
        $this->disk()->delete($this->path($token));
    }

    /** Xóa file quá hạn mà người dùng bỏ dở. */
    public function purge(): void
    {
        foreach ($this->disk()->files(self::DIRECTORY) as $path) {
            if ($this->expired($path)) {
                $this->disk()->delete($path);
            }
        }
    }

    private function run(array $staged, User $user): ImportBatch
    {
        $type   = ImportType::from($staged['type']);
        $source = DataSource::findOrFail($staged['source']);
        $period = ReportingPeriod::findOrFail($staged['period']);
        $cutoff = Carbon::parse($staged['cutoff']);
        // Phạm vi tính lại ở mỗi bước, vì địa bàn có thể vừa bị thu hồi.
        $scope  = $this->scope($type, $staged['organization'], $staged['name'], $user);

        $path = tempnam(sys_get_temp_dir(), 'import');
        try {
            file_put_contents($path, base64_decode($staged['content']));

            return match ($type) {
                ImportType::Labor   => $this->labor->import(Organization::findOrFail($staged['organization']), $source, $period, $path, $cutoff, $user, $scope),
                ImportType::Demands => $this->demands->import($source, $period, $path, $cutoff, $user, $scope),
                default             => $this->training->import($type->value, $source, $period, $path, $cutoff, $user, $scope),
            };
        } finally {
            unlink($path);
        }
    }

    private function scope(ImportType $type, ?string $organizationId, string $fileName, User $user): ImportScope
    {
        if ($type === ImportType::Labor) {
            $wards = AreaScope::for($user)->wardCodes;
            if ($wards === []) {
                throw new DomainException('Tài khoản chưa được gán xã nào nên chưa nạp được hồ sơ.');
            }

            return new ImportScope($organizationId ?? throw new DomainException('Chọn tổ chức đã thu thập đồng ý.'), $fileName, wardCodes: $wards,
                key: $wards === null ? null : "user:{$user->id}");
        }
        if (AreaScope::allOrganizations($user)) {
            return new ImportScope(null, $fileName);
        }

        $taxCode = Organization::whereKey($organizationId)->value('tax_code')
            ?: throw new DomainException('Tổ chức của bạn chưa có mã số thuế trong hệ thống. Hãy bổ sung ở trang Tổ chức trước khi nạp file.');

        return new ImportScope($organizationId, $fileName, taxCode: $taxCode, key: $organizationId);
    }

    private function log(string $action, ImportBatch $batch, User $user): void
    {
        ActivityLogger::log('reporting', "import.{$action}", $action === 'committed' ? $batch : null, [
            'actor_id' => $user->id, 'dataset' => $batch->dataset, 'rows_received' => $batch->rows_received, 'rows_created' => $batch->rows_created,
            'rows_updated' => $batch->rows_updated, 'rows_duplicate' => $batch->rows_duplicate, 'rows_error' => $batch->rows_error,
        ]);
    }

    private function expired(string $path): bool
    {
        return $this->disk()->lastModified($path) < now()->subMinutes(self::TTL_MINUTES)->getTimestamp();
    }

    private function path(string $token): string
    {
        return self::DIRECTORY . "/{$token}";
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
