<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('description');
            $table->enum('property_type', ['apartment', 'villa', 'commercial', 'land']);
            $table->enum('investment_type', ['rental', 'resale']);
            $table->string('city');
            $table->string('address');
            $table->decimal('area', 12, 2);
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('bathrooms')->nullable();
            $table->decimal('total_value', 15, 3);
            $table->unsignedInteger('total_shares');
            $table->unsignedInteger('offered_shares');
            $table->decimal('share_price', 15, 3);
            $table->decimal('expected_monthly_rent', 15, 3)->nullable();
            $table->enum('occupancy_status', ['rented', 'vacant'])->nullable();
            $table->decimal('target_selling_price', 15, 3)->nullable();
            $table->date('expected_exit_date')->nullable();
            $table->enum('verification_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->enum('status', ['draft', 'open', 'funded', 'closed'])->default('draft');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->index(['verification_status', 'status', 'city']);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE properties
                ADD CONSTRAINT properties_share_counts CHECK (total_shares > 0 AND offered_shares > 0 AND offered_shares <= total_shares),
                ADD CONSTRAINT properties_nonnegative_amounts CHECK (total_value >= 0 AND share_price >= 0 AND expected_monthly_rent >= 0 AND target_selling_price >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
