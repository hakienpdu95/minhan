<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Models\JobPosition;
use Tests\TestCase;

/** Khung và vị trí dùng chung ảnh hưởng mọi đơn vị, nên mọi thay đổi của super-admin phải có dấu vết: ai, đổi gì, từ đâu sang đâu. */
class SharedCatalogAuditTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'super-admin@system.local')->firstOrFail();
        $this->admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->admin->fresh());
    }

    /** @return array<string, mixed> nội dung nhật ký mới nhất của việc này */
    private function log(string $action, string $subject): array
    {
        $log = DB::table('activity_log')->where('action', $action)->where('subject_id', $subject)->sole();
        $this->assertSame($this->admin->id, $log->causer_id, $action);

        return DB::table('activity_log_contexts')->where('log_id', $log->id)->pluck('val_string', 'key_name')->all();
    }

    public function test_shared_position_changes_are_logged(): void
    {
        $payload = ['code' => 'T-NK', 'name' => 'Cũ', 'sector_type' => 'common', 'status' => 'active'];
        $this->post(route('backend.job-positions.store'), $payload)->assertSessionHasNoErrors();
        $position = JobPosition::where('code', 'T-NK')->sole();
        $this->assertNull($position->organization_id);
        $this->assertSame('T-NK', $this->log('position.created', $position->id)['code']);

        $this->put(route('backend.job-positions.update', $position), ['name' => 'Mới'] + $payload)->assertSessionHasNoErrors();
        $this->assertSame(['Cũ', 'Mới'], [$this->log('position.updated', $position->id)['from.name'], $this->log('position.updated', $position->id)['to.name']]);
        $this->put(route('backend.job-positions.update', $position), ['name' => 'Mới'] + $payload); // lưu lại y nguyên thì không ghi thêm
        $this->log('position.updated', $position->id);

        $this->delete(route('backend.job-positions.destroy', $position))->assertSessionHasNoErrors();
        $this->assertSame('Mới', $this->log('position.deleted', $position->id)['name']);
    }

    public function test_shared_framework_changes_are_logged(): void
    {
        $this->post(route('backend.competency-frameworks.store'), ['owner' => 'shared', 'code' => 'T-NK', 'version' => 'v1.0', 'name' => 'Cũ'])->assertSessionHasNoErrors();
        $framework = CompetencyFramework::where('code', 'T-NK')->sole();
        $this->assertSame('v1.0', $this->log('framework.created', $framework->id)['version']);

        $this->put(route('backend.competency-frameworks.update', $framework), ['name' => 'Mới', 'legal_basis' => 'T'])->assertSessionHasNoErrors();
        $log = $this->log('framework.updated', $framework->id);
        $this->assertSame(['Cũ', 'Mới', 'T'], [$log['from.name'], $log['to.name'], $log['to.legal_basis']]);

        $this->post(route('backend.competency-frameworks.new-version', $framework), ['version' => 'v2.0'])->assertSessionHasNoErrors();
        $next = CompetencyFramework::where(['code' => 'T-NK', 'version' => 'v2.0'])->sole();
        $this->assertSame('v1.0', $this->log('framework.version_created', $next->id)['from']);
        $this->delete(route('backend.competency-frameworks.destroy', $next))->assertSessionHasNoErrors();
        $this->assertSame('v2.0', $this->log('framework.deleted', $next->id)['version']);
    }
}
