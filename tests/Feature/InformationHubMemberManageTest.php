<?php

namespace Tests\Feature;

use App\Models\MembershipFee;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InformationHubMemberManageTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superadmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Superadmin', 'guard_name' => 'web']);
        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        Role::create(['name' => 'Member', 'guard_name' => 'web']);

        $this->org = Organization::factory()->create(['name' => 'PKPIM']);

        $this->superadmin = User::factory()->create([
            'name' => 'Super Admin',
            'current_organization_id' => $this->org->id,
            'profile_completed_at' => now(),
        ]);
        $this->superadmin->assignRole('Superadmin');

        $this->admin = User::factory()->create([
            'name' => 'Admin Biasa',
            'current_organization_id' => $this->org->id,
            'profile_completed_at' => now(),
        ]);
        $this->admin->assignRole('Admin');
    }

    private function makeMember(array $attributes = []): User
    {
        $member = User::factory()->create(array_merge([
            'current_organization_id' => $this->org->id,
            'profile_completed_at' => now(),
        ], $attributes));
        $member->assignRole('Member');

        return $member;
    }

    private function searchNames(string $search): array
    {
        $response = $this->actingAs($this->superadmin)
            ->get('/admin/information-hub/manage?search='.urlencode($search));

        $response->assertOk();

        $props = $response->viewData('page')['props'] ?? [];

        return collect($props['members']['data'] ?? [])->pluck('name')->all();
    }

    public function test_member_list_defaults_to_descending_member_numbers_in_each_organization(): void
    {
        foreach (['W', 'A', 'P'] as $prefix) {
            $organization = Organization::factory()->create();
            foreach ([['9', 9], ['10', null], ['11', 11]] as [$number, $sequence]) {
                $this->makeMember([
                    'current_organization_id' => $organization->id,
                    'member_no' => $prefix.str_pad($number, 4, '0', STR_PAD_LEFT),
                    'member_no_sequence' => $sequence,
                    'created_at' => now()->subDays((int) $number),
                ]);
            }

            $response = $this->actingAs($this->superadmin)
                ->get('/admin/information-hub/manage?organization_id='.$organization->id);

            $response->assertOk();
            $props = $response->viewData('page')['props'];
            $this->assertSame('member_no_desc', $props['filters']['sort']);
            $this->assertSame(
                [$prefix.'0011', $prefix.'0010', $prefix.'0009'],
                collect($props['members']['data'])->pluck('member_no')->all(),
            );
        }
    }

    public function test_explicit_newest_sort_still_uses_registration_date(): void
    {
        $this->makeMember(['member_no' => 'P01000', 'member_no_sequence' => 1000, 'created_at' => now()->subDay()]);
        $this->makeMember(['member_no' => 'P00001', 'member_no_sequence' => 1, 'created_at' => now()]);

        $response = $this->actingAs($this->superadmin)
            ->get('/admin/information-hub/manage?organization_id='.$this->org->id.'&sort=newest');

        $response->assertOk();
        $this->assertSame('P00001', $response->viewData('page')['props']['members']['data'][0]['member_no']);
    }

    // ─── Carian ──────────────────────────────────────────────────────────────

    public function test_full_name_search_matches_nbsp_and_multiple_spaces(): void
    {
        $this->makeMember(['name' => "Ahmad\u{00A0}Firdaus  bin Ali"]);

        $names = $this->searchNames('Ahmad Firdaus bin Ali');

        $this->assertSame(['Ahmad Firdaus Bin Ali'], $names);
    }

    public function test_full_name_search_matches_when_extra_word_is_typed(): void
    {
        $this->makeMember(['name' => 'Ahmad Firdaus']);

        $names = $this->searchNames('Ahmad Firdaus bin Abdullah');

        $this->assertContains('Ahmad Firdaus', $names);
    }

    public function test_name_search_is_case_insensitive(): void
    {
        $this->makeMember(['name' => 'Nurul Izzah']);

        $names = $this->searchNames('nurul izzah');

        $this->assertContains('Nurul Izzah', $names);
    }

    public function test_name_search_relevance_puts_full_match_first(): void
    {
        $this->makeMember(['name' => 'Ahmad Zaki']);
        $this->makeMember(['name' => 'Ahmad Firdaus']);

        $names = $this->searchNames('Ahmad Firdaus');

        $this->assertSame('Ahmad Firdaus', $names[0]);
    }

    public function test_explicit_member_sort_overrides_search_relevance(): void
    {
        $this->makeMember(['name' => 'Ahmad Firdaus']);
        $this->makeMember(['name' => 'Ahmad Zaki']);

        $response = $this->actingAs($this->superadmin)
            ->get('/admin/information-hub/manage?search='.urlencode('Ahmad Firdaus').'&sort=name_desc');

        $response->assertOk();
        $props = $response->viewData('page')['props'] ?? [];
        $names = collect($props['members']['data'] ?? [])->pluck('name')->all();

        $this->assertSame('Ahmad Zaki', $names[0]);
    }

    public function test_bulk_branch_search_uses_the_member_search_contract(): void
    {
        $member = $this->makeMember([
            'name' => "Siti\u{00A0}Aminah",
            'email' => 'siti@example.test',
            'original_member_no' => 'LEGACY-456',
        ]);

        foreach (['Siti Aminah', 'siti@example.test', 'LEGACY-456'] as $term) {
            $response = $this->actingAs($this->superadmin)
                ->get('/admin/bulk-branch?search='.urlencode($term));

            $response->assertOk();
            $props = $response->viewData('page')['props'] ?? [];
            $ids = collect($props['members']['data'] ?? [])->pluck('id')->all();

            $this->assertContains($member->id, $ids);
        }
    }

    // ─── Status aktif ────────────────────────────────────────────────────────

    public function test_web_toggle_member_active_persists(): void
    {
        $member = $this->makeMember(['name' => 'Ahli Toggle']);
        $member->update(['is_active' => true]);

        $this->actingAs($this->admin)
            ->patch(route('admin.hub.members.toggle-active', $member->id))
            ->assertRedirect();

        $this->assertFalse((bool) $member->fresh()->is_active);
    }

    public function test_deactivating_member_revokes_mobile_tokens(): void
    {
        $member = $this->makeMember(['is_active' => true]);
        $member->createToken('mobile');

        $this->actingAs($this->admin)
            ->patch(route('admin.hub.members.toggle-active', $member))
            ->assertRedirect();

        $this->assertFalse((bool) $member->fresh()->is_active);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_admin_can_activate_unverified_member_with_temporary_password(): void
    {
        $member = $this->makeMember([
            'first_login_at' => null,
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.hub.members.activate-account', $member));

        $response->assertRedirect();
        $response->assertSessionHas('temporary_password');

        $temporaryPassword = $response->getSession()->get('temporary_password');
        $member->refresh();

        $this->assertNotNull($member->first_login_at);
        $this->assertTrue((bool) $member->is_active);
        $this->assertTrue($member->must_change_password);
        $this->assertTrue(Hash::check($temporaryPassword, $member->password));
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'activate_account_by_admin',
            'target_id' => $member->id,
        ]);
    }

    public function test_admin_can_set_member_password_and_force_its_change(): void
    {
        $member = $this->makeMember(['first_login_at' => now()]);

        $this->actingAs($this->admin)
            ->post(route('admin.hub.members.reset-password', $member), [
                'password' => 'Mudah123',
                'password_confirmation' => 'Mudah123',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $member->refresh();
        $this->assertTrue($member->must_change_password);
        $this->assertTrue(Hash::check('Mudah123', $member->password));
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'reset_password',
            'target_id' => $member->id,
        ]);
    }

    public function test_admin_cannot_set_another_admin_password_in_the_same_organization(): void
    {
        $targetAdmin = User::factory()->create([
            'current_organization_id' => $this->org->id,
            'profile_completed_at' => now(),
        ]);
        $targetAdmin->assignRole('Admin');

        $this->actingAs($this->admin)
            ->post(route('admin.hub.members.reset-password', $targetAdmin), [
                'password' => 'Admin123',
                'password_confirmation' => 'Admin123',
            ])
            ->assertForbidden();

        $this->assertFalse(Hash::check('Admin123', $targetAdmin->fresh()->password));
    }

    public function test_active_status_filter(): void
    {
        $this->makeMember(['name' => 'Ahli Aktif', 'is_active' => true]);
        $this->makeMember(['name' => 'Ahli Mati', 'is_active' => false]);

        $response = $this->actingAs($this->superadmin)
            ->get('/admin/information-hub/manage?active=inactive');

        $response->assertOk();
        $props = $response->viewData('page')['props'] ?? [];
        $names = collect($props['members']['data'] ?? [])->pluck('name')->all();

        $this->assertContains('Ahli Mati', $names);
        $this->assertNotContains('Ahli Aktif', $names);
    }

    // ─── Penggunaan app ──────────────────────────────────────────────────────

    public function test_app_usage_filter_shows_only_members_who_have_used_app(): void
    {
        $this->makeMember(['name' => 'Ahli Guna App', 'first_login_at' => now()]);
        $this->makeMember(['name' => 'Ahli Belum Guna']);

        $response = $this->actingAs($this->admin)
            ->get('/admin/information-hub/manage?app_usage=used');

        $response->assertOk();
        $props = $response->viewData('page')['props'] ?? [];
        $members = collect($props['members']['data'] ?? []);

        $this->assertContains('Ahli Guna App', $members->pluck('name')->all());
        $this->assertNotContains('Ahli Belum Guna', $members->pluck('name')->all());
        $row = $members->firstWhere('name', 'Ahli Guna App');
        $this->assertTrue($row['has_used_app']);
        $this->assertNotNull($row['first_login_at']);
    }

    public function test_app_usage_filter_shows_only_members_who_have_never_used_app(): void
    {
        $this->makeMember(['name' => 'Ahli Guna App', 'first_login_at' => now()]);
        $this->makeMember(['name' => 'Ahli Belum Guna']);

        $response = $this->actingAs($this->admin)
            ->get('/admin/information-hub/manage?app_usage=never');

        $response->assertOk();
        $props = $response->viewData('page')['props'] ?? [];
        $members = collect($props['members']['data'] ?? []);

        $this->assertContains('Ahli Belum Guna', $members->pluck('name')->all());
        $this->assertNotContains('Ahli Guna App', $members->pluck('name')->all());
        $row = $members->firstWhere('name', 'Ahli Belum Guna');
        $this->assertFalse($row['has_used_app']);
        $this->assertNull($row['first_login_at']);
    }

    // ─── Padam ahli ──────────────────────────────────────────────────────────

    public function test_superadmin_can_soft_delete_member_and_records_survive(): void
    {
        $member = $this->makeMember(['name' => 'Ahli Buang', 'member_no' => 'M-9999']);

        MembershipFee::factory()->create([
            'user_id' => $member->id,
            'organization_id' => $this->org->id,
            'year' => now()->year,
        ]);

        $this->actingAs($this->superadmin)
            ->delete(route('admin.hub.members.destroy', $member->id))
            ->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $member->id]);
        // Rekod kewangan kekal (tidak cascade).
        $this->assertDatabaseHas('membership_fees', ['user_id' => $member->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'delete_member',
            'target_id' => $member->id,
        ]);
    }

    public function test_member_is_hidden_from_list_after_soft_delete(): void
    {
        $member = $this->makeMember(['name' => 'Ahli Sorok', 'member_no' => 'M-7777']);

        $this->actingAs($this->superadmin)
            ->delete(route('admin.hub.members.destroy', $member->id));

        $names = $this->searchNames('Ahli Sorok');
        $this->assertNotContains('Ahli Sorok', $names);

        $response = $this->actingAs($this->superadmin)
            ->get('/admin/information-hub/manage?trashed=1&search='.urlencode('Ahli Sorok'));
        $response->assertOk();
        $props = $response->viewData('page')['props'] ?? [];
        $this->assertContains('Ahli Sorok', collect($props['members']['data'] ?? [])->pluck('name')->all());
    }

    public function test_superadmin_can_restore_member(): void
    {
        $member = $this->makeMember(['name' => 'Ahli Pulih', 'member_no' => 'M-6666']);
        $member->delete();

        $this->actingAs($this->superadmin)
            ->patch(route('admin.hub.members.restore', $member->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted('users', ['id' => $member->id]);
        $this->assertContains('Ahli Pulih', $this->searchNames('Ahli Pulih'));
    }

    public function test_superadmin_can_force_delete_member(): void
    {
        $member = $this->makeMember(['name' => 'Ahli Kekal', 'member_no' => 'M-5555']);
        $member->delete();

        $this->actingAs($this->superadmin)
            ->delete(route('admin.hub.members.force-delete', $member->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $member->id]);
    }

    public function test_bulk_soft_delete_members(): void
    {
        $a = $this->makeMember(['name' => 'Bulk Satu']);
        $b = $this->makeMember(['name' => 'Bulk Dua']);

        $this->actingAs($this->superadmin)
            ->post(route('admin.hub.members.bulk-destroy'), ['ids' => [$a->id, $b->id]])
            ->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $a->id]);
        $this->assertSoftDeleted('users', ['id' => $b->id]);
    }

    public function test_regular_admin_can_soft_delete_and_restore_own_org_member(): void
    {
        $member = $this->makeMember(['name' => 'Ahli Org']);

        $this->actingAs($this->admin)
            ->delete(route('admin.hub.members.destroy', $member->id))
            ->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $member->id]);

        $this->actingAs($this->admin)
            ->patch(route('admin.hub.members.restore', $member->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted('users', ['id' => $member->id]);
    }

    public function test_superadmin_cannot_delete_themselves_or_other_superadmin(): void
    {
        $this->actingAs($this->superadmin)
            ->delete(route('admin.hub.members.destroy', $this->superadmin->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted('users', ['id' => $this->superadmin->id]);

        $otherSuperadmin = User::factory()->create([
            'current_organization_id' => $this->org->id,
            'profile_completed_at' => now(),
        ]);
        $otherSuperadmin->assignRole('Superadmin');

        $this->actingAs($this->superadmin)
            ->delete(route('admin.hub.members.destroy', $otherSuperadmin->id))
            ->assertRedirect();

        $this->assertNotSoftDeleted('users', ['id' => $otherSuperadmin->id]);
    }
}
