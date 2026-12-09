<?php

namespace App\Imports\Initiatives\HousingUrbanDevelopment;

use App\Imports\CallCenter\RowImport;
use App\Imports\CallCenter\UploadProgress;
use App\Models\InitiativeFile;
use Illuminate\Support\Facades\DB;

// Apni Chhat Apna Ghar: the department's list of loan beneficiaries. Every row is kept as typed. The new list
// replaces the earlier one in the same transaction, so a failed upload keeps the earlier list.
class ApniChhatApnaGharListImport extends RowImport
{
    protected function table(): string
    {
        return 'hudphe_apni_chhat_apna_ghar_beneficiaries';
    }

    protected function keyColumn(): string
    {
        return 'source_sr';
    }

    protected function columns(): array
    {
        return [
            'source_sr' => ['headings' => ['Serial', 'Sr. No', 'Sr No', 'Sr #', 'S. No'], 'type' => 'int', 'required' => true],
            'cnic' => ['headings' => ['CNIC'], 'type' => 'text', 'max' => 50, 'required' => true],
            'application_id' => ['headings' => ['ID', 'Application Number', 'Application ID'], 'type' => 'text', 'max' => 50],
            'name' => ['headings' => ['Name', 'Beneficiary Name'], 'type' => 'text'],
            'phone' => ['headings' => ['Phone Number', 'Phone', 'Phone No', 'Contact No'], 'type' => 'text', 'max' => 50],
            'district' => ['headings' => ['District'], 'type' => 'text', 'max' => 100, 'required' => true],
            'list_date' => ['headings' => ['Date'], 'type' => 'date'],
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
