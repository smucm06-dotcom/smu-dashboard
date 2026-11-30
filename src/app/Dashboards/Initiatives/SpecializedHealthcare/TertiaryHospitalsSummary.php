<?php

namespace App\Dashboards\Initiatives\SpecializedHealthcare;

use App\Models\InitiativeFile;
use App\Models\Initiatives\SpecializedHealthcare\TertiaryHospitalCall;
use Illuminate\Support\Facades\DB;

// Tertiary Hospitals Patient Feedback: keeps the summary tables (shcme_thf_daily, shcme_thf_daily_answers,
// shcme_thf_patients) in step with the calls table. Each call file is counted once, when it is uploaded (in the
// upload's own transaction, so a failed upload leaves no totals behind), and its counts are taken away again when
// the file is deleted. The work depends on the size of that one file, not on how many calls are already kept, so
// it stays quick however many files are added over the years.
class TertiaryHospitalsSummary
{
    public const DAILY = 'shcme_thf_daily';

    public const ANSWERS = 'shcme_thf_daily_answers';

    public const PATIENTS = 'shcme_thf_patients';

    // The answers to these questions should be written exactly Yes or No (the records table's data check).
    private const YES_NO_COLUMNS = ['doctor_behavior_good', 'satisfied_with_service'];

    // Counts a newly saved call file into the summary tables.
    public function addFile(int $fileId): void
    {
        $calls = $this->calls();
        $is = fn (string $column, string $answer) => "SUM(CASE WHEN LOWER(TRIM({$column})) = '{$answer}' THEN 1 ELSE 0 END)";
        $outcomes = array_map(fn ($key) => "SUM(CASE WHEN call_result = '{$key}' THEN 1 ELSE 0 END)", array_keys(TertiaryHospitalCall::RESULTS));
        $outcomeColumns = array_map(fn ($key) => 'out_'.$key, array_keys(TertiaryHospitalCall::RESULTS));
        $otherAnswer = implode(' OR ', array_map(fn ($column) => "({$column} IS NOT NULL AND HEX({$column}) NOT IN (HEX('Yes'), HEX('No')))", self::YES_NO_COLUMNS));

        $columns = array_merge(
            ['initiative_file_id', 'district', 'hospital_name', 'visit_on', 'calls'],
            $outcomeColumns,
            ['out_none', 'fb', 'sat_yes', 'sat_no', 'sat_all', 'doc_yes', 'doc_no', 'doc_all', 'med_yes', 'med_all', 'chk_no_status', 'chk_other_answer', 'chk_no_phone']
        );
        $select = array_merge(
            ['initiative_file_id', "COALESCE(district, '')", "COALESCE(hospital_name, '')", 'visit_on', 'COUNT(*)'],
            $outcomes,
            [
                'SUM(CASE WHEN call_result IS NULL THEN 1 ELSE 0 END)',
                'SUM(CASE WHEN doctor_behavior_good IS NOT NULL OR free_medicines_received IS NOT NULL OR satisfied_with_service IS NOT NULL THEN 1 ELSE 0 END)',
                $is('satisfied_with_service', 'yes'), $is('satisfied_with_service', 'no'),
                'SUM(CASE WHEN satisfied_with_service IS NOT NULL THEN 1 ELSE 0 END)',
                $is('doctor_behavior_good', 'yes'), $is('doctor_behavior_good', 'no'),
                'SUM(CASE WHEN doctor_behavior_good IS NOT NULL THEN 1 ELSE 0 END)',
                $is('free_medicines_received', 'yes'),
                'SUM(CASE WHEN free_medicines_received IS NOT NULL THEN 1 ELSE 0 END)',
                'SUM(CASE WHEN call_status IS NULL THEN 1 ELSE 0 END)',
                "SUM(CASE WHEN {$otherAnswer} THEN 1 ELSE 0 END)",
                'SUM(CASE WHEN phone IS NULL THEN 1 ELSE 0 END)',
            ]
        );

        DB::insert(
            'INSERT INTO '.self::DAILY.' ('.implode(', ', $columns).') SELECT '.implode(', ', $select)
            ." FROM `{$calls}` WHERE initiative_file_id = ? GROUP BY initiative_file_id, COALESCE(district, ''), COALESCE(hospital_name, ''), visit_on",
            [$fileId]
        );

        // Each answer counted once whatever its capitals, under the spelling of its first row.
        foreach (['remarks' => 'remarks', 'medicines' => 'free_medicines_received'] as $question => $column) {
            DB::insert(
                'INSERT INTO '.self::ANSWERS.' (initiative_file_id, district, hospital_name, visit_on, question, answer, n)'
                ." SELECT initiative_file_id, COALESCE(district, ''), COALESCE(hospital_name, ''), visit_on, ?, MIN(TRIM({$column})), COUNT(*)"
                ." FROM `{$calls}` WHERE initiative_file_id = ? AND {$column} IS NOT NULL"
                ." GROUP BY initiative_file_id, COALESCE(district, ''), COALESCE(hospital_name, ''), visit_on, LOWER(TRIM({$column}))",
                [$question, $fileId]
            );
        }

        // Each patient's calls in this file added to their calls in the earlier files.
        DB::insert(
            'INSERT INTO '.self::PATIENTS.' (phone, district, calls)'
            ." SELECT * FROM (SELECT phone, COALESCE(district, '') AS district, COUNT(*) AS c FROM `{$calls}`"
            ." WHERE initiative_file_id = ? AND phone IS NOT NULL GROUP BY phone, COALESCE(district, '')) AS f"
            .' ON DUPLICATE KEY UPDATE calls = '.self::PATIENTS.'.calls + f.c',
            [$fileId]
        );
    }

    // Deletes up to $limit of a call file's calls, taking them out of the patients table in the same transaction,
    // so a delete stopped part way leaves every count right and can simply go on. Returns how many were deleted
    // (0 once the file has none left). Used by the background delete (DeleteCallCenterFile); the file's daily
    // totals go with the file record at the end.
    public function deleteCalls(int $fileId, int $limit): int
    {
        $calls = $this->calls();
        $ids = DB::table($calls)->where('initiative_file_id', $fileId)->orderBy('id')->limit($limit)->pluck('id')->all();

        if ($ids === []) {
            return 0;
        }

        $in = implode(',', array_map('intval', $ids));
        $chunk = "(SELECT phone, COALESCE(district, '') AS district, COUNT(*) AS c FROM `{$calls}`"
            ." WHERE id IN ({$in}) AND phone IS NOT NULL GROUP BY phone, COALESCE(district, '')) AS f";

        return DB::transaction(function () use ($calls, $chunk, $in) {
            DB::update('UPDATE '.self::PATIENTS." p JOIN {$chunk} ON p.phone = f.phone AND p.district = f.district SET p.calls = GREATEST(CAST(p.calls AS SIGNED) - f.c, 0)");
            DB::delete('DELETE p FROM '.self::PATIENTS." p JOIN {$chunk} ON p.phone = f.phone AND p.district = f.district WHERE p.calls = 0");

            return DB::delete("DELETE FROM `{$calls}` WHERE id IN ({$in})");
        });
    }

    // Takes a call file's patients' calls away again. Called just before the file is deleted, while its calls
    // are still there; its daily totals go with the file (cascade).
    public function forgetFile(int $fileId): void
    {
        $calls = $this->calls();
        $file = "(SELECT phone, COALESCE(district, '') AS district, COUNT(*) AS c FROM `{$calls}`"
            ." WHERE initiative_file_id = ? AND phone IS NOT NULL GROUP BY phone, COALESCE(district, '')) AS f";

        DB::transaction(function () use ($file, $fileId) {
            DB::update('UPDATE '.self::PATIENTS." p JOIN {$file} ON p.phone = f.phone AND p.district = f.district SET p.calls = GREATEST(CAST(p.calls AS SIGNED) - f.c, 0)", [$fileId]);
            DB::delete('DELETE p FROM '.self::PATIENTS." p JOIN {$file} ON p.phone = f.phone AND p.district = f.district WHERE p.calls = 0", [$fileId]);
        });
    }

    // Fills the summary tables again from every call file already uploaded (once, for the calls saved before
    // the summary tables existed, or to check them). $done is told each file as it is counted.
    public function rebuild(?callable $done = null): int
    {
        DB::table(self::PATIENTS)->delete();
        DB::table(self::ANSWERS)->delete();
        DB::table(self::DAILY)->delete();

        $files = DB::table($this->calls())->distinct()->orderBy('initiative_file_id')->pluck('initiative_file_id');

        foreach ($files as $fileId) {
            DB::transaction(fn () => $this->addFile((int) $fileId));

            if ($done !== null) {
                $done(InitiativeFile::find($fileId));
            }
        }

        return $files->count();
    }

    private function calls(): string
    {
        return (new TertiaryHospitalCall)->getTable();
    }
}
