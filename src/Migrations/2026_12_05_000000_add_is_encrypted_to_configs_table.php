<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('configs', 'is_encrypted')) {
            return;
        }

        Schema::table('configs', function (Blueprint $table) {
            $table->boolean('is_encrypted')->default(false)->after('config_value');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('configs', 'is_encrypted')) {
            return;
        }

        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('is_encrypted');
        });
    }
};
