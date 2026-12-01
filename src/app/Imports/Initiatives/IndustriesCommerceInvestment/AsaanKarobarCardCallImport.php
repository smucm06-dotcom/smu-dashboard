<?php

namespace App\Imports\Initiatives\IndustriesCommerceInvestment;

use App\Imports\CallCenter\RowImport;

// CM Punjab Asaan Karobar Card: our calls file, the call center's calls to card holders. Every row is added to
// the rows of the earlier files and kept as typed; every call counts.
class AsaanKarobarCardCallImport extends RowImport
{
    protected function table(): string
    {
        return 'ind_asaan_karobar_card';
    }

    protected function keyColumn(): string
    {
        return 'source_sr';
    }

    protected function columns(): array
    {
        return [
            'source_sr' => ['headings' => ['Sr. No', 'Sr No', 'Sr #', 'S. No'], 'type' => 'int', 'required' => true],
            'call_date' => ['headings' => ['Date', 'Call Date'], 'type' => 'date', 'required' => true],
            'name' => ['headings' => ['Name'], 'type' => 'text'],
            'cnic' => ['headings' => ['CNIC'], 'type' => 'text', 'max' => 50, 'required' => true],
            'phone' => ['headings' => ['Phone', 'Phone No', 'Contact No'], 'type' => 'text', 'max' => 50, 'required' => true],
            'district' => ['headings' => ['District'], 'type' => 'text', 'max' => 100],
            'approved_amount' => ['headings' => ['Approved Amount', 'Approved Loan Amount'], 'type' => 'int'],
            'call_status' => ['headings' => ['Call Status'], 'type' => 'text', 'max' => 100, 'required' => true],
            'loan_received' => ['headings' => ['Loan Received?'], 'type' => 'text', 'max' => 100, 'required' => true],
            'business_type' => ['headings' => ['Type of Business'], 'type' => 'text', 'max' => 100, 'required' => true],
            'business_name' => ['headings' => ['Business Name'], 'type' => 'text'],
            'benefited' => ['headings' => ['Benefited from the Scheme?'], 'type' => 'text', 'max' => 100, 'required' => true],
            'satisfied' => ['headings' => ['Satisfied with the Programme?'], 'type' => 'text', 'max' => 100],
            'remarks' => ['headings' => ['Remarks'], 'type' => 'text', 'max' => 65000, 'required' => true],
        ];
    }
}
