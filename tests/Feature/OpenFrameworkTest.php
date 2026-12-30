<?php

namespace Tests\Feature;

use App\Models\User;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\Skill;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkCsv;
use Modules\CompetencyFramework\Services\FrameworkImporter;
use Modules\CompetencyFramework\Support\OpenCode;
use Tests\TestCase;

/** Khung năng lực mở: mã bất biến, duyệt hai người, nhập/xuất, tra cứu công khai. */
class OpenFrameworkTest extends TestCase
{
    use DatabaseTransactions;

    private User $sender;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->sender   = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $this->approver = User::where('email', 'super-admin@system.local')->firstOrFail();
        foreach ([$this->sender, $this->approver] as $user) {
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        }
    }

    private function document(array $framework = [], int $standards = 2): array
    {
        $rows = [];
        for ($i = 1; $i <= $standards; $i++) {
            $rows[] = [
                'ref_code' => "T-1.0{$i}", 'group' => ['code' => 'T-N' . ($i % 2 + 1), 'name' => 'Nhóm thử ' . ($i % 2 + 1)], 'name' => "Bộ chuẩn {$i}", 'definition' => '=Định nghĩa, "có dấu"',
                'criteria' => [['level' => 'L2', 'description' => 'Tiêu chí chung', 'is_critical' => true]],
                'skills'   => [
                    ['ref_code' => 'a', 'name' => "Kỹ năng {$i}a", 'criteria' => [['level' => 'L1', 'description' => 'Làm được khi có hướng dẫn'], ['level' => 'L3', 'description' => 'Tự làm']]],
                    ['ref_code' => 'b', 'name' => "Kỹ năng {$i}b", 'definition' => 'Mô tả'],
                ],
            ];
        }

        return ['format' => FrameworkContent::FORMAT, 'framework' => $framework + ['code' => 'T-OPEN', 'version' => 'v1.0', 'name' => 'Khung thử', 'legal_basis' => 'QĐ thử', 'effective_from' => '2026-01-01'], 'standards' => $rows];
    }

    private function import(array $document): CompetencyFramework
    {
        return CompetencyFramework::findOrFail(app(FrameworkImporter::class)->import($document)->frameworkId);
    }

    private function issue(CompetencyFramework $framework): CompetencyFramework
    {
        $framework->submit($this->sender);
        $framework->approve($this->approver);

        return $framework;
    }

    private function refused(callable $action, string $exception = QueryException::class): void
    {
        try {
            DB::transaction($action);
        } catch (QueryException|DomainException $e) {
            $this->assertInstanceOf($exception, $e);

            return;
        }
        $this->fail('Không bị chặn.');
    }

    public function test_codes_are_neutral_and_immutable(): void
    {
        $standards = Competency::where('code', 'like', 'PT-%')->with('domain')->get();
        $this->assertCount(56, $standards);
        foreach ($standards as $standard) {
            $this->assertTrue(OpenCode::isValid('BC', $standard->open_code));
            $this->assertSame(OpenCode::from('BC', "{$standard->domain->code}|{$standard->code}"), $standard->open_code);
        }
        $framework = $this->import($this->document());
        $skill     = Skill::whereRelation('competency', 'code', 'T-1.01')->firstOrFail();
        $this->assertTrue(OpenCode::isValid('KN', $skill->open_code));

        $this->refused(fn () => DB::table('competencies')->where('id', $standards[0]->id)->update(['open_code' => 'BC-00000000']));
        $this->refused(fn () => $skill->update(['open_code' => 'KN-00000000']));
        // Mã tham chiếu chỉ để hiển thị nên đổi được.
        DB::table('skills')->where('id', $skill->id)->update(['ref_code' => 'moi']);
        $this->assertContains('moi', array_column(FrameworkContent::document($framework)['standards'][0]['skills'], 'ref_code'));
    }

    public function test_review_needs_two_people_and_complete_information(): void
    {
        $framework = $this->import($this->document(['legal_basis' => null, 'effective_from' => null]));
        $this->assertCount(2, $framework->missingForReview());
        $edit = route('backend.competency-frameworks.edit', $framework);
        $post = fn (User $user, string $action, array $data = []) => $this->actingAs($user)->from($edit)->post(route("backend.competency-frameworks.{$action}", $framework), $data);

        $post($this->sender, 'submit')->assertSessionHasErrors();
        $this->actingAs($this->sender)->put(route('backend.competency-frameworks.update', $framework), ['name' => 'Khung thử', 'legal_basis' => 'QĐ 1', 'effective_from' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $post($this->sender, 'submit')->assertSessionHasNoErrors();
        $this->assertSame('in_review', $framework->fresh()->status->value);
        $this->get($edit)->assertOk()->assertSee('cần người khác duyệt');

        $post($this->sender, 'approve')->assertSessionHasErrors();
        $post($this->approver, 'approve')->assertSessionHasErrors(); // chưa tới ngày hiệu lực
        $this->put(route('backend.competency-frameworks.update', $framework), ['name' => 'Khác'])->assertSessionHasErrors();
        $post($this->approver, 'return', ['reason' => ''])->assertSessionHasErrors('reason');
        $post($this->approver, 'return', ['reason' => 'Sai ngày'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'Sai ngày', null], [$framework->refresh()->status->value, $framework->returned_reason, $framework->submitted_by]);

        $framework->update(['effective_from' => today()]);
        $this->issue($framework);
        $this->assertSame(['active', $this->sender->id, $this->approver->id], [$framework->status->value, $framework->submitted_by, $framework->approved_by]);
        $this->assertSame(['active'], $framework->competencyVersions()->pluck('status')->unique()->all());
        $this->refused(fn () => DB::table('competency_frameworks')->where('id', $framework->id)->update(['approved_by' => $this->sender->id]));

        $viewer = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $viewer->forceFill(['two_factor_confirmed_at' => now()])->save();
        $post($viewer, 'approve')->assertForbidden();
        $post($viewer, 'submit')->assertForbidden();
        $this->actingAs($viewer)->get(route('backend.competency-frameworks.import'))->assertForbidden();
    }

    public function test_nothing_changes_when_the_log_cannot_be_written(): void
    {
        $framework = $this->import($this->document());
        $admin     = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);
        $total = $framework->frameworkCompetencies()->count();
        $code  = $framework->competencyVersions()->first()->competency->open_code;

        $this->withBrokenLog(fn () => $this->delete(route('backend.competency-frameworks.standards.destroy', [$framework, $code])));
        $this->assertSame($total, $framework->frameworkCompetencies()->count());
        $this->withBrokenLog(fn () => $this->post(route('backend.competency-frameworks.submit', $framework)));
        $this->assertSame(['draft', null], [$framework->refresh()->status->value, $framework->submitted_by]);
        $this->post(route('backend.competency-frameworks.submit', $framework))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('in_review', $framework->refresh()->status->value);

        // Lý do dài hoặc có dấu không làm hỏng nhật ký.
        $framework->returnToDraft($admin, $reason = str_repeat('Lý do trả lại. ', 33));
        $log = DB::table('activity_log')->where(['subject_id' => $framework->id, 'action' => 'framework.draft'])->sole();
        $this->assertSame($reason, DB::table('activity_log_contexts')->where(['log_id' => $log->id, 'key_name' => 'reason'])->value('val_string'));
    }

    public function test_issued_version_is_locked_and_new_version_does_not_touch_it(): void
    {
        $first  = $this->issue($this->import($this->document()));
        $before = FrameworkContent::document($first);
        $link   = $first->frameworkCompetencies()->first();
        $level  = $link->competencyVersion->proficiencyLevels()->first();

        $this->refused(fn () => $first->update(['name' => 'Khác']), DomainException::class);
        $this->refused(fn () => $first->delete(), DomainException::class);
        foreach ([
            fn () => DB::table('competency_frameworks')->where('id', $first->id)->update(['legal_basis' => 'Khác']),
            fn () => DB::table('competency_frameworks')->where('id', $first->id)->update(['status' => 'draft']),
            fn () => DB::table('competency_frameworks')->where('id', $first->id)->delete(),
            fn () => $link->update(['sort_order' => 99]),
            fn () => $first->frameworkCompetencies()->delete(),
            fn () => $link->competencyVersion->update(['name' => 'Khác']),
            fn () => $level->update(['general_behavior' => 'Khác']),
            fn () => $level->criteria()->create(['description' => 'Thêm']),
            fn () => $link->competencyVersion->skillVersions()->first()->update(['name' => 'Khác']),
            fn () => Criterion::where('description', 'Tự làm')->delete(),
        ] as $action) {
            $this->refused($action);
        }
        $this->refused(fn () => $this->import($this->document()), DomainException::class);

        // Bản nháp mới dùng chung Bộ chuẩn; sửa thì nhân bản, bản cũ không đổi.
        $this->actingAs($this->sender)->post(route('backend.competency-frameworks.new-version', $first), ['version' => 'v2.0'])->assertSessionHasNoErrors();
        $this->post(route('backend.competency-frameworks.new-version', $first), ['version' => 'v2.0'])->assertSessionHasErrors('version');
        $second = CompetencyFramework::where(['code' => 'T-OPEN', 'version' => 'v2.0'])->firstOrFail();
        $this->assertNull($second->legal_basis);

        $change = $this->document(['version' => 'v2.0', 'legal_basis' => 'QĐ 2', 'effective_from' => today()->toDateString()], 1);
        $change['standards'][0]['skills'][0]['replaced_by_code'] = 'b';
        $change['standards'][0]['skills'][] = ['ref_code' => 'c', 'name' => 'Kỹ năng mới'];
        $report = app(FrameworkImporter::class)->import($change);
        $this->assertSame([0, 1, 0], [$report->created, $report->updated, $report->unchanged]);
        $this->assertSame($before, FrameworkContent::document($first->fresh()));

        [$old, $new]    = [$before['standards'][0], FrameworkContent::document($second->fresh())['standards'][0]];
        $this->assertSame($old['code'], $new['code']);
        $this->assertSame(array_column($old['skills'], 'code'), array_slice(array_column($new['skills'], 'code'), 0, 2));
        $this->assertSame($new['skills'][1]['code'], $new['skills'][0]['replaced_by_code']);

        $this->issue($second->fresh());
        $first->refresh();
        $this->assertSame(['retired', 'T-OPEN@v2.0', today()->subDay()->toDateString()], [$first->status->value, $first->replaced_by_code, $first->effective_to->toDateString()]);
        $this->getJson('/api/v1/open-frameworks/T-OPEN/standards')->assertOk()->assertJsonPath('framework.version', 'v2.0');
    }

    public function test_import_previews_is_idempotent_and_round_trips(): void
    {
        $this->actingAs($this->sender);
        $count  = fn () => array_map(fn ($t) => DB::table($t)->count(), ['competency_frameworks', 'competency_domains', 'competencies', 'competency_versions', 'proficiency_levels', 'skills', 'skill_versions', 'criteria']);
        $before = $count();
        $upload = fn (string $name, string $content) => $this->post(route('backend.competency-frameworks.import.store'), ['owner' => 'shared', 'file' => UploadedFile::fake()->createWithContent($name, $content)]);

        $preview = $upload('khung.json', json_encode($this->document()))->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($preview)->assertOk()->assertSee('chưa ghi gì')->assertSee('Tạo bản nháp T-OPEN v1.0')->assertSee('Ghi vào bản nháp');
        $this->assertSame($before, $count());
        $this->actingAs($this->approver)->get($preview)->assertRedirect(); // file của người khác
        $this->actingAs($this->sender)->post("{$preview}/commit")->assertSessionHasNoErrors();
        $after = $count();
        $this->assertSame([1, 2, 2, 2, 10, 4, 4, 6], array_map(fn ($a, $b) => $a - $b, $after, $before));
        $this->post("{$preview}/commit")->assertSessionHasErrors();

        $framework = CompetencyFramework::where('code', 'T-OPEN')->firstOrFail();
        $ids       = Criterion::pluck('id')->sort()->values();
        foreach (['json', 'csv'] as $format) {
            $file    = $this->get(route('backend.competency-frameworks.export', [$framework, $format]))->assertOk()->streamedContent();
            $preview = $upload("khung.{$format}", $file)->assertSessionHasNoErrors()->headers->get('Location');
            $this->get($preview)->assertOk()->assertSee('không có gì để ghi')->assertDontSee('Ghi vào bản nháp');
            $this->post("{$preview}/commit")->assertSessionHasNoErrors();
            $this->assertSame($after, $count(), $format);
        }
        $this->assertStringContainsString("'=Định nghĩa", $file);
        $this->assertEquals($ids, Criterion::pluck('id')->sort()->values());

        // Gỡ kỹ năng phải hiện ở bước xem trước; Bộ chuẩn không có trong file thì giữ nguyên.
        $partial = $this->document(standards: 1);
        array_pop($partial['standards'][0]['skills']);
        $report = app(FrameworkImporter::class)->preview($partial);
        $this->assertStringContainsString('GỠ kỹ năng Kỹ năng 1b', implode($report->changes));
        $this->assertSame(2, $framework->frameworkCompetencies()->count());

        // File mẫu phải nhập được ở cả hai định dạng.
        foreach (['json', 'csv'] as $format) {
            $sample = $this->get(route('backend.competency-frameworks.import.template', $format))->assertOk()->streamedContent();
            $this->get($upload("mau.{$format}", $sample)->headers->get('Location'))->assertOk()->assertSee('Ghi vào bản nháp');
        }
    }

    public function test_import_rejects_bad_files_without_writing(): void
    {
        $importer = app(FrameworkImporter::class);
        $errors   = function (callable $change) use ($importer) {
            $document = $this->document();
            $change($document);

            return implode(' | ', array_map(fn ($e) => "{$e['where']}: {$e['message']}", $importer->preview($document)->errors));
        };
        $this->assertSame('', $errors(fn () => null));
        $this->assertStringContainsString('Cấp độ phải là', $errors(fn (&$d) => $d['standards'][0]['criteria'][0]['level'] = 'M3'));
        $this->assertStringContainsString('không nhận ra: ten', $errors(fn (&$d) => $d['standards'][0]['ten'] = 'x'));
        $this->assertStringContainsString('bị lặp trong file', $errors(fn (&$d) => $d['standards'][1] = $d['standards'][0]));
        $this->assertStringContainsString('sai dạng', $errors(fn (&$d) => $d['standards'][0]['skills'][0]['code'] = 'PT-1.01'));
        $this->assertStringContainsString('không phải kỹ năng nào', $errors(fn (&$d) => $d['standards'][0]['skills'][0]['replaced_by_code'] = 'KN-00000000'));
        $this->assertStringContainsString('thay thế chính nó', $errors(fn (&$d) => $d['standards'][0]['skills'][0]['replaced_by_code'] = 'a'));
        $this->assertStringContainsString('danh sách', $errors(fn (&$d) => $d['standards'][0]['skills'] = 'x'));
        $this->assertStringContainsString('mã tham chiếu', $errors(fn (&$d) => $d['standards'][0]['code'] = Competency::where('code', 'PT-1.01')->value('open_code')));
        $this->assertStringContainsString('ngày dạng', $errors(fn (&$d) => $d['framework']['effective_from'] = '01/01/2027'));

        $bad = $this->document();
        $bad['standards'][1]['levels'] = [['level' => 'L9']];
        $this->refused(fn () => $importer->import($bad), DomainException::class);
        $this->assertFalse(CompetencyFramework::where('code', 'T-OPEN')->exists());

        $this->actingAs($this->sender);
        $upload = fn (string $name, string $content) => $this->followingRedirects()->post(route('backend.competency-frameworks.import.store'), ['owner' => 'shared', 'file' => UploadedFile::fake()->createWithContent($name, $content)]);
        $upload('a.json', '{hỏng')->assertSee('không phải JSON');
        $upload('a.json', '[]')->assertSee('Không phải file khung');
        $upload('a.txt', 'x')->assertSee('Chỉ nhận file');
        $upload('a.json', json_encode($this->document(['code' => 'MAU-X'])))->assertSee('dành cho dữ liệu mẫu');
        $upload('a.csv', "row_type,framework_code,version,name,standard_ref,level,content\nkhung,T-OPEN,v1.0,Khung,,,\ntieu_chi,,,,T-1.01,L1,Lạc\n")->assertSee('Dòng 3')->assertSee('Không thấy dòng bo_chuan');
        $demo = $this->document(['code' => 'TCF-01', 'version' => 'v1.0']);
        $upload('a.json', json_encode($demo))->assertSee('không ghi đè được');
    }

    public function test_public_lookup_shows_only_issued_frameworks(): void
    {
        // PT-KNL còn nháp, khung demo chưa qua duyệt hai người: không khung nào được công bố.
        $this->assertSame('draft', CompetencyFramework::where('code', 'PT-KNL')->firstOrFail()->status->value);
        foreach (['PT-KNL', 'TCF-01', 'AGRI-01'] as $code) {
            $this->getJson("/api/v1/open-frameworks/{$code}/standards")->assertNotFound();
        }
        $this->get(route('open-frameworks.index', ['framework' => 'PT-KNL']))->assertOk()->assertDontSee('Công dân số');

        $framework = $this->import($this->document());
        $this->getJson('/api/v1/open-frameworks/T-OPEN/standards')->assertNotFound();
        $framework->submit($this->sender);
        $this->getJson('/api/v1/open-frameworks/T-OPEN/standards')->assertNotFound();
        $framework->approve($this->approver);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/open-frameworks?code=T-OPEN')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.effective_from', '2026-01-01');
        $url  = '/api/v1/open-frameworks/T-OPEN/standards';
        $page = $this->getJson("{$url}?per_page=1&page=2")->assertOk()->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data')->assertHeader('X-RateLimit-Limit', 30);
        $this->assertSame(['code', 'ref_code', 'group', 'name', 'definition', 'scope_and_exclusion', 'lead_agencies', 'target_audience', 'assessment_basis', 'levels', 'criteria', 'skills'], array_keys($page->json('data.0')));
        $this->assertStringNotContainsString($this->sender->name, $page->getContent());
        $this->getJson("{$url}?group=T-N2")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ref_code', 'T-1.01');
        $skill = $page->json('data.0.skills.0.code');
        $this->getJson("{$url}?code={$skill}")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.skills.0.code', $skill);
        $this->getJson("{$url}?q=100%25")->assertJsonPath('meta.total', 0);
        $this->getJson("{$url}?version=v9")->assertNotFound();
        $this->getJson("{$url}?per_page=1000")->assertUnprocessable();
        $this->postJson('/api/v1/open-frameworks')->assertMethodNotAllowed();
        $this->deleteJson($url)->assertMethodNotAllowed();

        $this->get(route('open-frameworks.index', ['framework' => 'T-OPEN', 'q' => 'Kỹ năng 1a']))->assertOk()->assertSee('Bộ chuẩn 1')->assertDontSee('Bộ chuẩn 2')->assertSee('QĐ thử')->assertDontSee('Quản lý khung');
        $this->get(route('open-frameworks.index', ['framework' => 'T-CU']))->assertOk()->assertSee('không còn hiệu lực');

        // Hết ngày hiệu lực thì tự rút khỏi tra cứu.
        DB::table('competency_frameworks')->where('id', $framework->id)->update(['effective_to' => today()]);
        $this->getJson($url)->assertOk();
        DB::table('competency_frameworks')->where('id', $framework->id)->update(['effective_to' => today()->subDay()]);
        $this->getJson($url)->assertNotFound();

        for ($i = 0, $status = 0; $i < 31 && $status !== 429; $i++) {
            $status = $this->getJson('/api/v1/open-frameworks')->status();
        }
        $this->assertSame(429, $status);
    }

    public function test_one_page_shows_content_and_removes_standards_from_drafts_only(): void
    {
        $framework = $this->import($this->document());
        $edit      = route('backend.competency-frameworks.edit', $framework);
        $codes     = array_column(FrameworkContent::document($framework)['standards'], 'code');
        $remove    = fn (string $code) => $this->delete(route('backend.competency-frameworks.standards.destroy', [$framework, $code]));

        $this->actingAs($this->sender)->get($edit)->assertOk()->assertSee('Kỹ năng 1a')->assertSee('Gỡ khỏi khung')->assertDontSee('Từ điển')->assertDontSee('Trọng số');
        $this->get("{$edit}?group=T-N2")->assertOk()->assertSee('Bộ chuẩn 1')->assertDontSee('Bộ chuẩn 2');

        $profile = \Modules\RoleProfile\Models\RoleProfile::firstOrFail();
        $used    = Competency::where('open_code', $codes[0])->sole();
        $row     = $profile->competencies()->create(['competency_id' => $used->id, 'competency_label' => 'T', 'min_level' => 1, 'target_level' => 2, 'is_mandatory' => true]);
        $remove($codes[0])->assertSessionHasErrors();
        $row->delete();
        $remove($codes[0])->assertSessionHasNoErrors();
        $remove($codes[0])->assertNotFound();
        $this->assertSame(1, $framework->frameworkCompetencies()->count());

        $framework->submit($this->sender);
        $remove($codes[1])->assertSessionHasErrors();
        $this->get($edit)->assertOk()->assertSee('Bộ chuẩn 2')->assertDontSee('Gỡ khỏi khung');
        $viewer = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $viewer->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($viewer);
        $remove($codes[1])->assertForbidden();
        $this->assertSame(1, $framework->frameworkCompetencies()->count());
    }

    /** Tạo khung bằng tay rồi thêm Bộ chuẩn ngay trên trang, không cần file. */
    public function test_framework_can_be_built_by_hand(): void
    {
        $this->actingAs($this->sender)->get(route('backend.competency-frameworks.import'))->assertRedirect(route('backend.competency-frameworks.create'));
        $this->get(route('backend.competency-frameworks.create'))->assertOk()->assertSee('Chưa, nhập tay')->assertSee('Có, lấy từ file');
        $this->post(route('backend.competency-frameworks.store'), ['code' => 'T-TAY', 'version' => 'v1.0', 'name' => 'Khung tay'])->assertSessionHasErrors('owner');
        $this->post(route('backend.competency-frameworks.store'), ['owner' => 'shared', 'code' => 'T-TAY', 'version' => 'v1.0', 'name' => 'Khung tay'])->assertSessionHasNoErrors();
        $framework = CompetencyFramework::where('code', 'T-TAY')->sole();
        $edit      = route('backend.competency-frameworks.edit', $framework);
        $add       = fn (array $data) => $this->post(route('backend.competency-frameworks.standards.store', $framework), $data + ['name' => 'Soạn thảo', 'definition' => 'Soạn được văn bản']);
        $this->get($edit)->assertOk()->assertSee('Chưa có Bộ chuẩn nào.')->assertSee('Thêm Bộ chuẩn');

        $add(['ref_code' => 'T-T-09'])->assertSessionHasErrors(['group_code', 'group_name']);
        $add(['ref_code' => 'T-T-09', 'group' => 'NL-LA'])->assertSessionHasErrors('group');
        $add(['ref_code' => 'T-T-09', 'group_code' => 'T-T', 'group_name' => 'Nhóm tay'])->assertSessionHasNoErrors()->assertRedirect($edit);
        $this->assertSame('T-T-10', $this->get($edit)->viewData('nextRefs')['T-T']);
        $add(['ref_code' => 'T-T-10', 'group' => 'T-T', 'name' => 'Phối hợp'])->assertSessionHasNoErrors();
        $standards = FrameworkContent::document($framework)['standards'];
        $this->assertSame([['T-T-09', 'Soạn thảo', 'Nhóm tay', 5], ['T-T-10', 'Phối hợp', 'Nhóm tay', 5]], array_map(fn ($s) => [$s['ref_code'], $s['name'], $s['group']['name'], count($s['levels'])], $standards));

        // Trùng mã thì báo, không đổi tên Bộ chuẩn đang có; gỡ rồi thì đưa lại được.
        $add(['ref_code' => 'T-T-09', 'group' => 'T-T'])->assertSessionHasErrors();
        $this->delete(route('backend.competency-frameworks.standards.destroy', [$framework, $standards[0]['code']]))->assertSessionHasNoErrors();
        $add(['ref_code' => 'T-T-09', 'group' => 'T-T', 'name' => 'Tên khác'])->assertSessionHasErrors();
        $add(['ref_code' => 'T-T-11', 'group_code' => 'T-T', 'group_name' => 'Nhóm khác'])->assertSessionHasErrors();
        $add(['ref_code' => 'T-T-09', 'group' => 'T-T'])->assertSessionHasNoErrors();
        $this->assertSame([2, 2], [$framework->frameworkCompetencies()->count(), Competency::where('code', 'like', 'T-T-%')->count()]);

        $framework->update(['legal_basis' => 'QĐ', 'effective_from' => today()]);
        $framework->submit($this->sender);
        $add(['ref_code' => 'T-T-12', 'group' => 'T-T'])->assertSessionHasErrors();
        $this->assertSame(2, $framework->frameworkCompetencies()->count());
    }

    /** Trang khung cho biết hồ sơ nào cần Bộ chuẩn ở mức nào; trang công khai không lộ thông tin này. */
    public function test_page_shows_which_role_profiles_need_each_standard(): void
    {
        $framework = $this->issue($this->import($this->document()));
        $standard  = Competency::where('open_code', FrameworkContent::document($framework)['standards'][0]['code'])->sole();
        $position  = \Modules\RoleProfile\Models\JobPosition::create(['name' => 'Vị trí thử dùng khung', 'code' => 'T-DUNG', 'sector_type' => 'common', 'status' => 'active']);
        foreach ([['active', 2, 3], ['draft', 3, 4], ['retired', 1, 1]] as [$status, $min, $max]) {
            $profile = \Modules\RoleProfile\Models\RoleProfile::create(['job_position_id' => $position->id, 'organization_id' => \App\Shared\Tenancy\Models\Organization::firstOrFail()->id, 'status' => $status]);
            $profile->competencies()->create(['competency_id' => $standard->id, 'competency_label' => 'T', 'min_level' => $min, 'target_level' => $max, 'is_mandatory' => true]);
        }

        $this->actingAs($this->sender)->get(route('backend.competency-frameworks.edit', $framework))->assertOk()->assertSee('2 hồ sơ vị trí đang dùng')
            ->assertSeeInOrder(['1 hồ sơ cần Thành thạo đến Chuyên gia', 'Vị trí thử dùng khung', '1 hồ sơ cần Thực hành đến Thành thạo', '2 hồ sơ dùng', 'Chưa có hồ sơ nào dùng']);
        $usage = fn (?string $organization) => \Modules\CompetencyFramework\Services\FrameworkUsage::of($framework, $organization)->profiles;
        $this->assertSame([2, 2, 0, 0], [$usage(null), $usage($profile->organization_id), $usage(''), $usage((string) \Illuminate\Support\Str::uuid())]);
        $this->get(route('open-frameworks.index', ['framework' => 'T-OPEN']))->assertOk()->assertDontSee('Vị trí thử dùng khung')->assertDontSee('hồ sơ cần');
    }

    /** Danh sách nói khung nào đang chờ ai làm gì, và chỉ xóa được bản nháp. */
    public function test_list_shows_what_each_framework_is_waiting_for(): void
    {
        $framework = $this->import($this->document());
        $row       = fn (User $user, string ...$keys) => array_values(array_intersect_key($this->actingAs($user)->get(route('backend.competency-frameworks.index'))->assertOk()
            ->viewData('rows')->firstWhere('code', 'T-OPEN'), array_flip($keys)));
        $framework->update(['legal_basis' => null, 'effective_from' => today()]);
        $this->assertSame(['Khung thử', 'Bản nháp', 2, true, 'Chưa có căn cứ ban hành.', 'Làm tiếp'], $row($this->sender, 'name', 'label', 'standards', 'missing', 'note', 'action'));
        $this->assertSame([route('backend.competency-frameworks.destroy', $framework)], $row($this->sender, 'delete'));

        $viewer = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $viewer->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->assertSame(['', 'Xem', null], $row($viewer, 'note', 'action', 'delete'));
        $this->get(route('backend.competency-frameworks.index'))->assertDontSee('Tạo khung</a>', false);

        $framework->update(['legal_basis' => 'QĐ 1']);
        $this->assertSame(['Đã đủ nội dung, có thể gửi duyệt.'], $row($this->sender, 'note'));
        $framework->submit($this->sender);
        $this->assertNotNull($framework->fresh()->scoring_rule_version_id); // tự gắn khi gửi duyệt
        $this->assertSame(\Modules\RulesEngine\Models\ScoringRuleVersion::defaultId(), $framework->fresh()->scoring_rule_version_id);
        $this->assertSame(['Đang chờ người khác duyệt.', 'Xem', null], $row($this->sender, 'note', 'action', 'delete'));
        $this->assertSame([0, 'Đang chờ bạn duyệt.', 'Xem và duyệt'], $row($this->approver, 'rank', 'note', 'action'));
        $this->actingAs($this->sender)->delete(route('backend.competency-frameworks.destroy', $framework))->assertSessionHas('error');
        $framework->approve($this->approver);
        $this->assertSame(['Đang hiệu lực', 'Có hiệu lực từ ' . today()->format('d/m/Y') . '.', 'Xem'], $row($this->sender, 'label', 'note', 'action'));

        $counts = \Modules\CompetencyFramework\Services\FrameworkUsage::profileCounts();
        foreach (CompetencyFramework::all() as $item) {
            $this->assertSame(\Modules\CompetencyFramework\Services\FrameworkUsage::of($item)->profiles, (int) $counts->get($item->id, 0), $item->code);
        }
    }

    /** Mở trang nhập file từ một khung thì chỉ nhận file của đúng khung đó. */
    public function test_updating_by_file_is_tied_to_the_open_framework(): void
    {
        $framework = $this->import($this->document());
        $page      = route('backend.competency-frameworks.import', ['framework' => $framework->id]);
        $upload    = fn (array $document) => $this->actingAs($this->sender)->post(route('backend.competency-frameworks.import.store', ['framework' => $framework->id]), ['file' => UploadedFile::fake()->createWithContent('k.json', json_encode($document))]);

        $this->actingAs($this->sender)->get($page)->assertOk()->assertSee('Khung thử')->assertSee(route('backend.competency-frameworks.export', [$framework, 'csv']));
        $upload($this->document(['version' => 'v9.0']))->assertRedirect($page)->assertSessionHasErrors();
        $this->assertFalse(CompetencyFramework::where(['code' => 'T-OPEN', 'version' => 'v9.0'])->exists());

        $document = $this->document();
        $document['standards'][0]['definition'] = 'Định nghĩa từ file';
        $preview = $upload($document)->assertSessionHasNoErrors()->headers->get('Location');
        $html    = $this->get($preview)->assertOk()->assertSee('cập nhật bản nháp đang có')->getContent();
        preg_match('#action="([^"]+/discard[^"]*)"#', $html, $discard);
        preg_match('#action="([^"]+/commit[^"]*)"#', $html, $commit);
        $this->post(html_entity_decode($commit[1]))->assertRedirect(route('backend.competency-frameworks.edit', $framework));
        $this->assertSame('Định nghĩa từ file', FrameworkContent::document($framework)['standards'][0]['definition']);
        $this->post(html_entity_decode($discard[1]))->assertRedirect($page);

        $framework->submit($this->sender);
        $this->get($page)->assertNotFound();
    }

    /** Nhập định nghĩa trên trang: khung khác dùng chung Bộ chuẩn không đổi theo, bản đã gửi duyệt thì khóa. */
    public function test_definition_and_levels_can_be_written_on_the_page(): void
    {
        $document = $this->document();
        $document['standards'][1]['definition'] = CompetencyFramework::NO_DEFINITION;
        $framework = $this->import($document);
        $other     = $this->import(['framework' => ['code' => 'T-KHAC', 'version' => 'v1.0', 'name' => 'Khung khác', 'legal_basis' => 'QĐ', 'effective_from' => '2026-01-01']] + $document);
        $before    = FrameworkContent::document($other)['standards'];
        [$first, $second] = array_column(FrameworkContent::document($framework)['standards'], 'code');
        $url  = fn (string $code, array $query = []) => route('backend.competency-frameworks.standards.update', [$framework, $code, ...$query]);
        $edit = fn (array $query = []) => route('backend.competency-frameworks.edit', [$framework, ...$query]);

        $this->actingAs($this->sender)->get($edit())->assertOk()->assertSee('1/2 Bộ chuẩn chưa có định nghĩa.')->assertSee('Viết định nghĩa')->assertSee('mục 2 thì gửi được.');
        $this->put($url($second), ['definition' => ''])->assertSessionHasErrors('definition');
        $this->put($url($second), ['definition' => CompetencyFramework::NO_DEFINITION])->assertSessionHasErrors('definition');
        $this->put($url('BC-KHONGCO'), ['definition' => 'x'])->assertNotFound();

        $this->put($url($first, ['group' => 'T-N2']), ['definition' => 'Định nghĩa mới', 'levels' => [1 => '', 3 => 'Tự soạn được công văn'], 'next' => 1])
            ->assertSessionHasNoErrors()->assertRedirect($edit(['group' => 'T-N2']))->assertSessionHas('open', $second);
        $saved = FrameworkContent::document($framework)['standards'];
        $this->assertSame('Định nghĩa mới', $saved[0]['definition']);
        $this->assertSame(['Nhận biết: Có kiến thức nền tảng', 'Tự soạn được công văn'], [$saved[0]['levels'][0]['behavior'], $saved[0]['levels'][2]['behavior']]);
        $this->assertSame([$before[0]['skills'], $before[0]['criteria'], $before[1]], [$saved[0]['skills'], $saved[0]['criteria'], $saved[1]]); // phần khác giữ nguyên
        $this->assertSame($before, FrameworkContent::document($other)['standards']);

        $this->put($url($first), ['definition' => 'Định nghĩa mới', 'levels' => [3 => '']])->assertSessionHasNoErrors(); // để trống thì về mô tả chung
        $this->assertSame('Thành thạo: Làm việc độc lập', FrameworkContent::document($framework)['standards'][0]['levels'][2]['behavior']);
        $this->put($url($second), ['definition' => 'Đủ rồi', 'next' => 1])->assertSessionHasNoErrors()->assertSessionMissing('open');
        $this->assertSame([], $framework->missingForReview());

        $framework->submit($this->sender);
        $this->put($url($second), ['definition' => 'Sửa lén'])->assertSessionHasErrors();
        $this->assertSame('Đủ rồi', FrameworkContent::document($framework)['standards'][1]['definition']);
        $this->get($edit())->assertOk()->assertDontSee('Nhập định nghĩa')->assertDontSee('Gửi duyệt khung này?');
    }

    public function test_shared_scale_is_explained_once_and_only_own_levels_are_listed(): void
    {
        $document = $this->document();
        unset($document['standards'][0]['criteria'], $document['standards'][0]['skills']);
        $document['standards'][1]['levels'] = [['level' => 'L4', 'behavior' => 'Mô tả riêng bậc bốn']];
        $framework = $this->issue($this->import($document));
        $generic   = 'Thực hiện được công việc cơ bản'; // mô tả chung của L2

        foreach ([route('backend.competency-frameworks.edit', $framework), route('open-frameworks.index', ['framework' => 'T-OPEN'])] as $url) {
            $html = $this->actingAs($this->sender)->get($url)->assertOk()->getContent();
            $this->assertSame([1, 1, 1, 1], array_map(fn ($text) => substr_count($html, $text), [$generic, 'Mô tả riêng bậc bốn', 'Tiêu chí chung', 'Chưa có mô tả riêng cho từng cấp độ']));
        }
        $this->assertCount(5, $this->getJson('/api/v1/open-frameworks/T-OPEN/standards')->json('data.0.levels'));
    }

    public function test_sample_framework_can_be_added_and_removed(): void
    {
        $count = fn () => array_map(fn ($t) => DB::table($t)->count(), ['competency_frameworks', 'competency_domains', 'competencies', 'competency_versions', 'proficiency_levels', 'skills', 'skill_versions', 'criteria', 'framework_competencies']);
        $this->artisan('sample:open-framework --remove')->assertSuccessful();
        $before = $count();
        $this->artisan('sample:open-framework')->assertSuccessful();
        $this->artisan('sample:open-framework')->assertSuccessful();
        $this->getJson('/api/v1/open-frameworks/MAU-KHUNG/standards')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonCount(3, 'data.0.skills');
        $this->artisan('sample:open-framework --remove')->assertSuccessful();
        $this->assertSame($before, $count());
    }

    public function test_draft_import_leaves_pilot_positions_intact(): void
    {
        $framework = CompetencyFramework::where('code', 'PT-KNL')->firstOrFail();
        $document  = FrameworkContent::document($framework);
        $ids       = $framework->frameworkCompetencies()->pluck('competency_version_id')->sort()->values();
        $links     = DB::table('role_profile_competencies')->whereNotNull('competency_id')->count();
        $document['standards'][0]['skills'] = [['ref_code' => 'x', 'name' => 'Kỹ năng thử']];
        $report = app(FrameworkImporter::class)->import($document);
        $this->assertSame([0, 1, 55], [$report->created, $report->updated, $report->unchanged]);
        $this->assertEquals($ids, $framework->frameworkCompetencies()->pluck('competency_version_id')->sort()->values()); // sửa tại chỗ vì chỉ khung này dùng
        $this->assertSame($links, DB::table('role_profile_competencies')->whereNotNull('competency_id')->count());
        $this->artisan('import:competency-standards')->assertSuccessful();
        $this->assertCount(1, FrameworkContent::document($framework)['standards'][0]['skills']);

        $csv = fopen('php://memory', 'r+');
        app(FrameworkCsv::class)->write($document, $csv);
        rewind($csv);
        $this->assertStringContainsString('PT-1.01', stream_get_contents($csv));
    }
}
