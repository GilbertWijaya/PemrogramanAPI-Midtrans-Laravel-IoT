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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('order_id')->unique(); // order_id yang dikirim ke Midtrans
            $table->string('buyer_name')->nullable();
            $table->integer('gross_amount')->default(0);
            $table->string('payment_type')->nullable(); // qris / bank_transfer
            $table->string('bank')->nullable(); // bca / bri / bni (jika bank_transfer)
            $table->text('item_details')->nullable(); // simpan item json
            $table->string('midtrans_status')->nullable(); // status dari Midtrans
            $table->text('midtrans_response')->nullable(); // simpan response raw json
            $table->string('va_number')->nullable(); // jika bank va
            $table->string('qris_qr_url')->nullable(); // jika qris, simpan url / qr string
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
