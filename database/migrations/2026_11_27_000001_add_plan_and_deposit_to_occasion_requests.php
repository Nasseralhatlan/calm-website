<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The occasions planning flow (theme, date, styling items) and its refundable
 * deposit (عربون), paid in the app through Moyasar. The rest of the price is
 * settled outside the app and recorded by an admin.
 *
 * Money we actually move (deposit, final price) is in halalas like every other
 * money column. The estimate is the range the app showed the guest — reference
 * only, never charged — so it stays in whole SAR as the app sent it.
 *
 * payment_status is NULL on rows created before deposits existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('occasion_requests', function (Blueprint $table): void {
            // white | black | pink | baby_blue | lavender | red
            $table->string('color_theme', 32)->nullable()->after('details');
            $table->date('event_date')->nullable()->after('color_theme');
            // ["stand", "dining", "venue", "cake"]
            $table->json('items')->nullable()->after('event_date');
            $table->unsignedInteger('estimate_min_sar')->nullable()->after('items');
            $table->unsignedInteger('estimate_max_sar')->nullable()->after('estimate_min_sar');

            // awaiting_deposit | deposit_paid | fully_paid | refunded
            $table->string('payment_status', 32)->nullable()->after('status');
            // Snapshotted from config at creation — what this guest agreed to.
            $table->unsignedBigInteger('deposit_amount')->nullable()->after('payment_status');
            // The current Moyasar hosted invoice. Only one is ever open at a time.
            $table->string('payment_id', 100)->nullable()->after('deposit_amount');
            $table->text('payment_url')->nullable()->after('payment_id');
            $table->string('payment_method', 32)->nullable()->after('payment_url');
            $table->json('payment_response')->nullable()->after('payment_method');
            $table->timestamp('deposit_paid_at')->nullable()->after('payment_response');
            $table->unsignedBigInteger('final_price')->nullable()->after('deposit_paid_at');
            $table->timestamp('fully_paid_at')->nullable()->after('final_price');
            $table->timestamp('refunded_at')->nullable()->after('fully_paid_at');

            // Webhook fallback lookup by invoice id.
            $table->index('payment_id');
            // Admin filter by payment stage.
            $table->index(['payment_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('occasion_requests', function (Blueprint $table): void {
            $table->dropIndex(['payment_id']);
            $table->dropIndex(['payment_status', 'created_at']);
            $table->dropColumn([
                'color_theme', 'event_date', 'items', 'estimate_min_sar', 'estimate_max_sar',
                'payment_status', 'deposit_amount', 'payment_id', 'payment_url', 'payment_method',
                'payment_response', 'deposit_paid_at', 'final_price', 'fully_paid_at', 'refunded_at',
            ]);
        });
    }
};
