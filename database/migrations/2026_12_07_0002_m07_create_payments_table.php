<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payments behind FR-T1-029 and FR-T1-030 (ERD T23, SRS 8.3).
     *
     * One row is one attempt to settle one bill through one of the four official channels,
     * and it carries the invoice number the student downloads. The invoice is unique because
     * BR-T1-030 makes it the receipt: two payments can never share one number.
     *
     * The channel and status values are checked in the database as well, so a repair script
     * cannot leave a row outside the four channels (BR-T1-029) or the two statuses
     * (BERHASIL/MENUNGGU). `payment_paid_at` is nullable: a payment waits until it is paid,
     * and the history dates a row by the moment it was paid.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->string('payment_id', 64)->primary();
            $table->string('payment_bill_id', 64);
            $table->string('payment_invoice_number', 32)->unique();
            $table->string('payment_channel', 32);
            $table->decimal('payment_total', 14, 2);
            $table->string('payment_status', 16)->default('MENUNGGU');
            $table->timestamp('payment_paid_at')->nullable();
            $table->string('payment_voucher_code', 64)->nullable();
            $table->decimal('payment_deposit_used', 14, 2)->default(0);

            $table->index('payment_bill_id', 'payments_bill_index');
        });

        DB::statement("alter table payments add constraint payments_channel_check check (payment_channel in ('BNI', 'TOKOPEDIA_OVO', 'SHOPEE', 'INSTALLMENT'))");
        DB::statement("alter table payments add constraint payments_status_check check (payment_status in ('BERHASIL', 'MENUNGGU'))");
        DB::statement('alter table payments add constraint payments_amounts_check check (payment_total >= 0 and payment_deposit_used >= 0)');

        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('payment_bill_id')->references('bill_id')->on('bills')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
