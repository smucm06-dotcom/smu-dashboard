<?php

namespace App\Imports\Initiatives\BoardOfRevenue;

use App\Imports\CallCenter\RowImport;
use App\Imports\CallCenter\UploadProgress;
use App\Models\InitiativeFile;
use Illuminate\Support\Facades\DB;

// Board of Revenue Arazi Record Centers: the department's list of citizens who used the centers. Every row is
// kept as typed, the rows that repeat a CNIC too. The new list replaces the earlier one in the same
// transaction, so a failed upload keeps the earlier list.
class AraziRecordCenterListImport extends RowImport
{
    protected function table(): string
    {
        return 'bor_arazi_record_centers_citizens';
    }

    protected function keyColumn(): string
    {
        return 'source_sr';
    }

    protected function columns(): array
    {
        return [
            'source_sr' => ['headings' => ['Sr. No', 'Sr No', 'Sr #', 'S. No'], 'type' => 'int', 'required' => true],
            'division' => ['headings' => ['Division'], 'type' => 'text', 'max' => 100],
            'district' => ['headings' => ['District'], 'type' => 'text', 'max' => 100],
            'tehsil' => ['headings' => ['Tehsil'], 'type' => 'text'],
            'center' => ['headings' => ['Center', 'Service Center'], 'type' => 'text'],
            'mauza' => ['headings' => ['Mauza'], 'type' => 'text', 'required' => true],
            'visit_date' => ['headings' => ['Date'], 'type' => 'date'],
            'month' => ['headings' => ['Month'], 'type' => 'text', 'max' => 50],
            'process' => ['headings' => ['Process'], 'type' => 'text', 'max' => 100],
            'name' => ['headings' => ['Name'], 'type' => 'text'],
            'cnic' => ['headings' => ['CNIC'], 'type' => 'text', 'max' => 50, 'required' => true],
            'phone' => ['headings' => ['Phone Number', 'Phone', 'Phone No', 'Contact No'], 'type' => 'text', 'max' => 50],
            'times_in_source' => ['headings' => ['Times in Source'], 'type' => 'int'],
        ];
    }

    // Returns the earlier lists it replaced, whose stored files are removed once the upload is saved.
    public function import(string $path, string $extension, InitiativeFile $file, UploadProgress $progress): array
    {
        $result = parent::import($path, $extension, $file, $progress);

        $older = InitiativeFile::query()
            ->where('initiative_id', $file->initiative_id)
            ->where('type', InitiativeFile::TYPE_DEPARTMENT_LIST)
            ->where('id', '<>', $file->id)
            ->get(['id', 'original_name', 'stored_path']);

        // Their rows go with them (cascade), and the calls are linked to the new list next.
        DB::table('initiative_files')->whereIn('id', $older->pluck('id'))->delete();

        return $result + [
            'replaced' => $older->pluck('original_name')->all(),
            'removePaths' => $older->pluck('stored_path')->all(),
        ];
    }
}
