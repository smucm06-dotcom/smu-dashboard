<?php

namespace App\Imports\Initiatives\IndustriesCommerceInvestment;

use App\Imports\CallCenter\RowImport;
use App\Imports\CallCenter\UploadProgress;
use App\Models\InitiativeFile;
use Illuminate\Support\Facades\DB;

// CM Punjab Asaan Karobar Card: the department's list of card holders. Every row is kept as typed, the rows
// that repeat a CNIC too. The new list replaces the earlier one in the same transaction, so a failed upload
// keeps the earlier list.
class AsaanKarobarCardListImport extends RowImport
{
    protected function table(): string
    {
        return 'ind_asaan_karobar_card_beneficiaries';
    }

    protected function keyColumn(): string
    {
        return 'source_sr';
    }

    protected function columns(): array
    {
        return [
            'source_sr' => ['headings' => ['Sr. No', 'Sr No', 'Sr #', 'S. No'], 'type' => 'int', 'required' => true],
            'cnic' => ['headings' => ['CNIC'], 'type' => 'text', 'max' => 50, 'required' => true],
            'district' => ['headings' => ['DISTRICT'], 'type' => 'text', 'max' => 100, 'required' => true],
            'approved_loan_amount' => ['headings' => ['APPROVED LOAN AMOUNT', 'Approved Amount'], 'type' => 'int'],
            'name' => ['headings' => ['NAME'], 'type' => 'text'],
            'phone' => ['headings' => ['Phone', 'Phone No', 'Contact', 'Contact No', 'Mobile', 'Mobile No'], 'type' => 'text', 'max' => 50],
        ];
    }

    // The department's file has no heading over its phone numbers: they are in the column straight after NAME,
    // the last heading, whose heading cell holds a space only. When no phone heading is found, the column
    // straight after the last heading is the phone number, if its heading is blank.
    protected function matchHeadings(array $values): array
    {
        $found = parent::matchHeadings($values);

        if ($found === [] || in_array('phone', $found, true)) {
            return $found;
        }

        $named = array_keys(array_filter($values, fn ($value) => $value !== null && trim((string) $value) !== ''));
        $next = $named === [] ? null : max($named) + 1;

        if ($next !== null && array_key_exists($next, $values) && ! isset($found[$next])) {
            $found[$next] = 'phone';
        }

        return $found;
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
