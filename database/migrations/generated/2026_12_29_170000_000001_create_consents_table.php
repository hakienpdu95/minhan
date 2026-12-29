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
        if (Schema::hasTable('consents')) {
            return;
        }

        Schema::create('consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('person_id')->constrained('persons')->restrictOnDelete()->comment('Chủ thể dữ liệu');
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete()->comment('Tổ chức thu thập');
            $table->string('purpose', 50)->comment('Mục đích xử lý');
            $table->string('legal_basis', 20)->default('consent')->comment('consent (đồng ý) hoặc statutory (theo quy định pháp luật)');
            $table->string('policy_version', 50)->comment('Phiên bản điều khoản đã đưa cho người dân');
            $table->string('proof_reference', 255)->comment('Mã phiếu đồng ý hoặc văn bản căn cứ');
            $table->timestamp('granted_at')->nullable()->comment('Thời điểm đồng ý');
            $table->timestamp('expires_at')->nullable()->comment('Hết hạn (null = không thời hạn)');
            $table->timestamp('withdrawn_at')->nullable()->comment('Thời điểm rút lại');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người ghi nhận');
            $table->timestamps();
            

            // Indexes
            $table->index(['person_id', 'purpose', 'withdrawn_at']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
    }
};