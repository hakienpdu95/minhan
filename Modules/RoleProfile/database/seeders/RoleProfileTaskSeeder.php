<?php

namespace Modules\RoleProfile\Database\Seeders;

use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileTask;

class RoleProfileTaskSeeder extends Seeder
{
    private const MAX_NAME_LENGTH = 255;

    public function run(): void
    {
        if (RoleProfileTask::query()->exists()) {
            return;
        }

        $organizationId = Organization::withoutGlobalScopes()
            ->where('slug', 'system')
            ->value('id');

        if (! $organizationId) {
            return;
        }

        $records = json_decode(
            file_get_contents(database_path('data/job_tasks.json')),
            true,
        );

        $categories = JobCategory::query()->get(['id', 'code', 'name'])->keyBy('code');
        $now        = now();

        foreach ($records as $record) {
            $category = $categories->get($record['job_category_code']);
            if (! $category || empty($record['tasks'])) {
                continue;
            }

            $jobPosition = JobPosition::create([
                'organization_id' => null,
                'job_category_id' => $category->id,
                'code'            => $category->code,
                'name'            => $category->name,
                'status'          => JobPositionStatus::Active->value,
            ]);

            $roleProfile = RoleProfile::create([
                'organization_id' => $organizationId,
                'job_position_id' => $jobPosition->id,
                'version'         => 'v1',
                'status'          => RoleProfileStatus::Active->value,
            ]);

            $rows = array_map(fn (string $task) => [
                'id'              => (string) Str::uuid7(),
                'role_profile_id' => $roleProfile->id,
                'name'            => $this->fitName($task),
                'description'     => Str::length($task) > self::MAX_NAME_LENGTH ? $task : null,
                'created_at'      => $now,
                'updated_at'      => $now,
            ], $record['tasks']);

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('role_profile_tasks')->insert($chunk);
            }
        }
    }

    /**
     * Nhiều mô tả nhiệm vụ trong văn bản gốc dài hơn 255 ký tự (giới hạn cột `name`).
     * Cắt gọn cho `name`, giữ nguyên toàn văn ở `description` — không mất dữ liệu.
     */
    private function fitName(string $task): string
    {
        if (Str::length($task) <= self::MAX_NAME_LENGTH) {
            return $task;
        }

        return rtrim(Str::substr($task, 0, self::MAX_NAME_LENGTH - 1)) . '…';
    }
}
