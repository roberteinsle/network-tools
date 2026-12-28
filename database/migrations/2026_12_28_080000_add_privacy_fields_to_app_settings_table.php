<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->string('operator_name')->nullable();
            $table->text('operator_address')->nullable();
            $table->string('operator_email')->nullable();
            $table->string('operator_phone', 50)->nullable();
            $table->text('operator_hosting')->nullable();
            $table->boolean('uses_cloudflare')->default(false);
            $table->string('imprint_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn(['operator_name', 'operator_address', 'operator_email', 'operator_phone', 'operator_hosting', 'uses_cloudflare', 'imprint_url']);
        });
    }
};
