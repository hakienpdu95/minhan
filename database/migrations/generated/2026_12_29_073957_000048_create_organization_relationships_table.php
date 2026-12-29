<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('organization_relationships')) {
            return;
        }

        Schema::create('organization_relationships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete()->comment('Cá nhân/Người dùng');
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete()->comment('Tổ chức (Trường, Doanh nghiệp, HTX...)');
            $table->foreignUuid('organization_unit_id')->nullable()->constrained('organization_units')->nullOnDelete()->comment('Cơ sở/Đơn vị trực thuộc cụ thể (Khoa, Phòng ban) - Nếu có');
            $table->string('relationship_type_code', 50)->comment('Loại quan hệ (FK tới organization_relationship_types.type_code)');
            $table->foreign('relationship_type_code')->references('type_code')->on('organization_relationship_types')->cascadeOnDelete();
            $table->string('external_reference', 100)->nullable()->index()->comment('Mã định danh tại tổ chức (VD: Mã sinh viên, Mã nhân sự)');
            $table->date('start_date')->index()->comment('Ngày bắt đầu mối quan hệ');
            $table->date('end_date')->nullable()->index()->comment('Ngày kết thúc (NULL nghĩa là đang còn hiệu lực)');
            $table->enum('verification_status', ['pending', 'verified', 'rejected'])->default('pending')->index()->comment('Trạng thái xác minh mối quan hệ (Tổ chức có công nhận người này không)');
            $table->foreignUuid('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete()->comment('Người của tổ chức đã xác minh bản ghi này');
            $table->enum('status', ['active', 'suspended', 'completed'])->default('active')->index()->comment('Trạng thái chung của bản ghi quan hệ');
            $table->timestamps();
            

            // Indexes
            $table->index(['user_id', 'organization_id', 'relationship_type_code'], 'org_relationships_user_org_type_idx');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_relationships');
    }
};