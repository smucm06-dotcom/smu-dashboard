<?php

use App\Support\Responses\Forms\AdditionalClassroomsResponseForm;
use App\Support\Responses\Forms\EcceResponseForm;
use App\Support\Responses\Forms\NsseResponseForm;
use App\Support\Responses\Forms\PsrpPhase1ResponseForm;
use App\Support\Responses\Forms\PsrpPhase2ResponseForm;
use App\Support\Responses\Forms\SchoolMealResponseForm;
use App\Support\Responses\Forms\SpecialEducationResponseForm;
use App\Support\Responses\Forms\SpokenEnglishResponseForm;

// Initiatives whose department can submit a reply on the page (the Submit response button), by the
// initiative's table_name. To add one: write its form (a ResponseForm naming its response import and its
// school list), add it here, and add a migration giving its reply table a nullable submitted_by.
return [
    'public_school_reorganization_phase_1' => PsrpPhase1ResponseForm::class,
    'public_school_reorganization_phase_2' => PsrpPhase2ResponseForm::class,
    'additional_classrooms' => AdditionalClassroomsResponseForm::class,
    'punjab_schools_meal_program' => SchoolMealResponseForm::class,
    // A report over several rows (ReportResponseForm).
    'special_education_institutes' => SpecialEducationResponseForm::class,
    'early_childhood_care_education' => EcceResponseForm::class,
    'nawaz_sharif_school_eminence' => NsseResponseForm::class,
    // A report's findings are rows of their own anywhere in the sheet, each with its record_id.
    'spoken_english_initiative_pef' => SpokenEnglishResponseForm::class,
    // A reply to one visit, picked from the response file (its own window and route, FieldHospitalsController).
    'hep_field_hospitals' => \App\Support\Responses\Forms\FieldHospitalsResponseForm::class,
    // The same, with the clinic's visit (ClinicOnWheelsResponseController).
    'hep_clinic_on_wheels' => \App\Support\Responses\Forms\ClinicOnWheelsResponseForm::class,
];
