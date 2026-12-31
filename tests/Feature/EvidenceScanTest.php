<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Modules\Evidence\Actions\AttachEvidenceFileAction;
use Modules\Evidence\Contracts\FileScannerInterface;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceScanResult;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Scanning\ScanVerdict;
use RuntimeException;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Nhãn quét mã độc nói đúng việc đã làm; có máy quét thì tệp nhiễm và tệp quét hỏng đều không mở được. */
class EvidenceScanTest extends TestCase
{
    use BuildsCoreTwin { BuildsCoreTwin::setUp as private loadPeople; }
    use DatabaseTransactions;

    protected function setUp(): void
    {
        $this->loadPeople();
        Storage::fake('local');
        config(['queue.default' => 'sync']);
    }

    private function upload(string $name = 'a.pdf', string $content = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n"): EvidenceFile
    {
        $person   = $this->person('P01');
        $evidence = Evidence::create(['person_id' => $person->id, 'organization_id' => $this->unit()->id, 'evidence_source_id' => Evidence::firstOrFail()->evidence_source_id, 'title' => 'Tệp thử', 'evidence_category' => 'log', 'intake_status' => 'unchecked', 'received_at' => now()]);

        return AttachEvidenceFileAction::run($evidence, UploadedFile::fake()->createWithContent($name, $content))->fresh();
    }

    private function scanner(Closure $scan): void
    {
        $this->app->bind(FileScannerInterface::class, fn () => new class($scan) implements FileScannerInterface {
            public function __construct(private readonly Closure $scan) {}

            public function name(): string
            {
                return 'thu';
            }

            public function scan(string $absolutePath): ScanVerdict
            {
                return ($this->scan)($absolutePath);
            }
        });
    }

    private function page(EvidenceFile $file)
    {
        return $this->as('P01')->get(route('backend.evidences.show', $file->evidence_id))->assertOk();
    }

    private function download(EvidenceFile $file)
    {
        return $this->as('P01')->get(route('backend.evidences.files.download', [$file->evidence_id, $file]));
    }

    public function test_without_a_scanner_nothing_claims_to_be_safe(): void
    {
        $file = $this->upload();
        $this->assertSame([EvidenceIntakeStatus::FormatChecked, 'none', EvidenceScanResult::SkippedInPhase0], [$file->evidence->intake_status, $file->latestScan->scan_provider, $file->latestScan->scan_result]);
        $this->assertSame(['Đúng định dạng, chưa quét mã độc', 'badge-warning'], [$file->evidence->intakeLabel(), $file->evidence->intakeBadge()]);
        $this->page($file)->assertSee('chưa quét mã độc')->assertSee('Chưa quét mã độc')->assertDontSee('an toàn');
        $this->download($file)->assertOk();
        foreach (EvidenceIntakeStatus::cases() as $case) {
            $this->assertStringNotContainsString('an toàn', $case->label());
        }

        $empty = Evidence::where('intake_status', 'format_checked')->whereDoesntHave('files')->firstOrFail();
        $this->assertSame('Đúng định dạng, không có tệp', $empty->intakeLabel());
    }

    public function test_a_real_scanner_plugs_in_without_touching_the_flow(): void
    {
        $this->scanner(fn (string $path) => new ScanVerdict(is_file($path) ? EvidenceScanResult::Clean : EvidenceScanResult::Error));
        $clean = $this->upload();
        $this->assertSame(['Đúng định dạng, đã quét mã độc', 'thu'], [$clean->evidence->intakeLabel(), $clean->latestScan->scan_provider]);
        $this->assertStringContainsString('evidence-verified/', $clean->file_path);
        $this->download($clean)->assertOk();

        $this->scanner(fn () => new ScanVerdict(EvidenceScanResult::Infected, 'Eicar-Test'));
        $bad = $this->upload();
        $this->assertSame([EvidenceIntakeStatus::RejectedMalware, 'Eicar-Test', false], [$bad->evidence->intake_status, $bad->latestScan->threat_signature, $bad->isValid()]);
        Storage::disk('local')->assertMissing($bad->file_path);
        $this->download($bad)->assertNotFound();
    }

    public function test_a_failed_scan_keeps_the_file_in_quarantine(): void
    {
        foreach ([fn () => throw new RuntimeException('Không nối được máy quét'), fn () => new ScanVerdict(EvidenceScanResult::Error), fn () => new ScanVerdict(EvidenceScanResult::Pending)] as $scan) {
            $this->scanner($scan);
            $file = $this->upload();
            $this->assertSame([EvidenceIntakeStatus::Quarantined, false], [$file->evidence->intake_status, $file->isValid()]);
            $this->assertStringContainsString('evidence-quarantine/', $file->file_path);
            Storage::disk('local')->assertExists($file->file_path);
            $this->download($file)->assertNotFound();
        }
    }

    public function test_wrong_format_is_rejected_and_an_unknown_scanner_name_is_an_error(): void
    {
        $file = $this->upload('a.pdf', "#!/bin/sh\necho 1\n");
        $this->assertSame([EvidenceIntakeStatus::RejectedMalware, 0], [$file->evidence->intake_status, DB::table('evidence_security_scans')->where('evidence_file_id', $file->id)->count()]);
        $this->page($file)->assertSee('Sai định dạng');

        config(['evidence.scanner' => 'clamvv']);
        $this->expectException(InvalidArgumentException::class);
        app(FileScannerInterface::class);
    }
}
