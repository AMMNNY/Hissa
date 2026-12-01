<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profit_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('revenue_id')->nullable();
            $table->foreignId('sale_id')->nullable();
            $table->foreignId('transaction_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('shares_count');
            $table->decimal('amount', 15, 3);
            $table->timestamp('distributed_at');

            $table->foreign(['property_id', 'revenue_id'])
                ->references(['property_id', 'id'])->on('property_revenues')->restrictOnDelete();
            $table->foreign(['property_id', 'sale_id'])
                ->references(['property_id', 'id'])->on('property_sales')->restrictOnDelete();
            $table->unique(['user_id', 'revenue_id']);
            $table->unique(['user_id', 'sale_id']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE profit_distributions
                ADD CONSTRAINT profit_distributions_one_source CHECK ((revenue_id IS NOT NULL AND sale_id IS NULL) OR (revenue_id IS NULL AND sale_id IS NOT NULL)),
                ADD CONSTRAINT profit_distributions_positive_shares CHECK (shares_count > 0),
                ADD CONSTRAINT profit_distributions_nonnegative_amount CHECK (amount >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('profit_distributions');
    }
};
