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
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Upload report takes many PDFs at once: the page sends them one by one in the background (x-initiative-files),
// and each is answered with JSON instead of a new page. The other uploads, and a report sent the old way, are
// unchanged.
class ReportMultiUploadTest extends TestCase
{
    use RefreshDatabase;

    private Initiative $phaseOne;

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $school = Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->phaseOne = Initiative::create([
            'department_id' => $school->id,
            'table_name' => 'public_school_reorganization_phase_1',
            'name' => 'Public Schools Re-Organization Program (PSRP) – Phase I',
            'is_active' => true,
        ]);

        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->viewer = User::factory()->create()->assignRole(['smu-user', 'sed']);
        $this->viewer->givePermissionTo('sed.psrp_phase_1');
    }

    private function sendReport(User $user, string $name, string $content = "%PDF-1.4\n%test\n", string $type = InitiativeFile::TYPE_OUR_REPORT)
    {
        return $this->actingAs($user)->postJson(route('initiatives.files.store', $this->phaseOne), [
            'type' => $type,
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    public function test_several_reports_sent_one_by_one_are_each_saved_and_answered(): void
    {
        foreach (['April report.pdf', 'May report.pdf', 'June report.pdf'] as $name) {
            $this->sendReport($this->admin, $name, "%PDF-1.4\n%".$name."\n")
                ->assertCreated()
                ->assertJsonPath('file.name', $name)
                ->assertJsonPath('message', $name.' saved as a report.');
        }

        $files = InitiativeFile::where('initiative_id', $this->phaseOne->id)->where('type', InitiativeFile::TYPE_OUR_REPORT)->get();

        $this->assertCount(3, $files);
        $files->each(fn (InitiativeFile $file) => $this->assertTrue(Storage::disk('local')->exists($file->stored_path)));
    }

    public function test_the_answer_links_to_the_saved_file(): void
    {
        $response = $this->sendReport($this->viewer, 'field-report.pdf')->assertCreated();
        $file = InitiativeFile::findOrFail($response->json('file.id'));

        $this->assertSame($this->viewer->id, $file->uploaded_by);
        $this->assertSame(route('initiatives.files.download', [$this->phaseOne, $file]), $response->json('file.downloadUrl'));

        $this->actingAs($this->viewer)->get($response->json('file.downloadUrl'))->assertOk();
    }

    public function test_a_file_that_is_not_a_pdf_is_refused_with_its_reason_and_nothing_is_saved(): void
    {
        $this->sendReport($this->admin, 'fake.pdf', 'not a pdf')
            ->assertStatus(422)
            ->assertExactJson(['message' => 'This file is not a valid PDF.']);

        $this->sendReport($this->admin, 'notes.docx', 'text')
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Only PDF files can be uploaded here.']);

        $this->assertSame(0, InitiativeFile::count());
    }

    public function test_access_rules_are_unchanged_for_files_sent_in_the_background(): void
    {
        // A department user may add reports, but not a department response.
        $this->sendReport($this->viewer, 'letter.pdf', type: InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->assertForbidden();

        $this->assertSame(0, InitiativeFile::count());
    }

    public function test_a_report_sent_the_usual_way_still_returns_to_the_page(): void
    {
        $this->actingAs($this->admin)
            ->post(route('initiatives.files.store', $this->phaseOne), [
                'type' => InitiativeFile::TYPE_OUR_REPORT,
                'file' => UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n"),
            ])
            ->assertRedirect(route('initiatives.show', $this->phaseOne).'#initiative-files')
            ->assertSessionHas('initiativeFileSaved', 'report.pdf saved as a report.');
    }

    public function test_a_report_already_on_the_page_is_not_saved_again(): void
    {
        $this->sendReport($this->admin, 'April report.pdf', "%PDF-1.4\n%april\n")->assertCreated();

        $this->sendReport($this->viewer, 'April report.pdf', "%PDF-1.4\n%april\n")
            ->assertStatus(409)
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('message', 'Already uploaded on '.now()->timezone('Asia/Karachi')->format('j M Y').' as "April report.pdf", so it was not saved again.');

        $this->assertSame(1, InitiativeFile::count());
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_a_renamed_copy_is_found_by_its_contents(): void
    {
        $this->sendReport($this->admin, 'April report.pdf', "%PDF-1.4\n%april\n")->assertCreated();

        $this->sendReport($this->admin, 'Copy of April report (1).pdf', "%PDF-1.4\n%april\n")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Already uploaded on '.now()->timezone('Asia/Karachi')->format('j M Y').' as "April report.pdf", so it was not saved again.');

        $this->assertSame(1, InitiativeFile::count());
    }

    public function test_a_different_report_is_saved_even_with_the_same_name_or_size(): void
    {
        $this->sendReport($this->admin, 'Report.pdf', "%PDF-1.4\n%april\n")->assertCreated();

        // The same name, and the same size too, but other contents.
        $this->sendReport($this->admin, 'Report.pdf', "%PDF-1.4\n%march\n")->assertCreated();

        $this->assertSame(2, InitiativeFile::count());
    }

    public function test_the_same_report_can_be_added_to_another_initiative(): void
    {
        $phaseTwo = Initiative::create([
            'department_id' => $this->phaseOne->department_id,
            'table_name' => 'public_school_reorganization_phase_2',
            'name' => 'Public Schools Re-Organization Program (PSRP) – Phase II',
            'is_active' => true,
        ]);

        $this->sendReport($this->admin, 'Joint report.pdf', "%PDF-1.4\n%joint\n")->assertCreated();

        $this->actingAs($this->admin)
            ->postJson(route('initiatives.files.store', $phaseTwo), [
                'type' => InitiativeFile::TYPE_OUR_REPORT,
                'file' => UploadedFile::fake()->createWithContent('Joint report.pdf', "%PDF-1.4\n%joint\n"),
            ])
            ->assertCreated();

        $this->assertSame(1, $phaseTwo->files()->count());
    }

    public function test_a_copy_sent_the_usual_way_returns_to_the_page_with_the_reason(): void
    {
        $this->sendReport($this->admin, 'April report.pdf', "%PDF-1.4\n%april\n")->assertCreated();

        $this->actingAs($this->admin)
            ->post(route('initiatives.files.store', $this->phaseOne), [
                'type' => InitiativeFile::TYPE_OUR_REPORT,
                'file' => UploadedFile::fake()->createWithContent('April report.pdf', "%PDF-1.4\n%april\n"),
            ])
            ->assertRedirect(route('initiatives.show', $this->phaseOne).'#initiative-files')
            ->assertSessionHas('initiativeFileError.type', InitiativeFile::TYPE_OUR_REPORT);

        $this->assertSame(1, InitiativeFile::count());
    }

    public function test_department_response_letters_are_not_checked_for_copies(): void
    {
        foreach ([1, 2] as $time) {
            $this->actingAs($this->admin)
                ->post(route('initiatives.files.store', $this->phaseOne), [
                    'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
                    'file' => UploadedFile::fake()->createWithContent('Letter.pdf', "%PDF-1.4\n%letter\n"),
                ])
                ->assertSessionHas('initiativeFileSaved');
        }

        $this->assertSame(2, InitiativeFile::where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE)->count());
    }

    public function test_only_the_report_window_takes_many_files(): void
    {
        $page = $this->actingAs($this->admin)->get(route('initiatives.show', $this->phaseOne))->assertOk()->getContent();

        $this->assertSame(1, substr_count($page, 'data-multi-one="report"'));
        $this->assertSame(1, substr_count($page, 'class="ifile-drop"'));
        $this->assertStringContainsString('name="type" value="'.InitiativeFile::TYPE_OUR_REPORT.'"', $page);

        // The other three keep their single file box and Upload button.
        $this->assertSame(3, substr_count($page, 'class="ifile-file-input"'));
    }
}
