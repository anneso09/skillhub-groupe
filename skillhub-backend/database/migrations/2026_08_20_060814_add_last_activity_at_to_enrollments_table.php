<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('enrollments', 'last_activity_at')) {
            Schema::table('enrollments', function (Blueprint $table) {
                $table->dateTime('last_activity_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('enrollments', 'last_activity_at')) {
            Schema::table('enrollments', function (Blueprint $table) {
                $table->dropColumn('last_activity_at');
            });
        }
    }
};