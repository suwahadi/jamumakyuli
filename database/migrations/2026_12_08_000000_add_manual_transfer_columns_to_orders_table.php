<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('payment_method', 20)->nullable()->after('status');
            $table->unsignedInteger('unique_code')->default(0)->after('shipping_cost');
            $table->string('payment_proof_path')->nullable()->after('paid_at');
            $table->timestamp('payment_proof_uploaded_at')->nullable()->after('payment_proof_path');
        });

        DB::table('orders')
            ->whereIn('id', DB::table('payment_attempts')->select('order_id'))
            ->update(['payment_method' => 'midtrans']);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['payment_method', 'unique_code', 'payment_proof_path', 'payment_proof_uploaded_at']);
        });
    }
};
