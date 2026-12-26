<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The moving bar above the store: shown or not, and whether the visitor may close it for his visit. It starts as it was: shown, no close button. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->boolean('promo_on')->default(true);
            $table->boolean('promo_closable')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn(['promo_on', 'promo_closable']));
    }
};
