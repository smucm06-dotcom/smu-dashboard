<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DepartmentResponseDocument;
use App\Models\DepartmentResponseImage;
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
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use App\Support\Responses\Forms\ResponseImageFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\Concerns\EvidencePdfs;
use Tests\TestCase;

// A department submits its reply on the PSRP Phase 1 page (Submit response) instead of in the response
// file: the school is picked from the list, the reply is saved as a row of the response file would be
// (added, or updated for the same school and SMU report), evidence PDFs are kept, and every reply can be
// downloaded as the response file with links to its PDFs (and to photos sent before PDFs replaced them), which
// uploads again unchanged.
class DepartmentResponseFormTest extends TestCase
{
    use EvidencePdfs;
    use RefreshDatabase;

    private const TABLE = 'public_school_reorganization_phase_1_responses';

    private Initiative $initiative;

    private User $admin;

    private User $department;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->initiative = $this->initiative('public_school_reorganization_phase_1');
        $this->initiative('public_school_reorganization_phase_2');
        // A page whose department does not reply on the page: Special Education, taken out of
        // config/response_forms.php for these tests (every page with an appending response file now has a form).
        $this->initiative('special_education_institutes');
        config(['response_forms' => array_diff_key(config('response_forms'), ['special_education_institutes' => true])]);
        $this->seed(AccessControlSeeder::class);

        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
        $this->department = User::factory()->create()->assignRole(['department-user', 'sed']);
        $this->department->givePermissionTo('sed.psrp_phase_1');

        $list = InitiativeFile::create([
            'initiative_id' => $this->initiative->id,
            'type' => InitiativeFile::TYPE_DEPARTMENT_LIST,
            'original_name' => 'list.xlsx',
            'stored_path' => 'initiatives/list.xlsx',
        ]);

        foreach ([['34510609', 'GPS Sher Garh', 'Sheikhupura'], ['32220240', 'GPS Gohar Abad', 'Bahawalpur'], ['3632066', 'GGPS Short Code', 'Lahore']] as [$emis, $name, $district]) {
            DB::table('public_school_reorganization_phase_1_schools')->insert([
                'initiative_file_id' => $list->id, 'emis_code' => $emis, 'school_name' => $name, 'district' => $district,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_the_department_sees_the_button_and_a_page_without_a_form_does_not(): void
    {
        $this->actingAs($this->department)->get(route('initiatives.show', $this->initiative))
            ->assertOk()->assertSee('Submit response')->assertDontSee('Responses (Excel)')
            ->assertSee('SMU Audit Report Date')->assertSee('Response of PEF');

        $other = Initiative::where('table_name', 'special_education_institutes')->first();
        $this->actingAs($this->admin)->get(route('initiatives.show', $other))->assertOk()->assertDontSee('Submit response');
        $this->actingAs($this->admin)->get(route('initiatives.responses.schools', [$other, 'q' => '345']))->assertNotFound();
        $this->actingAs($this->admin)->post(route('initiatives.responses.store', $other), $this->fields())->assertNotFound();
    }

    public function test_schools_are_found_by_emis_code_or_name(): void
    {
        $search = fn (string $term) => $this->actingAs($this->department)
            ->getJson(route('initiatives.responses.schools', [$this->initiative, 'q' => $term]))->assertOk()->json();

        $this->assertSame([['e' => '34510609', 'n' => 'GPS Sher Garh', 'd' => 'Sheikhupura']], $search('3451'));
        $this->assertSame(['32220240'], array_column($search('gohar'), 'e'));
        $this->assertSame([], $search('3'));
    }

    public function test_a_submitted_reply_is_added_with_the_schools_details_and_its_pdfs(): void
    {
        $this->submit(['evidence' => [$this->pdf('statement.pdf'), $this->pdf('photos.pdf')]])
            ->assertRedirect()->assertSessionHas('initiativeFileSaved', 'Reply added for GPS Sher Garh, EMIS 34510609, with 2 PDFs. It was added to the end of PSRP Phase 1 department response.xlsx.');

        $reply = DB::table(self::TABLE)->sole();
        $this->assertSame('34510609', $reply->emis_code);
        $this->assertSame('Sheikhupura', $reply->district);
        $this->assertSame('GPS Sher Garh', $reply->school_name);
        $this->assertSame('2026-11-12', substr($reply->audit_report_date, 0, 10));
        $this->assertSame('2026-11-20', substr($reply->responded_at, 0, 10));
        $this->assertSame('Washrooms dirty', $reply->sent_remarks);
        $this->assertSame('Washrooms cleaned and a warning issued.', $reply->response);
        $this->assertSame($this->department->id, (int) $reply->submitted_by);
        $this->assertSame(1, (int) $reply->source_sr);

        // With no response file uploaded yet, one is started with the headings and this reply.
        $file = $this->responseFiles()->sole();
        $this->assertSame([$file->id, 1, InitiativeFile::TYPE_DEPARTMENT_RESPONSE], [(int) $reply->initiative_file_id, $file->row_count, $file->type]);
        $this->assertSame($this->department->id, (int) $file->uploaded_by);

        $documents = DepartmentResponseDocument::orderBy('position')->get();
        $this->assertSame([1, 2], $documents->pluck('position')->all());
        $this->assertSame(['statement.pdf', 'photos.pdf'], $documents->pluck('original_name')->all());
        $this->assertSame([self::TABLE, (int) $reply->id, null], [$documents[0]->response_table, $documents[0]->response_id, $documents[0]->report_key]);
        $this->assertSame(0, DepartmentResponseImage::count());

        // Each PDF is kept exactly as sent.
        $this->assertSame($this->pdfContent('statement.pdf'), Storage::disk('local')->get($documents[0]->stored_path));
        $this->assertStringEndsWith('.pdf', $documents[1]->stored_path);
        $this->assertStringStartsWith(DepartmentResponseDocument::FOLDER.'/'.$this->initiative->id.'/', $documents[1]->stored_path);

        // In the started file, linked in Evidence PDF 1 and 2.
        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $this->assertSame(['Evidence PDF 1', 'Evidence PDF 2', null], [$sheet->getCell('I1')->getValue(), $sheet->getCell('J1')->getValue(), $sheet->getCell('K1')->getValue()]);
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, $documents[0]]), $sheet->getCell('I2')->getHyperlink()->getUrl());
    }

    public function test_submitting_again_for_the_same_report_updates_the_reply_and_adds_pdfs(): void
    {
        $this->submit(['evidence' => [$this->pdf('a.pdf')]]);
        $this->submit(['response_text' => 'Fixed.', 'evidence' => [$this->pdf('b.pdf')]])
            ->assertSessionHas('initiativeFileSaved', 'Reply updated for GPS Sher Garh, EMIS 34510609, with 1 PDF. Its row was updated in PSRP Phase 1 department response.xlsx.');

        $this->assertSame(1, DB::table(self::TABLE)->count());
        $this->assertSame('Fixed.', DB::table(self::TABLE)->value('response'));
        $this->assertSame([1, 2], DepartmentResponseDocument::orderBy('position')->pluck('position')->all());

        // Another report for the same school is a second reply, numbered after the first.
        $this->submit(['audit_report_date' => '2026-11-13']);
        $this->assertSame([1, 2], DB::table(self::TABLE)->orderBy('id')->pluck('source_sr')->map(fn ($sr) => (int) $sr)->all());
        $this->assertSame(2, $this->responseFiles()->sole()->row_count);

        $sheet = IOFactory::load(Storage::disk('local')->path($this->responseFiles()->sole()->stored_path))->getActiveSheet();
        $this->assertSame(['Fixed.', 'Washrooms cleaned and a warning issued.'], [$sheet->getCell('H2')->getValue(), $sheet->getCell('H3')->getValue()]);
        $this->assertSame(['Evidence PDF 1', 'Evidence PDF 2', null], [$sheet->getCell('I1')->getValue(), $sheet->getCell('J1')->getValue(), $sheet->getCell('K1')->getValue()]);
    }

    public function test_a_reply_sent_with_photos_keeps_them_when_a_pdf_is_added(): void
    {
        $this->submit(['evidence' => [$this->pdf('first.pdf')]]);
        $reply = (int) DB::table(self::TABLE)->value('id');
        $photo = $this->oldPhoto($this->initiative->id, self::TABLE, $reply);

        $this->submit(['response_text' => 'Fixed.', 'evidence' => [$this->pdf('second.pdf')]])->assertSessionHas('initiativeFileSaved');

        // The photo is still linked in its Image column and still shown; the PDFs are in theirs.
        $documents = DepartmentResponseDocument::orderBy('position')->pluck('id');
        $sheet = IOFactory::load(Storage::disk('local')->path($this->responseFiles()->sole()->stored_path))->getActiveSheet();
        $this->assertSame(['Evidence PDF 1', 'Image 1', 'Evidence PDF 2'], [$sheet->getCell('I1')->getValue(), $sheet->getCell('J1')->getValue(), $sheet->getCell('K1')->getValue()]);
        $this->assertSame([
            route('initiatives.responses.evidence', [$this->initiative, $documents[0]]),
            route('initiatives.responses.image', [$this->initiative, $photo]),
            route('initiatives.responses.evidence', [$this->initiative, $documents[1]]),
        ], [$sheet->getCell('I2')->getValue(), $sheet->getCell('J2')->getValue(), $sheet->getCell('K2')->getValue()]);
        $this->assertSame(1, DepartmentResponseImage::count());
        $this->assertTrue(Storage::disk('local')->exists($photo->stored_path));

        $school = collect($this->actingAs($this->department)->getJson(route('initiatives.psrp-phase-1.data', $this->initiative))->json('schools'))->firstWhere('e', '34510609');
        $this->assertSame([[$photo->id], $documents->all()], [$school['r']['im'], $school['r']['pd']]);
    }

    public function test_a_reply_uploaded_in_the_response_file_is_updated_not_duplicated(): void
    {
        $this->uploadFile('Responses.csv', implode("\n", [
            'Sr.,EMIS,District,School Name,SMU Audit Report Date,PEF Response Date,Remarks of SMU,Response of PEF',
            '7,34510609,Sheikhupura,GPS Sher Garh,12.11.2026,,Washrooms dirty,',
        ]));
        $this->assertSame(1, DB::table(self::TABLE)->count());

        $this->submit();

        $reply = DB::table(self::TABLE)->sole();
        $this->assertSame(7, (int) $reply->source_sr);
        $this->assertSame('Washrooms cleaned and a warning issued.', $reply->response);
        $this->assertNotNull($reply->initiative_file_id);

        // Its row in the CSV file is filled in, not a second row added.
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", Storage::disk('local')->get($this->responseFiles()->sole()->stored_path)), 'trim')));
        $this->assertCount(2, $lines);
        $this->assertSame(['7', '34510609', 'Sheikhupura', 'GPS Sher Garh', '12-11-2026', '20-11-2026', 'Washrooms dirty', 'Washrooms cleaned and a warning issued.', route('initiatives.responses.evidence', [$this->initiative, DepartmentResponseDocument::sole()])], $lines[1]);
        $this->assertSame('Evidence PDF 1', $lines[0][8]);
        $this->assertSame(1, $this->responseFiles()->sole()->row_count);
    }

    public function test_a_wrong_reply_saves_nothing_and_says_why(): void
    {
        $this->submit([
            'emis_code' => '99999999',
            'responded_at' => '2026-11-01',
        ])->assertSessionHasErrors(['emis_code'], null, 'responseForm');

        $this->submit([
            'audit_report_date' => now('Asia/Karachi')->addDays(2)->toDateString(),
            'response_text' => '',
            'evidence' => [UploadedFile::fake()->image('photo.jpg')],
        ])->assertSessionHasErrors(['audit_report_date', 'response', 'evidence.0'], null, 'responseForm');

        $this->submit(['responded_at' => '2026-11-01'])
            ->assertSessionHasErrorsIn('responseForm', ['responded_at' => 'PEF Response Date can\'t be before SMU Audit Report Date.']);

        $this->submit(['evidence' => []])
            ->assertSessionHasErrorsIn('responseForm', ['evidence' => 'Attach at least one PDF as evidence.']);

        // A photo renamed to .pdf is not a PDF.
        $jpeg = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($jpeg);
        $this->submit(['evidence' => [UploadedFile::fake()->createWithContent('scan.pdf', (string) ob_get_clean())]])
            ->assertSessionHasErrorsIn('responseForm', ['evidence.0' => 'Evidence must be PDF files.']);

        // More than 10 MB.
        $this->submit(['evidence' => [UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')]])
            ->assertSessionHasErrors(['evidence.0'], null, 'responseForm');

        $this->submit(['response_text' => '=Done'])
            ->assertSessionHasErrorsIn('responseForm', ['response' => 'Response of PEF can\'t start with "=".']);

        $this->submit(['evidence' => array_map(fn ($i) => $this->pdf("p{$i}.pdf"), range(1, 6))])
            ->assertSessionHasErrorsIn('responseForm', ['evidence' => 'Attach at most 5 PDFs.']);

        $this->assertSame(0, DB::table(self::TABLE)->count());
        $this->assertSame(0, DepartmentResponseDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles(DepartmentResponseDocument::FOLDER));
    }

    public function test_the_window_gets_its_problems_back_without_the_page_reloading(): void
    {
        // The form sends in the background: problems come back for the window to show, nothing is saved.
        $this->actingAs($this->department)
            ->postJson(route('initiatives.responses.store', $this->initiative), $this->fields(['evidence' => [], 'responded_at' => '2026-11-01']))
            ->assertStatus(422)
            ->assertJsonPath('errors.evidence.0', 'Attach at least one PDF as evidence.')
            ->assertJsonPath('errors.responded_at.0', "PEF Response Date can't be before SMU Audit Report Date.");
        $this->assertSame(0, DB::table(self::TABLE)->count());

        // A saved reply sends the page to reload, where the saved message waits.
        $this->actingAs($this->department)
            ->postJson(route('initiatives.responses.store', $this->initiative), $this->fields())
            ->assertOk()
            ->assertJsonPath('redirect', route('initiatives.show', $this->initiative).'#initiative-files')
            ->assertSessionHas('initiativeFileSaved', 'Reply added for GPS Sher Garh, EMIS 34510609, with 1 PDF. It was added to the end of PSRP Phase 1 department response.xlsx.');
        $this->assertSame(1, DB::table(self::TABLE)->count());

        // A save that fails comes back the same way.
        Storage::disk('local')->delete($this->responseFiles()->sole()->stored_path);
        $this->actingAs($this->department)
            ->postJson(route('initiatives.responses.store', $this->initiative), $this->fields(['emis_code' => '32220240']))
            ->assertStatus(422)
            ->assertJsonPath('errors.form.0', 'The reply could not be saved, so nothing was changed. Please try again.');
    }

    public function test_a_reply_cannot_go_past_five_pdfs(): void
    {
        $this->submit(['evidence' => array_map(fn ($i) => $this->pdf("p{$i}.pdf"), range(1, 4))]);

        $this->submit(['evidence' => [$this->pdf('x.pdf'), $this->pdf('y.pdf')]])
            ->assertSessionHasErrorsIn('responseForm', ['evidence' => 'This reply already has 4 PDFs. A reply can have at most 5, so attach at most 1 more.']);

        $this->assertSame(4, DepartmentResponseDocument::count());

        // Photos sent before PDFs replaced them don't count.
        $this->oldPhoto($this->initiative->id, self::TABLE, (int) DB::table(self::TABLE)->value('id'), null, 1);
        $this->submit(['evidence' => [$this->pdf('x.pdf')]])->assertSessionHas('initiativeFileSaved');
        $this->assertSame(5, DepartmentResponseDocument::count());
    }

    public function test_only_users_who_can_open_the_initiative_submit_or_see_evidence(): void
    {
        $this->submit(['evidence' => [$this->pdf('a.pdf')]]);
        $document = DepartmentResponseDocument::sole();
        $image = $this->oldPhoto($this->initiative->id, self::TABLE, (int) DB::table(self::TABLE)->value('id'));

        $outsider = User::factory()->create()->assignRole(['department-user', 'sed']);
        $outsider->givePermissionTo('sed.psrp_phase_2');

        $this->actingAs($outsider)->post(route('initiatives.responses.store', $this->initiative), $this->fields())->assertForbidden();
        $this->actingAs($outsider)->get(route('initiatives.responses.schools', [$this->initiative, 'q' => '345']))->assertForbidden();
        $this->actingAs($outsider)->get(route('initiatives.responses.image', [$this->initiative, $image]))->assertForbidden();
        $this->actingAs($outsider)->get(route('initiatives.responses.evidence', [$this->initiative, $document]))->assertForbidden();

        $this->actingAs($this->department)->get(route('initiatives.responses.image', [$this->initiative, $image]))->assertOk();
        $this->actingAs($this->admin)->get(route('initiatives.responses.image', [$this->initiative, $image]))->assertOk();

        // The PDF opens in the browser, as it was sent.
        $opened = $this->actingAs($this->department)->get(route('initiatives.responses.evidence', [$this->initiative, $document]))->assertOk();
        $this->assertSame('application/pdf', $opened->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $opened->headers->get('Content-Disposition'));
        $this->assertSame($this->pdfContent('a.pdf'), $opened->streamedContent());
        $this->actingAs($this->admin)->get(route('initiatives.responses.evidence', [$this->initiative, $document]))->assertOk();

        // A photo or PDF is only reached through its own initiative.
        $phase2 = Initiative::where('table_name', 'public_school_reorganization_phase_2')->first();
        $this->actingAs($this->admin)->get(route('initiatives.responses.image', [$phase2, $image]))->assertNotFound();
        $this->actingAs($this->admin)->get(route('initiatives.responses.evidence', [$phase2, $document]))->assertNotFound();

        // An admin can submit too.
        $this->actingAs($this->admin)->post(route('initiatives.responses.store', $this->initiative), $this->fields(['emis_code' => '32220240']))
            ->assertSessionHas('initiativeFileSaved');
        $this->assertSame(2, DB::table(self::TABLE)->count());
    }

    public function test_the_page_shows_the_replys_pdfs_and_earlier_photos(): void
    {
        $this->submit(['evidence' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')]]);
        $this->oldPhoto($this->initiative->id, self::TABLE, (int) DB::table(self::TABLE)->value('id'), null, 1);
        $this->oldPhoto($this->initiative->id, self::TABLE, (int) DB::table(self::TABLE)->value('id'), null, 2);

        $schools = $this->actingAs($this->department)->getJson(route('initiatives.psrp-phase-1.data', $this->initiative))->assertOk()->json('schools');
        $school = collect($schools)->firstWhere('e', '34510609');

        $this->assertSame(DepartmentResponseImage::orderBy('position')->pluck('id')->all(), $school['r']['im']);
        $this->assertSame(DepartmentResponseDocument::orderBy('position')->pluck('id')->all(), $school['r']['pd']);
    }

    public function test_a_new_reply_is_added_to_the_end_of_the_latest_response_file_with_its_pdfs(): void
    {
        $this->uploadFile('Old responses.csv', implode("\n", [
            'Sr.,EMIS,District,School Name,SMU Audit Report Date,PEF Response Date,Remarks of SMU,Response of PEF',
            '1,3632066,Lahore,GGPS Short Code,01.02.2025,05.02.2025,Old,Old reply',
        ]));
        $old = $this->responseFiles()->sole();
        $oldContent = Storage::disk('local')->get($old->stored_path);

        $this->uploadFile('Dept Responses PSRP 1.xlsx', $this->excelFile([
            [1, 32220240, 'Bahawalpur', 'GPS Gohar Abad', '2025-03-03', '2025-03-10', 'Classrooms dirty', 'Cleaned'],
        ]));
        $file = $this->responseFiles()->latest('id')->first();

        $this->submit(['evidence' => [$this->pdf('a.pdf'), $this->pdf('b.pdf')]])
            ->assertSessionHas('initiativeFileSaved', 'Reply added for GPS Sher Garh, EMIS 34510609, with 2 PDFs. It was added to the end of Dept Responses PSRP 1.xlsx.');
        $documents = DepartmentResponseDocument::orderBy('position')->pluck('id');

        // Written into the latest file only: no new file, the older one untouched, the count one higher.
        $this->assertSame(2, $this->responseFiles()->count());
        $this->assertSame($oldContent, Storage::disk('local')->get($old->stored_path));
        $this->assertSame(2, $file->refresh()->row_count);
        $this->assertSame($file->id, (int) DB::table(self::TABLE)->where('emis_code', '34510609')->value('initiative_file_id'));

        $sheet = IOFactory::load(Storage::disk('local')->path($file->stored_path))->getActiveSheet();
        $this->assertSame(['Evidence PDF 1', 'Evidence PDF 2'], [$sheet->getCell('I1')->getValue(), $sheet->getCell('J1')->getValue()]);
        $this->assertSame([2, 34510609, 'Sheikhupura', 'GPS Sher Garh'], array_map(
            fn ($column) => $sheet->getCell($column.'3')->getValue(), ['A', 'B', 'C', 'D']
        ));
        $this->assertSame('2026-11-12', ExcelDate::excelToDateTimeObject($sheet->getCell('E3')->getValue())->format('Y-m-d'));
        $this->assertSame('dd-mmm-yyyy', $sheet->getStyle('E3')->getNumberFormat()->getFormatCode());
        $this->assertSame('Times New Roman', $sheet->getStyle('H3')->getFont()->getName());
        $this->assertSame('Washrooms cleaned and a warning issued.', $sheet->getCell('H3')->getValue());
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, $documents[0]]), $sheet->getCell('I3')->getValue());
        $this->assertSame(route('initiatives.responses.evidence', [$this->initiative, $documents[1]]), $sheet->getCell('J3')->getHyperlink()->getUrl());
        $this->assertNull($sheet->getCell('A4')->getValue());

        // The department's next upload can start from this file: uploaded as it is, nothing changes.
        $path = tempnam(sys_get_temp_dir(), 'resp');
        file_put_contents($path, Storage::disk('local')->get($file->stored_path));
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => new UploadedFile($path, 'Dept Responses PSRP 1.xlsx', null, null, true),
        ]);
        $result = session('psrpImport');
        $this->assertArrayNotHasKey('failure', $result, json_encode($result));
        $this->assertSame(['added' => 0, 'updated' => 0, 'unchanged' => 2], array_intersect_key($result, array_flip(['added', 'updated', 'unchanged'])));
        @unlink($path);
    }

    public function test_nothing_is_saved_when_the_response_file_cannot_be_written(): void
    {
        $this->uploadFile('Responses.csv', implode("\n", [
            'Sr.,EMIS,District,School Name,SMU Audit Report Date,PEF Response Date,Remarks of SMU,Response of PEF',
            '7,34510609,Sheikhupura,GPS Sher Garh,12.11.2026,,Washrooms dirty,',
        ]));
        Storage::disk('local')->delete($this->responseFiles()->sole()->stored_path);

        $this->submit(['evidence' => [$this->pdf('a.pdf')]])
            ->assertSessionHasErrorsIn('responseForm', ['form' => 'The reply could not be saved, so nothing was changed. Please try again.']);

        $this->assertSame('', DB::table(self::TABLE)->value('response'));
        $this->assertSame(0, DepartmentResponseDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles(DepartmentResponseDocument::FOLDER));
    }

    public function test_image_columns_are_still_refused_where_the_page_takes_no_replies(): void
    {
        $other = Initiative::where('table_name', 'special_education_institutes')->first();

        $this->actingAs($this->admin)->post(route('initiatives.files.store', $other), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent('r.csv', implode("\n", [
                'Sr.No.,District,Institute Name,Overall Key Issues,Department Response,SMU Report Date,Department Response Date,Image 1',
                '1,Attock,Special Education Centre Attock,issue,reply,11.03.2025,12.03.2025,x',
            ])),
        ]);

        $this->assertStringContainsString('headings do not match', session('psrpImport')['failure'] ?? '');
    }

    public function test_a_sideways_phone_photo_is_turned_upright(): void
    {
        // A 40 × 20 JPEG whose EXIF note says it must be turned a quarter clockwise (Orientation 6).
        $image = imagecreatetruecolor(40, 20);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01".pack('nnNnn', 0x0112, 3, 1, 6, 0)."\0\0\0\0";
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        // Photos are no longer attached on the form (evidence is PDFs now), but the photo keeper is unchanged.
        $path = ResponseImageFile::store(UploadedFile::fake()->createWithContent('phone.jpg', $jpeg), DepartmentResponseImage::FOLDER.'/'.$this->initiative->id);

        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([20, 40], [$width, $height]);
    }

    private function submit(array $changes = [])
    {
        return $this->actingAs($this->department)->post(route('initiatives.responses.store', $this->initiative), $this->fields($changes));
    }

    private function fields(array $changes = []): array
    {
        $fields = [
            'emis_code' => '34510609',
            'audit_report_date' => '2026-11-12',
            'responded_at' => '2026-11-20',
            'sent_remarks' => 'Washrooms dirty',
            'response' => 'Washrooms cleaned and a warning issued.',
            // An evidence PDF is needed every time.
            'evidence' => [$this->pdf()],
        ];

        if (array_key_exists('response_text', $changes)) {
            $changes['response'] = $changes['response_text'];
            unset($changes['response_text']);
        }

        return array_merge($fields, $changes);
    }

    private function uploadFile(string $name, string $csv): void
    {
        $this->actingAs($this->admin)->post(route('initiatives.files.store', $this->initiative), [
            'type' => InitiativeFile::TYPE_DEPARTMENT_RESPONSE,
            'file' => UploadedFile::fake()->createWithContent($name, $csv),
        ]);

        $this->assertArrayNotHasKey('failure', session('psrpImport'), json_encode(session('psrpImport')));
    }

    private function responseFiles()
    {
        return InitiativeFile::query()->where('type', InitiativeFile::TYPE_DEPARTMENT_RESPONSE);
    }

    // A response file as the department keeps it: bold headings, Times New Roman rows, real dates.
    private function excelFile(array $rows): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray(['Sr.', 'EMIS', 'District', 'School Name', 'SMU Audit Report Date', 'PEF Response Date', 'Remarks of SMU', 'Response of PEF']);
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);

        foreach ($rows as $index => $values) {
            $row = $index + 2;
            $values[4] = ExcelDate::PHPToExcel(new \DateTime($values[4]));
            $values[5] = ExcelDate::PHPToExcel(new \DateTime($values[5]));
            $sheet->fromArray($values, null, 'A'.$row);
            $sheet->getStyle("A{$row}:H{$row}")->getFont()->setName('Times New Roman');
            $sheet->getStyle("E{$row}:F{$row}")->getNumberFormat()->setFormatCode('dd-mmm-yyyy');
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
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
}
