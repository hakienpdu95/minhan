<?php

use App\Support\EmailMask;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Nhật ký ghi trước khi có EmailMask còn email đầy đủ: che lại, các phần khác giữ nguyên. Tra người vẫn theo subject_id. */
return new class extends Migration
{
    private const COLUMNS = ['description', 'attribute_changes', 'properties'];

    public function up(): void
    {
        DB::table('activity_log')->select('id', ...self::COLUMNS)
            ->where(fn ($q) => array_map(fn ($c) => $q->orWhere($c, 'like', '%@%'), self::COLUMNS))
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $old = array_filter(array_intersect_key((array) $row, array_flip(self::COLUMNS)), is_string(...));
                    $new = array_map($this->mask(...), $old);
                    $new === $old || DB::table('activity_log')->where('id', $row->id)->update($new);
                }
            });
    }

    /** Email đã che có dấu * ngay trước @ nên không khớp, chạy lại không đổi gì. */
    private function mask(string $text): string
    {
        return preg_replace_callback('/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)+/', fn ($m) => EmailMask::of($m[0]), $text);
    }

    public function down(): void {}
};
