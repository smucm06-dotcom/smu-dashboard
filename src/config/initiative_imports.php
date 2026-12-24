<?php

use App\Imports\Initiatives\HousingUrbanDevelopment\PspaPlantListImport;
use App\Imports\Initiatives\HousingUrbanDevelopment\PspaResponseImport;
use App\Imports\Initiatives\LocalGovernment\PdpCityListImport;
use App\Imports\Initiatives\LocalGovernment\PdpResponseImport;
use App\Imports\Initiatives\LocalGovernment\UcMcListImport;
use App\Imports\Initiatives\LocalGovernment\UcMcResponseImport;
use App\Imports\Initiatives\SchoolEducation\AdditionalClassroomResponseImport;
use App\Imports\Initiatives\SchoolEducation\AdditionalClassroomSchoolListImport;
use App\Imports\Initiatives\SchoolEducation\EcceResponseImport;
use App\Imports\Initiatives\SchoolEducation\EcceSchoolListImport;
use App\Imports\Initiatives\SchoolEducation\MissingFacilitySchoolListImport;
use App\Imports\Initiatives\SchoolEducation\NsseResponseImport;
use App\Imports\Initiatives\SchoolEducation\NsseSchoolListImport;
use App\Imports\Initiatives\SchoolEducation\PsrpPhase1ResponseImport;
use App\Imports\Initiatives\SchoolEducation\PsrpPhase1SchoolListImport;
use App\Imports\Initiatives\SchoolEducation\PsrpPhase2ResponseImport;
use App\Imports\Initiatives\SchoolEducation\PsrpPhase2SchoolListImport;
use App\Imports\Initiatives\SchoolEducation\SchoolMealResponseImport;
use App\Imports\Initiatives\SchoolEducation\SchoolMealSchoolListImport;
use App\Imports\Initiatives\SchoolEducation\SpokenEnglishResponseImport;
use App\Imports\Initiatives\SchoolEducation\SpokenEnglishSchoolListImport;
use App\Imports\Initiatives\SpecialEducation\SpecialEducationInstituteListImport;
use App\Imports\Initiatives\SpecialEducation\SpecialEducationResponseImport;
use App\Models\InitiativeFile;

// For each initiative's table, the file types whose rows are saved as well as the file.
return [
    'public_school_reorganization_phase_1' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => PsrpPhase1SchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => PsrpPhase1ResponseImport::class,
    ],
    'public_school_reorganization_phase_2' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => PsrpPhase2SchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => PsrpPhase2ResponseImport::class,
    ],
    'special_education_institutes' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => SpecialEducationInstituteListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => SpecialEducationResponseImport::class,
    ],
    'additional_classrooms' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => AdditionalClassroomSchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => AdditionalClassroomResponseImport::class,
    ],
    'punjab_schools_meal_program' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => SchoolMealSchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => SchoolMealResponseImport::class,
    ],
    'early_childhood_care_education' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => EcceSchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => EcceResponseImport::class,
    ],
    // No department response file yet; its import is added when the file comes.
    'missing_facilities' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => MissingFacilitySchoolListImport::class,
    ],
    'nawaz_sharif_school_eminence' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => NsseSchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => NsseResponseImport::class,
    ],
    'spoken_english_initiative_pef' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => SpokenEnglishSchoolListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => SpokenEnglishResponseImport::class,
    ],
    'lgcd_uc_mc_office_service_delivery' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => UcMcListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => UcMcResponseImport::class,
    ],
    'punjab_saaf_pani_authority' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => PspaPlantListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => PspaResponseImport::class,
    ],
    'lgcd_punjab_development_program' => [
        InitiativeFile::TYPE_DEPARTMENT_LIST => PdpCityListImport::class,
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => PdpResponseImport::class,
    ],
    'hep_field_hospitals' => [
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => \App\Imports\Initiatives\HealthPopulation\FieldHospitalResponseImport::class,
    ],
    'hep_clinic_on_wheels' => [
        InitiativeFile::TYPE_DEPARTMENT_RESPONSE => \App\Imports\Initiatives\HealthPopulation\ClinicOnWheelsResponseImport::class,
    ],
];
