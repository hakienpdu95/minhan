<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Tên đợt mẫu bỏ mã T0, T1. Chỉ đổi dữ liệu mẫu; lệnh gỡ mẫu tìm theo tên mới. */
return new class extends Migration
{
    private const NAMES = ['Đợt mẫu T0' => 'Đợt mẫu lần 1', 'Đợt mẫu T1' => 'Đợt mẫu lần 2', 'Đợt mẫu T0, vị trí kho' => 'Đợt mẫu lần 1, vị trí kho'];

    public function up(): void
    {
        $this->rename(self::NAMES);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::NAMES));
    }

    /** @param  array<string, string>  $names */
    private function rename(array $names): void
    {
        foreach ($names as $from => $to) {
            DB::table('appraisal_cycles')->where('name', $from)->whereIn('organization_id', DB::table('organizations')->where('is_synthetic', true)->select('id'))->update(['name' => $to]);
        }
    }
};
