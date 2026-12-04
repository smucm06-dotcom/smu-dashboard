<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Initiative;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Call center campaigns: the call center's feedback calls, not SMU's field visits. They open from the Call
// Center menu and are never listed or counted on the Departments pages (config/call_center.php). Each still
// belongs to the department whose programme it reviews, because access to a page is given per department and
// per page (see AccessControlSeeder).
class CallCenterSeeder extends Seeder
{
    public function run(): void
    {
        $campaigns = [
            [
                'department' => 'HED',
                'name' => 'CM Punjab Honhaar Scholarship',
                'table_name' => 'hed_honhaar_scholarship',
            ],
            [
                'department' => 'SHCME',
                'name' => 'Tertiary Hospitals Patient Feedback',
                'table_name' => 'shcme_tertiary_hospitals_feedback',
            ],
            [
                'department' => 'IND',
                'name' => 'CM Punjab Asaan Karobar Card',
                'table_name' => 'ind_asaan_karobar_card',
            ],
            [
                'department' => 'BOR',
                'name' => 'Board of Revenue Arazi Record Centers',
                'table_name' => 'bor_arazi_record_centers',
            ],
            [
                'department' => 'HUDPHE',
                'name' => 'Apni Chhat Apna Ghar',
                'table_name' => 'hudphe_apni_chhat_apna_ghar',
            ],
        ];

        DB::transaction(function () use ($campaigns) {
            foreach ($campaigns as $campaign) {
                Initiative::updateOrCreate(
                    ['table_name' => $campaign['table_name']],
                    [
                        'department_id' => Department::where('code', $campaign['department'])->firstOrFail()->id,
                        'name' => $campaign['name'],
                        'is_active' => true,
                    ]
                );
            }
        });
    }
}
