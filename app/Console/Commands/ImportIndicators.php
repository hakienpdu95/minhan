<?php

namespace App\Console\Commands;

use App\Models\Indicator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportIndicators extends Command
{
    protected $signature = 'import:indicators';

    protected $description = 'Nạp từ điển chỉ tiêu HPI từ datafiles/indicators.json (không đụng tới công thức đã duyệt)';

    public function handle(): int
    {
        $rows      = json_decode((string) @file_get_contents(base_path('datafiles/indicators.json')), true);
        $validator = Validator::make(['rows' => $rows], [
            'rows'               => 'required|array|min:1',
            'rows.*.code'        => 'required|string|max:20|distinct',
            'rows.*.name'        => 'required|string|max:255',
            'rows.*.group_name'  => 'required|string|max:255',
            'rows.*.legal_basis' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            $this->error('datafiles/indicators.json không hợp lệ — không nạp gì:');
            array_map(fn ($message) => $this->line('  - ' . $message), array_slice($validator->errors()->all(), 0, 20));

            return self::FAILURE;
        }

        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                Indicator::updateOrCreate(['code' => $row['code']], $row);
            }
        });

        $pending = Indicator::whereNull('formula_approved_basis')->count();
        $this->info('✓ Từ điển chỉ tiêu: ' . Indicator::count() . " mã, {$pending} mã chưa có công thức được duyệt.");

        return self::SUCCESS;
    }
}
