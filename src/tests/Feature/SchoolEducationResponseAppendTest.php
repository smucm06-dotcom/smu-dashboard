<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Initiative;
use App\Models\InitiativeFile;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// School Education's department response files: the department keeps adding to the same file, so each
// upload adds only its new replies, updates changed ones and keeps every file (AppendingResponseImport).
// Any heading missing, renamed or added, or any bad row, saves nothing and lists the problems.
class SchoolEducationResponseAppendTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->seed(AccessControlSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
    }

    // [initiative table, reply table, the department's headings, a row: fn (sr, emis, SMU date, reply)].
    public static function files(): array
    {
        return [
            'PSRP Phase 1' => [
                'public_school_reorganization_phase_1',
                'public_school_reorganization_phase_1_responses',
                ['Sr.', 'EMIS', 'District', 'School Name', 'SMU Audit Report Date', 'PEF Response Date', 'Remarks of SMU', 'Response of PEF'],
                fn ($sr, $emis, $date, $reply) => [$sr, $emis, 'HAFIZABAD', 'GPS Test', $date, '13.11.2024', 'remark', $reply],
            ],
            // The department's file has the two response headings swapped: the dates sit under "PSPR-PEF Response".
            'PSRP Phase 2' => [
                'public_school_reorganization_phase_2',
                'public_school_reorganization_phase_2_responses',
                ['Sr', 'EMIS Code', 'District', 'SMU Visit Date', 'Analysis Report Remarks', 'PSPR-PEF Response', 'PSPR-PEF Response Date'],
                fn ($sr, $emis, $date, $reply) => [$sr, $emis, 'Attock', $date, 'remark', '09.09.2025', $reply],
            ],
            'Additional Classrooms' => [
                'additional_classrooms',
                'additional_classrooms_responses',
                ['SR', 'EMIS Code', 'District', 'SMU Visit Date', 'Department Response Date', 'Analysis Report Remark', 'Department Response'],
                fn ($sr, $emis, $date, $reply) => [$sr, $emis, 'Faisalabad', $date, '27.10.2026', '1. remark', $reply],
            ],
            'School Meal' => [
                'punjab_schools_meal_program',
                'punjab_schools_meal_program_responses',
                ['Sr. No.', 'District', 'EMIS', 'SMU Observation', 'SMU letter data', 'Response', 'Department Response date'],
                fn ($sr, $emis, $date, $reply) => [$sr, 'Kot Addu', $emis, 'observation', $date, $reply, '04.04.2025'],
            ],
        ];
    }

    #[DataProvider('files')]
    public function test_each_upload_adds_only_new_replies_and_keeps_every_file(string $initiativeTable, string $table, array $headings, callable $row): void
    {
        $initiative = $this->initiative($initiativeTable);

        $this->upload($initiative, 'Responses.csv', $headings, [
            $row(1, '32320171', '11.03.2025', 'first reply'),
            $row(2, '32320687', '11.03.2025', 'second reply'),
        ])->assertRedirect();
        $this->assertSame(['added' => 2, 'updated' => 0, 'unchanged' => 0], $this->counts());

        // The department added a row in between (Sr renumbered) and changed one reply.
        $this->upload($initiative, 'Responses again.csv', $headings, [
            $row(1, '32320171', '11.03.2025', 'first reply'),
            $row(2, '32330454', '12.03.2025', 'new reply'),
            $row(3, '32320687', '11.03.2025', 'second reply, action taken'),
        ]);
        $this->assertSame(['added' => 1, 'updated' => 1, 'unchanged' => 1], $this->counts());

        // The same file again changes nothing.
        $this->upload($initiative, 'Responses again.csv', $headings, [
            $row(1, '32320171', '11.03.2025', 'first reply'),
            $row(2, '32330454', '12.03.2025', 'new reply'),
            $row(3, '32320687', '11.03.2025', 'second reply, action taken'),
        ]);
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 3], $this->counts());

        $this->assertSame(3, DB::table($table)->count());
        $this->assertSame('second reply, action taken', DB::table($table)->where('emis_code', '32320687')->value('response'));
        $this->assertSame(3, $initiative->files()->where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->count());
    }

    #[DataProvider('files')]
    public function test_a_missing_renamed_or_added_heading_saves_nothing(string $initiativeTable, string $table, array $headings, callable $row): void
    {
        $initiative = $this->initiative($initiativeTable);
        $changed = $headings;
        $changed[1] = 'School Code';
        $changed[] = 'Notes';

        $this->upload($initiative, 'Responses.csv', $changed, [[...$row(1, '32320171', '11.03.2025', 'reply'), '']]);

        $result = session('psrpImport');
        $messages = array_column($result['problems'], 'message', 'column');
        $this->assertStringContainsString('headings do not match', $result['failure']);
        $this->assertStringContainsString('is not in', $messages['Column B']);
        $this->assertStringContainsString('is not in', $messages['Column '.chr(65 + count($headings))]);
        $this->assertStringContainsString('is missing', $messages[$headings[1]]);
        $this->assertSame(0, DB::table($table)->count());
        $this->assertSame(0, $initiative->files()->count());
    }

    #[DataProvider('files')]
    public function test_one_bad_row_saves_nothing_and_every_problem_is_listed(string $initiativeTable, string $table, array $headings, callable $row): void
    {
        $initiative = $this->initiative($initiativeTable);

        $this->upload($initiative, 'Responses.csv', $headings, [
            $row(1, '32320171', '11.03.2025', 'fine'),
            $row(2, '3232-ABC', '11.03.2025', 'bad code'),
            $row(3, '32320687', '31.02.2025', 'impossible date'),
            $row(4, '32320688', '01.01.2099', 'future date'),
            $row(5, '32320171', '11.03.2025', 'same school and date as row 2'),
        ]);

        $result = session('psrpImport');
        $this->assertSame('4 rows in this file have problems. Correct the file and upload it again.', $result['failure']);
        $this->assertSame([3, 4, 5, 6], array_column($result['problems'], 'row'));
        $this->assertStringContainsString('digits only', $result['problems'][0]['message']);
        $this->assertStringContainsString('not a date', $result['problems'][1]['message']);
        $this->assertStringContainsString('in the future', $result['problems'][2]['message']);
        $this->assertStringContainsString('already on row 2', $result['problems'][3]['message']);
        $this->assertSame(0, DB::table($table)->count());
        $this->assertSame(0, $initiative->files()->count());
    }

    #[DataProvider('files')]
    public function test_deleting_a_response_file_keeps_its_replies(string $initiativeTable, string $table, array $headings, callable $row): void
    {
        $initiative = $this->initiative($initiativeTable);
        $this->upload($initiative, 'Responses.csv', $headings, [$row(1, '32320171', '11.03.2025', 'reply')]);
        $file = $initiative->files()->firstOrFail();

        $this->actingAs($this->admin)->delete(route('initiatives.files.destroy', [$initiative, $file]))->assertRedirect();

        $this->assertNull(InitiativeFile::find($file->id));
        $this->assertSame(1, DB::table($table)->whereNull('initiative_file_id')->count());
    }

    public function test_pdf_letters_are_still_only_stored(): void
    {
        $initiative = $this->initiative('public_school_reorganization_phase_1');

        $this->actingAs($this->admin)->post(route('initiatives.files.store', $initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent('Letter.pdf', "%PDF-1.4\n%test\n"),
        ])->assertSessionHas('initiativeFileSaved');

        $this->assertSame(1, $initiative->files()->count());
        $this->assertNull(session('psrpImport'));
    }

    private function initiative(string $table): Initiative
    {
        return Initiative::create([
            'department_id' => Department::firstOrFail()->id,
            'table_name' => $table,
            'name' => $table,
            'is_active' => true,
        ]);
    }

    private function upload(Initiative $initiative, string $name, array $headings, array $rows)
    {
        $csv = implode("\n", array_map(
            fn ($values) => implode(',', array_map(fn ($value) => '"'.str_replace('"', '""', (string) $value).'"', $values)),
            [$headings, ...$rows]
        ));

        return $this->actingAs($this->admin)->post(route('initiatives.files.store', $initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent($name, $csv),
        ]);
    }

    private function counts(): array
    {
        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, $result['failure'] ?? '');

        return array_intersect_key($result, array_flip(['added', 'updated', 'unchanged']));
    }
}
