<?php

use App\Console\Commands\SeedCoreTwin;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Minh chứng chỉ có tên thì người xem không biết nó cho thấy điều gì. Dòng cũ để trống; dòng mẫu của sample:core-twin được đặt tên và mô tả có nghĩa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evidences', fn (Blueprint $table) => $table->text('description')->nullable()->after('title'));
        foreach (SeedCoreTwin::EVIDENCES as $key => [$code, $title, $description]) {
            DB::table('evidences')->where('is_synthetic', true)->where('title', "Minh chứng mẫu {$key} cho {$code}")->update(compact('title', 'description'));
        }
    }

    public function down(): void
    {
        foreach (SeedCoreTwin::EVIDENCES as $key => [$code, $title]) {
            DB::table('evidences')->where('is_synthetic', true)->where('title', $title)->update(['title' => "Minh chứng mẫu {$key} cho {$code}"]);
        }
        Schema::table('evidences', fn (Blueprint $table) => $table->dropColumn('description'));
    }
};
