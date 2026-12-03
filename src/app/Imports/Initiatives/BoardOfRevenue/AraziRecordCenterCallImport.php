<?php

namespace App\Imports\Initiatives\BoardOfRevenue;

use App\Imports\CallCenter\RowImport;

// Board of Revenue Arazi Record Centers: our calls file, the call center's calls to citizens who used the
// centers. Every row is added to the rows of the earlier files and kept as typed; every call counts.
class AraziRecordCenterCallImport extends RowImport
{
    protected function table(): string
    {
        return 'bor_arazi_record_centers';
    }

    protected function keyColumn(): string
    {
        return 'source_sr';
    }

    protected function columns(): array
    {
        return [
            'source_sr' => ['headings' => ['Compiled Sr. No', 'Sr. No', 'Sr No', 'Sr #', 'S. No'], 'type' => 'int', 'required' => true],
            'name' => ['headings' => ['Beneficiary Name', 'Name'], 'type' => 'text'],
            'cnic' => ['headings' => ['CNIC'], 'type' => 'text', 'max' => 50, 'required' => true],
            'phone' => ['headings' => ['Contact No', 'Phone', 'Phone No', 'Phone Number'], 'type' => 'text', 'max' => 50],
            'contact_valid' => ['headings' => ['Contact Valid?'], 'type' => 'text', 'max' => 50],
            'district' => ['headings' => ['District'], 'type' => 'text', 'max' => 100, 'required' => true],
            'division' => ['headings' => ['Division'], 'type' => 'text', 'max' => 100],
            'tehsil' => ['headings' => ['Tehsil'], 'type' => 'text'],
            'mauza' => ['headings' => ['Mauza'], 'type' => 'text'],
            'service_center' => ['headings' => ['Service Center'], 'type' => 'text'],
            'service_date' => ['headings' => ['Service Date'], 'type' => 'date', 'required' => true],
            'service_type' => ['headings' => ['Service Type'], 'type' => 'text', 'max' => 65000],
            'call_status' => ['headings' => ['Call Status'], 'type' => 'text', 'max' => 100, 'required' => true],
            'call_status_grouped' => ['headings' => ['Call Status (grouped)'], 'type' => 'text', 'max' => 100],
            'visited' => ['headings' => ['Visited Arazi Center / Patwari?'], 'type' => 'text', 'max' => 100, 'required' => true],
            'staff_ok' => ['headings' => ['Staff Behaviour OK?'], 'type' => 'text', 'max' => 100, 'required' => true],
            'documents_received' => ['headings' => ['Required Documents/Certificate Received?'], 'type' => 'text', 'max' => 100, 'required' => true],
            'bribe' => ['headings' => ['Bribe Demanded/Paid?'], 'type' => 'text', 'max' => 100, 'required' => true],
            'satisfied' => ['headings' => ['Satisfied with Service?'], 'type' => 'text', 'max' => 100],
            'remarks' => ['headings' => ['Remarks / Issue (cleaned)', 'Remarks / Issue', 'Remarks'], 'type' => 'text', 'max' => 65000, 'required' => true],
            'bribe_person' => ['headings' => ['Name of Person Demanded Bribe'], 'type' => 'text', 'max' => 65000],
        ];
    }

    // A citizen's calls are found by the CNIC's digits.
    protected function extra(array $row): array
    {
        return ['citizen_key' => AraziRecordCenterLinker::key($row['cnic'])];
    }
}
