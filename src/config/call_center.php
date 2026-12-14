<?php

use App\Dashboards\Initiatives\HigherEducation\HonhaarDashboard;
use App\Dashboards\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardDashboard;
use App\Dashboards\Initiatives\SpecializedHealthcare\TertiaryHospitalsDashboard;
use App\Imports\Initiatives\HigherEducation\HonhaarCallImport;
use App\Imports\Initiatives\HigherEducation\HonhaarLinker;
use App\Imports\Initiatives\HigherEducation\HonhaarStudentListImport;
use App\Imports\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardCallImport;
use App\Imports\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardLinker;
use App\Imports\Initiatives\IndustriesCommerceInvestment\AsaanKarobarCardListImport;
use App\Imports\Initiatives\SpecializedHealthcare\TertiaryHospitalCallImport;
use App\Models\InitiativeFile;

// Call center campaigns: initiatives whose data comes from the call center's calls, not from SMU's field
// visits. Each is still an initiative of its department, so access, uploads and reports work as for any
// other, but it opens from the Call Center menu and is left out of the Departments pages' field visit counts.
return [
    'campaigns' => [
        // Keyed by the initiative's table_name.
        'hed_honhaar_scholarship' => [
            // The uploads read in the background, with a progress bar.
            'imports' => [
                InitiativeFile::TYPE_OUR_VISITS => HonhaarCallImport::class,
                InitiativeFile::TYPE_DEPARTMENT_LIST => HonhaarStudentListImport::class,
            ],

            // Links every call to the department's list after an upload or a deleted file.
            'linker' => HonhaarLinker::class,

            // The campaign's totals on the Call Center page (summary(): calls, people, last call date).
            'summary' => HonhaarDashboard::class,
        ],

        // Tertiary Hospitals Patient Feedback (Specialized Healthcare & Medical Education). It has no department
        // list, so there is no linker: every row of every call file counts.
        'shcme_tertiary_hospitals_feedback' => [
            'imports' => [
                InitiativeFile::TYPE_OUR_VISITS => TertiaryHospitalCallImport::class,
            ],
            'summary' => TertiaryHospitalsDashboard::class,
        ],

        // CM Punjab Asaan Karobar Card (Industries, Commerce & Investment). Every call counts; the department's
        // list gives each card holder's district.
        'ind_asaan_karobar_card' => [
            'imports' => [
                InitiativeFile::TYPE_OUR_VISITS => AsaanKarobarCardCallImport::class,
                InitiativeFile::TYPE_DEPARTMENT_LIST => AsaanKarobarCardListImport::class,
            ],
            'linker' => AsaanKarobarCardLinker::class,
            'summary' => AsaanKarobarCardDashboard::class,
        ],

        // Board of Revenue Arazi Record Centers (Punjab Board of Revenue). Every call counts; the department's
        // list of citizens who used the centers fills in a call's missing mauza (same CNIC).
        'bor_arazi_record_centers' => [
            'imports' => [
                InitiativeFile::TYPE_OUR_VISITS => \App\Imports\Initiatives\BoardOfRevenue\AraziRecordCenterCallImport::class,
                InitiativeFile::TYPE_DEPARTMENT_LIST => \App\Imports\Initiatives\BoardOfRevenue\AraziRecordCenterListImport::class,
            ],
            'linker' => \App\Imports\Initiatives\BoardOfRevenue\AraziRecordCenterLinker::class,
            'summary' => \App\Dashboards\Initiatives\BoardOfRevenue\AraziRecordCentersDashboard::class,
        ],

        // Apni Chhat Apna Ghar (Housing Urban Development & Public Health Engineering). Every call counts; the
        // department's list of loan beneficiaries gives each one's district (same CNIC).
        'hudphe_apni_chhat_apna_ghar' => [
            'imports' => [
                InitiativeFile::TYPE_OUR_VISITS => \App\Imports\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharCallImport::class,
                InitiativeFile::TYPE_DEPARTMENT_LIST => \App\Imports\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharListImport::class,
            ],
            'linker' => \App\Imports\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharLinker::class,
            'summary' => \App\Dashboards\Initiatives\HousingUrbanDevelopment\ApniChhatApnaGharDashboard::class,
        ],
    ],

    // A run of at least this many rows that repeats earlier rows, one after another and in the same order,
    // is a file pasted in twice: its rows are kept but not counted. Real repeat calls never line up this
    // way (in the first Honhaar file the longest such run of real calls is 13 rows).
    'copy_run_rows' => 100,

    // The largest file the two background uploads accept, in megabytes (PHP and the web server allow 100).
    'max_upload_mb' => 100,

    // The queue the background uploads run on.
    'queue' => 'call-center',

    // The queue the pages' background counts run on (patients for chosen dates, say). Its own worker
    // (compose.yaml: figures) runs them at once, even while a big upload is being read.
    'figures_queue' => 'figures',

    // The Call Center page's kept totals (App\Support\CallCenter\CampaignTotals) are worked out again after every
    // upload or deleted file, and also once they are this many hours old, in case anything else changed them.
    'totals_refresh_hours' => 24,
];
