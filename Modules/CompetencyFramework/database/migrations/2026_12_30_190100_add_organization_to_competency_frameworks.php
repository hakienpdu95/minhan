<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Khung thuộc một tổ chức, hoặc dùng chung khi để trống. Khung không còn là nháp thì trigger cũng khóa cột này. */
return new class extends Migration
{
    /** Khung do một tổ chức ban hành riêng. Khung khác để dùng chung, quản trị khung tự chọn lại khi còn nháp. */
    private const OWNED = ['QD1089-HAMGIANG', 'TECH-01', 'AGRI-01'];

    private const LOCKED = ['code', 'name', 'version', 'description', 'legal_basis', 'effective_from', 'scoring_rule_version_id', 'deleted_at'];

    public function up(): void
    {
        if (! Schema::hasColumn('competency_frameworks', 'organization_id')) {
            Schema::table('competency_frameworks', fn (Blueprint $table) => $table->foreignUuid('organization_id')->nullable()->after('id')
                ->comment('Tổ chức sở hữu khung, trống = dùng chung')->constrained('organizations')->restrictOnDelete());
        }

        // Gán trước khi khóa cột. Chủ của khung là tổ chức duy nhất đang có hồ sơ theo khung đó.
        foreach (self::OWNED as $code) {
            $owners = DB::table('role_profiles')->where('framework_code', $code)->distinct()->pluck('organization_id');
            $owners->count() === 1 && DB::table('competency_frameworks')->where('code', $code)->whereNull('organization_id')->update(['organization_id' => $owners->first()]);
        }
        $this->lock([...self::LOCKED, 'organization_id']);
    }

    public function down(): void
    {
        $this->lock(self::LOCKED);
        Schema::table('competency_frameworks', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
    }

    /** Dựng lại trigger của 2026_12_30_130200_lock_issued_frameworks_in_database, chỉ khác danh sách cột. */
    private function lock(array $columns): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $changed = implode(' OR ', array_map(fn ($column) => "NOT (OLD.{$column} <=> NEW.{$column})", $columns));
        DB::unprepared('DROP TRIGGER IF EXISTS competency_frameworks_issued_update');
        DB::unprepared("CREATE TRIGGER competency_frameworks_issued_update BEFORE UPDATE ON competency_frameworks FOR EACH ROW
            BEGIN IF OLD.status <> 'draft' AND OLD.code NOT LIKE 'MAU-%' AND (({$changed}) OR (OLD.status <> 'in_review' AND NEW.status IN ('draft', 'in_review')))
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Khung nang luc khong con la ban nhap, hay tao phien ban moi de sua.'; END IF; END");
    }
};
