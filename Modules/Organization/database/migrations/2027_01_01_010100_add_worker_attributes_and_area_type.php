<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Giới tính (gốc ở persons), thành thị/nông thôn, thâm niên và tay nghề. Hai cột gender, area_type trên hồ sơ là bản chụp theo kỳ,
 * nên đổi phân loại xã hay sửa giới tính về sau không làm đổi số của kỳ đã chốt.
 */
return new class extends Migration
{
    private const TYPE = 'urban_rural';

    private const CHECKS = [
        'persons'        => ['persons_gender' => "gender IS NULL OR gender IN ('male', 'female', 'undisclosed')"],
        'labor_profiles' => [
            'labor_profiles_gender'     => "gender IS NULL OR gender IN ('male', 'female', 'undisclosed')",
            'labor_profiles_area_type'  => "area_type IS NULL OR area_type IN ('urban', 'rural')",
            'labor_profiles_experience' => 'trade_experience_years IS NULL OR trade_experience_years <= 70',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('persons', 'gender')) {
            Schema::table('persons', fn (Blueprint $table) => $table->string('gender', 20)->nullable()->after('is_independent')->comment('male/female/undisclosed; null = chưa hỏi'));
        }
        if (! Schema::hasColumn('labor_profiles', 'area_type')) {
            Schema::table('labor_profiles', function (Blueprint $table) {
                $table->string('gender', 20)->nullable()->after('is_grassroots_official')->comment('Bản chụp giới tính theo kỳ');
                $table->string('area_type', 20)->nullable()->after('gender')->comment('Bản chụp urban/rural theo phân loại hiệu lực tại ngày cuối kỳ');
                $table->unsignedTinyInteger('trade_experience_years')->nullable()->after('area_type')->comment('Số năm làm nghề, tính tại ngày cuối kỳ');
                $table->boolean('is_skilled_uncertified')->nullable()->after('trade_experience_years')->comment('Có tay nghề nhưng không có văn bằng, chứng chỉ (null = chưa hỏi)');
            });
        }
        $this->checks(true);
        $this->classify();

        // Chỉ kỳ đang nhập: kỳ đã gửi duyệt hoặc đã chốt giữ nguyên.
        DB::statement("UPDATE labor_profiles l JOIN reporting_periods p ON p.id = l.period_id AND p.status = 'nhap'
            JOIN area_classifications a ON a.ward_code = l.ward_code AND a.type = ? AND a.effective_from <= p.ends_on AND (a.effective_to IS NULL OR a.effective_to >= p.ends_on)
            SET l.area_type = a.value", [self::TYPE]);
    }

    public function down(): void
    {
        $this->checks(false);
        DB::table('area_classifications')->where('type', self::TYPE)->delete();
        Schema::table('labor_profiles', fn (Blueprint $table) => $table->dropColumn(['gender', 'area_type', 'trade_experience_years', 'is_skilled_uncertified']));
        Schema::table('persons', fn (Blueprint $table) => $table->dropColumn('gender'));
    }

    /** Cài mới thì chưa có danh mục xã: import:regional-catalogs sẽ nạp từ cùng file này. */
    private function classify(): void
    {
        $known = DB::table('wards')->pluck('ward_code')->flip();
        $done  = DB::table('area_classifications')->where('type', self::TYPE)->pluck('ward_code')->flip();
        foreach (json_decode(file_get_contents(base_path('datafiles/area_classifications.json')), true, flags: JSON_THROW_ON_ERROR) as $row) {
            if ($row['type'] !== self::TYPE) {
                continue;
            }
            $codes = array_filter($row['ward_codes'], fn (string $code) => $known->has($code) && ! $done->has($code));
            foreach (array_chunk($codes, 500) as $chunk) {
                DB::table('area_classifications')->insert(array_map(fn (string $code) => [
                    'id' => (string) Str::uuid7(), 'ward_code' => $code, 'type' => self::TYPE, 'value' => $row['value'], 'legal_basis' => $row['legal_basis'],
                    'effective_from' => $row['effective_from'], 'effective_to' => $row['effective_to'], 'created_at' => now(), 'updated_at' => now(),
                ], $chunk));
            }
        }
    }

    private function checks(bool $add): void
    {
        foreach (self::CHECKS as $table => $checks) {
            foreach ($checks as $name => $condition) {
                DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
                $add && DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
            }
        }
    }
};
