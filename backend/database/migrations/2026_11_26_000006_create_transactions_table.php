<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['deposit', 'investment', 'rental_income', 'sale_payout', 'withdrawal', 'refund', 'owner_payout']);
            $table->decimal('amount', 15, 3);
            $table->enum('direction', ['credit', 'debit']);
            $table->enum('status', ['pending', 'completed', 'failed'])->default('pending');
            $table->nullableMorphs('reference');
            $table->text('description')->nullable();
            $table->index(['wallet_id', 'created_at']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE transactions
                ADD CONSTRAINT transactions_nonnegative_amount CHECK (amount >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
