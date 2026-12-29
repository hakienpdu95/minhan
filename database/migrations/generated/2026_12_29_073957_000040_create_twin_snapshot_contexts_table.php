<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('twin_snapshot_contexts')) {
            return;
        }

        Schema::create('twin_snapshot_contexts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('snapshot_id');
            $table->foreignUuid('organization_relationship_id')->nullable();
            $table->timestamp('created_at')->nullable();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_snapshot_contexts');
    }
};