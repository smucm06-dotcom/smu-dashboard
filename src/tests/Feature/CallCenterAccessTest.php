<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Initiative;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Database\Seeders\CallCenterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Giving a user a call center campaign: it is an initiative of its department, ticked in the user form like any
// other, marked "Call center" there, and a user given only campaigns starts on the Call Center menu.
class CallCenterAccessTest extends TestCase
{
    use RefreshDatabase;

    private Department $school;

    private Department $industries;

    private Initiative $phaseOne;

    private Initiative $campaign;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = Department::create(['code' => 'SED', 'name' => 'School Education']);
        $this->industries = Department::create(['code' => 'IND', 'name' => 'Industries, Commerce & Investment']);
        Department::create(['code' => 'HED', 'name' => 'Higher Education']);
        Department::create(['code' => 'SHCME', 'name' => 'Specialized Healthcare & Medical Education']);
        Department::create(['code' => 'BOR', 'name' => 'Punjab Board of Revenue']);
        Department::create(['code' => 'HUDPHE', 'name' => 'Housing Urban Development & Public Health Engineering']);

        $this->phaseOne = Initiative::create([
            'department_id' => $this->school->id,
            'table_name' => 'public_school_reorganization_phase_1',
            'name' => 'Public Schools Re-Organization Program (PSRP) – Phase I',
            'is_active' => true,
        ]);

        $this->seed(CallCenterSeeder::class);
        $this->seed(AccessControlSeeder::class);

        $this->campaign = Initiative::where('table_name', 'ind_asaan_karobar_card')->firstOrFail();
        $this->admin = User::factory()->create()->assignRole(Role::ADMIN);
    }

    private function campaignUser(): User
    {
        $user = User::factory()->create()->assignRole(['smu-user', 'ind']);
        $user->givePermissionTo($this->campaign->permission);

        return $user;
    }

    public function test_the_form_marks_each_campaign_as_call_center(): void
    {
        $page = $this->actingAs($this->admin)->get(route('users.create'))->assertOk()->getContent();

        // The five campaigns, and not the field-visit initiative (each check stays inside one option).
        $this->assertSame(5, substr_count($page, 'um-badge um-badge--call'));
        $this->assertMatchesRegularExpression('/Asaan Karobar Card<\/strong>(?:(?!<\/label>).)*um-badge--call/s', $page);
        $this->assertDoesNotMatchRegularExpression('/PSRP Phase 1<\/strong>(?:(?!<\/label>).)*um-badge--call/s', $page);
    }

    public function test_ticking_a_campaign_in_the_form_opens_it_for_the_user(): void
    {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Sara Ahmed',
            'email' => 'sara@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'access' => 'smu',
            'departments' => ['ind'],
            'permissions' => [$this->campaign->permission->id],
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'sara@example.test')->firstOrFail();
        $user->update(['must_change_password' => false]);

        $this->actingAs($user)->get(route('initiatives.show', $this->campaign))->assertOk();
    }

    public function test_a_user_given_only_campaigns_starts_on_the_call_center(): void
    {
        $user = $this->campaignUser();

        $this->actingAs($user)->get(route('departments.index'))->assertRedirect(route('call-center.index'));

        // One campaign: the Call Center menu opens it, and the sidebar has no Departments link.
        $this->actingAs($user)->get(route('call-center.index'))->assertRedirect(route('initiatives.show', $this->campaign));
        $this->actingAs($user)->get(route('initiatives.show', $this->campaign))
            ->assertOk()
            ->assertSee(route('call-center.index'), false)
            ->assertDontSee('href="'.route('departments.index').'"', false);
    }

    public function test_a_user_with_both_kinds_keeps_the_departments_menu(): void
    {
        $user = $this->campaignUser()->assignRole(['smu-user', 'sed']);
        $user->givePermissionTo($this->phaseOne->permission);

        $this->actingAs($user)->get(route('departments.index'))
            ->assertOk()
            ->assertSee('href="'.route('departments.index').'"', false)
            ->assertSee(route('call-center.index'), false);

        // The department that has only their campaign points them to the Call Center menu.
        $this->actingAs($user)->get(route('departments.show', $this->industries))
            ->assertOk()
            ->assertSee('open from the Call Center menu')
            ->assertDontSee('No initiatives have been given to your account yet');
    }

    public function test_a_user_with_nothing_is_still_told_so(): void
    {
        $user = User::factory()->create()->assignRole(['smu-user', 'ind']);

        $this->actingAs($user)->get(route('departments.index'))->assertRedirect(route('departments.show', $this->industries));
        $this->actingAs($user)->get(route('departments.show', $this->industries))
            ->assertOk()
            ->assertSee('No initiatives have been given to your account yet');
    }

    public function test_an_admin_still_starts_on_the_departments(): void
    {
        $this->actingAs($this->admin)->get(route('departments.index'))
            ->assertOk()
            ->assertSee('href="'.route('departments.index').'"', false);
    }
}
