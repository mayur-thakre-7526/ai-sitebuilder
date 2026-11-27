<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->timestamp('identity_confirmed_at')->nullable()->after('status');
            $table->timestamp('facts_confirmed_at')->nullable()->after('identity_confirmed_at');
        });

        Schema::table('business_sources', function (Blueprint $table) {
            $table->string('identity_status', 30)->default('unreviewed')->after('status');
            $table->index(['business_id', 'identity_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('business_sources', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'identity_status']);
            $table->dropColumn('identity_status');
        });

        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['identity_confirmed_at', 'facts_confirmed_at']);
        });
    }
};
