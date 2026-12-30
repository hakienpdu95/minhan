<?php

namespace Modules\RoleProfile\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Data\UpdateRoleProfileData;
use Modules\RoleProfile\Enums\RoleProfileStatus as Status;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Lưu nội dung và chuyển trạng thái: nháp → đang hiệu lực → đã thu hồi, không quay lại.
 * Cho hiệu lực là có hiệu lực ngay, và thu hồi phiên bản đang hiệu lực của cùng (vị trí, tổ chức) trong cùng giao dịch.
 */
class UpdateRoleProfileAction
{
    use AsAction;

    /** @return Collection<int, RoleProfile> các phiên bản vừa bị thay thế */
    public function handle(RoleProfile $roleProfile, UpdateRoleProfileData $data): Collection
    {
        return RoleProfile::withVersions($roleProfile->job_position_id, $roleProfile->organization_id, function ($versions) use ($roleProfile, $data) {
            $profile  = $versions->find($roleProfile->id) ?? $this->fail('Hồ sơ này đã bị xóa.');
            $from     = $profile->status;
            $replaced = collect();

            $profile->fill([
                'effective_from'       => $data->effective_from,
                'effective_to'         => $data->effective_to,
                'responsibility_scope' => $data->responsibility_scope,
            ] + ($data->job_description === null ? [] : [
                'job_description' => array_filter($data->job_description + ($profile->job_description ?? []), fn ($text) => $text !== null && $text !== ''),
            ]));

            if ($from !== Status::Draft && $profile->isDirty()) {
                $this->fail(RoleProfile::LOCKED);
            }

            if ($data->status !== $from) {
                match ([$from, $data->status]) {
                    [Status::Draft, Status::Active]   => $replaced = $this->activate($profile, $versions),
                    [Status::Active, Status::Retired] => $profile->effective_to = $this->end($profile, today()),
                    default                           => $this->fail("Hồ sơ đang ở trạng thái \"{$from->label()}\", không chuyển sang \"{$data->status->label()}\" được. Hãy tạo phiên bản mới."),
                };
                $profile->status = $data->status;
                $data->status === Status::Active && $profile->takeSnapshot();
            }
            $profile->save();
            if ($data->status !== $from) {
                $this->log($profile, $from, ['replaces' => $replaced->pluck('version')->all()]);
            }
            $roleProfile->refresh();

            return $replaced;
        });
    }

    /** @return Collection<int, RoleProfile> */
    private function activate(RoleProfile $profile, Collection $versions): Collection
    {
        if ($open = $profile->issues()->open()->count()) {
            $this->fail("Còn {$open} điểm cần rà soát, chưa cho hiệu lực được.");
        }
        // Ban hành rồi thì không xác nhận hay xóa được nữa.
        if ($pending = $profile->requirements()->whereNull('confirmed_at')->count()) {
            $this->fail("Còn {$pending} điều kiện đầu vào chưa xác nhận. Xác nhận hoặc xóa trước khi cho hiệu lực.");
        }
        $base = RoleProfile::issued($versions);
        if ($base && $profile->source_profile_id !== $base->id) {
            $profile->load('source');
            $this->fail("Bản nháp {$profile->version} " . ($profile->source ? "được chép từ {$profile->source->version}" : 'không được chép từ bản nào') . ", trong khi bản mới nhất đã ban hành là {$base->version}. Ban hành sẽ làm mất nội dung của {$base->version}. Hãy xóa bản nháp này rồi tạo phiên bản mới từ {$base->version}.");
        }
        $profile->effective_from ??= today();
        $start = $profile->effective_from->copy()->startOfDay();
        if ($start->isAfter(today())) {
            $this->fail('Ngày hiệu lực không được sau hôm nay: hồ sơ có hiệu lực ngay khi ban hành, chưa hẹn trước được.', 'effective_from');
        }
        $profile->effective_to = null;

        $current = $versions->where('status', Status::Active)->values();
        foreach ($current as $old) {
            if ($old->effective_from?->copy()->startOfDay()->gte($start)) {
                $this->fail("Ngày hiệu lực phải sau ngày hiệu lực của phiên bản {$old->version} ({$old->effective_from->format('d/m/Y')}).", 'effective_from');
            }
        }
        foreach ($current as $old) {
            $old->update(['status' => Status::Retired, 'effective_to' => $this->end($old, $start->copy()->subDay())]);
            $this->log($old, Status::Active, ['replaced_by' => $profile->version]);
        }

        return $current;
    }

    /** Đã đặt ngày hết hiệu lực sớm hơn thì giữ ngày đó. */
    private function end(RoleProfile $profile, Carbon $day): Carbon
    {
        return $profile->effective_to?->min($day) ?? $day;
    }

    private function log(RoleProfile $profile, Status $from, array $more): void
    {
        ActivityLogger::record('role_profile', "status.{$profile->status->value}", $profile, ['actor_id' => auth()->id(), 'from' => $from->value, 'to' => $profile->status->value] + $more);
    }

    private function fail(string $message, string $field = 'status'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
