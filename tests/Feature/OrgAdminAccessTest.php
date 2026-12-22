<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use App\Services\AdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Admin Organisasi (role Admin / org-admin) mesti boleh melihat & mengurus
 * SEMUA ahli dalam organisasinya (merentas cawangan/negeri) tetapi TIDAK
 * boleh melihat atau mengurus ahli organisasi lain.
 */
class OrgAdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $abim;

    private Organization $wadah;

    private Branch $selangor;

    private Branch $johor;

    private User $admin;

    private User $orgAdmin;

    private User $memberSelangor;

    private User $memberJohor;

    private User $memberWadah;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Superadmin', 'Admin', 'org-admin', 'Admin Cawangan', 'Member'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->abim = Organization::factory()->create(['name' => 'ABIM', 'slug' => 'abim']);
        $this->wadah = Organization::factory()->create(['name' => 'WADAH', 'slug' => 'wadah']);

        $this->selangor = Branch::create(['organization_id' => $this->abim->id, 'name' => 'Selangor', 'state' => 'Selangor', 'is_active' => true]);
        $this->johor = Branch::create(['organization_id' => $this->abim->id, 'name' => 'Johor', 'state' => 'Johor', 'is_active' => true]);
        Branch::create(['organization_id' => $this->wadah->id, 'name' => 'Selangor', 'state' => 'Selangor', 'is_active' => true]);

        $this->admin = User::factory()->create([
            'name' => 'Admin ABIM Selangor',
            'current_organization_id' => $this->abim->id,
            'branch_id' => $this->selangor->id,
            'profile_completed_at' => now(),
        ]);
        $this->admin->assignRole('Admin');

        $this->orgAdmin = User::factory()->create([
            'current_organization_id' => $this->abim->id,
            'profile_completed_at' => now(),
        ]);
        $this->orgAdmin->assignRole('org-admin');

        $this->memberSelangor = $this->makeMember('Ahli Selangor', $this->abim, $this->selangor);
        $this->memberJohor = $this->makeMember('Ahli Johor', $this->abim, $this->johor);
        $this->memberWadah = $this->makeMember('Ahli Wadah', $this->wadah, null);
    }

    private function makeMember(string $name, Organization $org, ?Branch $branch): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'current_organization_id' => $org->id,
            'branch_id' => $branch?->id,
            'is_active' => true,
            'profile_completed_at' => now(),
        ]);
        $user->assignRole('Member');

        return $user;
    }

    private function memberNames(User $actor): array
    {
        $response = $this->actingAs($actor)->get('/admin/information-hub/manage');
        $response->assertOk();

        $props = $response->viewData('page')['props'] ?? [];

        return collect($props['members']['data'] ?? [])->pluck('name')->all();
    }

    public function test_admin_sees_members_across_all_states_of_own_org(): void
    {
        $names = $this->memberNames($this->admin);

        $this->assertContains('Ahli Selangor', $names);
        $this->assertContains('Ahli Johor', $names);
        $this->assertNotContains('Ahli Wadah', $names);
    }

    public function test_org_admin_role_can_open_admin_panel(): void
    {
        $names = $this->memberNames($this->orgAdmin);

        $this->assertContains('Ahli Selangor', $names);
        $this->assertNotContains('Ahli Wadah', $names);
    }

    public function test_admin_can_open_create_program_and_push_notification(): void
    {
        $this->actingAs($this->admin)->get('/admin/events/create')->assertOk();
        $this->actingAs($this->admin)->get('/admin/broadcasts')->assertOk();
    }

    public function test_admin_dashboard_link_does_not_403(): void
    {
        // "Papan Pemuka" -> /dashboard -> admin dashboard.
        $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($this->admin)->get('/admin/dashboard')->assertOk();
    }

    public function test_org_admin_dashboard_link_does_not_403(): void
    {
        $this->actingAs($this->orgAdmin)
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($this->orgAdmin)->get('/admin/dashboard')->assertOk();
    }

    public function test_branch_admin_without_member_role_does_not_get_403(): void
    {
        $branchAdmin = User::factory()->create([
            'current_organization_id' => $this->abim->id,
            'branch_id' => $this->selangor->id,
            'profile_completed_at' => now(),
        ]);
        $branchAdmin->assignRole('Admin Cawangan');

        $this->actingAs($branchAdmin)
            ->get('/dashboard')
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($branchAdmin)->get('/branch-change-requests')->assertForbidden();
    }

    public function test_web_dashboard_reflects_new_member_even_when_cache_is_warm(): void
    {
        app(AdminService::class)->dashboard($this->admin);

        $before = $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->viewData('page')['props']['overview']['total_members'] ?? null;

        $this->makeMember('Ahli Baharu', $this->abim, $this->johor);

        $after = $this->actingAs($this->admin)
            ->get('/admin/dashboard')
            ->viewData('page')['props']['overview']['total_members'] ?? null;

        $this->assertNotNull($before);
        $this->assertSame($before + 1, $after);
    }

    public function test_web_dashboard_stats_endpoint_reflects_new_member(): void
    {
        app(AdminService::class)->dashboard($this->admin);

        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats'))
            ->assertOk()
            ->assertJsonPath('overview.total_members', 2);

        $this->makeMember('Ahli Baharu', $this->abim, $this->johor);

        $this->actingAs($this->admin)
            ->getJson(route('admin.dashboard.stats'))
            ->assertOk()
            ->assertJsonPath('overview.total_members', 3);
    }

    public function test_new_member_overview_reports_calendar_date_range_and_previous_period(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00'));

        try {
            User::query()->update(['created_at' => Carbon::parse('2025-01-01 09:00:00')]);

            $this->makeMember('Ahli Hari Ini', $this->abim, $this->johor);

            $boundary = $this->makeMember('Ahli Hari Pertama', $this->abim, $this->johor);
            $boundary->forceFill(['created_at' => Carbon::parse('2026-11-23 00:00:00')])->save();

            $previous = $this->makeMember('Ahli Tempoh Lepas', $this->abim, $this->johor);
            $previous->forceFill(['created_at' => Carbon::parse('2026-11-01 09:00:00')])->save();

            $tooOld = $this->makeMember('Ahli Lama', $this->abim, $this->johor);
            $tooOld->forceFill(['created_at' => Carbon::parse('2026-10-23 23:59:59')])->save();

            $this->actingAs($this->admin)
                ->getJson(route('admin.dashboard.stats'))
                ->assertOk()
                ->assertJsonPath('overview.new_members_range.start', '2026-11-23')
                ->assertJsonPath('overview.new_members_range.end', '2026-12-22')
                ->assertJsonPath('overview.new_members_previous_range.start', '2026-10-24')
                ->assertJsonPath('overview.new_members_previous_range.end', '2026-11-22')
                ->assertJsonPath('overview.new_members_30d', 2)
                ->assertJsonPath('overview.new_members_previous_30d', 1);

            $this->actingAs($this->admin)
                ->getJson(route('admin.dashboard.members', ['category' => 'new']))
                ->assertOk()
                ->assertJsonPath('total', 2);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_cannot_manage_members_of_other_organization(): void
    {
        $response = $this->actingAs($this->admin)
            ->patch("/admin/information-hub/members/{$this->memberWadah->id}/toggle-active");

        $this->assertContains($response->getStatusCode(), [403, 404]);
        $this->assertTrue((bool) $this->memberWadah->fresh()->is_active);
    }
}
