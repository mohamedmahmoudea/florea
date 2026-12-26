<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «المقاسات والأسعار» (docs/SIZES.md): the sizes of a product, its own dimensions, the handmade notice and the special size, all of
 * them off until they are switched on in the product's page. An order line keeps a copy of the size it was sold in, and how many
 * pieces it took from that size's stock, so they go back exactly once.
 */
return new class extends Migration
{
    private const SIDES = ['length', 'width', 'height', 'diameter'];

    public function up(): void
    {
        Schema::create('product_sizes', function (Blueprint $table) {
            $table->id();
            $table->string('product_id', 60);
            $table->string('name_ar', 80);
            $table->string('name_en', 80)->nullable();
            foreach (self::SIDES as $side) {
                $table->decimal($side.'_from', 8, 2)->nullable();
                $table->decimal($side.'_to', 8, 2)->nullable();
            }
            $table->string('unit', 2)->default('cm');
            $table->unsignedInteger('price');
            $table->unsignedInteger('old_price')->nullable();
            $table->unsignedTinyInteger('discount_percent')->nullable(); // null = the product's own; 0 = none for this size
            $table->unsignedInteger('cost')->nullable();                 // null = the product's own
            $table->unsignedInteger('stock')->nullable();                // null = made when it is ordered
            $table->string('sku', 60)->nullable();
            $table->json('images')->nullable();
            $table->boolean('available')->default(true);
            $table->unsignedTinyInteger('lead_days')->nullable();        // null = the product's own
            $table->string('note_ar', 300)->nullable();
            $table->string('note_en', 300)->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->index(['product_id', 'sort']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->boolean('sizes_on')->default(false);
            $table->string('price_display', 5)->nullable(); // null = the shop's own (settings.price_display)
            $table->json('dims')->nullable();
            $table->boolean('handmade_note')->default(false);
            $table->string('handmade_ar', 300)->nullable();
            $table->string('handmade_en', 300)->nullable();
            $table->json('custom_size')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('size_id')->nullable()->index(); // no foreign key: an old order outlives its size
            $table->json('size')->nullable();
            // null = never from the stock (made to order); a number = the pieces this line holds now, 0 once they went back
            $table->unsignedInteger('stock_taken')->nullable();
        });

        Schema::table('settings', fn (Blueprint $table) => $table->string('price_display', 5)->default('from'));
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('price_display'));
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['size_id']);
            $table->dropColumn(['size_id', 'size', 'stock_taken']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['sizes_on', 'price_display', 'dims', 'handmade_note', 'handmade_ar', 'handmade_en', 'custom_size']));
        Schema::dropIfExists('product_sizes');
    }
};
