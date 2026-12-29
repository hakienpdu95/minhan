<?php

namespace Modules\RoleProfile\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Enums\IssueStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileIssue;
use Modules\RoleProfile\Support\SelectableCompetencies;

/** Ghi quyết định cho một điểm rà soát. Quyết định "sửa" thay đúng đoạn nguyên văn, phần còn lại của trường giữ nguyên. */
class ResolveRoleProfileIssueAction
{
    use AsAction;

    /** @return int số điểm đã xử lý; $everywhere = xử lý luôn cùng lỗi này ở các hồ sơ khác mà người dùng được sửa */
    public function handle(User $actor, RoleProfileIssue $issue, IssueStatus $outcome, ?string $newText, ?string $note, bool $everywhere = false): int
    {
        return DB::transaction(function () use ($actor, $issue, $outcome, $newText, $note, $everywhere) {
            $issues = RoleProfileIssue::open()->with('roleProfile')->has('roleProfile')
                ->when($everywhere, fn ($q) => $q->where('issue_key', $issue->issue_key), fn ($q) => $q->whereKey($issue->id))
                ->lockForUpdate()->get()->filter(fn ($one) => $actor->can('update', $one->roleProfile));
            $issues->isEmpty() && $this->fail('Điểm này đã được xử lý.');

            foreach ($issues as $one) {
                $outcome === IssueStatus::Changed && $this->change($one, (string) $newText);
                $outcome === IssueStatus::Kept && $one->field === 'position.code' && $this->positionCode($one->roleProfile, (string) $one->original_text);
                $one->update([
                    'status' => $outcome, 'new_text' => $outcome === IssueStatus::Changed ? $newText : null, 'resolution_note' => $note, 'resolved_by' => $actor->id, 'resolved_at' => now(),
                ]);
                ActivityLogger::log('role_profile', 'issue.resolved', $one->roleProfile, [
                    'actor_id' => $actor->id, 'field' => $one->field, 'location' => $one->location, 'outcome' => $outcome->value, 'from' => $one->original_text, 'to' => $one->new_text, 'basis' => $note,
                ]);
            }

            return $issues->count();
        });
    }

    private function change(RoleProfileIssue $issue, string $text): void
    {
        $issue->field === null && $this->fail('Điểm này phải sửa ở phần tương ứng bên dưới, rồi chọn "Giữ như hiện tại".');
        trim($text) === '' && $this->fail('Nhập nội dung thay thế.');

        $profile = $issue->roleProfile;
        [$area, $key, $column] = explode('.', $issue->field) + [null, null, null];
        match ($area) {
            'position'             => $key === 'code' ? $this->positionCode($profile, $text) : $profile->jobPosition->update([$key => $this->limited($this->replaced($profile->jobPosition->$key, $issue, $text))]),
            'responsibility_scope' => $profile->update([$area => $this->replaced($profile->responsibility_scope, $issue, $text)]),
            'job_description'      => $profile->update([$area => [$key => $this->replaced($profile->job_description[$key] ?? null, $issue, $text)] + ($profile->job_description ?? [])]),
            'tasks'                => $this->task($profile, (int) $key, $column, $issue, $text),
            'competencies'         => $this->level($profile, $key, $text),
        };
    }

    private function task(RoleProfile $profile, int $order, string $column, RoleProfileIssue $issue, string $text): void
    {
        $task  = $profile->tasks()->where('order_column', $order)->first() ?? $this->fail('Nhiệm vụ này đã bị xóa. Chọn "Giữ như hiện tại" để đóng điểm rà soát.');
        $value = $this->replaced($task->$column, $issue, $text);
        $task->update([$column => $column === 'name' ? $this->limited($value) : $value]);
    }

    private function level(RoleProfile $profile, string $code, string $text): void
    {
        preg_match('/^\s*([1-5])(?:\s*(?:-|–|đến)\s*([1-5]))?\s*$/u', $text, $m) || $this->fail('Cấp độ ghi dạng "2 đến 3", từ 1 đến 5.');
        [$min, $max] = [(int) $m[1], (int) ($m[2] ?? $m[1])];
        $min > $max && $this->fail('Mức mục tiêu phải lớn hơn hoặc bằng mức tối thiểu.');

        $levels = ['min_level' => $min, 'target_level' => $max];
        if ($row = $profile->competencies()->whereRelation('competency', 'code', $code)->first()) {
            $row->update($levels);

            return;
        }
        $competency = SelectableCompetencies::for($profile->organization_id)->where('code', $code)->first() ?? $this->fail("Không còn năng lực {$code} trong khung.");
        $profile->competencies()->create(['competency_id' => $competency->id, 'competency_label' => mb_substr("{$competency->code} – {$competency->name}", 0, 255), 'is_mandatory' => true] + $levels);
    }

    private function positionCode(RoleProfile $profile, string $code): void
    {
        $code     = trim($code);
        $position = $profile->jobPosition;
        mb_strlen($code) > 50 && $this->fail('Mã vị trí dài quá 50 ký tự.');
        $holder = JobPosition::withTrashed()->where(['organization_id' => $position->organization_id, 'code' => $code])->whereKeyNot($position->id)->first();
        $holder && $this->fail("Mã {$code} đang dùng cho \"{$holder->name}\". Xử lý mã của vị trí đó trước.");
        $position->update(['code' => $code]);
    }

    private function replaced(?string $current, RoleProfileIssue $issue, string $text): string
    {
        if (($issue->original_text ?? '') === '') {
            return $text;
        }
        str_contains($current ?? '', $issue->original_text) || $this->fail('Nội dung đã được sửa tay nên không còn đoạn nguyên văn này. Kiểm tra lại rồi chọn "Giữ như hiện tại".');

        return str_replace($issue->original_text, $text, $current);
    }

    private function limited(string $value): string
    {
        mb_strlen($value) > 255 && $this->fail('Tên sau khi sửa dài quá 255 ký tự.');

        return $value;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['issue' => $message]);
    }
}
