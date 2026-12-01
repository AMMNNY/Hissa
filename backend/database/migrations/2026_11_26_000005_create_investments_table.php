<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('shares_count');
            $table->decimal('share_price', 15, 3);
            $table->decimal('total_amount', 15, 3);
            $table->enum('status', ['active', 'completed', 'cancelled'])->default('active');
            $table->index(['property_id', 'status']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE investments
                ADD CONSTRAINT investments_positive_shares CHECK (shares_count > 0),
                ADD CONSTRAINT investments_nonnegative_amounts CHECK (share_price >= 0 AND total_amount >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('investments');
    }
};
