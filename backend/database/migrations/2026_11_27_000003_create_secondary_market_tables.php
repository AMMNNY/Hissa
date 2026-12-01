<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('investments')->whereIn('status', ['active', 'completed'])
            ->whereRaw('shares_count = 0 OR share_price <= 0 OR total_amount <> shares_count * share_price OR created_at IS NULL')->exists()) {
            throw new RuntimeException('Existing investment costs need reconciliation before creating share lots.');
        }

        Schema::create('share_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('investment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('shares_count');
            $table->decimal('cost_per_share', 15, 3);
            $table->dateTime('acquired_at');
            $table->index(['user_id', 'property_id', 'acquired_at']);
        });

        Schema::create('share_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('share_lot_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('shares_count');
            $table->unsignedInteger('remaining_shares');
            $table->decimal('asking_price', 15, 3);
            $table->enum('status', ['open', 'filled', 'cancelled'])->default('open');
            $table->uuid('request_key');
            $table->unique(['seller_id', 'request_key']);
            $table->index(['property_id', 'status']);
            $table->index(['share_lot_id', 'status']);
            $table->timestamps();
        });

        Schema::create('share_trades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('share_listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_lot_id')->constrained('share_lots')->restrictOnDelete();
            $table->foreignId('buyer_lot_id')->unique()->constrained('share_lots')->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('shares_count');
            $table->decimal('price_per_share', 15, 3);
            $table->decimal('proceeds', 15, 3);
            $table->decimal('seller_cost_basis', 15, 3);
            $table->uuid('request_key');
            $table->dateTime('settled_at');
            $table->unique(['buyer_id', 'request_key']);
            $table->index(['property_id', 'settled_at']);
            $table->index(['seller_id', 'settled_at']);
            $table->index(['seller_lot_id', 'settled_at']);
        });

        DB::table('share_lots')->insertUsing(
            ['investment_id', 'user_id', 'property_id', 'shares_count', 'cost_per_share', 'acquired_at'],
            DB::table('investments')->select(['id', 'user_id', 'property_id', 'shares_count', 'share_price', 'created_at'])
                ->whereIn('status', ['active', 'completed'])
        );

        Schema::table('transactions', function (Blueprint $table): void {
            $table->enum('type', ['deposit', 'investment', 'rental_income', 'sale_payout', 'withdrawal', 'refund', 'owner_payout', 'share_purchase', 'share_sale'])->change();
        });
    }

    public function down(): void
    {
        if (DB::table('share_listings')->exists() || DB::table('share_trades')->exists()
            || DB::table('transactions')->whereIn('type', ['share_purchase', 'share_sale'])->exists()) {
            throw new RuntimeException('Secondary marketplace history exists. Rollback would remove financial records.');
        }

        Schema::table('transactions', function (Blueprint $table): void {
            $table->enum('type', ['deposit', 'investment', 'rental_income', 'sale_payout', 'withdrawal', 'refund', 'owner_payout'])->change();
        });
        Schema::dropIfExists('share_trades');
        Schema::dropIfExists('share_listings');
        Schema::dropIfExists('share_lots');
    }
};
