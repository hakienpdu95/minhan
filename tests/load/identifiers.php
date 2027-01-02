<?php

/** Cấp số định danh giả lập (đầu số 9999) cho người của bài thử tải, để RealDataGate nhận ra họ như mọi người mẫu khác. run.sh gọi file này. */

use App\Models\PersonIdentifier;
use App\Support\RealDataGate;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__ . '/../../vendor/autoload.php';
(require __DIR__ . '/../../bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! str_ends_with(DB::getDatabaseName(), '_load_test')) {
    exit("Chỉ chạy trên CSDL thử tải.\n");
}

$n = 0;
DB::table('persons')->where('full_name', 'like', 'Người tải %')->where('is_synthetic', true)->select('id')->orderBy('id')->chunk(2000, function ($people) use (&$n) {
    DB::table('person_identifiers')->insert($people->map(function ($person) use (&$n) {
        $number = RealDataGate::SYNTHETIC_PREFIX . (40000000 + ++$n);

        return ['id' => (string) Str::uuid7(), 'person_id' => $person->id, 'type' => PersonIdentifier::TYPE_NATIONAL_ID, 'value_encrypted' => Crypt::encryptString($number),
            'value_hash' => PersonIdentifier::hash($number), 'is_synthetic' => RealDataGate::isSynthetic($number), 'created_at' => now(), 'updated_at' => now()];
    })->all());
});
echo "Đã cấp {$n} số định danh giả lập.\n";
