<?php

namespace App\Support\Responses\Forms;

use App\Imports\Initiatives\SchoolEducation\EcceResponseImport;
use App\Imports\Initiatives\SchoolEducation\PunjabNewDistricts;
use App\Models\Initiatives\SchoolEducation\EcceSchool;
use App\Models\Initiatives\SchoolEducation\EcceVisit;

// Early Childhood Care and Education: the department submits its reply to an SMU report on a school on the
// page, as its response sheet has it: each point SMU raised with the department's response on its own row, and
// the school's Sr, district and EMIS code on every row.
class EcceResponseForm extends ReportResponseForm
{
    protected function importClass(): string
    {
        return EcceResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return EcceSchool::class;
    }

    protected function visitModel(): ?string
    {
        return EcceVisit::class;
    }

    // The tehsil too, for the schools of a tehsil that is now a district (Kot Adu, Taunsa).
    protected function listColumns(): array
    {
        return ['emis_code', 'school_name', 'district', 'tehsil'];
    }

    // As the page shows it: Kot Addu for a school of tehsil Kot Adu, the department file's district otherwise.
    protected function districtOf(object $row): string
    {
        $tehsil = property_exists($row, 'tehsil') ? $row->tehsil : null;

        return (string) (PunjabNewDistricts::of($tehsil) ?? $row->district ?? '');
    }

    public function placeWord(): string
    {
        return 'school';
    }

    // The response file names each school by its EMIS code.
    protected function reportName(array $school): string
    {
        return $school['e'];
    }
}
