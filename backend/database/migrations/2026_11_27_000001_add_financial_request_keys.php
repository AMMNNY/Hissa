<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->uuid('request_key')->nullable();
            $table->unique(['wallet_id', 'type', 'request_key'], 'transactions_wallet_type_request_unique');
        });

        Schema::table('withdrawal_requests', function (Blueprint $table): void {
            $table->uuid('request_key')->nullable();
            $table->unique(['wallet_id', 'request_key'], 'withdrawals_wallet_request_unique');
        });
    }

    public function down(): void
    {
        // InnoDB may have replaced the original automatic foreign key index.
        if (! Schema::hasIndex('withdrawal_requests', 'withdrawal_requests_wallet_id_foreign')) {
            Schema::table('withdrawal_requests', function (Blueprint $table): void {
                $table->index('wallet_id', 'withdrawal_requests_wallet_id_foreign');
            });
        }

        Schema::table('withdrawal_requests', function (Blueprint $table): void {
            $table->dropUnique('withdrawals_wallet_request_unique');
            $table->dropColumn('request_key');
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropUnique('transactions_wallet_type_request_unique');
            $table->dropColumn('request_key');
        });
    }
};
