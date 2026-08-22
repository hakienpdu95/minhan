<?php

namespace Modules\RulesEngine\Data;

use Modules\RulesEngine\Enums\RuleTemplateCode;
use Spatie\LaravelData\Attributes\Validation\AfterOrEqual;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Data;

class StoreScoringRuleVersionData extends Data
{
    public function __construct(
        public readonly RuleTemplateCode $rule_template_code,

        #[Nullable]
        public readonly ?string $effective_from = null,

        #[Nullable, AfterOrEqual('effective_from')]
        public readonly ?string $effective_to = null,
    ) {}
}
