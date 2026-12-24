<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Values the code already used but the enum columns rejected
        Schema::table('products', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'archived'])->default('pending')->change();
        });
        Schema::table('checkout_orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded'])->default('pending')->change();
            $table->enum('payment_status', ['pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded'])->default('pending')->change();
        });

        // One exporter declining a request must not close it for every other exporter
        Schema::create('product_request_declines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_request_id')->constrained('product_requests')->cascadeOnDelete();
            $table->foreignId('eksportir_user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['product_request_id', 'eksportir_user_id'], 'request_decline_unique');
        });

        // Contact messages are only shown on the homepage after an admin publishes them
        Schema::table('contactus_tabel', function (Blueprint $table) {
            $table->boolean('is_published')->default(false);
        });
        DB::table('contactus_tabel')->update(['is_published' => true]); // keep what is visible today

        // Paid orders were left on "pending" shipping, a state the exporter could not move forward
        DB::table('checkout_orders')->where('status', 'paid')->where('shipping_status', 'pending')
            ->update(['shipping_status' => 'processing']);
    }

    public function down(): void
    {
        Schema::table('contactus_tabel', fn (Blueprint $table) => $table->dropColumn('is_published'));
        Schema::dropIfExists('product_request_declines');

        DB::table('products')->where('status', 'archived')->update(['status' => 'rejected']);
        DB::table('checkout_orders')->where('status', 'refunded')->update(['status' => 'cancelled', 'payment_status' => 'cancelled']);
        Schema::table('products', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->change();
        });
        Schema::table('checkout_orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'paid', 'failed', 'cancelled', 'expired'])->default('pending')->change();
            $table->enum('payment_status', ['pending', 'paid', 'failed', 'cancelled', 'expired'])->default('pending')->change();
        });
    }
};
