<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DistributionController;
use App\Http\Controllers\InvestmentController;
use App\Http\Controllers\InvestorPerformanceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyFileController;
use App\Http\Controllers\PropertyGeocodeController;
use App\Http\Controllers\PropertyIncomeController;
use App\Http\Controllers\PropertyReviewController;
use App\Http\Controllers\ShareListingController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('throttle:60,1,featured')->group(function (): void {
    Route::get('/featured-properties', [PropertyController::class, 'featured']);
    Route::get('/featured-properties/{property}/images/{image}', [PropertyController::class, 'featuredImage'])
        ->whereNumber(['property', 'image']);
});

Route::middleware(['auth:sanctum', 'active', 'throttle:60,1,authenticated'])->group(function (): void {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/chatbot', ChatbotController::class)->middleware('throttle:6,1,chatbot');

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->whereUuid('notification');

    Route::middleware('role:owner,investor')->prefix('wallet')->group(function (): void {
        Route::get('/', [WalletController::class, 'show']);
        Route::get('/transactions', [WalletController::class, 'transactions']);
        Route::get('/withdrawals', [WalletController::class, 'withdrawals']);
        Route::post('/deposits', [WalletController::class, 'deposit']);
        Route::post('/withdrawals', [WalletController::class, 'requestWithdrawal']);
    });

    Route::get('/revenues/{revenue}/proof', [PropertyIncomeController::class, 'revenueProof']);
    Route::get('/sales/{sale}/proof', [PropertyIncomeController::class, 'saleProof']);
    Route::get('/properties/{property}/images/{image}', [PropertyFileController::class, 'image']);
    Route::get('/properties/{property}/documents/{document}', [PropertyFileController::class, 'document']);

    Route::middleware('role:owner')->prefix('owner')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'owner']);
        Route::get('/properties/{property}/revenues', [PropertyIncomeController::class, 'revenues']);
        Route::post('/properties/{property}/revenues', [PropertyIncomeController::class, 'storeRevenue']);
        Route::get('/properties/{property}/sale', [PropertyIncomeController::class, 'sale']);
        Route::post('/properties/{property}/sale', [PropertyIncomeController::class, 'storeSale']);
        Route::post('/properties/geocode', PropertyGeocodeController::class)->middleware('throttle:6,1,property-geocode');
        Route::get('/properties', [PropertyController::class, 'index']);
        Route::post('/properties', [PropertyController::class, 'store']);
        Route::get('/properties/{property}', [PropertyController::class, 'show']);
        Route::get('/properties/{property}/investors', [InvestmentController::class, 'ownerInvestors']);
        Route::patch('/properties/{property}', [PropertyController::class, 'update']);
        Route::post('/properties/{property}/images', [PropertyFileController::class, 'uploadImage']);
        Route::patch('/properties/{property}/images/{image}/primary', [PropertyFileController::class, 'primaryImage']);
        Route::delete('/properties/{property}/images/{image}', [PropertyFileController::class, 'removeImage']);
        Route::post('/properties/{property}/documents', [PropertyFileController::class, 'uploadDocument']);
        Route::delete('/properties/{property}/documents/{document}', [PropertyFileController::class, 'removeDocument']);
    });

    Route::middleware('role:admin')->prefix('admin')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'admin']);
        Route::get('/users', [DashboardController::class, 'users']);
        Route::get('/revenues', [PropertyIncomeController::class, 'adminRevenues']);
        Route::patch('/revenues/{revenue}/review', [PropertyIncomeController::class, 'reviewRevenue']);
        Route::post('/revenues/{revenue}/distribute', [DistributionController::class, 'revenue']);
        Route::get('/sales', [PropertyIncomeController::class, 'adminSales']);
        Route::patch('/sales/{sale}/review', [PropertyIncomeController::class, 'reviewSale']);
        Route::post('/sales/{sale}/distribute', [DistributionController::class, 'sale']);
        Route::get('/withdrawals', [WalletController::class, 'adminWithdrawals']);
        Route::patch('/withdrawals/{withdrawal}/review', [WalletController::class, 'review']);
        Route::post('/withdrawals/{withdrawal}/process', [WalletController::class, 'process']);
        Route::get('/investments', [InvestmentController::class, 'adminIndex']);
        Route::get('/properties', [PropertyController::class, 'adminIndex']);
        Route::get('/property-verifications', [PropertyReviewController::class, 'index']);
        Route::patch('/property-verifications/{property}', [PropertyReviewController::class, 'update']);
    });

    Route::middleware('role:investor')->group(function (): void {
        Route::get('/investor/dashboard', [DashboardController::class, 'investor']);
        Route::get('/portfolio', [InvestmentController::class, 'portfolio']);
        Route::get('/portfolio/performance', InvestorPerformanceController::class);
        Route::get('/portfolio/holdings', [ShareListingController::class, 'holdings']);
        Route::get('/portfolio/{property}', [InvestmentController::class, 'portfolioProperty'])->whereNumber('property');
        Route::get('/share-listings', [ShareListingController::class, 'index']);
        Route::post('/share-listings', [ShareListingController::class, 'store']);
        Route::get('/share-listings/{listing}', [ShareListingController::class, 'show'])->whereNumber('listing');
        Route::delete('/share-listings/{listing}', [ShareListingController::class, 'cancel'])->whereNumber('listing');
        Route::post('/share-listings/{listing}/purchase', [ShareListingController::class, 'purchase'])->whereNumber('listing');
        Route::get('/marketplace', [PropertyController::class, 'marketplace']);
        Route::post('/marketplace/{property}/purchases', [InvestmentController::class, 'purchase']);
        Route::get('/marketplace/{property}', [PropertyController::class, 'marketplaceShow'])->whereNumber('property');
    });
});
