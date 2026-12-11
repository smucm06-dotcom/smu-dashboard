<?php

namespace App\Support\Responses\Forms;

use App\Dashboards\Initiatives\SchoolEducation\SchoolMealDistricts;
use App\Imports\Initiatives\SchoolEducation\SchoolMealResponseImport;
use App\Models\Initiatives\SchoolEducation\SchoolMealSchool;
use App\Models\Initiatives\SchoolEducation\SchoolMealVisit;

// School Meal: the department submits its reply to an SMU letter on the page, with the response file's fields
// (no school name column; the SMU letter date is the report date). The district is the page's: a school of a
// tehsil the files name as a district of its own (such as Kot Addu) is under that district, as on the page
// and in the response file. One observation can be shared by several schools' rows in the file (merged
// cells), so after writing, the replies are brought up to date with the file.
class SchoolMealResponseForm extends ResponseForm
{
    private ?array $tehsils = null;

    protected function importClass(): string
    {
        return SchoolMealResponseImport::class;
    }

    protected function schoolModel(): string
    {
        return SchoolMealSchool::class;
    }

    protected function visitModel(): ?string
    {
        return SchoolMealVisit::class;
    }

    protected function listColumns(): array
    {
        return ['emis_code', 'school_name', 'district', 'tehsil'];
    }

    protected function districtOf(object $row): string
    {
        if (! property_exists($row, 'tehsil')) {
            return parent::districtOf($row);
        }

        $this->tehsils ??= SchoolMealDistricts::tehsilsAsDistricts();

        return (string) SchoolMealDistricts::of($row->district, $row->tehsil, $this->tehsils);
    }

    protected function syncsWithFile(): bool
    {
        return true;
    }
}
