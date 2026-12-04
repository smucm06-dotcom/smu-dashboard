<?php

use App\Http\Controllers\CallCenter\CallCenterController;
use App\Http\Controllers\CallCenter\CallCenterUploadController;
use App\Http\Controllers\Initiatives\HigherEducation\HonhaarScholarshipController;
use App\Http\Controllers\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardController;
use App\Http\Controllers\Initiatives\SpecializedHealthcare\TertiaryHospitalsFeedbackController;
use Illuminate\Support\Facades\Route;

// Call center campaigns (config/call_center.php). Loaded by routes/web.php inside its signed-in group, so
// every route here needs a signed-in user who has changed their first password.

// The Call Center menu: one card per campaign the user can open.
Route::get('/call-center', [CallCenterController::class, 'index'])
    ->name('call-center.index');

// A campaign's page opens at initiatives/{id} like every initiative (InitiativeController), so it has the
// same access checks.
Route::prefix('initiatives/{initiative}')->middleware('can:view,initiative')->group(function () {
    // CM Punjab Honhaar Scholarship (Higher Education)
    Route::get('/honhaar-scholarship/data', [HonhaarScholarshipController::class, 'data'])
        ->name('initiatives.honhaar-scholarship.data');

    Route::get('/honhaar-scholarship/export', [HonhaarScholarshipController::class, 'export'])
        ->name('initiatives.honhaar-scholarship.export');

    // Tertiary Hospitals Patient Feedback (Specialized Healthcare & Medical Education)
    Route::get('/tertiary-hospitals-feedback/data', [TertiaryHospitalsFeedbackController::class, 'data'])
        ->name('initiatives.tertiary-hospitals-feedback.data');

    Route::get('/tertiary-hospitals-feedback/export', [TertiaryHospitalsFeedbackController::class, 'export'])
        ->name('initiatives.tertiary-hospitals-feedback.export');

    // CM Punjab Asaan Karobar Card (Industries, Commerce & Investment)
    Route::get('/asaan-karobar-card/data', [AsaanKarobarCardController::class, 'data'])
        ->name('initiatives.asaan-karobar-card.data');

    Route::get('/asaan-karobar-card/export', [AsaanKarobarCardController::class, 'export'])
        ->name('initiatives.asaan-karobar-card.export');

    // Board of Revenue Arazi Record Centers (Punjab Board of Revenue)
    Route::get('/arazi-record-centers/data', [\App\Http\Controllers\Initiatives\BoardOfRevenue\AraziRecordCentersController::class, 'data'])
        ->name('initiatives.arazi-record-centers.data');

    Route::get('/arazi-record-centers/export', [\App\Http\Controllers\Initiatives\BoardOfRevenue\AraziRecordCentersController::class, 'export'])
        ->name('initiatives.arazi-record-centers.export');

    // Apni Chhat Apna Ghar (Housing Urban Development & Public Health Engineering)
    Route::get('/apni-chhat-apna-ghar/data', [\App\Http\Controllers\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharController::class, 'data'])
        ->name('initiatives.apni-chhat-apna-ghar.data');

    Route::get('/apni-chhat-apna-ghar/export', [\App\Http\Controllers\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharController::class, 'export'])
        ->name('initiatives.apni-chhat-apna-ghar.export');

    // The two big uploads, read in the background: admins only, like the other uploads.
    Route::middleware('can:manage,initiative')->group(function () {
        Route::post('/call-center/uploads', [CallCenterUploadController::class, 'store'])
            ->name('initiatives.call-center.uploads.store');

        Route::get('/call-center/uploads/{upload}', [CallCenterUploadController::class, 'show'])
            ->name('initiatives.call-center.uploads.show');
    });
});
