<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Các cột này cũng khai báo trong render_extension_file.json: khi migration được sinh lại,
    // file này có thể chạy trước lúc bảng/cột tồn tại nên mọi bước đều phải có điều kiện.
    public function up(): void
    {
        if (Schema::hasTable('industry_sectors') && ! Schema::hasColumn('organizations', 'industry_sector_id')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->foreignUuid('industry_sector_id')->nullable()->after('industry')
                    ->constrained('industry_sectors')->nullOnDelete();
            });
        }

        if (Schema::hasColumn('organizations', 'tax_code')
            && ! Schema::hasIndex('organizations', 'organizations_tax_code_unique')) {
            $duplicates = DB::table('organizations')->whereNotNull('tax_code')
                ->groupBy('tax_code')->havingRaw('COUNT(*) > 1')->pluck('tax_code');

            if ($duplicates->isNotEmpty()) {
                throw new RuntimeException('Mã số thuế bị trùng, cần xử lý trước khi migrate: ' . $duplicates->implode(', '));
            }

            Schema::table('organizations', fn (Blueprint $table) => $table->unique('tax_code'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('organizations', 'organizations_tax_code_unique')) {
            Schema::table('organizations', fn (Blueprint $table) => $table->dropUnique(['tax_code']));
        }

        if (Schema::hasColumn('organizations', 'industry_sector_id')) {
            Schema::table('organizations', fn (Blueprint $table) => $table->dropConstrainedForeignId('industry_sector_id'));
        }
    }
};
