<?php

namespace Modules\Evidence\Console\Commands;

use Illuminate\Console\Command;
use Modules\Evidence\Jobs\ExpireEvidenceVerificationsJob;

class ExpireEvidenceVerificationsCommand extends Command
{
    protected $signature = 'evidence:expire-verifications';
    protected $description = 'Chuyển evidence_verifications đã quá expiry_date sang trạng thái expired';

    public function handle(): int
    {
        ExpireEvidenceVerificationsJob::dispatchSync();

        $this->info('Expire evidence verifications completed.');

        return Command::SUCCESS;
    }
}
