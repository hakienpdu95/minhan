<?php

namespace Tests;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;

/** Người lao động giả lập và tài khoản dùng chung cho các test của bước vận hành kỳ. */
trait BuildsWorkers
{
    protected function org(): Organization
    {
        return Organization::where('slug', 'demo')->firstOrFail();
    }

    protected function period(string $code = 'TEST-VH', int $year = 2031): ReportingPeriod
    {
        return ReportingPeriod::firstOrCreate(['code' => $code], ['name' => "Kỳ {$code}", 'starts_on' => "{$year}-01-01", 'ends_on' => "{$year}-12-31"]);
    }

    /** Dùng mã 9999… giả lập; $number = null thì là người không có số định danh, như người dùng tự đăng ký. */
    protected function worker(?string $number, string $name = 'Người Thử', array $categories = [DataCategory::NationalId, DataCategory::LaborProfile]): Person
    {
        $person = Person::create(['full_name' => $name])->markSynthetic();
        Consent::grant($person, $this->org(), ConsentPurpose::LaborStatistics, $categories, 'v1', 'P-' . uniqid());
        $number && PersonIdentifier::register($person, $number);

        return $person;
    }

    /** Phiếu đồng ý Bản sao số, ký riêng với phiếu thống kê lao động. */
    protected function twinConsent(Person $person, ?Organization $organization = null): Consent
    {
        $purpose = ConsentPurpose::CompetencyTwin;

        return Consent::grant($person->is_synthetic ? $person : $person->markSynthetic(), $organization ?? $this->org(), $purpose, $purpose->categories(), $purpose->policyVersion(), 'B-' . uniqid());
    }

    /** Hồ sơ đủ thông tin và không có gì bất thường. */
    protected function profile(Person $person, ReportingPeriod $period, array $data = []): LaborProfile
    {
        $person->update(['gender' => 'female']);

        return LaborProfile::create([...['person_id' => $person->id, 'period_id' => $period->id, 'birth_year' => 1990, 'ward_code' => '04792', 'employment_status' => 'employed', 'formality' => 'formal',
            'job_category_id' => JobCategory::where('code', '2511')->value('id'), 'qualification_level' => 'college', 'trade_experience_years' => 5], ...$data]);
    }

    /** Một giá trị kèm theo dòng nhật ký mới nhất của thao tác. */
    protected function logged(string $action, string $key, ?string $subjectId = null): mixed
    {
        $id  = DB::table('activity_log')->where('action', $action)->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))->max('id');
        $row = DB::table('activity_log_contexts')->where('log_id', $id)->where('key_name', $key)->first();

        return $row?->val_string ?? $row?->val_integer ?? $row?->val_boolean;
    }

    protected function account(string $role, array $wards = []): User
    {
        $user = User::create(['name' => "Tài khoản {$role}", 'email' => uniqid() . '@example.test', 'password' => 'x', 'organization_id' => $this->org()->id, 'email_verified_at' => now()]);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($this->org()->id);
        $user->assignRole($role);
        $user->wards()->sync($wards);

        return $user->fresh();
    }

    protected function lockPeriod(ReportingPeriod $period): ReportingPeriod
    {
        $period->submit($this->demo('business_admin'));
        $period->approve($this->demo('regulator'));

        return $period->refresh();
    }

    protected function demo(string $role): User
    {
        $user = User::where('email', "{$role}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }
}
