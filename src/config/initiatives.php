<?php

use App\Http\Controllers\Initiatives\HousingUrbanDevelopment\PunjabSaafPaniAuthorityController;
use App\Http\Controllers\Initiatives\LocalGovernment\PunjabDevelopmentProgramController;
use App\Http\Controllers\Initiatives\LocalGovernment\UcMcOfficeServiceDeliveryController;
use App\Http\Controllers\Initiatives\SchoolEducation\AdditionalClassroomsController;
use App\Http\Controllers\Initiatives\SchoolEducation\EarlyChildhoodCareEducationController;
use App\Http\Controllers\Initiatives\SchoolEducation\MissingFacilitiesController;
use App\Http\Controllers\Initiatives\SchoolEducation\NawazSharifSchoolEminenceController;
use App\Http\Controllers\Initiatives\SchoolEducation\PsrpPhase1Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\PsrpPhase2Controller;
use App\Http\Controllers\Initiatives\SchoolEducation\SchoolMealProgramController;
use App\Http\Controllers\Initiatives\SchoolEducation\SpokenEnglishController;
use App\Http\Controllers\Initiatives\SpecialEducation\SpecialEducationInstitutesController;

return [
    'public_school_reorganization_phase_1' => PsrpPhase1Controller::class,
    'public_school_reorganization_phase_2' => PsrpPhase2Controller::class,
    'special_education_institutes' => SpecialEducationInstitutesController::class,
    'additional_classrooms' => AdditionalClassroomsController::class,
    'punjab_schools_meal_program' => SchoolMealProgramController::class,
    'early_childhood_care_education' => EarlyChildhoodCareEducationController::class,
    'missing_facilities' => MissingFacilitiesController::class,
    'nawaz_sharif_school_eminence' => NawazSharifSchoolEminenceController::class,
    'spoken_english_initiative_pef' => SpokenEnglishController::class,
    'lgcd_uc_mc_office_service_delivery' => UcMcOfficeServiceDeliveryController::class,
    'punjab_saaf_pani_authority' => PunjabSaafPaniAuthorityController::class,
    'lgcd_punjab_development_program' => PunjabDevelopmentProgramController::class,
    'hep_field_hospitals' => \App\Http\Controllers\Initiatives\HealthPopulation\FieldHospitalsController::class,
    'hep_clinic_on_wheels' => \App\Http\Controllers\Initiatives\HealthPopulation\ClinicOnWheelsController::class,
    // A call center campaign (see config/call_center.php).
    'hed_honhaar_scholarship' => \App\Http\Controllers\Initiatives\HigherEducation\HonhaarScholarshipController::class,
    'shcme_tertiary_hospitals_feedback' => \App\Http\Controllers\Initiatives\SpecializedHealthcare\TertiaryHospitalsFeedbackController::class,
    'ind_asaan_karobar_card' => \App\Http\Controllers\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardController::class,
    'bor_arazi_record_centers' => \App\Http\Controllers\Initiatives\BoardOfRevenue\AraziRecordCentersController::class,
    'hudphe_apni_chhat_apna_ghar' => \App\Http\Controllers\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharController::class,
];
