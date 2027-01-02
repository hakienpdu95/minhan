<?php

namespace App\Services;

use App\Enums\AreaType;
use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EducationLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\ExchangeStatus;
use App\Enums\Gender;
use App\Enums\LaborProfileStatus;
use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SocialInsurance;
use App\Enums\TrainingDataStatus;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\Ward;
use App\Support\BatchMemo;
use App\Support\OpenPeriodEstimate;
use App\Support\SmallCellGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Số tổng hợp cung (người lao động), cầu (nhu cầu tuyển dụng) và đào tạo của một kỳ. Số người chỉ trả về sau khi đã
 * ẩn nhóm nhỏ; null nghĩa là bị ẩn. Riêng quota và graduates là số cơ sở đào tạo tự khai, null nghĩa là chưa có số liệu. Cố ý không có bộ lọc chéo nghề × xã: mỗi cách cắt thêm là một cách
 * trừ ngược ra nhóm bị ẩn. Bảng theo từng nghề được ẩn theo nhóm nghề chứa nó, xem matches(). Đây là số vận hành, không phải chỉ tiêu HPI.
 */
class SupplyDemandReport
{
    /** Số người tối đa của một đơn vị còn truyền thẳng thành danh sách vào câu truy vấn. */
    private const LIST_LIMIT = 10000;

    private const PEOPLE = 'tmp_period_people_';

    private const PEOPLE_COLUMNS = ['status', 'employment_status', 'formality', 'job_category_id', 'ward_code', 'qualification_level', 'digital_skill_level', 'social_insurance',
        'wants_training', 'training_major_id', 'gender', 'area_type', 'trade_experience_years', 'is_skilled_uncertified', 'is_synthetic'];

    /** Chưa có nghề hoặc xã. */
    public const UNKNOWN = '?';

    /** Các cách chia người lao động theo thông tin khai thêm: nhóm => biểu thức SQL. */
    private const PROFILE = [
        'qualification' => "COALESCE(qualification_level, '?')",
        'digital'       => "COALESCE(digital_skill_level, '?')",
        'insurance'     => "COALESCE(social_insurance, '?')",
        'wants'         => "CASE wants_training WHEN 1 THEN 'yes' WHEN 0 THEN 'no' ELSE '?' END",
        'gender'        => "COALESCE(gender, '?')",
        'area'          => "COALESCE(area_type, '?')",
        'skilled'       => self::SKILLED,
    ];

    /**
     * Lao động có tay nghề nhưng không có văn bằng, chứng chỉ. Tách khỏi bảng trình độ: không cộng vào số người có bằng cấp.
     * Phải đủ cả ba: không bằng cấp, được ghi là có tay nghề, và làm nghề đủ số năm trong config('reporting.skilled_min_years').
     */
    private const SKILLED = "CASE WHEN qualification_level IS NULL THEN '?' WHEN qualification_level NOT IN ('untrained', 'trained_uncertified') OR is_skilled_uncertified = 0 THEN 'no'
        WHEN is_skilled_uncertified IS NULL OR trade_experience_years IS NULL THEN '?' WHEN trade_experience_years >= :years THEN 'yes' ELSE 'no' END";

    /**
     * Hai cách chia chỉ tính lực lượng lao động (đang làm việc hoặc đang tìm việc), là mẫu số của HPI06, 07, 09; lưu dưới tên riêng vì kỳ chốt
     * trước đây chia trên mọi hồ sơ. Không công bố cùng lúc cả hai kiểu: trừ nhau là ra nhóm nhỏ ngoài lực lượng lao động.
     */
    private const LABOR_FORCE = ['qualification' => 'lf_qualification', 'digital' => 'lf_digital'];

    /** Bảng so với đào tạo: tên => các cột số; cột đầu dùng để sắp xếp. */
    private const TRAINING = ['training_jobs' => ['confirmed', 'quota', 'graduates'], 'training_fields' => ['wants', 'quota']];

    /** Bảng năng lực yêu cầu: tổng số người cần tuyển, và phần yêu cầu từ L3 trở lên. */
    private const SKILLS = ['needed', 'advanced'];

    /** Số người trong đơn đặt hàng đào tạo: đã đặt, cơ sở đã nhận, đã đào tạo. */
    private const ORDERS = ['ordered', 'taken', 'trained'];

    private const JOB_GROUP = 'COALESCE(LEFT(job_categories.code, 2), \'?\')';

    public function __construct(private readonly PublishedFigures $published) {}

    /** Kỳ đã chốt chỉ đọc bản đóng băng và đính chính đã duyệt, không bao giờ tính lại từ hồ sơ; kỳ chưa chốt tính trực tiếp. */
    public function forPeriod(ReportingPeriod $period, ?string $organizationId): array
    {
        return BatchMemo::get("cung-cau:{$period->id}:{$organizationId}", fn () => $this->read($period, $organizationId));
    }

    private function read(ReportingPeriod $period, ?string $organizationId): array
    {
        return $period->status === ReportingPeriodStatus::Locked ? $this->thaw($period, $organizationId)
            : ($organizationId === null && OpenPeriodEstimate::applies($period) ? $this->estimate($this->build($period, null)) : $this->build($period, $organizationId) + ['estimate' => false])
                + ['frozen' => false, 'corrections' => []];
    }

    /** Làm tròn số người; số cần tuyển, chỉ tiêu và số trong đơn do tổ chức khai nên giữ nguyên. Tỷ lệ và chênh lệch tính lại từ số đã làm tròn. */
    private function estimate(array $report): array
    {
        $round  = OpenPeriodEstimate::round(...);
        $people = fn (?array $rows) => array_map(fn ($row) => $this->row($row['key'], $round($row['employed']), $round($row['unemployed']), $row['demand']) + $row, $rows);
        $status = OpenPeriodEstimate::all($report['status']);
        $shares = array_map(fn (?array $share) => $share === null ? null : OpenPeriodEstimate::all($share), $report['shares']);

        return [
            'total'           => $round($report['total']),
            'entered'         => $round($report['entered']),
            'status'          => $status,
            'formality'       => OpenPeriodEstimate::all($report['formality']),
            'rate'            => $this->rate($status[EmploymentStatus::Employed->value], $status[EmploymentStatus::Unemployed->value]),
            'jobs'            => $people($report['jobs']),
            'wards'           => $people($report['wards']),
            'matches'         => $people($report['matches']),
            'profile'         => array_map(OpenPeriodEstimate::all(...), $report['profile']),
            'training_fields' => array_map(fn ($row) => ['wants' => $round($row['wants'])] + $row, $report['training_fields']),
            'estimate'        => true,
            ...$this->percents($shares),
        ] + $report;
    }

    /** Lưu số của toàn tỉnh và của từng tổ chức có số liệu. Chỉ lưu số đã ẩn nhóm nhỏ, không lưu số gốc. */
    public function freeze(ReportingPeriod $period): void
    {
        $organizations = Consent::covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics)
            ->whereIn('person_id', LaborProfile::where('period_id', $period->id)->select('person_id'))
            ->distinct()->pluck('organization_id')
            ->merge(RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->distinct()->pluck('organization_id'))
            ->merge(TrainingOffering::withoutTenant()->where('period_id', $period->id)->distinct()->pluck('organization_id'))
            ->unique();

        foreach ([null, ...$organizations] as $organizationId) {
            $snapshot = ReportingPeriodSnapshot::create([
                'period_id' => $period->id, 'organization_id' => $organizationId,
                'scope_key' => $organizationId ?? ReportingPeriodSnapshot::PROVINCE, 'min_cell_size' => config('reporting.min_cell_size'),
            ]);
            $snapshot->values()->createMany($this->flatten($this->build($period, $organizationId)));
        }
    }

    private function flatten(array $report): array
    {
        $values = [];
        $add    = function (string $dimension, string $key, string $metric, ?int $value, ?string $name = null) use (&$values) {
            $values[] = ['dimension' => $dimension, 'item_key' => $key, 'item_name' => $name === null ? null : mb_substr($name, 0, 255), 'metric' => $metric, 'value' => $value];
        };

        foreach (['total', 'entered', 'demand', 'confirmed', 'offerings', 'offerings_confirmed', 'demand_with_skills'] as $key) {
            $add('summary', $key, 'count', $report[$key]);
        }
        foreach (['status', 'formality', 'orders'] as $dimension) {
            foreach ($report[$dimension] as $key => $value) {
                $add($dimension, $key, 'count', $value);
            }
        }
        foreach (['jobs', 'wards'] as $dimension) {
            foreach ($report[$dimension] as $row) {
                foreach (['employed', 'unemployed', 'demand'] as $metric) {
                    $add($dimension, $row['key'], $metric, $row[$metric], $row['name']);
                }
            }
        }

        foreach (['matches' => ['unemployed', 'demand'], 'skills' => self::SKILLS] as $dimension => $metrics) {
            foreach ($report[$dimension] as $row) {
                foreach ($metrics as $metric) {
                    $add($dimension, $row['key'], $metric, $row[$metric], $row['name']);
                }
            }
        }

        foreach (array_keys(self::PROFILE) as $dimension) {
            foreach ($report['profile'][$dimension] as $key => $value) {
                $add(self::LABOR_FORCE[$dimension] ?? $dimension, $key, 'count', $value);
            }
        }
        foreach (self::TRAINING as $dimension => $metrics) {
            foreach ($report[$dimension] as $row) {
                foreach ($metrics as $metric) {
                    $add($dimension, $row['key'], $metric, $row[$metric], $row['name']);
                }
            }
        }

        return $values;
    }

    private function thaw(ReportingPeriod $period, ?string $organizationId): array
    {
        $cells  = $this->published->of($period, $organizationId ?? ReportingPeriodSnapshot::PROVINCE);
        $values = $cells->groupBy('dimension');
        // Kỳ chốt trước khi có phần trình độ và đào tạo: không có số để hiện, khác với bằng 0.
        $legacy = $values->isNotEmpty() && ! $values->has('qualification') && ! $values->has('lf_qualification');
        // Kỳ chốt trước khi chia theo lực lượng lao động: vẫn hiện bảng cũ, nhưng không đủ chi tiết để tính tỷ lệ.
        $force  = $values->isEmpty() || $values->has('lf_qualification');
        $stored = fn (string $dimension) => $force ? self::LABOR_FORCE[$dimension] ?? $dimension : $dimension;
        $counts = fn (string $dimension) => ($values[$dimension] ?? collect())->pluck('value', 'item_key')->all();
        $rows   = fn (string $dimension) => $this->sort(($values[$dimension] ?? collect())->groupBy('item_key')->map(function ($group) {
            $metric = $group->pluck('value', 'metric');

            return $this->row($group[0]->item_key, $metric['employed'] ?? null, $metric['unemployed'], $metric['demand']) + ['name' => $group[0]->item_name];
        })->values()->all());

        // Tổ chức không có số liệu lúc chốt thì không có bản lưu: trả về toàn số 0.
        $status  = $counts('status') + $this->fill(EmploymentStatus::cases(), []);
        $summary = $counts('summary') + ['total' => 0, 'demand' => 0, 'confirmed' => 0]
            // Kỳ chốt trước khi có bước xác nhận đào tạo: null = số tự khai.
            + array_fill_keys(['entered', 'offerings', 'offerings_confirmed', 'demand_with_skills'], $values->isEmpty() ? 0 : null);
        // Kỳ chốt trước khi có phần so khớp theo từng nghề thì không có hai bảng này.
        $matched = $summary['demand_with_skills'] !== null;
        $listed  = fn (string $dimension, string $order) => $this->sortBy($order, ($values[$dimension] ?? collect())->groupBy('item_key')
            ->map(fn ($group) => ['key' => $group[0]->item_key, 'name' => $group[0]->item_name, ...$group->pluck('value', 'metric')->all()])->values()->all());

        return [
            ...$summary,
            'status'    => $status,
            'formality' => $counts('formality') + $this->fill(EmploymentFormality::cases(), []),
            'rate'      => $this->rate($status[EmploymentStatus::Employed->value], $status[EmploymentStatus::Unemployed->value]),
            'jobs'      => $rows('jobs'),
            'wards'     => $rows('wards'),
            'matches'   => $matched ? $rows('matches') : null,
            'skills'    => $matched ? $listed('skills', self::SKILLS[0]) : null,
            // Kỳ chốt trước khi lưu số đơn đặt hàng: null, khác với không có đơn nào.
            'orders'    => $values->isNotEmpty() && ! $values->has('orders') ? null : $counts('orders') + array_fill_keys(self::ORDERS, 0),
            'frozen'    => true,
            'estimate'  => false,
            'corrections' => $cells->filter(fn ($cell) => $cell->value !== $cell->original)->values()->all(),
            'profile'     => $profile = $legacy ? null : array_combine(array_keys(self::PROFILE), array_map(
                // Cách chia chưa có lúc chốt kỳ: null, khác với không có ai.
                fn ($dimension) => $values->isNotEmpty() && ! $values->has($stored($dimension)) ? null : $counts($stored($dimension)) + $this->profileKeys($dimension), array_keys(self::PROFILE))),
            'labor_force' => $force,
            ...$this->rates($status, $force ? $profile : null),
            ...array_map(fn ($dimension) => $legacy ? null : $listed($dimension, self::TRAINING[$dimension][0]),
                array_combine(array_keys(self::TRAINING), array_keys(self::TRAINING))),
        ];
    }

    /** @param  string|null  $organizationId  null = toàn tỉnh */
    private function build(ReportingPeriod $period, ?string $organizationId): array
    {
        $min    = config('reporting.min_cell_size');
        // Tìm hồ sơ được xem đúng một lần rồi đếm trên đó. Để mỗi bảng tự lọc theo phiếu đồng ý thì CSDL đọc lại toàn bộ hồ sơ hàng chục lần.
        // Đơn vị vừa phải: truyền thẳng danh sách người. Mọi đơn vị hoặc đơn vị quá đông: chép các cột cần đếm vào bảng tạm của riêng kết nối này.
        $signed = $organizationId === null ? null : Consent::covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, $organizationId)->distinct()->limit(self::LIST_LIMIT + 1)->pluck('person_id')->all();
        $signed = $signed === null || count($signed) > self::LIST_LIMIT ? null : $signed;
        if ($signed === null) {
            $table  = $this->copyPeople($period, $organizationId);
            $seen   = fn () => DB::table("{$table} as labor_profiles");
            $supply = fn () => $seen()->where('labor_profiles.status', LaborProfileStatus::Confirmed);
        } else {
            $seen   = fn () => LaborProfile::visibleTo($organizationId)->onePerPerson()->whereIn('labor_profiles.person_id', $signed)->where('period_id', $period->id);
            $listed = LaborProfile::counted($organizationId)->whereIn('labor_profiles.person_id', $signed)->where('period_id', $period->id)->pluck('labor_profiles.id')->all();
            $supply = fn () => LaborProfile::query()->toBase()->whereIn('labor_profiles.id', $listed);
        }
        $demand = fn (): Builder => RecruitmentDemand::withoutTenant()->where('period_id', $period->id)
            ->whereIn('status', [RecruitmentDemandStatus::Planned, RecruitmentDemandStatus::Confirmed])
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId));

        $status = $this->fill(EmploymentStatus::cases(), $supply()->groupBy('employment_status')
            ->selectRaw("COALESCE(employment_status, '?') k, COUNT(*) n")->pluck('n', 'k')->all());
        $total  = array_sum($status);
        $shown  = SmallCellGuard::protect($status, $min);

        $employed   = $shown[EmploymentStatus::Employed->value];
        $unemployed = $shown[EmploymentStatus::Unemployed->value];
        $formality  = $this->fill(EmploymentFormality::cases(), $supply()->where('employment_status', EmploymentStatus::Employed)
            ->groupBy('formality')->selectRaw("COALESCE(formality, '?') k, COUNT(*) n")->pluck('n', 'k')->all());

        $byJob  = fn ($q) => $q->leftJoin('job_categories', 'job_categories.id', '=', 'job_category_id')->selectRaw(self::JOB_GROUP . ' k')->groupByRaw(self::JOB_GROUP);
        $byWard = fn ($q) => $q->selectRaw("COALESCE(ward_code, '?') k")->groupByRaw("COALESCE(ward_code, '?')");

        $table = function (callable $group) use ($supply, $demand, $employed, $unemployed, $min) {
            $people = fn (EmploymentStatus $s) => $group($supply()->where('employment_status', $s))->selectRaw('COUNT(*) n')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
            $needed = $group($demand()->toBase())->selectRaw('SUM(quantity) n')->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();

            return $this->rows($people(EmploymentStatus::Employed), $people(EmploymentStatus::Unemployed), $needed, $employed !== null, $unemployed !== null, $min);
        };

        $jobs  = $table($byJob);
        $wards = $table($byWard);

        $profile = [];
        foreach (self::PROFILE as $dimension => $expression) {
            $expression = str_replace(':years', (string) (int) config('reporting.skilled_min_years'), $expression);
            $people = fn () => isset(self::LABOR_FORCE[$dimension]) ? $supply()->whereIn('employment_status', [EmploymentStatus::Employed, EmploymentStatus::Unemployed]) : $supply();
            $profile[$dimension] = SmallCellGuard::protect(array_map(intval(...), $people()->groupBy('k')
                ->selectRaw("{$expression} k, COUNT(*) n")->pluck('n', 'k')->all()) + $this->profileKeys($dimension), $min);
        }

        return [
            'total'       => $total > 0 && $total < $min ? null : $total,
            // Mọi hồ sơ đã nhập, gồm cả hồ sơ chờ xác nhận chưa được tính vào các bảng dưới.
            'entered'     => ($entered = $seen()->count()) > 0 && $entered < $min ? null : $entered,
            'status'      => $shown,
            'formality'   => $employed === null ? array_map(fn () => null, $formality) : SmallCellGuard::protect($formality, $min),
            'rate'        => $this->rate($employed, $unemployed),
            'demand'      => (int) $demand()->sum('quantity'),
            'confirmed'   => (int) $demand()->where('status', RecruitmentDemandStatus::Confirmed)->sum('quantity'),
            'jobs'        => $this->label($jobs, JobCategory::where('level_depth', 2)->whereIn('code', array_column($jobs, 'key'))->pluck('name', 'code')->all()),
            'wards'       => $this->label($wards, Ward::with('province')->whereIn('ward_code', array_column($wards, 'key'))->get()->mapWithKeys(fn (Ward $ward) => [$ward->ward_code => $ward->fullName()])->all()),
            'matches'     => $this->matches($jobs, $supply, $demand, $min),
            'orders'      => $this->orders($period, $organizationId),
            ...$this->skills($demand),
            'profile'     => $profile,
            'labor_force' => true,
            ...$this->rates($shown, $profile),
            ...$this->training($period, $organizationId, $byJob, $demand, $supply, $profile['wants']['yes'], $min),
        ];
    }

    /** Hồ sơ đã xác nhận của mọi đơn vị, mỗi người một lần; cùng tập với LaborProfile::counted(null). */
    public function confirmedPeople(ReportingPeriod $period): QueryBuilder
    {
        return DB::table($this->copyPeople($period, null) . ' as labor_profiles')->where('labor_profiles.status', LaborProfileStatus::Confirmed);
    }

    /** Hồ sơ được xem, mỗi người một lần. Bảng tạm chỉ kết nối này thấy, tự mất khi đóng kết nối; tạo và xóa bảng tạm không làm kết thúc giao dịch đang mở. */
    private function copyPeople(ReportingPeriod $period, ?string $organizationId): string
    {
        $table = self::PEOPLE . substr(md5("{$period->id}:{$organizationId}"), 0, 12);

        return BatchMemo::get("ban-chep:{$table}", function () use ($table, $period, $organizationId) {
            $people = LaborProfile::visibleTo($organizationId)->onePerPerson()->where('labor_profiles.period_id', $period->id)->toBase()
                ->select(array_map(fn ($column) => "labor_profiles.{$column}", self::PEOPLE_COLUMNS));
            DB::statement("DROP TEMPORARY TABLE IF EXISTS {$table}");
            DB::statement("CREATE TEMPORARY TABLE {$table} AS " . $people->toRawSql());

            return $table;
        });
    }

    /** @return array{entered: int, confirmed: int} số thật, chưa ẩn: chỉ cho ConfirmationTally */
    public function tally(ReportingPeriod $period): array
    {
        $row = DB::table($this->copyPeople($period, null))->selectRaw('COUNT(*) entered, COALESCE(SUM(status = ?), 0) confirmed', [LaborProfileStatus::Confirmed->value])->first();

        return ['entered' => (int) $row->entered, 'confirmed' => (int) $row->confirmed];
    }

    /**
     * So khớp theo từng nghề cấp 4 có nhu cầu tuyển. Nhóm nghề đã bị ẩn thì mọi nghề trong nhóm cũng ẩn; nhóm đang hiện
     * thì các nghề của nó được ẩn như một cột có tổng công bố, kể cả nghề không có nhu cầu nên không lên bảng.
     *
     * @param  list<array{key: string, unemployed: ?int}>  $groups  bảng theo nhóm nghề, đã ẩn nhóm nhỏ
     */
    private function matches(array $groups, callable $supply, callable $demand, int $min): array
    {
        $job     = 'LEFT(job_categories.code, 4)';
        $byJob   = fn ($q) => $q->join('job_categories', 'job_categories.id', '=', 'job_category_id')->selectRaw("{$job} k")->groupByRaw($job);
        $needed  = $byJob($demand()->toBase())->selectRaw('SUM(quantity) n')->pluck('n', 'k')->all();
        $seeking = $byJob($supply()->where('employment_status', EmploymentStatus::Unemployed))->selectRaw('COUNT(*) n')->pluck('n', 'k')->map(fn ($n) => (int) $n);
        $shown   = array_column($groups, 'unemployed', 'key');

        $cells = [];
        foreach ($seeking->groupBy(fn ($n, $code) => substr((string) $code, 0, 2), true) as $group => $counts) {
            $cells += ($shown[$group] ?? null) === null ? array_map(fn () => null, $counts->all()) : SmallCellGuard::protect($counts->all(), $min);
        }

        $rows = [];
        foreach ($needed as $code => $quantity) {
            $code   = (string) $code;
            $free   = array_key_exists($code, $cells) ? $cells[$code] : (($shown[substr($code, 0, 2)] ?? null) === null ? null : 0);
            $rows[] = $this->row($code, null, $free, (int) $quantity);
        }

        return $this->label($this->sort($rows), JobCategory::where('level_depth', 4)->whereIn('code', array_map(strval(...), array_keys($needed)))->pluck('name', 'code')->all());
    }

    /** Không tính đơn bị từ chối, đã hủy. Của một tổ chức là đơn tổ chức đó gửi. */
    private function orders(ReportingPeriod $period, ?string $organizationId): array
    {
        $row = TrainingOrder::where('period_id', $period->id)->whereIn('status', ExchangeStatus::COUNTED)->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->selectRaw('SUM(quantity) ordered, SUM(CASE WHEN status <> ? THEN quantity ELSE 0 END) taken, SUM(COALESCE(trained_quantity, 0)) trained', [ExchangeStatus::Sent->value])->toBase()->first();

        return array_map(fn ($key) => (int) $row->$key, array_combine(self::ORDERS, self::ORDERS));
    }

    /** Năng lực mà nhu cầu tuyển dụng yêu cầu. Chỉ có phía cầu: hồ sơ lao động không lưu năng lực. */
    private function skills(callable $demand): array
    {
        $rows = $demand()->toBase()->join('recruitment_demand_competencies as r', 'r.demand_id', '=', 'recruitment_demands.id')
            ->groupBy('r.competency_id')->selectRaw('r.competency_id k, SUM(quantity) needed, SUM(CASE WHEN r.min_level >= 3 THEN quantity ELSE 0 END) advanced')->get();
        $names = Competency::withTrashed()->whereIn('id', $rows->pluck('k'))->withExists(['versions as in_force' => fn ($q) => $q->where('status', 'active')])->get()
            ->mapWithKeys(fn ($c) => [$c->id => "{$c->code} – {$c->name}" . ($c->in_force ? '' : ' (nháp)')])->all();

        return [
            'demand_with_skills' => (int) $demand()->whereHas('competencies')->sum('quantity'),
            'skills'             => $this->label($this->sortBy(self::SKILLS[0], $rows->map(fn ($r) => ['key' => $r->k, 'needed' => (int) $r->needed, 'advanced' => (int) $r->advanced])->all()), $names),
        ];
    }

    /** Chỉ tính ngành đào tạo đã xác nhận. So nhu cầu đã xác nhận với đào tạo theo nhóm nghề, và nhu cầu học nghề với chỉ tiêu theo lĩnh vực. */
    private function training(ReportingPeriod $period, ?string $organizationId, callable $byJob, callable $demand, callable $supply, ?int $wantsTotal, int $min): array
    {
        $declared  = fn () => TrainingOffering::withoutTenant()->where('period_id', $period->id)
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))->toBase();
        $offerings = fn () => $declared()->where('training_offerings.status', TrainingDataStatus::Confirmed);
        $ints  = fn ($counts) => $counts->map(fn ($n) => $n === null ? null : (int) $n)->all();
        // Hai số đầu của mã là lĩnh vực, dùng chung cho mọi trình độ từ sơ cấp đến cao đẳng.
        $field = fn ($q) => $q->selectRaw("COALESCE(LEFT(academic_majors.code, 2), '?') k")->groupByRaw("COALESCE(LEFT(academic_majors.code, 2), '?')");
        $vocational = array_column(EducationLevel::vocational(), 'value');

        $confirmed = $ints($byJob($demand()->where('status', RecruitmentDemandStatus::Confirmed)->toBase())->selectRaw('SUM(quantity) n')->pluck('n', 'k'));
        $byGroup   = $byJob($offerings())->selectRaw('SUM(enrollment_quota) quota, SUM(graduates) graduates')->get()->keyBy('k');
        $wants     = $ints($field($supply()->where('wants_training', true)->leftJoin('academic_majors', 'academic_majors.id', '=', 'training_major_id'))->selectRaw('COUNT(*) n')->pluck('n', 'k'));
        $wants     = $wantsTotal === null ? array_map(fn () => null, $wants) : SmallCellGuard::protect($wants, $min);
        $quota     = $ints($field($offerings()->join('academic_majors', 'academic_majors.id', '=', 'academic_major_id')->whereIn('education_level', $vocational))->selectRaw('SUM(enrollment_quota) n')->pluck('n', 'k'));

        $jobs   = $this->merge(['confirmed' => $confirmed, 'quota' => $ints($byGroup->map->quota), 'graduates' => $ints($byGroup->map->graduates)], 'confirmed');
        $fields = $this->merge(['wants' => $wants, 'quota' => $quota], 'wants');

        return [
            'offerings'           => $declared()->count(),
            'offerings_confirmed' => $offerings()->count(),
            'training_jobs'   => $this->label($this->sortBy('confirmed', $jobs), JobCategory::where('level_depth', 2)->whereIn('code', array_column($jobs, 'key'))->pluck('name', 'code')->all()),
            'training_fields' => $this->label($this->sortBy('wants', $fields), AcademicMajor::where('major_level', 1)->whereIn('education_level', $vocational)
                ->whereIn('code', array_column($fields, 'key'))->pluck('name', 'code')->all()),
        ];
    }

    /** Ghép các cột theo mã nhóm. Nhóm vắng mặt: cột $counted là 0, các cột tự khai là null (chưa có số liệu). */
    private function merge(array $columns, string $counted): array
    {
        $keys = array_keys(array_replace(...array_values($columns)));

        return array_map(fn ($key) => ['key' => (string) $key] + array_combine(array_keys($columns), array_map(
            fn ($name) => array_key_exists($key, $columns[$name]) ? $columns[$name][$key] : ($name === $counted ? 0 : null), array_keys($columns))), $keys);
    }

    /** @return array<string, int> mọi giá trị có thể có của một cách chia, đều bằng 0 */
    private function profileKeys(string $dimension): array
    {
        return $this->fill(match ($dimension) {
            'qualification' => QualificationLevel::cases(),
            'digital'       => DigitalSkillLevel::cases(),
            'insurance'     => SocialInsurance::cases(),
            'gender'        => Gender::cases(),
            'area'          => AreaType::cases(),
            'wants', 'skilled' => [],
        }, []) + (in_array($dimension, ['wants', 'skilled'], true) ? ['yes' => 0, 'no' => 0] : []);
    }

    /**
     * HPI06, 07, 09: tính trên lực lượng lao động đã khai, và chỉ từ các ô đang hiện nên không làm lộ ô bị ẩn. null = không tính được.
     *
     * @param  array<string, ?int>  $status
     * @param  array<string, ?array<string, ?int>>|null  $profile  null = kỳ chốt trước khi chia theo lực lượng lao động
     */
    private function rates(array $status, ?array $profile): array
    {
        [$employed, $unemployed] = [$status[EmploymentStatus::Employed->value], $status[EmploymentStatus::Unemployed->value]];
        $total = $employed === null || $unemployed === null ? null : $employed + $unemployed;
        $share = function (string $dimension, array $out) use ($profile, $total): ?array {
            $drop = array_map(fn ($key) => $profile[$dimension][$key] ?? null, [self::UNKNOWN, ...$out]);
            if ($total === null || in_array(null, $drop, true)) {
                return null;
            }

            return ['numerator' => $total - array_sum($drop), 'denominator' => $total - $drop[0], 'population' => $total];
        };
        [$untrained, $noDegree] = [QualificationLevel::Untrained->value, QualificationLevel::TrainedUncertified->value];
        $shares  = ['trained' => $share('qualification', [$untrained]), 'certified' => $share('qualification', [$untrained, $noDegree]), 'digital' => $share('digital', [DigitalSkillLevel::None->value])];

        return $this->percents($shares);
    }

    /** @param  array{trained: ?array, certified: ?array, digital: ?array}  $shares */
    private function percents(array $shares): array
    {
        $percent = fn (?array $row) => $row === null || $row['denominator'] <= 0 ? null : round($row['numerator'] / $row['denominator'] * 100, 1);

        return ['shares' => $shares, 'trained_rate' => $percent($shares['trained']), 'certified_rate' => $percent($shares['certified']), 'digital_rate' => $percent($shares['digital'])];
    }

    /** @param  list<\BackedEnum>  $cases */
    private function fill(array $cases, array $counts): array
    {
        return array_map(intval(...), $counts) + array_fill_keys([...array_column($cases, 'value'), self::UNKNOWN], 0);
    }

    private function rows(array $employed, array $unemployed, array $demand, bool $showEmployed, bool $showUnemployed, int $min): array
    {
        // Tổng của cột đã bị ẩn thì cả cột phải ẩn, nếu không cộng lại sẽ ra tổng.
        $guard      = fn (array $counts, bool $show) => $show ? SmallCellGuard::protect($counts, $min) : array_map(fn () => null, $counts);
        $employed   = $guard($employed, $showEmployed);
        $unemployed = $guard($unemployed, $showUnemployed);

        $rows = [];
        // PHP đổi khóa "25" thành số nguyên nên phải ép lại chuỗi.
        foreach (array_map(strval(...), array_keys($employed + $unemployed + $demand)) as $key) {
            $free   = array_key_exists($key, $unemployed) ? $unemployed[$key] : 0;
            $rows[] = $this->row($key, array_key_exists($key, $employed) ? $employed[$key] : 0, $free, $demand[$key] ?? 0);
        }

        return $this->sort($rows);
    }

    private function row(string $key, ?int $employed, ?int $unemployed, int $demand): array
    {
        return [
            'key'        => $key,
            'employed'   => $employed,
            'unemployed' => $unemployed,
            'demand'     => $demand,
            'gap'        => $unemployed === null || $key === self::UNKNOWN ? null : $demand - $unemployed,
        ];
    }

    private function rate(?int $employed, ?int $unemployed): ?float
    {
        return $employed !== null && $unemployed !== null && $employed + $unemployed > 0
            ? round($unemployed / ($employed + $unemployed) * 100, 1) : null;
    }

    private function sort(array $rows): array
    {
        return $this->sortBy('demand', $rows);
    }

    private function sortBy(string $column, array $rows): array
    {
        usort($rows, fn ($a, $b) => [$a['key'] === self::UNKNOWN, -$a[$column], $a['key']] <=> [$b['key'] === self::UNKNOWN, -$b[$column], $b['key']]);

        return $rows;
    }

    private function label(array $rows, array $names): array
    {
        return array_map(fn ($row) => $row + ['name' => $row['key'] === self::UNKNOWN ? 'Chưa có thông tin' : ($names[$row['key']] ?? $row['key'])], $rows);
    }
}
