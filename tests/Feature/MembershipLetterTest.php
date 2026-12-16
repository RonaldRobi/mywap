<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\MembershipLetterNotification;
use App\Services\MembershipLetterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MembershipLetterTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Superadmin', 'Member', 'org-admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->org = Organization::factory()->create([
            'name' => 'PKPIM',
            'slug' => 'pkpim',
            'min_age' => 0,
            'max_age' => null,
            'fee_amount' => 50,
            'membership_letter_enabled' => false,
        ]);

        $this->superadmin = User::factory()->create();
        $this->superadmin->assignRole('Superadmin');
    }

    private function makeMember(array $overrides = []): User
    {
        $user = User::factory()->create(array_merge([
            'name' => 'Aminah binti Ali',
            'email' => 'aminah@example.test',
            'ic_number' => '900101011234',
            'current_organization_id' => $this->org->id,
            'member_no' => 'P00001',
            'dob' => '1990-01-01',
        ], $overrides));

        $user->assignRole('Member');

        return $user;
    }

    public function test_letter_is_not_sent_when_toggle_is_off(): void
    {
        Notification::fake();

        $user = $this->makeMember();

        $sent = app(MembershipLetterService::class)->sendIfEligible($user);

        $this->assertFalse($sent);
        Notification::assertNothingSent();
        $this->assertNull($user->fresh()->membership_letter_sent_at);
    }

    public function test_organization_admin_can_preview_only_enabled_own_organization_without_sending(): void
    {
        Notification::fake();
        $this->org->update(['membership_letter_enabled' => true]);
        $admin = User::factory()->create(['current_organization_id' => $this->org->id]);
        $admin->assignRole('org-admin');
        $other = Organization::factory()->create(['membership_letter_enabled' => true]);
        $count = \Illuminate\Support\Facades\DB::table('users')->count();

        $response = $this->actingAs($admin)->get(route('admin.member-letters.preview', $this->org));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $response->assertHeader('cache-control', 'no-store, private');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $text = (new \Smalot\PdfParser\Parser)->parseContent($response->getContent())->getText();
        $this->assertStringContainsString('CONTOH', $text);
        $this->assertStringContainsString('NAMA AHLI', $text);
        $this->assertSame($count, \Illuminate\Support\Facades\DB::table('users')->count());
        Notification::assertNothingSent();

        $this->actingAs($admin)->get(route('admin.member-letters.preview', $other))->assertForbidden();
        $this->org->update(['membership_letter_enabled' => false]);
        $this->actingAs($admin)->get(route('admin.member-letters.preview', $this->org))->assertNotFound();
    }

    public function test_superadmin_can_preview_wadah_template_without_member_data(): void
    {
        $this->org->update(['slug' => 'wadah', 'membership_letter_enabled' => true]);
        $response = $this->actingAs($this->superadmin)->get(route('admin.member-letters.preview', $this->org));
        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $text = (new \Smalot\PdfParser\Parser)->parseContent($response->getContent())->getText();
        $this->assertStringContainsString('CONTOH', $text);
        $this->assertStringContainsString('NAMA AHLI', $text);
    }

    public function test_letter_is_sent_once_when_toggle_is_on(): void
    {
        Notification::fake();

        $this->org->update(['membership_letter_enabled' => true]);
        $user = $this->makeMember();

        $service = app(MembershipLetterService::class);

        $this->assertTrue($service->sendIfEligible($user));
        $this->assertFalse($service->sendIfEligible($user->fresh()));

        Notification::assertSentTo($user, MembershipLetterNotification::class, 1);
        $this->assertNotNull($user->fresh()->membership_letter_sent_at);
    }

    public function test_letter_is_skipped_for_placeholder_email(): void
    {
        Notification::fake();

        $this->org->update(['membership_letter_enabled' => true]);
        $user = $this->makeMember([
            'email' => '900101011234@mywap.my',
        ]);

        $this->assertFalse(app(MembershipLetterService::class)->sendIfEligible($user));
        Notification::assertNothingSent();
    }

    public function test_mobile_registration_does_not_send_letter(): void
    {
        Notification::fake();

        $this->org->update(['membership_letter_enabled' => true]);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Ahli Baharu',
            'email' => 'baru@example.test',
            'ic_number' => '000101-01-0101',
            'phone' => '0123456789',
            'dob' => '2000-01-01',
        ])->assertCreated();

        $user = User::where('email', 'baru@example.test')->firstOrFail();

        Notification::assertNotSentTo($user, MembershipLetterNotification::class);
        $this->assertNull($user->fresh()->membership_letter_sent_at);
    }

    public function test_web_registration_does_not_send_letter(): void
    {
        Notification::fake();

        $this->org->update(['membership_letter_enabled' => true]);

        $this->post('/register', [
            'name' => 'Ahli Web',
            'email' => 'web@example.test',
            'ic_number' => '900202025555',
            'phone' => '0123456789',
            'dob' => '1990-02-02',
        ])->assertRedirect(route('login', absolute: false));

        $user = User::where('email', 'web@example.test')->firstOrFail();

        Notification::assertNotSentTo($user, MembershipLetterNotification::class);
    }

    public function test_body_placeholders_are_replaced(): void
    {
        $this->org->update([
            'membership_letter_enabled' => true,
            'membership_letter_body' => 'Ahli {{name}} ({{member_no}}) disahkan pada {{date}}.',
        ]);

        $user = $this->makeMember(['name' => 'Aminah']);

        $context = app(MembershipLetterService::class)->context($user);

        $this->assertSame('P00001', $context['member_no']);
        $this->assertStringContainsString('Ahli Aminah (P00001) disahkan pada ', $context['body']);
        $this->assertStringNotContainsString('{{', $context['body']);
    }

    public function test_default_body_is_used_when_template_is_empty(): void
    {
        $user = $this->makeMember();

        $context = app(MembershipLetterService::class)->context($user);

        $this->assertStringContainsString('Aminah Binti Ali', $context['body']);
        $this->assertStringContainsString('P00001', $context['body']);
        $this->assertStringContainsString('PKPIM', $context['body']);
    }

    public function test_pdf_can_be_generated(): void
    {
        $user = $this->makeMember();

        $service = app(MembershipLetterService::class);

        $output = $service->pdf($user)->output();

        $this->assertStringStartsWith('%PDF', $output);
        $this->assertSame('surat-pengesahan-keahlian-P00001.pdf', $service->filename($user));
    }

    public function test_signed_download_requires_an_enabled_letter(): void
    {
        $user = $this->makeMember();
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'member.card.letter.signed', now()->addMinutes(10), ['user' => $user->id],
        );

        $this->get($url)->assertNotFound();

        $this->org->update(['membership_letter_enabled' => true]);
        $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_admin_can_queue_selected_members_only_and_cannot_send_across_organizations(): void
    {
        Notification::fake();
        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $this->org->update(['membership_letter_enabled' => true]);
        $admin = User::factory()->create(['current_organization_id' => $this->org->id]);
        $admin->assignRole('Admin');
        $member = $this->makeMember();
        $otherOrg = Organization::factory()->create(['membership_letter_enabled' => true]);
        $other = $this->makeMember(['current_organization_id' => $otherOrg->id, 'email' => 'other@example.test', 'ic_number' => '990101010101', 'member_no' => 'A12345']);

        $this->actingAs($admin)->post(route('admin.member-letters.send'), ['members' => [$member->id, $other->id]])->assertRedirect();
        Notification::assertSentTo($member, MembershipLetterNotification::class);
        Notification::assertNotSentTo($other, MembershipLetterNotification::class);
        $this->actingAs($admin)->post(route('admin.member-letters.send'), ['members' => [$member->id]])->assertRedirect();
        Notification::assertSentTo($member, MembershipLetterNotification::class, 1);
    }

    public function test_wadah_letter_generates_pdf(): void
    {
        $this->org->update(['slug' => 'wadah', 'name' => 'WADAH']);
        $member = $this->makeMember(['address_1' => 'Jalan Mawar', 'city' => 'Bangi', 'state' => 'Selangor']);
        $pdf = app(MembershipLetterService::class)->pdf($member)->output();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertCount(2, (new \Smalot\PdfParser\Parser)->parseContent($pdf)->getPages());
    }

    public function test_wadah_long_address_is_not_truncated(): void
    {
        $this->org->update(['slug' => 'wadah', 'name' => 'WADAH']);
        $member = $this->makeMember([
            'address_1' => 'No 123 Jalan Melur Taman Seri Mawar Indah Bandar Baharu Kampung Permata',
            'address_2' => 'Pangsapuri Seroja Blok Lima Tingkat Tujuh Unit Akhir',
            'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor',
        ]);
        $pdf = app(MembershipLetterService::class)->pdf($member)->output();
        $text = (new \Smalot\PdfParser\Parser)->parseContent($pdf)->getText();
        $text = preg_replace('/\s+/u', ' ', $text);
        $this->assertGreaterThanOrEqual(2, substr_count($text, 'Unit Akhir'));
        $this->assertGreaterThanOrEqual(2, substr_count($text, '43000'));
    }

    public function test_admin_sees_missing_wadah_address_warning(): void
    {
        $this->withoutVite();
        $this->org->update(['slug' => 'wadah']);
        $member = $this->makeMember(['address_1' => null, 'postcode' => null, 'city' => null, 'state' => null]);
        $response = $this->actingAs($this->superadmin)->get(route('admin.member-letters.index'));
        $response->assertOk();
        $rows = collect($response->viewData('page')['props']['members']['data']);
        $this->assertTrue($rows->firstWhere('id', $member->id)['address_incomplete']);
    }

    public function test_superadmin_can_enable_and_save_letter_template(): void
    {
        $this->actingAs($this->superadmin)
            ->put(route('superadmin.organizations.update', $this->org), [
                'name' => 'PKPIM',
                'min_age' => 0,
                'max_age' => null,
                'membership_letter_enabled' => true,
                'membership_letter_subject' => 'Selamat datang {{name}}',
                'membership_letter_body' => 'Badan surat untuk {{member_no}}.',
                'membership_letter_signatory_name' => 'Ali bin Abu',
                'membership_letter_signatory_position' => 'Setiausaha',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $org = $this->org->fresh();

        $this->assertTrue($org->membership_letter_enabled);
        $this->assertSame('Selamat datang {{name}}', $org->membership_letter_subject);
        $this->assertSame('Badan surat untuk {{member_no}}.', $org->membership_letter_body);
        $this->assertSame('Ali bin Abu', $org->membership_letter_signatory_name);
        $this->assertSame('Setiausaha', $org->membership_letter_signatory_position);
    }

    public function test_superadmin_can_upload_and_remove_letterhead(): void
    {
        Storage::fake('public');

        $this->actingAs($this->superadmin)
            ->post(route('superadmin.organizations.letterhead.update', $this->org), [
                'membership_letter_letterhead' => UploadedFile::fake()->image('kop-surat.png', 1200, 300),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $path = $this->org->fresh()->membership_letter_letterhead_path;

        $this->assertNotNull($path);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $path));

        $this->actingAs($this->superadmin)
            ->delete(route('superadmin.organizations.letterhead.destroy', $this->org))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($this->org->fresh()->membership_letter_letterhead_path);
    }
}
