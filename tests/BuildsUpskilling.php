<?php

namespace Tests;

use App\Console\Commands\SeedCoreTwin;
use App\Console\Commands\SeedUpskilling;
use App\Models\Person;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Services\OrderParticipants;
use App\Services\TrainingOrderWriter;
use App\Services\UpskillingOrders;
use DomainException;
use Modules\CompetencyFramework\Models\Competency;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\RoleProfile\Models\JobPosition;

/** 17 người mẫu của khung lõi cộng dữ liệu mẫu đào tạo nâng cao; tra vị trí, khóa, đơn theo mã ngắn. */
trait BuildsUpskilling
{
    use BuildsCoreTwin {
        BuildsCoreTwin::setUp as private setUpCoreTwin;
    }

    protected function setUp(): void
    {
        $this->setUpCoreTwin();
        $this->artisan('sample:upskilling')->assertSuccessful();
    }

    protected function position(string $code = 'LOI-VT-01'): JobPosition
    {
        return JobPosition::where('organization_id', $this->unit()->id)->where('code', "MAU-{$code}")->firstOrFail();
    }

    protected function summary(string $code = 'LOI-VT-01'): GapSummary
    {
        return GapSummary::current($this->unit()->id, $this->position($code)->id);
    }

    protected function newSummary(string $code = 'LOI-VT-01'): GapSummary
    {
        $builder = app(GapSummaryBuilder::class);
        $summary = $builder->draft($this->unit()->id, $this->position($code)->id, $this->user('quan-ly-1'));
        $builder->finalize($summary, $this->user('quan-ly-1'));

        return $summary;
    }

    protected function competency(string $code): string
    {
        return Competency::where('code', "MAU-{$code}")->valueOrFail('id');
    }

    protected function course(string $name): TrainingOffering
    {
        [$center, $major, $level] = SeedUpskilling::COURSES[$name];

        return TrainingOffering::withoutTenant()->whereRelation('organization', 'slug', SeedUpskilling::CENTER . $center)->whereHas('academicMajor', fn ($q) => $q->where('code', $major)->where('education_level', $level))->sole();
    }

    /** @param array<string, array{0: int, 1: int, 2: int}> $lines mã năng lực => [từ, tới, số người] */
    protected function lines(array $lines): array
    {
        return array_map(fn ($code, $line) => ['competency_id' => $this->competency($code), 'from_level' => $line[0], 'to_level' => $line[1], 'quantity' => $line[2]], array_keys($lines), $lines);
    }

    protected function place(string $course, array $lines, ?int $quantity = null, ?GapSummary $summary = null): TrainingOrder
    {
        return app(TrainingOrderWriter::class)->placeUpskilling($summary ?? $this->summary(), $this->course($course)->id, $quantity ?? max(array_column($lines, 2)), $this->lines($lines), today()->addMonth()->format('Y-m-d'), null, $this->user('quan-ly-1'));
    }

    /** Đơn mẫu đang học ở K1: LOI-01 từ chưa đạt L1 tới L3, 5 người. */
    protected function running(): TrainingOrder
    {
        return TrainingOrder::where('organization_id', $this->unit()->id)->where('status', 'in_progress')->sole();
    }

    protected function left(string $code = 'LOI-01'): int
    {
        return app(UpskillingOrders::class)->quotas($this->summary())[$this->competency($code)]['left'];
    }

    protected function worker(int $number): Person
    {
        return Person::where('full_name', sprintf('Người mẫu kho %02d', $number))->sole();
    }

    protected function enroll(TrainingOrder $order, Person $person, ?array $codes = null): void
    {
        $lines = $order->lines()->when($codes, fn ($q) => $q->whereIn('competency_id', array_map($this->competency(...), $codes)))->pluck('id')->all();
        app(OrderParticipants::class)->add($order->fresh(), $person->id, $lines, $this->user('quan-ly-1'));
    }

    protected function refuses(string $message, callable $do): void
    {
        try {
            $do();
        } catch (DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Không bị chặn: {$message}");
    }
}
