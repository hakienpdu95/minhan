<?php

namespace Modules\Person\Console\Commands;

use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Department\Models\Department;
use Modules\Employee\Models\Employee;
use Modules\Person\Enums\AssignmentStatus;
use Modules\Person\Enums\AssignmentType;
use Modules\Person\Enums\PersonSource;
use Modules\Person\Models\Assignment;
use Modules\Person\Models\Person;
use Modules\Position\Enums\PositionStatus;
use Modules\Position\Models\Position;

/**
 * GAP_ANALYSIS_v1.0.md §3.4 (ID-06) — CHỈ bước 1-2 (chuẩn bị + backfill). KHÔNG
 * cutover: `employees` KHÔNG bị xóa/sửa, chỉ đọc để tạo persons/positions/assignments
 * song song. Idempotent theo email (persons.source=employee_migration + email trùng
 * -> skip). 1 Position được tạo cho mỗi tổ hợp (department_id, job_title_id) duy nhất
 * gặp trong employees — vì trước khi có lệnh này, Employee gắn job_title/department
 * trực tiếp, không qua Position.
 */
class BackfillPersonsFromEmployeesCommand extends Command
{
    protected $signature = 'person:backfill-from-employees
        {--dry-run : Chỉ in ra sẽ tạo gì, không ghi DB}
        {--organization= : ID tổ chức — bắt buộc}';

    protected $description = 'Backfill Person+Position+Assignment từ Employee hiện có (ID-06 bước 1-2, KHÔNG cutover)';

    public function handle(): int
    {
        $orgId = $this->option('organization');
        if (!$orgId) {
            $this->error('Cần --organization=<id>.');
            return self::FAILURE;
        }

        $organization = \App\Shared\Tenancy\Models\Organization::withoutGlobalScopes()->find($orgId);
        if (!$organization) {
            $this->error("Không tìm thấy tổ chức id={$orgId}.");
            return self::FAILURE;
        }

        TenantContext::set($organization);
        $dryRun = (bool) $this->option('dry-run');

        $employees = Employee::withoutTenant()->where('organization_id', $orgId)->get();
        $this->line("Tìm thấy <fg=cyan>{$employees->count()}</> employee(s) trong org {$orgId}.");

        $positionCache = []; // "dept_id:job_title_id" -> Position
        $created = ['persons' => 0, 'positions' => 0, 'assignments' => 0];
        $skipped = 0;

        DB::beginTransaction();
        try {
            foreach ($employees as $employee) {
                $existing = Person::withoutTenant()
                    ->where('organization_id', $orgId)
                    ->where('source', PersonSource::EmployeeMigration->value)
                    ->where('email', $employee->email)
                    ->first();

                if ($existing) {
                    $skipped++;
                    continue;
                }

                $this->line("  + Person: {$employee->full_name} <{$employee->email}>" . ($dryRun ? ' (dry-run)' : ''));

                if ($dryRun) {
                    $created['persons']++;
                    continue;
                }

                $person = Person::create([
                    'organization_id'  => $orgId,
                    'user_id'          => $employee->user_id,
                    'legal_name'       => $employee->full_name,
                    'email'            => $employee->email,
                    'phone'            => $employee->phone,
                    'national_id_hash' => $employee->national_id ? hash('sha256', $employee->national_id) : null,
                    'date_of_birth'    => $employee->date_of_birth,
                    'gender'           => $employee->gender,
                    'source'           => PersonSource::EmployeeMigration->value,
                    'status'           => 'active',
                ]);
                $created['persons']++;

                if (!$employee->department_id) {
                    continue; // Không có department -> không tạo được Position hợp lệ (department_id NOT NULL)
                }

                $cacheKey = $employee->department_id . ':' . ($employee->job_title_id ?? 'none');
                if (!isset($positionCache[$cacheKey])) {
                    $dept = Department::withoutTenant()->find($employee->department_id);
                    $positionCache[$cacheKey] = Position::create([
                        'organization_id' => $orgId,
                        'department_id'   => $employee->department_id,
                        'job_title_id'    => $employee->job_title_id,
                        'code'            => 'MIG-' . $cacheKey . '-' . substr(md5($cacheKey . $orgId), 0, 6),
                        'title'           => $employee->snap_job_title ?? ($dept?->name . ' — vị trí migrate'),
                        'headcount'       => 0,
                        'status'          => PositionStatus::Active->value,
                    ]);
                    $created['positions']++;
                }

                $position = $positionCache[$cacheKey];
                $position->increment('headcount');

                Assignment::create([
                    'organization_id' => $orgId,
                    'person_id'       => $person->id,
                    'position_id'     => $position->id,
                    'type'            => $this->mapEmploymentType($employee->employment_type?->value ?? (string) $employee->employment_type),
                    'fte'             => 1.00,
                    'is_primary'      => true,
                    'start_date'      => $employee->hired_at ?? $employee->created_at->toDateString(),
                    'end_date'        => $employee->left_at,
                    'status'          => $employee->left_at ? AssignmentStatus::Ended->value : AssignmentStatus::Active->value,
                    'retroactive_reason' => 'Backfill từ Employee hiện có (ID-06) — không phải retroactive thật.',
                ]);
                $created['assignments']++;
            }

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Lỗi, đã rollback: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->newLine();
        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Persons: {$created['persons']} | Positions: {$created['positions']} | Assignments: {$created['assignments']} | Skipped (đã tồn tại): {$skipped}");

        return self::SUCCESS;
    }

    private function mapEmploymentType(?string $employmentType): string
    {
        return match ($employmentType) {
            'part_time' => AssignmentType::PartTime->value,
            'contract'  => AssignmentType::Contract->value,
            'intern'    => AssignmentType::Intern->value,
            default     => AssignmentType::FullTime->value,
        };
    }
}
