<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «كود الخصم الشهري» (docs/MONTHLY-CODE.md): its settings, the address an account wants the reminder on, what it took off an
 * order, who used it in which month, and who was written to. Everything is off until it is switched on in the dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->json('monthly')->nullable());

        Schema::table('customers', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->after('phone'); // typed in the account, never copied from an order
            $table->timestamp('reminder_off_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('monthly_discount')->default(0)->after('family_discount');
            $table->string('monthly_code', 20)->nullable()->after('monthly_discount');
            $table->char('monthly_month', 7)->nullable()->after('monthly_code')->index(); // "2026-12"
        });

        // the unique pair is what makes the code work once an account and month, even for two orders at the same moment
        Schema::create('monthly_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->char('month', 7);
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamp('created_at')->nullable();
            $table->unique(['customer_id', 'month']);
        });

        // a row is taken before the email goes out, so nobody is ever written to twice for the same thing
        Schema::create('monthly_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('kind', 10);   // reminder, start, last
            $table->string('status', 10); // sending, sent, failed
            $table->string('email', 190);
            $table->string('error')->nullable();
            $table->dateTime('tried_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['customer_id', 'month', 'kind']);
            $table->index(['month', 'kind', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_mails');
        Schema::dropIfExists('monthly_redemptions');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['monthly_month']);
            $table->dropColumn(['monthly_discount', 'monthly_code', 'monthly_month']);
        });
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['email', 'reminder_off_at']));
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('monthly'));
    }
};
