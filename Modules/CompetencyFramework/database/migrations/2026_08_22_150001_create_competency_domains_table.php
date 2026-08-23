<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('competency_domains')) {
            return;
        }

        Schema::create('competency_domains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('framework_id')->constrained('competency_frameworks')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name');
            $table->string('focus_area')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['framework_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competency_domains');
    }
};
