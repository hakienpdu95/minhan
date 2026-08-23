<?php

use Illuminate\Support\Facades\Route;
use Modules\Campaign\Http\Controllers\Api\CampaignApiController;
use Modules\Campaign\Http\Controllers\CampaignController;
use Modules\Campaign\Http\Controllers\CampaignInvitationController;
use Modules\Campaign\Http\Controllers\CampaignParticipantController;

Route::middleware(['auth'])->prefix('backend/api')->name('backend.api.')->group(function () {
    Route::get('campaigns', [CampaignApiController::class, 'index'])->name('campaigns');
});

Route::middleware(['auth'])->prefix('dashboard')->name('backend.')->group(function () {
    Route::resource('campaigns', CampaignController::class)->except('show');

    Route::get('campaigns/{campaign}/participants', [CampaignParticipantController::class, 'index'])
        ->name('campaigns.participants.index');
    Route::post('campaigns/{campaign}/participants', [CampaignParticipantController::class, 'store'])
        ->name('campaigns.participants.store');
    Route::patch('campaigns/{campaign}/participants/{participant}/status', [CampaignParticipantController::class, 'updateStatus'])
        ->name('campaigns.participants.status');

    Route::get('campaign-invitations', [CampaignInvitationController::class, 'index'])
        ->name('campaign-invitations.index');
    Route::post('campaign-invitations/{participant}/respond', [CampaignInvitationController::class, 'respond'])
        ->name('campaign-invitations.respond');
});
