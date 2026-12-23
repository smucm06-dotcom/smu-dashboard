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
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\EvidencePdfs;
use Tests\TestCase;

// Users who are not admins are SMU users (SMU staff) or department users (the department's own staff), each
// opening only the initiatives given to them (see InitiativePolicy):
// - an SMU user uploads and downloads reports and downloads every other file, and doesn't submit replies;
// - a department user submits replies, downloads the reports and, of the department responses, only the latest
//   file and PDF letters, and doesn't see the visit files or the department list.
class UserTypesAccessTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private Initiative $initiative;

    private User $admin;

    private User $smu;

    private User $department;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $sed = Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->initiative = Initiative::create([
            'department_id' => $sed->id,
            'table_name' => 'public_school_reorganization_phase_1',
            'name' => 'PSRP Phase 1',
            'is_active' => true,
        ]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->smu = User::factory()->create()->assignRole([Role::SMU_USER, 'sed']);
        $this->smu->givePermissionTo('sed.psrp_phase_1');
        $this->department = User::factory()->create()->assignRole([Role::DEPARTMENT_USER, 'sed']);
        $this->department->givePermissionTo('sed.psrp_phase_1');

        DB::table('public_school_reorganization_phase_1_schools')->insert([
            'initiative_file_id' => $this->file(InitiativeFile::TYPE_DEPARTMENT_LIST, 'list.xlsx')->id,
            'emis_code' => '34510609', 'school_name' => 'GPS Sher Garh', 'district' => 'Sheikhupura',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->files = [
            'visits' => $this->file(InitiativeFile::TYPE_OUR_VISITS, 'visits.csv'),
            'report' => $this->file(InitiativeFile::TYPE_OUR_REPORT, 'SMU report.pdf'),
            'older' => $this->file(InitiativeFile::TYPE_DEPARTMENT_RESPONSE, 'Responses October.xlsx'),
            'latest' => $this->file(InitiativeFile::TYPE_DEPARTMENT_RESPONSE, 'Responses November.xlsx'),
            // A PDF letter uploaded after the latest sheet is not a sheet.
            'letter' => $this->file(InitiativeFile::TYPE_DEPARTMENT_RESPONSE, 'Letter.pdf'),
        ];
        $this->files['list'] = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_LIST)->sole();
    }

    public function test_an_smu_user_uploads_reports_downloads_every_file_and_does_not_submit_replies(): void
    {
        $page = $this->actingAs($this->smu)->get(route('initiatives.show', $this->initiative))->assertOk()->getContent();

        foreach ([InitiativeFile::TYPE_OUR_VISITS, InitiativeFile::TYPE_DEPARTMENT_LIST, InitiativeFile::TYPE_OUR_REPORT, InitiativeFile::TYPE_DEPARTMENT_RESPONSE] as $type) {
            $this->assertStringContainsString('data-file-dialog="initiativeFileDialog-'.$type.'"', $page);
        }
        $this->assertStringNotContainsString('data-file-dialog="responseFormDialog"', $page);
        $this->assertSame(1, substr_count($page, 'class="ifile-form"'), 'Only the report upload form.');

        foreach ($this->files as $file) {
            $this->actingAs($this->smu)->get($this->download($file))->assertOk();
        }

        $this->actingAs($this->smu)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_OUR_REPORT,
            'file' => UploadedFile::fake()->createWithContent('Another report.pdf', '%PDF-1.4
%test
'),
        ])->assertRedirect();
        $this->assertSame(2, InitiativeFile::where('type', InitiativeFile::TYPE_OUR_REPORT)->count());

        $this->actingAs($this->smu)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->create('Letter 2.pdf', 20, 'application/pdf'),
        ])->assertForbidden();
        $this->actingAs($this->smu)->delete(route('initiatives.files.destroy', [$this->initiative, $this->files['report']]))->assertForbidden();
        $this->actingAs($this->smu)->post(route('initiatives.responses.store', $this->initiative), $this->reply())->assertForbidden();
    }

    public function test_a_department_user_submits_replies_and_downloads_only_reports_and_the_latest_response(): void
    {
        $page = $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))->assertOk()->getContent();

        $this->assertStringContainsString('data-file-dialog="responseFormDialog"', $page);
        $this->assertStringContainsString('data-file-dialog="initiativeFileDialog-'.InitiativeFile::TYPE_OUR_REPORT.'"', $page);
        $this->assertStringContainsString('data-file-dialog="initiativeFileDialog-'.InitiativeFile::TYPE_DEPARTMENT_RESPONSE.'"', $page);
        $this->assertStringNotContainsString('data-file-dialog="initiativeFileDialog-'.InitiativeFile::TYPE_OUR_VISITS.'"', $page);
        $this->assertStringNotContainsString('data-file-dialog="initiativeFileDialog-'.InitiativeFile::TYPE_DEPARTMENT_LIST.'"', $page);
        $this->assertSame(0, substr_count($page, 'class="ifile-form"'), 'Nothing to upload.');
        $this->assertStringContainsString('Responses November.xlsx', $page);
        $this->assertStringContainsString('Letter.pdf', $page);
        $this->assertStringNotContainsString('Responses October.xlsx', $page);

        foreach (['report', 'latest', 'letter'] as $allowed) {
            $this->actingAs($this->department)->get($this->download($this->files[$allowed]))->assertOk();
        }

        foreach (['visits', 'list', 'older'] as $refused) {
            $this->actingAs($this->department)->get($this->download($this->files[$refused]))->assertForbidden();
        }

        $this->actingAs($this->department)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_OUR_REPORT,
            'file' => UploadedFile::fake()->create('Report.pdf', 20, 'application/pdf'),
        ])->assertForbidden();
        $this->actingAs($this->department)->delete(route('initiatives.files.destroy', [$this->initiative, $this->files['latest']]))->assertForbidden();
    }

    public function test_a_reply_goes_into_the_latest_sheet_even_with_a_pdf_letter_uploaded_after_it(): void
    {
        // The two sheets above are stand-ins; start again from none, then add a letter after the first reply.
        InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->delete();

        $this->actingAs($this->department)->post(route('initiatives.responses.store', $this->initiative), $this->reply())
            ->assertSessionHas('initiativeFileSaved');
        $sheet = InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->sole();
        $this->file(InitiativeFile::TYPE_DEPARTMENT_RESPONSE, 'Letter.pdf');

        $this->actingAs($this->department)->post(route('initiatives.responses.store', $this->initiative), $this->reply(['response' => 'Second reply.']))
            ->assertSessionHas('initiativeFileSaved');

        $this->assertSame(2, InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->count());
        $this->assertStringContainsString('Second reply.', (string) json_encode(IOFactory::load(Storage::disk('local')->path($sheet->refresh()->stored_path))->getActiveSheet()->toArray()));
    }

    public function test_an_admin_still_does_everything(): void
    {
        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->initiative))->assertOk()->getContent();

        $this->assertStringContainsString('data-file-dialog="responseFormDialog"', $page);
        $this->assertSame(4, substr_count($page, 'class="ifile-form"'));

        foreach ($this->files as $file) {
            $this->actingAs($this->admin)->get($this->download($file))->assertOk();
        }
    }

    public function test_the_users_screen_adds_department_users_and_shows_the_type(): void
    {
        $permission = $this->initiative->permission->id;

        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Department Officer', 'email' => 'officer@example.test',
            'password' => 'Secret1234', 'password_confirmation' => 'Secret1234',
            'access' => 'department', 'departments' => ['sed'], 'permissions' => [$permission],
        ])->assertRedirect(route('users.index'));

        $officer = User::where('email', 'officer@example.test')->sole();
        $this->assertSame(['department-user', 'sed'], $officer->getRoleNames()->sort()->values()->all());
        $this->assertTrue($officer->isDepartmentUser());
        $this->assertTrue($officer->can('submitResponse', $this->initiative));
        $this->assertFalse($officer->can('uploadReport', $this->initiative));

        // A department user needs a department, as an SMU user does.
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'No Department', 'email' => 'none@example.test',
            'password' => 'Secret1234', 'password_confirmation' => 'Secret1234', 'access' => 'department',
        ])->assertSessionHasErrors('departments');

        // Changing the type keeps the departments and initiatives.
        $this->actingAs($this->admin)->put(route('users.update', $officer), [
            'name' => 'Department Officer', 'email' => 'officer@example.test',
            'access' => 'smu', 'departments' => ['sed'], 'permissions' => [$permission],
        ])->assertRedirect(route('users.index'));
        $this->assertSame(['sed', 'smu-user'], $officer->fresh()->getRoleNames()->sort()->values()->all());

        $list = $this->actingAs($this->admin)->get(route('users.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Department user', $list);
        $this->assertStringContainsString('SMU user', $list);
        $this->assertStringContainsString('um-badge--dept-user', $list);

        $form = $this->actingAs($this->admin)->get(route('users.edit', $this->department))->assertOk()->getContent();
        $this->assertStringContainsString('name="access" value="department" checked', $form);
        // The two user types are not offered as departments.
        $this->assertStringNotContainsString('name="departments[]" value="smu-user"', $form);
        $this->assertStringNotContainsString('name="departments[]" value="department-user"', $form);
    }

    public function test_users_given_departments_before_the_user_types_become_smu_users(): void
    {
        $legacy = User::factory()->create()->assignRole('sed');
        $migration = require database_path('migrations/2026_12_11_100000_add_smu_and_department_user_roles.php');

        $migration->up();

        $this->assertSame(['sed', 'smu-user'], $legacy->fresh()->getRoleNames()->sort()->values()->all());
        $this->assertFalse($this->admin->fresh()->isSmuUser());
        $this->assertSame([Role::DEPARTMENT_USER, 'sed'], $this->department->fresh()->getRoleNames()->all());
    }

    private function file(string $type, string $name): InitiativeFile
    {
        $path = 'initiatives/'.$this->initiative->id.'/'.$type.'/'.uniqid().'.'.pathinfo($name, PATHINFO_EXTENSION);
        Storage::disk('local')->put($path, 'content');

        return InitiativeFile::create([
            'initiative_id' => $this->initiative->id,
            'type' => $type,
            'original_name' => $name,
            'stored_path' => $path,
        ]);
    }

    private function download(InitiativeFile $file): string
    {
        return route('initiatives.files.download', [$this->initiative, $file]);
    }

    private function reply(array $changes = []): array
    {
        return array_merge([
            'emis_code' => '34510609',
            'audit_report_date' => '2026-11-12',
            'responded_at' => '2026-11-20',
            'sent_remarks' => 'Washrooms dirty',
            'response' => 'Washrooms cleaned.',
            'evidence' => [$this->pdf()],
        ], $changes);
    }
}
