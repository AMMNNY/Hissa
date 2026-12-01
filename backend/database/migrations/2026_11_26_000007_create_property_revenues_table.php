<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_revenues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 3);
            $table->decimal('expenses', 15, 3)->default(0);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('proof_path')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'distributed'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('distributed_at')->nullable();
            $table->unique(['property_id', 'id']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE property_revenues
                ADD CONSTRAINT property_revenues_nonnegative_amounts CHECK (amount >= 0 AND expenses >= 0),
                ADD CONSTRAINT property_revenues_period_order CHECK (period_end >= period_start)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('property_revenues');
    }
};
