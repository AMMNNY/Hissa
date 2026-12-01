<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 3);
            $table->enum('status', ['pending', 'approved', 'rejected', 'completed'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('admin_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->index(['status', 'created_at']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE withdrawal_requests
                ADD CONSTRAINT withdrawal_requests_nonnegative_amount CHECK (amount >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
    }
};
