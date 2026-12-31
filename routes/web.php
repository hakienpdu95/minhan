<?php

use App\Enums\ImportType;
use App\Http\Controllers\Api\MediaJoditUploadController;
use App\Http\Controllers\Api\MediaUploadController;
use App\Http\Controllers\Backend\CollectionProgressController;
use App\Http\Controllers\Backend\ConsentStatusController;
use App\Http\Controllers\Backend\DataImportController;
use App\Http\Controllers\Backend\ExecutiveDashboardController;
use App\Http\Controllers\Backend\IndicatorController;
use App\Http\Controllers\Backend\LaborProfileController;
use App\Http\Controllers\Backend\MyConsentController;
use App\Http\Controllers\Backend\PaperConsentController;
use App\Http\Controllers\Backend\PeriodCorrectionController;
use App\Http\Controllers\Backend\PeriodSubmissionController;
use App\Http\Controllers\Backend\PeriodReportExportController;
use App\Http\Controllers\Backend\RecruitmentDemandController;
use App\Http\Controllers\Backend\ReportingPeriodController;
use App\Http\Controllers\Backend\SupplyDemandController;
use App\Http\Controllers\Backend\TrainingDataController;
use App\Http\Controllers\Backend\CandidateController;
use App\Http\Controllers\Backend\TrainingOrderController;
use App\Http\Controllers\Backend\UpskillingOrderController;
use App\Http\Controllers\Backend\Api\AcademicMajorApiController;
use App\Http\Controllers\Backend\Api\DashboardChartController;
use App\Http\Controllers\Backend\Api\ForeignLanguageCertificateApiController;
use App\Http\Controllers\Backend\Api\IndustrySectorApiController;
use App\Http\Controllers\Backend\Api\UniversityApiController;
use App\Http\Controllers\Backend\AcademicMajorController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\ForeignLanguageCertificateController;
use App\Http\Controllers\Backend\IndustrySectorController;
use App\Http\Controllers\Backend\NotificationCenterController;
use App\Http\Controllers\Backend\NotificationPreferenceController;
use App\Http\Controllers\Backend\UniversityController;
use App\Http\Controllers\BreakGlassController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('backend.dashboard'));

Route::middleware(['auth'])->prefix('workspace')->name('workspace.')->group(function () {
    Route::get('select', [WorkspaceController::class, 'select'])->name('select');
    Route::post('select', [WorkspaceController::class, 'store'])->name('select.store');
});

Route::middleware(['auth'])->prefix('break-glass')->name('break-glass.')->group(function () {
    Route::get('/', [BreakGlassController::class, 'create'])->name('create');
    Route::post('/', [BreakGlassController::class, 'store'])->name('store');
});

/*
|--------------------------------------------------------------------------
| Media API Routes — prefix: api/v1/media
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'tenant'])
    ->prefix('api/v1/media')
    ->name('api.media.')
    ->group(function () {
            // Jodit inline-image upload (orphan + uuid tracking)
        Route::post('jodit-upload',         [MediaJoditUploadController::class, 'store'])->name('jodit.upload');
        Route::delete('jodit-upload/{uuid}',[MediaJoditUploadController::class, 'destroy'])->name('jodit.destroy');
        Route::post('jodit-discard',        [MediaJoditUploadController::class, 'discard'])->name('jodit.discard');
        Route::patch('jodit-touch',         [MediaJoditUploadController::class, 'touch'])->name('jodit.touch');
        Route::get('{uuid}/url',            [MediaJoditUploadController::class, 'refreshUrl'])->name('url.refresh');

        // FilePond form-field upload (avatar, logo, thumbnail, cover, attachments)
        Route::post('upload',         [MediaUploadController::class, 'store'])->name('upload');
        Route::delete('upload/{uuid}',[MediaUploadController::class, 'destroy'])->name('upload.destroy');
    });

/*
|--------------------------------------------------------------------------
| Backend Routes — prefix: backend.*
|--------------------------------------------------------------------------
| Organization CRUD  → Modules/Organization/routes/web.php
| User CRUD          → Modules/User/routes/web.php
*/
Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // ── Dashboard chart API ───────────────────────────────────────────────
    // task-throughput/lead-funnel/workflow-health đã bị gỡ cùng module Task/Lead/
    // WorkflowAutomation (cleanup/remove-non-competency-modules).
    Route::prefix('api/dashboard/charts')->name('dashboard.charts.')->middleware('tenant')->group(function () {
        Route::get('headcount', [DashboardChartController::class, 'headcount'])->name('headcount');
    });

    // ── Placeholder routes (modules chưa triển khai) ──────────────────

    // ── Notification Center ───────────────────────────────────────────────
    Route::middleware('tenant')->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/',             [NotificationCenterController::class,    'index'])       ->name('index');
        Route::get('/preferences',  [NotificationPreferenceController::class,'index'])       ->name('preferences');
        Route::patch('/{uuid}/read',[NotificationCenterController::class,    'markRead'])    ->name('mark-read');
        Route::post('/read-all',    [NotificationCenterController::class,    'markAllRead']) ->name('read-all');
        Route::delete('/{uuid}',    [NotificationCenterController::class,    'destroy'])     ->name('destroy');
    });

    // ── Kỳ báo cáo & đồng ý xử lý dữ liệu ───────────────────────────────
    Route::controller(ReportingPeriodController::class)->prefix('reporting-periods')->name('reporting-periods.')->group(function () {
        Route::middleware('permission:reporting_period.submit|reporting_period.approve')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{period}', 'show')->name('show')->whereUuid('period');
        });
        Route::middleware('can:reporting_period.submit')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('{period}/submit', 'submit')->name('submit');
            Route::put('{period}/due', 'due')->name('due');
        });
        Route::middleware('can:reporting_period.approve')->group(function () {
            Route::post('{period}/approve', 'approve')->name('approve');
            Route::post('{period}/return', 'returnToDraft')->name('return');
        });
    });
    Route::controller(PeriodSubmissionController::class)->prefix('period-submissions')->name('period-submissions.')
        ->middleware('permission:labor.manage|demand.manage|training_data.manage|reporting_period.submit|demand.confirm|training_data.confirm')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('{submission}/reopen', 'reopen')->name('reopen');
            Route::post('{submission}/return', 'return')->name('return');
            Route::post('{submission}/accept', 'accept')->name('accept');
        });
    Route::controller(PeriodCorrectionController::class)->prefix('period-corrections')->name('period-corrections.')
        ->middleware('permission:reporting_period.submit|reporting_period.approve|labor.statistics')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::middleware('can:reporting_period.submit')->group(function () {
                Route::get('create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('{correction}/edit', 'edit')->name('edit')->whereUuid('correction');
                Route::put('{correction}', 'update')->name('update');
                Route::delete('{correction}', 'destroy')->name('destroy');
                Route::post('{correction}/submit', 'submit')->name('submit');
            });
            Route::middleware('can:reporting_period.approve')->group(function () {
                Route::post('{correction}/approve', 'approve')->name('approve');
                Route::post('{correction}/return', 'return')->name('return');
            });
            Route::get('{correction}', 'show')->name('show')->whereUuid('correction');
        });
    Route::controller(RecruitmentDemandController::class)->prefix('recruitment-demands')->name('recruitment-demands.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:demand.manage|demand.confirm');
        Route::get('{demand}', 'show')->name('show')->whereUuid('demand')->middleware('permission:demand.manage|demand.confirm');
        Route::middleware('can:demand.manage')->group(function () {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('hints', 'hints')->name('hints');
            Route::get('{demand}/edit', 'edit')->name('edit')->whereUuid('demand');
            Route::put('{demand}', 'update')->name('update');
            Route::post('{demand}/cancel', 'cancel')->name('cancel');
        });
        Route::middleware('can:demand.confirm')->group(function () {
            Route::post('confirm', 'confirm')->name('confirm');
            Route::post('{demand}/reopen', 'reopen')->name('reopen');
        });
    });
    Route::controller(TrainingDataController::class)->prefix('training-data')->name('training-data.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:training_data.manage|training_data.view|training_data.confirm');
        Route::middleware('can:training_data.confirm')->whereIn('type', array_keys(TrainingDataController::TYPES))->group(function () {
            Route::post('{type}/confirm', 'confirm')->name('confirm');
            Route::post('{type}/{record}/reopen', 'reopen')->name('reopen');
        });
        Route::get('{type}/{record}', 'show')->name('show')->whereIn('type', array_keys(TrainingDataController::TYPES))->whereUuid('record')
            ->middleware('permission:training_data.manage|training_data.view|training_data.confirm');
        Route::middleware('can:training_data.manage')->whereIn('type', array_keys(TrainingDataController::TYPES))->group(function () {
            Route::get('{type}/create', 'create')->name('create');
            Route::get('{type}/{record}/edit', 'edit')->name('edit')->whereUuid('record');
            Route::post('{type}', 'store')->name('store');
            Route::put('{type}/{record}', 'update')->name('update');
            Route::delete('{type}/{record}', 'destroy')->name('destroy');
        });
        Route::middleware('can:training_data.manage')->group(function () {
            Route::post('offerings/{record}/competencies', 'storeCompetency')->name('competencies.store');
            Route::delete('offerings/{record}/competencies/{competency}', 'destroyCompetency')->name('competencies.destroy');
        });
    });
    // ── Kết nối đào tạo ─────────────────────────────────────────────────
    Route::controller(TrainingOrderController::class)->prefix('training-orders')->name('training-orders.')->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:training_order.place|training_order.respond|training_order.oversee|training_data.view');
        Route::post('/', 'store')->name('store')->middleware('can:training_order.place');
        Route::post('{order}/cancel', 'cancel')->name('cancel')->middleware('permission:training_order.place|training_order.respond');
        Route::post('{order}/submit', 'submit')->name('submit')->middleware('can:training_order.place');
        Route::middleware('can:training_order.approve')->group(function () {
            Route::put('approval-mode', 'approvalMode')->name('approval-mode');
            Route::post('{order}/approve', 'approve')->name('approve');
            Route::post('{order}/return', 'returnToDraft')->name('return');
        });
        Route::middleware('can:training_order.respond')->group(function () {
            Route::post('{order}/accept', 'accept')->name('accept');
            Route::post('{order}/reject', 'reject')->name('reject');
            Route::post('{order}/start', 'start')->name('start');
            Route::post('{order}/complete', 'complete')->name('complete');
        });
    });
    // ── Đơn đào tạo nâng cao, theo bản tổng hợp khoảng cách ─────────────
    Route::controller(UpskillingOrderController::class)->prefix('training-orders')->name('training-orders.')->group(function () {
        Route::middleware('can:training_order.place')->group(function () {
            Route::get('upskilling/create', 'create')->name('upskilling.create');
            Route::post('upskilling', 'store')->name('upskilling.store');
            Route::post('{order}/participants', 'addParticipant')->name('participants.store')->whereUuid('order');
            Route::put('{order}/participants/{participant}', 'updateParticipant')->name('participants.update')->whereUuid('order');
            Route::post('{order}/reassess', 'reassess')->name('reassess')->whereUuid('order');
        });
        Route::get('{order}', 'show')->name('show')->whereUuid('order')->middleware('permission:training_order.place|training_order.respond|training_order.approve');
    });
    // ── Ứng viên giả lập, đối chiếu điều kiện đầu vào của vị trí ──────────
    Route::controller(CandidateController::class)->prefix('candidates')->name('candidates.')->middleware('can:candidate.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('{candidate}', 'show')->name('show');
        Route::delete('{candidate}', 'destroy')->name('destroy');
        Route::post('{candidate}/qualifications', 'storeQualification')->name('qualifications.store');
        Route::delete('{candidate}/qualifications/{qualification}', 'destroyQualification')->name('qualifications.destroy');
        Route::put('{candidate}/requirements/{requirement}', 'review')->name('review');
    });
    // Mỗi loại file CSV một nhóm route, để quyền nằm ngay ở route. Hồ sơ lao động thêm breakglass như trang hồ sơ.
    Route::get('data-imports', [DataImportController::class, 'home'])->name('data-imports.index');
    foreach (ImportType::cases() as $type) {
        Route::controller(DataImportController::class)->prefix("data-imports/{$type->value}")->name("data-imports.{$type->value}.")
            ->middleware([...($type === ImportType::Labor ? ['breakglass'] : []), "can:{$type->permission()->value}"])->group(function () use ($type) {
                Route::get('/', 'index')->name('index')->defaults('type', $type->value);
                Route::get('template', 'template')->name('template')->defaults('type', $type->value);
                Route::post('/', 'store')->name('store')->defaults('type', $type->value);
                Route::get('preview/{token}', 'preview')->name('preview')->defaults('type', $type->value);
                Route::post('preview/{token}/commit', 'commit')->name('commit')->defaults('type', $type->value);
                Route::post('preview/{token}/discard', 'discard')->name('discard')->defaults('type', $type->value);
                Route::get('batches/{batch}', 'show')->name('show')->defaults('type', $type->value);
            });
    }
    Route::get('executive-dashboard', ExecutiveDashboardController::class)->name('executive-dashboard.index')->middleware('permission:labor.statistics');
    Route::get('indicators', [IndicatorController::class, 'index'])->name('indicators.index'); // ai xem số nào: AreaScope::seesIndicators
    Route::post('indicators/{indicator}/approve', [IndicatorController::class, 'approve'])->name('indicators.approve')->whereUuid('indicator')->middleware('permission:indicator.approve');
    Route::get('executive-dashboard/{period}/export/{format}', PeriodReportExportController::class)->name('executive-dashboard.export')
        ->whereIn('format', ['xlsx', 'pdf'])->middleware(['permission:labor.statistics', 'throttle:20,1']);
    Route::get('collection-progress', CollectionProgressController::class)->name('collection-progress.index')->middleware('permission:labor.statistics|reporting_period.submit');
    Route::get('supply-demand', SupplyDemandController::class)->name('supply-demand.index')->middleware('permission:labor.statistics|labor.view');
    // breakglass: super-admin phải nêu lý do trước khi vào các trang dữ liệu cá nhân.
    Route::controller(PaperConsentController::class)->prefix('paper-consents')->name('paper-consents.')
        ->middleware(['breakglass', 'can:consent.record'])->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::post('twin', 'storeTwin')->name('store-twin');
            Route::get('{consent}', 'show')->name('show')->whereUuid('consent');
            Route::post('{consent}/member', 'addMember')->name('add-member')->whereUuid('consent');
            Route::post('{consent}/withdraw', 'withdraw')->name('withdraw')->whereUuid('consent');
        });
    Route::get('consent-status', ConsentStatusController::class)->name('consent-status.index')->middleware('can:consent.status_view');
    Route::controller(LaborProfileController::class)->prefix('labor-profiles')->name('labor-profiles.')
        ->middleware(['breakglass', 'can:labor.view'])->group(function () {
            Route::get('/', 'index')->name('index');
            Route::middleware('can:labor.manage')->group(function () {
                Route::get('create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('{profile}/edit', 'edit')->name('edit');
                Route::put('{profile}', 'update')->name('update');
                Route::post('carry', 'carry')->name('carry');
            });
            Route::middleware('can:labor.confirm')->group(function () {
                Route::post('confirm', 'confirmMany')->name('confirm-many');
                Route::post('{profile}/confirm', 'confirm')->name('confirm')->whereUuid('profile');
            });
            Route::get('{profile}', 'show')->name('show');
            Route::post('{profile}/sensitive', 'reveal')->name('reveal');
        });
    Route::get('my-consents', [MyConsentController::class, 'index'])->name('my-consents.index');
    Route::post('my-consents/{consent}/withdraw', [MyConsentController::class, 'withdraw'])->name('my-consents.withdraw');

    // ── Danh mục dùng chung ─────────────────────────────────────────────
    Route::get('industry-sectors', [IndustrySectorController::class, 'index'])->name('industry-sectors.index');
    Route::get('api/industry-sectors', [IndustrySectorApiController::class, 'index'])->name('api.industry-sectors');

    Route::get('academic-majors', [AcademicMajorController::class, 'index'])->name('academic-majors.index');
    Route::get('api/academic-majors', [AcademicMajorApiController::class, 'index'])->name('api.academic-majors');
    Route::get('api/academic-majors/options', [AcademicMajorApiController::class, 'options'])->name('api.academic-majors.options');

    Route::get('universities', [UniversityController::class, 'index'])->name('universities.index');
    Route::get('api/universities', [UniversityApiController::class, 'index'])->name('api.universities');

    Route::get('foreign-language-certificates', [ForeignLanguageCertificateController::class, 'index'])->name('foreign-language-certificates.index');
    Route::get('api/foreign-language-certificates', [ForeignLanguageCertificateApiController::class, 'index'])->name('api.foreign-language-certificates');

});
