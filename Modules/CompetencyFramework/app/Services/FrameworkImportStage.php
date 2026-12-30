<?php

namespace Modules\CompetencyFramework\Services;

use App\Models\User;
use DomainException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;

/** Giữ file khung giữa bước xem trước và bước ghi. Chỉ người tải lên mở được; xóa khi ghi, khi hủy hoặc khi quá hạn. */
class FrameworkImportStage
{
    public const TTL_MINUTES = 60;

    private const DIRECTORY = 'framework-imports';

    public function __construct(private readonly FrameworkCsv $csv) {}

    public function put(UploadedFile $file, User $user, ?string $owner = null): string
    {
        $this->purge();
        $document = strtolower($file->getClientOriginalExtension()) === 'csv' ? $this->csv->toDocument($file->getRealPath()) : $this->json($file->getContent());
        $token    = (string) Str::uuid();
        $saved    = $this->disk()->put($this->path($token), json_encode(['user' => $user->id, 'name' => $file->getClientOriginalName(), 'owner' => $owner, 'document' => $document], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

        return $saved ? $token : throw new DomainException('Không lưu tạm được file, hãy thử lại.');
    }

    /** @return array{name: string, owner: ?string, document: array}|null null nếu đã ghi, đã hủy, quá hạn hoặc không phải của người này */
    public function find(string $token, User $user): ?array
    {
        if (! Str::isUuid($token) || ! $this->disk()->exists($this->path($token)) || $this->expired($this->path($token))) {
            return null;
        }
        $staged = json_decode($this->disk()->get($this->path($token)), true, flags: JSON_THROW_ON_ERROR);

        return $staged['user'] === $user->id ? $staged : null;
    }

    public function discard(string $token): void
    {
        $this->disk()->delete($this->path($token));
    }

    private function json(string $content): array
    {
        try {
            $document = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $content), true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('File không phải JSON hợp lệ.');
        }
        if (! is_array($document)) {
            throw new DomainException('File không phải khung năng lực.');
        }
        unset($document['_errors']);

        return $document;
    }

    private function purge(): void
    {
        foreach ($this->disk()->files(self::DIRECTORY) as $path) {
            $this->expired($path) && $this->disk()->delete($path);
        }
    }

    private function expired(string $path): bool
    {
        return $this->disk()->lastModified($path) < now()->subMinutes(self::TTL_MINUTES)->getTimestamp();
    }

    private function path(string $token): string
    {
        return self::DIRECTORY . "/{$token}.json";
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
