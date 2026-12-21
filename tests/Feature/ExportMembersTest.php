<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExportMembersTest extends TestCase
{
    use RefreshDatabase;

    private Organization $abim;

    private Organization $wadah;

    private Branch $selangor;

    private Branch $johor;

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
        $wadahBranch = Branch::create(['organization_id' => $this->wadah->id, 'name' => 'Wadah Selangor', 'state' => 'Selangor', 'is_active' => true]);

        $this->memberSelangor = $this->makeUser('Ahli Selangor', $this->abim, $this->selangor);
        $this->memberJohor = $this->makeUser('Ahli Johor', $this->abim, $this->johor);
        $this->memberWadah = $this->makeUser('Ahli Wadah', $this->wadah, $wadahBranch);
    }

    private function makeUser(string $name, Organization $org, ?Branch $branch, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => $name,
            'current_organization_id' => $org->id,
            'branch_id' => $branch?->id,
            'is_active' => true,
            'profile_completed_at' => now(),
        ], $attributes));
    }

    private function export(User $actor, string $query = 'type=simple'): string
    {
        $response = $this->actingAs($actor)->get('/admin/members/export?'.$query);

        $response->assertOk();

        return $response->streamedContent();
    }

    public function test_full_export_contains_address_columns(): void
    {
        $superadmin = $this->makeUser('Super Admin', $this->wadah, null);
        $superadmin->assignRole('Superadmin');

        $this->memberSelangor->update([
            'address_1' => 'No 1 Jalan Satu',
            'address_2' => 'Taman Test',
            'postcode' => '43000',
            'city' => 'Kajang',
            'state' => 'Selangor',
        ]);

        $content = $this->export($superadmin, 'type=full');

        $this->assertStringContainsString('Alamat 1', $content);
        $this->assertStringContainsString('No 1 Jalan Satu', $content);
    }

    public function test_branch_admin_exports_only_own_branch(): void
    {
        $branchAdmin = $this->makeUser('Admin Cawangan Selangor', $this->abim, $this->selangor);
        $branchAdmin->assignRole('Admin Cawangan');

        $content = $this->export($branchAdmin);

        $this->assertStringContainsString('Ahli Selangor', $content);
        $this->assertStringNotContainsString('Ahli Johor', $content);
        $this->assertStringNotContainsString('Ahli Wadah', $content);
    }

    public function test_branch_admin_cannot_override_scope_with_branch_filter(): void
    {
        $branchAdmin = $this->makeUser('Admin Cawangan Selangor', $this->abim, $this->selangor);
        $branchAdmin->assignRole('Admin Cawangan');

        $content = $this->export($branchAdmin, 'type=simple&branch_id='.$this->johor->id);

        $this->assertStringContainsString('Ahli Selangor', $content);
        $this->assertStringNotContainsString('Ahli Johor', $content);
    }

    public function test_org_admin_can_export_full_details_with_full_ic_number(): void
    {
        $admin = $this->makeUser('Admin ABIM', $this->abim, null);
        $admin->assignRole('Admin');

        $this->memberSelangor->update([
            'ic_number' => '900101011234',
            'address_1' => 'No 1 Jalan Satu',
            'address_2' => 'Taman Test',
            'postcode' => '43000',
            'city' => 'Kajang',
            'state' => 'Selangor',
        ]);

        $content = $this->export($admin, 'type=full');

        $this->assertStringContainsString('Alamat 1', $content);
        $this->assertStringContainsString('No 1 Jalan Satu', $content);
        $this->assertStringContainsString('900101011234', $content);
        $this->assertStringNotContainsString('Ahli Wadah', $content);
    }

    public function test_org_admin_alias_can_export_full_details(): void
    {
        $admin = $this->makeUser('Admin Alias ABIM', $this->abim, null);
        $admin->assignRole('org-admin');

        $this->memberJohor->update([
            'address_1' => 'No 2 Jalan Dua',
        ]);

        $content = $this->export($admin, 'type=full');

        $this->assertStringContainsString('Alamat 1', $content);
        $this->assertStringContainsString('No 2 Jalan Dua', $content);
        $this->assertStringNotContainsString('Ahli Wadah', $content);
    }

    public function test_org_admin_can_filter_export_by_branch(): void
    {
        $admin = $this->makeUser('Admin ABIM', $this->abim, $this->selangor);
        $admin->assignRole('Admin');

        $content = $this->export($admin, 'type=simple&branch_id='.$this->johor->id);

        $this->assertStringNotContainsString('Ahli Selangor', $content);
        $this->assertStringContainsString('Ahli Johor', $content);
        $this->assertStringNotContainsString('Ahli Wadah', $content);
    }

    public function test_org_admin_cannot_export_other_organization_members(): void
    {
        $admin = $this->makeUser('Admin ABIM', $this->abim, null);
        $admin->assignRole('Admin');

        $content = $this->export($admin);

        $this->assertStringContainsString('Ahli Selangor', $content);
        $this->assertStringContainsString('Ahli Johor', $content);
        $this->assertStringNotContainsString('Ahli Wadah', $content);
    }

    public function test_export_sorts_members_by_numeric_member_number(): void
    {
        $admin = $this->makeUser('Admin Wadah', $this->wadah, null);
        $admin->assignRole('Admin');

        $this->memberWadah->update([
            'member_no' => 'W0010',
            'member_no_sequence' => 10,
        ]);

        $this->makeUser('Ahli Wadah 2', $this->wadah, null, [
            'member_no' => 'W0002',
            'member_no_sequence' => 2,
        ]);
        $this->makeUser('Ahli Wadah 1', $this->wadah, null, [
            'member_no' => 'W0001',
            'member_no_sequence' => 1,
        ]);

        $content = $this->export($admin);

        $this->assertLessThan(strpos($content, 'W0002'), strpos($content, 'W0001'));
        $this->assertLessThan(strpos($content, 'W0010'), strpos($content, 'W0002'));
    }

    public function test_export_sorts_members_without_sequence_by_member_number(): void
    {
        $admin = $this->makeUser('Admin Wadah', $this->wadah, null);
        $admin->assignRole('Admin');

        $this->makeUser('Ahli Wadah 1', $this->wadah, null, [
            'member_no' => 'W0001',
            'member_no_sequence' => null,
        ]);
        $this->makeUser('Ahli Wadah 2', $this->wadah, null, [
            'member_no' => 'W0002',
            'member_no_sequence' => 2,
        ]);
        $this->makeUser('Ahli Wadah 3', $this->wadah, null, [
            'member_no' => 'W0010',
            'member_no_sequence' => 10,
        ]);

        $content = $this->export($admin);

        $this->assertLessThan(strpos($content, 'Ahli Wadah 2'), strpos($content, 'Ahli Wadah 1'));
        $this->assertLessThan(strpos($content, 'Ahli Wadah 3'), strpos($content, 'Ahli Wadah 2'));
    }

    public function test_member_cannot_export_members(): void
    {
        $member = $this->makeUser('Ahli Biasa', $this->abim, $this->selangor);
        $member->assignRole('Member');

        $this->actingAs($member)->get('/admin/members/export')->assertForbidden();
    }
}
