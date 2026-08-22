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
        if (Schema::hasTable('role_profile_tasks')) {
            return;
        }

        Schema::create('role_profile_tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('role_profile_id')->constrained('role_profiles')->cascadeOnDelete();
            $table->string('name');
            $table->string('frequency')->nullable();
            $table->text('description')->nullable();
            $table->string('complexity_level', 20)->nullable()->comment('Độ phức tạp của nhiệm vụ');
            $table->string('risk_level', 20)->nullable()->comment('Độ rủi ro của nhiệm vụ');
            $table->timestamps();
            

            // Indexes
            $table->index('role_profile_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('role_profile_tasks');
    }
};