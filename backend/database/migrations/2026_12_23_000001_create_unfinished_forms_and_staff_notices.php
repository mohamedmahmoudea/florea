<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «ما كمّلوش»: what a shopper typed in the order or the new-account form and never sent (App\Support\Unfinished), and
 * the bell in the dashboard's top bar (App\Support\Notices). See docs/UNFINISHED-AND-NOTICES.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unfinished_forms', function (Blueprint $table) {
            $table->id();
            $table->string('visitor', 64)->unique(); // a hash of a random key the browser made, never who it is
            $table->string('stage', 20);
            $table->string('name', 80)->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->string('email', 190)->nullable()->index();
            $table->string('governorate', 80)->nullable();
            $table->json('items')->nullable();
            $table->dateTime('typed_at')->index(); // not timestamp(): MariaDB would move the first one of a table on every update
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
        });

        // every visitor who types is looked up here first (the phones have theirs already, and accounts keep no email)
        Schema::table('orders', fn (Blueprint $table) => $table->index('email'));

        // one dashboard account, so what was read is kept on the notice itself
        Schema::create('staff_notices', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('subject', 60);
            $table->string('text', 200);
            $table->string('path', 200);
            $table->dateTime('created_at')->index();
            $table->timestamp('read_at')->nullable();
            $table->unique(['type', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_notices');
        Schema::dropIfExists('unfinished_forms');
        Schema::table('orders', fn (Blueprint $table) => $table->dropIndex(['email']));
    }
};
