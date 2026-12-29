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
        if (Schema::hasTable('consent_scopes')) {
            return;
        }

        Schema::create('consent_scopes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('consent_id')->constrained('consents')->cascadeOnDelete();
            $table->string('data_category', 30)->comment('national_id/labor_profile/ethnicity/disability');
            $table->boolean('is_allowed')->default(true)->comment('false khi rút một phần');
            $table->timestamps();
            

            // Indexes
            $table->unique(['consent_id', 'data_category']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_scopes');
    }
};