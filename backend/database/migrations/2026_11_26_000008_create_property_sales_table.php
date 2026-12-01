<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('selling_price', 15, 3);
            $table->decimal('expenses', 15, 3)->default(0);
            $table->date('sold_at');
            $table->string('proof_path');
            $table->enum('status', ['pending', 'approved', 'rejected', 'distributed'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('distributed_at')->nullable();
            $table->unique(['property_id', 'id']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE property_sales
                ADD CONSTRAINT property_sales_nonnegative_amounts CHECK (selling_price >= 0 AND expenses >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('property_sales');
    }
};
