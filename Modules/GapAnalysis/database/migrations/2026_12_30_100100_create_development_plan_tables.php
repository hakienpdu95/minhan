<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kế hoạch học tập của từng người, xem docs/phan-he-ke-hoach-hoc-tap-v1.md. Chỉ nhận dữ liệu giả lập. */
return new class extends Migration
{
    private const CHECKS = [
        'development_plans'      => ['development_plans_synthetic_only' => 'is_synthetic = 1', 'development_plans_two_people' => 'approved_by IS NULL OR (approved_by <> created_by AND approved_by <> edited_by)', 'development_plans_dates' => 'target_date >= start_date'],
        'development_plan_goals' => ['development_plan_goals_level' => 'target_level BETWEEN 1 AND 5 AND (baseline_level IS NULL OR baseline_level < target_level)'],
        'development_activities' => ['development_activities_dates' => 'due_date >= start_date'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('development_plans')) {
            Schema::create('development_plans', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('person_id')->constrained('persons')->restrictOnDelete();
                $table->foreignUuid('gap_analysis_id')->constrained('gap_analyses')->restrictOnDelete();
                $table->string('name', 200);
                $table->string('status', 20)->default('draft')->index();
                $table->boolean('is_synthetic');
                $table->date('start_date');
                $table->date('target_date');
                $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
                $table->foreignUuid('edited_by')->constrained('users')->restrictOnDelete();
                $table->foreignUuid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('approved_at')->nullable();
                $table->string('closed_note', 500)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('development_plan_goals')) {
            Schema::create('development_plan_goals', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('development_plan_id')->constrained('development_plans')->cascadeOnDelete();
                $table->foreignUuid('role_profile_competency_id')->constrained('role_profile_competencies')->restrictOnDelete();
                $table->foreignUuid('baseline_snapshot_id')->nullable()->constrained('twin_snapshots')->restrictOnDelete();
                $table->unsignedTinyInteger('baseline_level')->nullable();
                $table->unsignedTinyInteger('target_level');
                $table->timestamps();
                $table->unique(['development_plan_id', 'role_profile_competency_id'], 'development_plan_goals_unique');
            });
        }

        if (! Schema::hasTable('development_activities')) {
            Schema::create('development_activities', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('development_plan_goal_id')->constrained('development_plan_goals')->cascadeOnDelete();
                $table->string('type', 30);
                $table->string('name', 300);
                $table->foreignUuid('provider_id')->nullable()->constrained('organizations')->restrictOnDelete();
                // Cơ sở có thể rút ngành ở kỳ sau; tên ngành và cơ sở vẫn còn trong hoạt động.
                $table->foreignUuid('training_offering_id')->nullable()->constrained('training_offerings')->nullOnDelete();
                $table->foreignUuid('training_order_id')->nullable()->constrained('training_orders')->restrictOnDelete();
                $table->string('expected_result', 500);
                $table->string('expected_evidence', 50);
                $table->string('status', 20)->default('planned')->index();
                $table->date('start_date');
                $table->date('due_date');
                $table->dateTime('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (self::CHECKS as $table => $checks) {
                foreach ($checks as $name => $rule) {
                    $exists = DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
                        ->where('TABLE_NAME', $table)->where('CONSTRAINT_NAME', $name)->exists();
                    $exists || DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$rule})");
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('development_activities');
        Schema::dropIfExists('development_plan_goals');
        Schema::dropIfExists('development_plans');
    }
};
