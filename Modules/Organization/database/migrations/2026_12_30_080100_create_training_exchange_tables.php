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

/** Đơn đặt hàng đào tạo và quyền đi kèm. */
return new class extends Migration
{
    private const GRANTS = [
        P::TRAINING_ORDER_PLACE->value   => [R::OrgManager->value, R::BusinessAdmin->value],
        P::TRAINING_ORDER_RESPOND->value => [R::TrainingCenter->value, R::BusinessAdmin->value],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('training_orders')) {
            Schema::create('training_orders', function (Blueprint $table) {
                $this->request($table, 'Doanh nghiệp đặt hàng', 'Cơ sở đào tạo nhận đơn');
                $table->foreignUuid('recruitment_demand_id')->comment('Nhu cầu đã xác nhận làm căn cứ')->constrained('recruitment_demands')->restrictOnDelete();
                $table->foreignUuid('period_id')->comment('Kỳ của nhu cầu')->constrained('reporting_periods')->restrictOnDelete();
                $table->foreignUuid('job_category_id')->comment('Nghề cần đào tạo')->constrained('job_categories')->restrictOnDelete();
                $table->foreignUuid('academic_major_id')->comment('Ngành của cơ sở đào tạo')->constrained('academic_majors')->restrictOnDelete();
                $table->date('needed_by')->nullable()->comment('Cần người trước ngày');
                $table->string('note', 500)->nullable()->comment('Yêu cầu của doanh nghiệp');
                $table->unsignedInteger('trained_quantity')->nullable()->comment('Số người đã đào tạo, ghi khi hoàn thành');
            });
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE training_orders DROP CONSTRAINT IF EXISTS training_orders_two_parties');
            DB::statement('ALTER TABLE training_orders ADD CONSTRAINT training_orders_two_parties CHECK (organization_id <> provider_id AND (responded_by IS NULL OR responded_by <> sent_by) AND quantity > 0)');
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::GRANTS as $name => $roles) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                Role::with('permissions')->whereIn('name', $roles)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    private function request(Blueprint $table, string $sender, string $receiver): void
    {
        $table->uuid('id')->primary();
        $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
        $table->foreignUuid('organization_id')->comment($sender)->constrained('organizations')->restrictOnDelete();
        $table->foreignUuid('provider_id')->comment($receiver)->constrained('organizations')->restrictOnDelete();
        $table->unsignedInteger('quantity')->comment('Số lượng');
        $table->string('status', 20)->default('cho_duyet')->index()->comment('cho_duyet/da_nhan/tu_choi/da_huy/hoan_thanh');
        $table->foreignUuid('sent_by')->comment('Người gửi')->constrained('users')->restrictOnDelete();
        $table->foreignUuid('responded_by')->nullable()->comment('Người nhận hoặc từ chối, khác người gửi')->constrained('users')->restrictOnDelete();
        $table->timestamp('responded_at')->nullable()->comment('Thời điểm trả lời');
        $table->string('response_note', 500)->nullable()->comment('Lời nhắn hoặc lý do từ chối');
        $table->foreignUuid('closed_by')->nullable()->comment('Người hủy')->constrained('users')->restrictOnDelete();
        $table->string('closed_note', 500)->nullable()->comment('Lý do hủy');
        $table->timestamps();
    }

    public function down(): void
    {
        Schema::dropIfExists('training_orders');
        Permission::whereIn('name', array_keys(self::GRANTS))->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
