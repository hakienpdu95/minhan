<?php

namespace Modules\Evidence\Providers;

use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Modules\Evidence\Console\Commands\ExpireEvidenceVerificationsCommand;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceClarificationRequest;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Policies\EvidenceClarificationRequestPolicy;
use Modules\Evidence\Policies\EvidenceCriterionMappingPolicy;
use Modules\Evidence\Policies\EvidencePolicy;
use Modules\Evidence\Contracts\FileScannerInterface;
use Modules\Evidence\Scanning\NoScanner;
use Nwidart\Modules\Support\ModuleServiceProvider;

class EvidenceServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Evidence';

    protected string $nameLower = 'evidence';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->app->bind(FileScannerInterface::class, fn () => match ($name = config('evidence.scanner')) {
            'none'  => new NoScanner(),
            default => throw new InvalidArgumentException("Không có máy quét mã độc tên \"{$name}\"."),
        });
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Evidence::class, EvidencePolicy::class);
        Gate::policy(EvidenceClarificationRequest::class, EvidenceClarificationRequestPolicy::class);
        Gate::policy(EvidenceCriterionMapping::class, EvidenceCriterionMappingPolicy::class);

        $this->commands([
            ExpireEvidenceVerificationsCommand::class,
        ]);
    }
}
