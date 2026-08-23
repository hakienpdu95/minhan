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
        if (Schema::hasTable('twin_state_nodes')) {
            return;
        }

        Schema::create('twin_state_nodes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('person_id');
            $table->foreignUuid('competency_id');
            $table->uuid('current_snapshot_id')->nullable()->comment('FK thật thêm sau ở extensions/ — tránh circular dependency với twin_snapshots');
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['person_id', 'competency_id']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_state_nodes');
    }
};