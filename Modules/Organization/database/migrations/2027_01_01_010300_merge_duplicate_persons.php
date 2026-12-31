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

/**
 * Một người có thể có hai dòng persons (điều tra trước, lập tài khoản sau). Dòng phụ trỏ về dòng chính, không dời dữ liệu đã khóa.
 * Luật gộp: docs/noi-ban-sao-so-ho-so-lao-dong.md. Hai trigger cần quyền như ghi ở docs/deploy.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('persons', 'merged_into_person_id')) {
            Schema::table('persons', fn (Blueprint $table) => $table->foreignUuid('merged_into_person_id')->nullable()->after('gender')
                ->comment('Dòng chính sau khi gộp; null = chính nó là dòng chính')->constrained('persons')->restrictOnDelete());
        }
        DB::statement('ALTER TABLE persons DROP CONSTRAINT IF EXISTS persons_not_merged_into_itself');
        DB::statement('ALTER TABLE persons ADD CONSTRAINT persons_not_merged_into_itself CHECK (merged_into_person_id IS NULL OR merged_into_person_id <> id)');
        $this->accountLink('SET NULL');
        $this->triggers();

        if (! Schema::hasTable('person_merges')) {
            Schema::create('person_merges', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('source_person_id')->comment('Dòng phụ')->constrained('persons')->restrictOnDelete();
                $table->foreignUuid('target_person_id')->comment('Dòng chính')->constrained('persons')->restrictOnDelete();
                $table->foreignUuid('merged_by')->constrained('users')->restrictOnDelete();
                $table->timestamp('merged_at')->nullable();
                $table->string('reason', 500);
                $table->string('verification_ref')->comment('Căn cứ đối chiếu');
                $table->json('moved_refs')->comment('Những gì đã chuyển, để hoàn tác');
                $table->json('duplicate_periods')->nullable()->comment('Kỳ đã chốt có hai hồ sơ của cùng người');
                $table->foreignUuid('unmerged_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->timestamp('unmerged_at')->nullable();
                $table->string('unmerge_reason', 500)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('evidences', 'submitted_by')) {
            Schema::table('evidences', fn (Blueprint $table) => $table->foreignUuid('submitted_by')->nullable()->after('title')
                ->comment('Tài khoản đã nộp; chủ minh chứng là person_id')->constrained('users')->nullOnDelete());
            DB::statement('UPDATE evidences e JOIN persons p ON p.id = e.person_id SET e.submitted_by = p.user_id');
        }

        if (Schema::hasTable('permissions')) {
            $permission = Permission::firstOrCreate(['name' => P::PERSON_LINK->value, 'guard_name' => 'web']);
            Role::with('permissions')->where('name', R::SystemAdmin->value)->where('guard_name', 'web')->whereNull('organization_id')->get()->each->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        // Bỏ cột khi còn cặp đang gộp thì một người lại thành hai mà không còn dấu vết.
        if (DB::table('persons')->whereNotNull('merged_into_person_id')->exists()) {
            throw new RuntimeException('Còn hồ sơ người đang gộp. Hoàn tác các lần gộp trước khi lùi migration này.');
        }
        foreach (['INSERT', 'UPDATE'] as $event) {
            DB::unprepared('DROP TRIGGER IF EXISTS persons_merge_' . strtolower($event));
        }
        Schema::table('evidences', fn (Blueprint $table) => $table->dropConstrainedForeignId('submitted_by'));
        Schema::dropIfExists('person_merges');
        DB::statement('ALTER TABLE persons DROP CONSTRAINT IF EXISTS persons_not_merged_into_itself');
        Schema::table('persons', fn (Blueprint $table) => $table->dropConstrainedForeignId('merged_into_person_id'));
        $this->accountLink('CASCADE');
        Permission::where('name', P::PERSON_LINK->value)->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Xóa tài khoản không được kéo theo người: hồ sơ lao động, minh chứng, Bản sao số neo vào persons. */
    private function accountLink(string $onDelete): void
    {
        DB::statement('ALTER TABLE persons DROP FOREIGN KEY IF EXISTS persons_user_id_foreign');
        DB::statement("ALTER TABLE persons ADD CONSTRAINT persons_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE {$onDelete}");
    }

    private function triggers(): void
    {
        foreach (['INSERT', 'UPDATE'] as $event) {
            $name = 'persons_merge_' . strtolower($event);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON persons FOR EACH ROW BEGIN
                IF NEW.merged_into_person_id IS NOT NULL AND (
                    EXISTS (SELECT 1 FROM persons p WHERE p.id = NEW.merged_into_person_id AND p.merged_into_person_id IS NOT NULL)
                    OR EXISTS (SELECT 1 FROM persons p WHERE p.merged_into_person_id = NEW.id)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Khong duoc gop vao dong da gop, hoac gop dong dang co dong khac tro toi.';
                END IF;
                IF NEW.merged_into_person_id IS NOT NULL AND NEW.user_id IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Dong nguoi da gop khong duoc giu tai khoan.';
                END IF;
            END");
        }
    }
};
