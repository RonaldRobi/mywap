<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use App\Services\GoogleSheets;
use App\Services\WadahSheetSync;
use App\Support\MemberNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WadahSheetSyncTest extends TestCase
{
    use RefreshDatabase;

    private Organization $wadah;

    private Branch $johor;

    private Branch $kedah;

    private Branch $wilayah;

    private Branch $selangor;

    private FakeGoogleSheets $fake;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Member', 'guard_name' => 'web']);

        config([
            'services.google_sheets.wadah_spreadsheet_id' => 'SHEET_ID',
            'services.google_sheets.wadah_gid' => 845430346,
            'services.google_sheets.wadah_sync_from' => 2653,
        ]);

        $this->wadah = Organization::factory()->create(['name' => 'WADAH', 'slug' => 'wadah']);

        $this->johor = Branch::create(['organization_id' => $this->wadah->id, 'name' => 'JOHOR', 'state' => 'Johor', 'is_active' => true]);
        $this->kedah = Branch::create(['organization_id' => $this->wadah->id, 'name' => 'KEDAH', 'state' => 'Kedah', 'is_active' => true]);
        $this->wilayah = Branch::create(['organization_id' => $this->wadah->id, 'name' => 'WILAYAH PERSEKUTAN', 'state' => null, 'is_active' => true]);
        $this->selangor = Branch::create(['organization_id' => $this->wadah->id, 'name' => 'SELANGOR', 'state' => null, 'is_active' => true]);
    }

    private function headers(): array
    {
        return [
            ' Yuran Permohonan (RM2) ', ' Yuran Masuk (RM25) ', ' Yuran tahunan (RM25) ',
            ' Bayaran Kad Keahlian (RM15) ', ' Sumbangan ', ' Jumlah 1 ',
            'BUTIR BAYARAN', 'BUTIR BAYARAN 2', 'BUTIR BAYARAN PORSI NEGERI (RM20) ',
            'CATATAN', 'GELARAN', 'NO KAD KEAHLIAN', 'NO AHLI (kosongkan)', 'NAMA',
            'WADAH NEGERI', 'TARIKH KEY-IN', 'TAHUN DAFTAR', 'NO KP', 'Tahun Lahir',
            'ALAMAT 1', 'ALAMAT 2', 'POSKOD', 'BANDAR', 'STATE', 'NO.H/P', 'E-MEL',
            'NO.TEL. (P)', 'NO.TEL. (R)', 'NO. FAKS', 'PEKERJAAN',
            'KELULUSAN AKADEMIK TERTINGGI', 'UPDATE', 'CATATAN', '', '', '',
        ];
    }

    private function sheetRow(array $values): array
    {
        $row = array_fill(0, 36, '');
        $indexes = [
            'no_ahli' => 12, 'name' => 13, 'wadah_state' => 14, 'key_in_date' => 15,
            'registration_year' => 16, 'ic' => 17, 'birth_year' => 18,
            'address_1' => 19, 'address_2' => 20, 'postcode' => 21, 'city' => 22,
            'state' => 23, 'phone' => 24, 'email' => 25, 'office_phone' => 26,
            'home_phone' => 27, 'fax_number' => 28, 'current_profession' => 29,
            'education_level' => 30, 'legacy_update_note' => 31, 'notes' => 32,
            'salutation' => 10, 'kad' => 11, 'fee_catatan' => 9,
            'yuran_permohonan' => 0, 'yuran_masuk' => 1,
        ];

        foreach ($values as $field => $value) {
            $row[$indexes[$field]] = $value;
        }

        return $row;
    }

    private function sheetValues(array $dataRows): array
    {
        return array_merge([
            ['AZIZUD'],
            ['PERMOHONAN YG DITERIMA 2014 MENGIKUT NEGERI'],
            ['KOD', 'NEGERI', '', '', '', '', '', '', '', 'no ahli without owner'],
            ['A', 'PERAK'],
            [],
            [],
            $this->headers(),
        ], $dataRows);
    }

    private function makeUser(string $name, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'name' => $name,
            'current_organization_id' => $this->wadah->id,
            'branch_id' => $this->johor->id,
            'is_active' => true,
            'profile_completed_at' => now(),
        ], $attributes));
    }

    private function runSync(bool $commit): array
    {
        $this->app->instance(GoogleSheets::class, $this->fake);

        return app(WadahSheetSync::class)->run($commit);
    }

    public function test_imports_rows_from_2653_ignores_lower_rows_and_advances_high_water_mark(): void
    {
        $badriah = $this->makeUser('Badriah Bt Buang', [
            'member_no' => 'W2652',
            'member_no_sequence' => 2652,
            'ic_number' => null,
            'phone' => '0126211545',
            'email' => 'bad.abim85@gmail.com',
            'wadah_state' => 'SELANGOR',
            'state' => 'Selangor',
            'branch_id' => $this->selangor->id,
        ]);

        $this->fake = new FakeGoogleSheets($this->sheetValues([
            $this->sheetRow([
                'no_ahli' => '2652',
                'name' => 'Badriah Bt Buang',
                'wadah_state' => 'Selangor',
                'phone' => '0199999999',
                'email' => 'changed@example.com',
                'state' => 'Selangor',
            ]),
            $this->sheetRow([
                'no_ahli' => '2653',
                'name' => 'ROSMAN BIN ABD JALIL',
                'wadah_state' => 'JOHOR',
                'key_in_date' => '17-DIS-2026',
                'registration_year' => '2026',
                'ic' => '630829055473',
                'address_1' => '32,TAMAN BAKEK JAYA ,PONTIAN',
                'postcode' => '82000',
                'state' => 'JOHOR',
                'phone' => '01110511590',
                'email' => 'rosmandin3@gmail.com',
                'notes' => 'nota am hujung',
                'fee_catatan' => 'catatan yuran',
                'legacy_update_note' => 'NOTA UPDATE',
                'salutation' => 'HAJI',
                'office_phone' => '03-89252392',
                'current_profession' => 'GURU',
                'education_level' => 'SARJANA',
                'yuran_permohonan' => 'RM 2.00',
                'kad' => 'kump 1',
            ]),
            $this->sheetRow([
                'no_ahli' => '2656',
                'name' => 'NOR ZUHAIRATUN BINTI MD RADZI',
                'wadah_state' => 'KEDAH',
                'key_in_date' => '17-DIS-2026',
                'registration_year' => '2026',
                'ic' => '781110-02-5554',
                'postcode' => '08000',
                'state' => 'KEDAH',
                'phone' => '019-4454244',
                'email' => 'mimieradzi@gmail.com',
                'home_phone' => '04-7000000',
            ]),
        ]));

        $report = $this->runSync(true);

        $this->assertSame(2, count($report['imported']));
        $this->assertSame([], $report['conflicts']);
        $this->assertSame(2656, $report['high_water_after']);

        $rosman = User::withoutGlobalScopes()->where('member_no', 'W2653')->firstOrFail();
        $this->assertSame('Rosman Bin Abd Jalil', $rosman->name);
        $this->assertSame('630829055473', $rosman->ic_number);
        $this->assertSame('Johor', $rosman->wadah_state);
        $this->assertSame('Johor', $rosman->state);
        $this->assertSame($this->johor->id, $rosman->branch_id);
        $this->assertSame('1963-08-29', $rosman->dob?->format('Y-m-d'));
        $this->assertSame('2026-12-17', $rosman->key_in_date?->format('Y-m-d'));
        $this->assertSame('2026', $rosman->registration_year);
        $this->assertSame('01110511590', $rosman->phone);
        $this->assertSame('rosmandin3@gmail.com', $rosman->email);
        $this->assertSame('nota am hujung', $rosman->notes);
        $this->assertSame('NOTA UPDATE', $rosman->legacy_update_note);
        $this->assertSame('HAJI', $rosman->salutation);
        $this->assertSame('0389252392', $rosman->office_phone);
        $this->assertSame('GURU', $rosman->current_profession);
        $this->assertSame('SARJANA', $rosman->education_level);
        $this->assertTrue($rosman->hasRole('Member'));

        $nor = User::withoutGlobalScopes()->where('member_no', 'W2656')->firstOrFail();
        $this->assertSame('781110025554', $nor->ic_number);
        $this->assertSame('Kedah', $nor->wadah_state);
        $this->assertSame($this->kedah->id, $nor->branch_id);
        $this->assertSame('047000000', $nor->home_phone);

        $this->assertSame(2656, (int) $this->wadah->fresh()->member_no_high_water_mark);

        $badriah->refresh();
        $this->assertSame('0126211545', $badriah->phone);
        $this->assertSame('bad.abim85@gmail.com', $badriah->email);
        $this->assertSame('2026', $badriah->registration_year ?? '2026');

        $next = MemberNumber::allocate($this->wadah->fresh());
        $this->assertSame('W2657', $next['member_no']);
        $this->assertSame(2657, $next['sequence']);
        $this->assertSame([], $this->fake->appended);

        $secondRun = $this->runSync(true);
        $this->assertSame([], $secondRun['imported']);
        $this->assertSame([], $secondRun['updated']);
        $this->assertSame([], $secondRun['appended']);
    }

    public function test_dry_run_makes_no_changes(): void
    {
        $this->fake = new FakeGoogleSheets($this->sheetValues([
            $this->sheetRow([
                'no_ahli' => '2653',
                'name' => 'ROSMAN BIN ABD JALIL',
                'wadah_state' => 'JOHOR',
                'ic' => '630829055473',
                'state' => 'JOHOR',
            ]),
        ]));

        $report = $this->runSync(false);

        $this->assertFalse($report['commit']);
        $this->assertSame(1, count($report['imported']));
        $this->assertNull(User::withoutGlobalScopes()->where('member_no', 'W2653')->first());
        $this->assertNull($this->wadah->fresh()->member_no_high_water_mark);
        $this->assertSame([], $this->fake->appended);
    }

    public function test_conflict_is_reported_when_number_already_used_by_another_identity(): void
    {
        $this->makeUser('Orang Lain', [
            'member_no' => 'W2653',
            'member_no_sequence' => 2653,
            'ic_number' => '900101011234',
        ]);

        $this->fake = new FakeGoogleSheets($this->sheetValues([
            $this->sheetRow([
                'no_ahli' => '2653',
                'name' => 'ROSMAN BIN ABD JALIL',
                'wadah_state' => 'JOHOR',
                'ic' => '630829055473',
                'state' => 'JOHOR',
            ]),
        ]));

        $report = $this->runSync(true);

        $this->assertSame([], $report['imported']);
        $this->assertCount(1, $report['conflicts']);
        $this->assertStringContainsString('sudah dipakai', $report['conflicts'][0]['reason']);
        $this->assertSame('Orang Lain', User::withoutGlobalScopes()->where('member_no', 'W2653')->value('name'));
        $this->assertSame([], $this->fake->appended);
    }

    public function test_fallback_match_by_name_and_state_updates_without_reimporting(): void
    {
        $this->makeUser('Ahmad Bin Fallback', [
            'member_no' => 'W2654',
            'member_no_sequence' => 2654,
            'ic_number' => null,
            'wadah_state' => 'JOHOR',
            'state' => 'Johor',
            'phone' => '0111111111',
        ]);

        $this->fake = new FakeGoogleSheets($this->sheetValues([
            $this->sheetRow([
                'no_ahli' => '2654',
                'name' => 'AHMAD FALLBACK',
                'wadah_state' => 'JOHOR',
                'state' => 'JOHOR',
                'phone' => '0112222222',
            ]),
        ]));

        $report = $this->runSync(true);

        $this->assertSame([], $report['imported']);
        $this->assertCount(1, $report['updated']);
        $this->assertContains('phone', $report['updated'][0]['fields']);
        $this->assertSame(1, User::withoutGlobalScopes()->where('name', 'like', 'Ahmad%Fallback%')->count());
        $this->assertSame('0112222222', User::withoutGlobalScopes()->where('member_no', 'W2654')->value('phone'));
    }

    public function test_email_owned_by_another_member_is_not_overwritten_on_repeat_sync(): void
    {
        $otherOrganisation = Organization::factory()->create(['name' => 'ABIM', 'slug' => 'abim']);

        $this->makeUser('Muhammad Syafiq Bin Ibrahim', [
            'current_organization_id' => $otherOrganisation->id,
            'member_no' => 'AWA65343',
            'member_no_sequence' => 65343,
            'email' => 'syafiq.syafiq.fiq0@gmail.com',
            'ic_number' => '900316145163',
        ]);

        $this->fake = new FakeGoogleSheets($this->sheetValues([
            $this->sheetRow([
                'no_ahli' => '2655',
                'name' => 'Muhammad Syafiq bin Ibrahim',
                'wadah_state' => 'Wilayah Persekutuan',
                'ic' => '900316145163',
                'state' => 'WILAYAH PERSEKUTUAN',
                'email' => 'syafiq.syafiq.fiq0@gmail.com',
            ]),
        ]));

        $first = $this->runSync(true);

        $this->assertSame(1, count($first['imported']));
        $created = User::withoutGlobalScopes()->where('member_no', 'W2655')->firstOrFail();
        $this->assertSame('w2655@mywap.my', $created->email);

        $second = $this->runSync(true);

        $this->assertSame([], $second['updated']);
        $this->assertSame('w2655@mywap.my', $created->fresh()->email);
    }

    public function test_db_only_members_from_2653_are_appended_and_placeholder_email_left_blank(): void
    {
        $this->makeUser('Ahli Lama', [
            'member_no' => 'W1000',
            'member_no_sequence' => 1000,
            'email' => 'lama@example.com',
        ]);

        $this->makeUser('Ahli Baru Web', [
            'member_no' => 'W2657',
            'member_no_sequence' => 2657,
            'ic_number' => '900202021234',
            'email' => 'baru@example.com',
            'phone' => '0123456789',
            'wadah_state' => 'SELANGOR',
            'state' => 'Selangor',
            'registration_year' => '2026',
            'key_in_date' => '2026-12-18',
        ]);

        $this->makeUser('Ahli Placeholder', [
            'member_no' => 'W2658',
            'member_no_sequence' => 2658,
            'ic_number' => '900303031234',
            'email' => 'w2658@mywap.my',
            'wadah_state' => 'SELANGOR',
            'state' => 'Selangor',
        ]);

        $this->fake = new FakeGoogleSheets($this->sheetValues([
            $this->sheetRow([
                'no_ahli' => '2656',
                'name' => 'NOR ZUHAIRATUN BINTI MD RADZI',
                'wadah_state' => 'KEDAH',
                'ic' => '781110-02-5554',
                'state' => 'KEDAH',
            ]),
        ]));

        $report = $this->runSync(true);

        $this->assertSame(2, count($report['appended']));
        $this->assertCount(2, $this->fake->appended);

        $rowsByNo = [];
        foreach ($this->fake->appended as $row) {
            $rowsByNo[$row[12]] = $row;
        }

        $this->assertArrayHasKey('2657', $rowsByNo);
        $this->assertArrayNotHasKey('1000', $rowsByNo);
        $this->assertSame('Ahli Baru Web', $rowsByNo['2657'][13]);
        $this->assertSame('900202021234', $rowsByNo['2657'][17]);
        $this->assertSame('baru@example.com', $rowsByNo['2657'][25]);
        $this->assertSame('', $rowsByNo['2657'][11]);
        $this->assertSame('', $rowsByNo['2657'][0]);

        $this->assertSame('', $rowsByNo['2658'][25]);
        $this->assertSame([], $report['conflicts']);
    }
}

class FakeGoogleSheets extends GoogleSheets
{
    public array $values;

    public array $appended = [];

    public array $appendedRanges = [];

    public function __construct(array $values)
    {
        $this->values = $values;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function resolveSheetTitle(string $spreadsheetId, int $gid): string
    {
        return 'WADAH';
    }

    public function getValues(string $spreadsheetId, string $range): array
    {
        return $this->values;
    }

    public function appendValues(string $spreadsheetId, string $range, array $rows): array
    {
        $this->appendedRanges[] = $range;
        foreach ($rows as $row) {
            $this->appended[] = $row;
        }

        return [];
    }
}
