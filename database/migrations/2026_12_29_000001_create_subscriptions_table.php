<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 100);
            $table->string('phone', 12);
            $table->string('shop_name', 100);
            $table->string('momo_number', 12)->index();
            $table->string('channel', 30);
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending')->index();
            $table->string('invoice_id', 64)->unique();
            // Ends this subscription's callback URL. Only we and Hubtel know it.
            $table->string('callback_token', 40)->unique();
            $table->string('request_id', 64)->nullable();
            $table->string('otp_prefix', 10)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paid_until')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            // Unique so a repeated Hubtel callback can never be counted twice.
            $table->string('transaction_id', 100)->unique();
            $table->decimal('amount', 10, 2);
            $table->decimal('charges', 10, 2)->default(0);
            $table->string('status', 20);
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
    }
};
