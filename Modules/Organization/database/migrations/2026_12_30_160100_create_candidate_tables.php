<?php

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum as R;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Điều kiện đầu vào của vị trí và ứng viên giả lập để đối chiếu. Không có cột nào chứa danh tính. */
return new class extends Migration
{
    private const CHECKS = [
        'role_profile_requirements' => [
            'role_profile_requirements_alternative' => "(level = 'equivalent') = (alternative_of_id IS NOT NULL)",
            'role_profile_requirements_confirmed'   => '(confirmed_by IS NULL) = (confirmed_at IS NULL)',
        ],
        // Rào chặn dữ liệu thật: mã do hệ thống cấp, xem App\Support\RealDataGate.
        'candidates' => ['candidates_synthetic_only' => "code LIKE 'UV-MAU-%'"],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('role_profile_requirements')) {
            Schema::create('role_profile_requirements', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('role_profile_id')->constrained('role_profiles')->cascadeOnDelete();
                $table->string('type', 20)->comment('education, certificate, experience, other');
                $table->string('level', 20)->comment('mandatory, preferred, equivalent');
                $table->foreignUuid('alternative_of_id')->nullable()->constrained('role_profile_requirements')->cascadeOnDelete();
                $table->string('education_level', 30)->nullable()->comment('Trình độ tối thiểu, theo EducationLevel');
                $table->foreignUuid('academic_major_id')->nullable()->constrained('academic_majors')->restrictOnDelete();
                $table->foreignUuid('language_certificate_id')->nullable()->constrained('foreign_language_certificates')->restrictOnDelete();
                $table->foreignUuid('job_category_id')->nullable()->constrained('job_categories')->restrictOnDelete();
                $table->unsignedSmallInteger('min_months')->nullable()->comment('Số tháng kinh nghiệm tối thiểu');
                $table->string('name')->nullable()->comment('Tên chứng chỉ ngoài danh mục, hoặc nội dung điều kiện khác');
                $table->string('note', 500)->nullable()->comment('Căn cứ trong bản mô tả công việc');
                $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('confirmed_at')->nullable()->comment('Chỉ điều kiện đã xác nhận mới dùng để đối chiếu');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('candidates')) {
            Schema::create('candidates', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->string('code', 20)->unique()->comment('Mã do hệ thống cấp; hiện chỉ nhận ứng viên giả lập');
                $table->foreignUuid('role_profile_id')->constrained('role_profiles')->restrictOnDelete();
                $table->date('applied_on')->comment('Ngày dự tuyển, mốc tính hạn chứng chỉ và kinh nghiệm');
                $table->foreignUuid('created_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('candidate_qualifications')) {
            Schema::create('candidate_qualifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('candidate_id')->constrained('candidates')->cascadeOnDelete();
                $table->string('type', 20)->comment('education, certificate, experience');
                $table->string('education_level', 30)->nullable()->comment('Trình độ của bằng, theo EducationLevel');
                $table->foreignUuid('academic_major_id')->nullable()->constrained('academic_majors')->restrictOnDelete();
                $table->foreignUuid('language_certificate_id')->nullable()->constrained('foreign_language_certificates')->restrictOnDelete();
                $table->foreignUuid('job_category_id')->nullable()->constrained('job_categories')->restrictOnDelete();
                $table->string('name')->nullable()->comment('Tên chứng chỉ ngoài danh mục');
                $table->date('starts_on')->nullable()->comment('Ngày cấp, hoặc ngày bắt đầu làm');
                $table->date('ends_on')->nullable()->comment('Ngày hết hạn, hoặc ngày thôi làm; trống là không thời hạn, đang làm');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('candidate_reviews')) {
            Schema::create('candidate_reviews', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('candidate_id')->constrained('candidates')->cascadeOnDelete();
                $table->foreignUuid('requirement_id')->constrained('role_profile_requirements')->restrictOnDelete();
                $table->string('outcome', 20)->comment('met, missing');
                $table->string('note', 500)->comment('Lý do của người xem');
                $table->string('fingerprint', 40)->comment('Dấu của điều kiện và thông tin khai lúc xem; khác đi thì kết quả này hết giá trị');
                $table->foreignUuid('reviewed_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
                $table->unique(['candidate_id', 'requirement_id']);
            });
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (self::CHECKS as $table => $checks) {
                foreach ($checks as $name => $condition) {
                    DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
                }
            }
        }

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::CANDIDATE_MANAGE->value, 'guard_name' => 'web']);
            Role::with('permissions')->whereIn('name', [R::BusinessAdmin->value, R::OrgManager->value])->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        foreach (['candidate_reviews', 'candidate_qualifications', 'candidates', 'role_profile_requirements'] as $table) {
            Schema::dropIfExists($table);
        }
        Permission::where('name', P::CANDIDATE_MANAGE->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
