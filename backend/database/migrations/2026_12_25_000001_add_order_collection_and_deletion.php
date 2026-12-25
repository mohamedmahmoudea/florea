<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the payment «تم التحصيل» recorded by itself, so stepping back out of it takes away only that one
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('by_collect')->default(false);
        });

        // one line of each order deleted for good, so its money never goes without a trace; nothing counts from here
        Schema::create('deleted_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('customer_name');
            $table->string('phone', 30);
            $table->string('status', 20);
            $table->integer('total')->nullable(); // empty: its price was never set
            $table->integer('paid')->default(0);
            $table->json('items'); // [{name, qty, unit_price}]
            $table->string('reason')->nullable();
            $table->dateTime('ordered_at');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_orders');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('by_collect'));
    }
};
