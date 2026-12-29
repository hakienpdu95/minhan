<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('labor_profiles') || Schema::hasColumn('labor_profiles', 'job_category_id')) {
            return;
        }

        Schema::table('labor_profiles', function (Blueprint $table) {
            $table->foreignUuid('job_category_id')->nullable()->after('formality')->comment('Nghề đang làm, hoặc nghề đang tìm nếu thất nghiệp (cấp 4-5)')
                ->constrained('job_categories')->restrictOnDelete();
            $table->char('ward_code', 5)->nullable()->after('job_category_id')->comment('Xã/phường nơi ở hiện tại');
            $table->foreign('ward_code')->references('ward_code')->on('wards')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('labor_profiles') && Schema::hasColumn('labor_profiles', 'job_category_id')) {
            Schema::table('labor_profiles', function (Blueprint $table) {
                $table->dropForeign(['job_category_id']);
                $table->dropForeign(['ward_code']);
                $table->dropColumn(['job_category_id', 'ward_code']);
            });
        }
    }
};
