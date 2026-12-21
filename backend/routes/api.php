<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BracketController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CommitteeController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\FinancialSummaryController;
use App\Http\Controllers\Api\V1\MatchController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\RiskController;
use App\Http\Controllers\Api\V1\SponsorController;
use App\Http\Controllers\Api\V1\SponsorshipController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\TournamentController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\KnowledgeIndexController;
use App\Http\Controllers\Api\V1\KnowledgeController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\RiskInsightController;
use App\Http\Controllers\Api\V1\RiskAiController;
use App\Http\Controllers\Api\V1\ActivityLogController;

Route::prefix('v1')->group(function () {
    // Publik
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Harus login dan akun aktif
    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::put('auth/password', [AuthController::class, 'updatePassword']);

        Route::get('organization', [OrganizationController::class, 'show']);

        // Events: hak akses diatur oleh EventPolicy
        Route::get('events', [EventController::class, 'index']);
        Route::post('events', [EventController::class, 'store']);
        Route::get('events/{event}', [EventController::class, 'show']);
        Route::put('events/{event}', [EventController::class, 'update']);
        Route::patch('events/{event}/status', [EventController::class, 'updateStatus']);
        Route::delete('events/{event}', [EventController::class, 'destroy']);

        // Panitia per event
        Route::get('events/{event}/committee', [CommitteeController::class, 'index']);
        Route::post('events/{event}/committee', [CommitteeController::class, 'store']);
        Route::put('events/{event}/committee/{member}', [CommitteeController::class, 'update']);
        Route::delete('events/{event}/committee/{member}', [CommitteeController::class, 'destroy']);

        // Sponsor (master, lintas event): hak akses diatur oleh SponsorPolicy
        Route::get('sponsors', [SponsorController::class, 'index']);
        Route::post('sponsors', [SponsorController::class, 'store']);
        Route::get('sponsors/{sponsor}', [SponsorController::class, 'show']);
        Route::put('sponsors/{sponsor}', [SponsorController::class, 'update']);
        Route::delete('sponsors/{sponsor}', [SponsorController::class, 'destroy']);

        // Kesepakatan sponsor per event: hak akses mengikuti EventPolicy
        Route::get('events/{event}/sponsorships', [SponsorshipController::class, 'index']);
        Route::post('events/{event}/sponsorships', [SponsorshipController::class, 'store']);
        Route::put('sponsorships/{sponsorship}', [SponsorshipController::class, 'update']);
        Route::delete('sponsorships/{sponsorship}', [SponsorshipController::class, 'destroy']);

        // Keuangan per event: dilihat panitia, dikelola Admin dan bendahara
        Route::get('events/{event}/budgets', [BudgetController::class, 'index']);
        Route::post('events/{event}/budgets', [BudgetController::class, 'store']);
        Route::put('budgets/{budget}', [BudgetController::class, 'update']);
        Route::delete('budgets/{budget}', [BudgetController::class, 'destroy']);
        Route::get('events/{event}/financial-summary', FinancialSummaryController::class);

        // Transaksi: dicatat bendahara atau Admin, diputuskan ketua, koordinator, atau Admin
        Route::get('events/{event}/transactions', [TransactionController::class, 'index']);
        Route::post('events/{event}/transactions', [TransactionController::class, 'store']);
        Route::get('transactions/{transaction}', [TransactionController::class, 'show']);
        Route::put('transactions/{transaction}', [TransactionController::class, 'update']);
        Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy']);
        Route::patch('transactions/{transaction}/status', [TransactionController::class, 'updateStatus']);
        Route::get('transactions/{transaction}/logs', [TransactionController::class, 'logs']);
        Route::post('transactions/{transaction}/proof', [TransactionController::class, 'storeProof']);
        Route::put('transactions/{transaction}/proof', [TransactionController::class, 'linkProof']);
        Route::delete('transactions/{transaction}/proof', [TransactionController::class, 'removeProof']);

        // Dokumen: hak akses mengikuti tingkat akses dokumen (DocumentPolicy)
        Route::get('documents', [DocumentController::class, 'index']);
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}', [DocumentController::class, 'show']);
        Route::put('documents/{document}', [DocumentController::class, 'update']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
        Route::get('documents/{document}/download', [DocumentController::class, 'download']);
        Route::get('documents/{document}/versions', [DocumentController::class, 'versions']);
        Route::post('documents/{document}/versions', [DocumentController::class, 'storeVersion']);
        Route::get('documents/{document}/versions/{version}/download', [DocumentController::class, 'downloadVersion']);
        Route::post('documents/index-all', [KnowledgeIndexController::class, 'all']);
        Route::post('documents/{document}/index', [KnowledgeIndexController::class, 'store']);
        Route::get('knowledge/status', [KnowledgeController::class, 'status']);
        Route::post('knowledge/ask', [KnowledgeController::class, 'ask']);

        // Analytics: overview lintas event (Admin melihat semua event, pengguna lain yang diikuti), dan analytics satu event (Admin dan panitia event itu)
        Route::get('dashboard', DashboardController::class);
        Route::get('analytics/overview', [AnalyticsController::class, 'overview']);
        Route::get('analytics/events/{event}', [AnalyticsController::class, 'event']);
        Route::get('search', SearchController::class)->middleware('throttle:60,1');
        Route::get('notifications', NotificationController::class);
        Route::get('logs', [ActivityLogController::class, 'index']);
        Route::get('logs/filters', [ActivityLogController::class, 'filters']);
        Route::get('logs/export', [ActivityLogController::class, 'export']);

        // Risiko per event: dilihat panitia, dikelola Admin, ketua, dan koordinator
        Route::get('events/{event}/risks', [RiskController::class, 'index']);
        Route::post('events/{event}/risks', [RiskController::class, 'store']);
        Route::get('events/{event}/risks/insights', RiskInsightController::class);
        Route::get('events/{event}/risks/analysis', [RiskAiController::class, 'show']);
        Route::post('events/{event}/risks/analysis', [RiskAiController::class, 'store'])->middleware('throttle:20,1');
        Route::put('risks/{risk}', [RiskController::class, 'update']);
        Route::delete('risks/{risk}', [RiskController::class, 'destroy']);

        // Turnamen dan tim: dilihat panitia, dikelola Admin, ketua, koordinator, dan sekretaris
        Route::get('events/{event}/tournaments', [TournamentController::class, 'index']);
        Route::post('events/{event}/tournaments', [TournamentController::class, 'store']);
        Route::get('tournaments/{tournament}', [TournamentController::class, 'show']);
        Route::put('tournaments/{tournament}', [TournamentController::class, 'update']);
        Route::delete('tournaments/{tournament}', [TournamentController::class, 'destroy']);
        Route::post('tournaments/{tournament}/teams', [TeamController::class, 'store']);
        Route::put('teams/{team}', [TeamController::class, 'update']);
        Route::delete('teams/{team}', [TeamController::class, 'destroy']);
        Route::get('tournaments/{tournament}/teams/template', [TeamController::class, 'template']);
        Route::post('tournaments/{tournament}/teams/import', [TeamController::class, 'import']);

        // Bagan gugur dan pertandingan
        Route::get('tournaments/{tournament}/bracket', [BracketController::class, 'show']);
        Route::post('tournaments/{tournament}/bracket', [BracketController::class, 'generate']);
        Route::delete('tournaments/{tournament}/bracket', [BracketController::class, 'reset']);
        Route::patch('matches/{match}/status', [MatchController::class, 'status']);
        Route::put('matches/{match}/result', [MatchController::class, 'result']);
        Route::put('matches/{match}/schedule', [MatchController::class, 'schedule']);

        // Izinnya (Admin, ketua, atau koordinator) diperiksa di dalam controller
        Route::get('users/options', [UserController::class, 'options']);

        // Khusus Admin
        Route::middleware('admin')->group(function () {
            Route::put('organization', [OrganizationController::class, 'update']);
            Route::post('organization/logo', [OrganizationController::class, 'uploadLogo']);

            Route::patch('users/{user}/status', [UserController::class, 'updateStatus']);
            Route::apiResource('users', UserController::class)->except('destroy');
        });
    });
});