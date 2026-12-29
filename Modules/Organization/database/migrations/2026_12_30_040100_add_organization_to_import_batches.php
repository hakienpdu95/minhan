<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('import_batches') || Schema::hasColumn('import_batches', 'organization_id')) {
            return;
        }

        Schema::table('import_batches', fn (Blueprint $table) => $table->foreignUuid('organization_id')->nullable()->after('dataset')
            ->comment('Tổ chức có số liệu trong lô (null = file gồm nhiều tổ chức)')->constrained('organizations')->restrictOnDelete());

        // Lô hồ sơ lao động cũ đã ghi tổ chức trong tên bộ dữ liệu.
        $known = DB::table('organizations')->pluck('id')->flip();
        foreach (DB::table('import_batches')->where('dataset', 'like', 'labor:%')->get(['id', 'dataset']) as $batch) {
            $id = substr($batch->dataset, strlen('labor:'));
            $known->has($id) && DB::table('import_batches')->where('id', $batch->id)->update(['organization_id' => $id]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('import_batches', 'organization_id')) {
            Schema::table('import_batches', fn (Blueprint $table) => $table->dropConstrainedForeignId('organization_id'));
        }
    }
};
