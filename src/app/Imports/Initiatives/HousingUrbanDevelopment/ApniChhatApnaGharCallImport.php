<?php

namespace App\Imports\Initiatives\HousingUrbanDevelopment;

use App\Imports\CallCenter\RowImport;

// Apni Chhat Apna Ghar: our calls file, the call center's calls to the beneficiaries of the interest-free housing
// loan. Every row is added to the rows of the earlier files and kept as typed; every call counts. "Null" and a
// blank cell are the same (empty). "Date (in file)" is not read: the design does not use it (the user, 4 Dec 2026).
class ApniChhatApnaGharCallImport extends RowImport
{
    protected function table(): string
    {
        return 'hudphe_apni_chhat_apna_ghar';
    }

    protected function keyColumn(): string
    {
        return 'source_sr';
    }

    protected function columns(): array
    {
        return [
            'source_sr' => ['headings' => ['Sr. No', 'Sr No', 'Sr #', 'S. No', 'Serial'], 'type' => 'int', 'required' => true],
            'call_date' => ['headings' => ['Call Date'], 'type' => 'date', 'required' => true],
            'application_number' => ['headings' => ['Application Number', 'Application No'], 'type' => 'text', 'max' => 50],
            'name' => ['headings' => ['Beneficiary Name', 'Name'], 'type' => 'text'],
            'cnic' => ['headings' => ['CNIC'], 'type' => 'text', 'max' => 50, 'required' => true],
            'phone' => ['headings' => ['Phone', 'Phone Number', 'Phone No', 'Contact No'], 'type' => 'text', 'max' => 50],
            'district' => ['headings' => ['District'], 'type' => 'text', 'max' => 100],
            'loan_approved' => ['headings' => ['Loan Approved'], 'type' => 'int'],
            'loan_disbursed' => ['headings' => ['Loan Disbursed'], 'type' => 'int'],
            'tranche_status' => ['headings' => ['Tranche Status'], 'type' => 'text', 'max' => 100],
            'mfi' => ['headings' => ['MFI'], 'type' => 'text', 'max' => 100],
            'second_tranche_date' => ['headings' => ['Second Tranche Date'], 'type' => 'date'],
            'loan_category' => ['headings' => ['Loan Category'], 'type' => 'text', 'max' => 100],
            'call_status' => ['headings' => ['Call Status'], 'type' => 'text', 'max' => 100, 'required' => true],
            'survey_form' => ['headings' => ['Survey Form'], 'type' => 'text', 'max' => 100, 'required' => true],
            'installment_received' => ['headings' => ['Installment Received?'], 'type' => 'text', 'max' => 100],
            'house_completed' => ['headings' => ['House Completed?'], 'type' => 'text', 'max' => 100],
            'satisfied_programme' => ['headings' => ['Satisfied with Programme?'], 'type' => 'text', 'max' => 100],
            'first_installment_received' => ['headings' => ['1st Installment Received?'], 'type' => 'text', 'max' => 100],
            'construction_started' => ['headings' => ['House Construction Started?'], 'type' => 'text', 'max' => 100],
            'construction_stage' => ['headings' => ['Construction Stage'], 'type' => 'text', 'max' => 100],
            'second_installment_received' => ['headings' => ['2nd Installment Received?'], 'type' => 'text', 'max' => 100],
            'bop_staff_cooperative' => ['headings' => ['BOP Branch Staff Cooperative?'], 'type' => 'text', 'max' => 100],
            'mfi_team_cooperative' => ['headings' => ['MFI / Institution Team Cooperative?'], 'type' => 'text', 'max' => 100],
            'faced_delay' => ['headings' => ['Faced Delay / Difficulty / Bribe Demand?'], 'type' => 'text', 'max' => 100],
            'bribe_details' => ['headings' => ['Details of Person Who Demanded Bribe'], 'type' => 'text', 'max' => 65000],
            'satisfied_overall' => ['headings' => ['Satisfied with Loan Process Overall?'], 'type' => 'text', 'max' => 100],
            'remarks' => ['headings' => ['Remarks'], 'type' => 'text', 'max' => 65000],
            'any_other_issue' => ['headings' => ['Any Other Issue'], 'type' => 'text', 'max' => 65000],
            'same_call_again' => ['headings' => ['Same Call on Another Date?'], 'type' => 'text', 'max' => 100],
        ];
    }

    // The file writes "-" in Second Tranche Date when there is none, like "Null": the date is empty.
    protected function clean(mixed $value, array $column): array
    {
        if ($column['type'] === 'date' && is_string($value) && trim($value) === '-') {
            return [null, null];
        }

        return parent::clean($value, $column);
    }

    // A beneficiary's calls are found by the CNIC's digits.
    protected function extra(array $row): array
    {
        return ['beneficiary_key' => ApniChhatApnaGharLinker::key($row['cnic'])];
    }
}
