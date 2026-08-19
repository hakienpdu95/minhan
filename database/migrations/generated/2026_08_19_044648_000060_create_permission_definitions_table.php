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
        if (Schema::hasTable('permission_definitions')) {
            return;
        }

        Schema::create('permission_definitions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('permission_name', 150)->unique()->comment('Khớp permissions.name (Spatie) — không FK vì permissions không tenant-scoped');
            $table->string('resource', 100);
            $table->string('action', 50);
            $table->string('default_scope', 20)->default('tenant')->comment('tenant|org_unit|subtree|self|owned|project');
            $table->boolean('constrained_by_scope')->default(false)->comment('true nếu RoleScope (scope_branch_id/scope_dept_id) áp dụng được cho permission này — RBAC-02');
            $table->string('sensitivity', 20)->default('normal')->comment('normal|high — high dùng cho RBAC-04 two-person approval / AUTH MFA');
            $table->text('description')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index(['resource', 'action'], 'idx_permission_definitions_resource_action');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_definitions');
    }
};