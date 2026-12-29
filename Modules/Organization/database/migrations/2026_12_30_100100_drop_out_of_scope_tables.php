<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Gỡ các phần không thuộc Đề án: khảo sát mức trưởng thành doanh nghiệp, chiến dịch Pilot, gói thuê bao, quy trình phê duyệt cũ.
 * Xem docs/doi-chieu-de-an.md. Không khôi phục được dữ liệu bằng rollback; cần thì lấy lại từ bản sao lưu.
 */
return new class extends Migration
{
    private const TABLES = [
        // Khảo sát mức trưởng thành doanh nghiệp
        'assessments', 'assessment_config_snapshots', 'assessment_domains', 'assessment_results', 'identity_verifications', 'maturity_levels',
        'pain_point_rules', 'pass_fail_configs', 'personas', 'persona_conditions', 'recommendation_rules', 'result_classifications', 'result_domain_scores',
        'result_pain_points', 'result_question_scores', 'result_question_selected_options', 'result_recommendations', 'result_roadmap_phases',
        'result_signal_flags', 'roadmap_milestones', 'roadmap_phases', 'score_bands', 'score_rules', 'score_rule_numeric_ranges', 'score_rule_options',
        'scoring_feedback', 'snapshot_bands', 'snapshot_domains', 'snapshot_pain_points', 'snapshot_personas', 'snapshot_persona_conditions',
        'snapshot_recommendations', 'snapshot_roadmap_milestones', 'snapshot_roadmap_phases', 'snapshot_rules', 'snapshot_rule_options', 'snapshot_rule_ranges',
        'surveys', 'survey_answers', 'survey_fields', 'survey_field_options', 'survey_responses', 'survey_sections',
        // Chiến dịch Pilot
        'campaign_eligibility_rules', 'campaign_participants', 'campaign_target_positions', 'pilot_campaigns',
        // Gói thuê bao
        'subscription_usage', 'subscriptions', 'features', 'plans',
        // Quy trình phê duyệt của gói đã gỡ từ trước
        'process_approval_statuses', 'process_approvals', 'process_approval_flow_steps', 'process_approval_flows',
    ];

    /** Bảng có thể chứa dữ liệu người dùng nhập: còn dữ liệu thì dừng, không tự xóa. */
    private const MUST_BE_EMPTY = ['assessment_results', 'surveys', 'survey_responses', 'scoring_feedback', 'identity_verifications', 'subscriptions', 'plans', 'process_approvals'];

    private const PERMISSIONS = [
        'assessment.view', 'assessment.config', 'assessment.results', 'assessment.reprocess', 'assessment.manage', 'assessment.execute',
        'campaign.manage', 'campaign.manage_own', 'subscription.view',
    ];

    public function up(): void
    {
        foreach (self::MUST_BE_EMPTY as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Bảng {$table} còn dữ liệu. Sao lưu rồi xóa tay các dòng đó trước khi chạy lại migration này.");
            }
        }

        // Vị trí từng gán qua chiến dịch chuyển sang tư cách thành viên, để đánh giá và phân tích khoảng cách vẫn tìm ra.
        if (Schema::hasTable('campaign_participants') && Schema::hasTable('memberships')) {
            foreach (DB::table('campaign_participants as c')->join('job_positions as p', 'p.id', '=', 'c.target_position_id')->whereNull('c.deleted_at')
                ->where('c.status', '!=', 'withdrawn')->orderBy('c.invited_at')->get(['c.person_id', 'p.id', 'p.organization_id']) as $row) {
                DB::table('memberships')->where('person_id', $row->person_id)->where('organization_id', $row->organization_id)->whereNull('position_id')->update(['position_id' => $row->id]);
            }
        }

        foreach (['appraisal_cycles', 'gap_analyses'] as $table) {
            if (! Schema::hasColumn($table, 'campaign_id')) {
                continue;
            }
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['columns'] === ['campaign_id']) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropForeign($key['name']));
                }
            }
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('campaign_id'));
        }

        Schema::disableForeignKeyConstraints();
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        Schema::enableForeignKeyConstraints();

        if (Schema::hasTable('permissions')) {
            Permission::whereIn('name', self::PERMISSIONS)->get()->each->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
