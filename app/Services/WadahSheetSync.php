<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use App\Support\Malaysia;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Sync dua hala WADAH: Google Sheet (input admin) <-> myWAP.
 *
 * Prinsip keselamatan:
 *  - Hanya baris sheet dengan No Ahli >= `wadah_sync_from` (lalai 2653) diproses.
 *  - Baris bawah threshold tidak diubah atau ditulis semula.
 *  - Operasi ke sheet hanya `append` baris baharu; tiada sel sedia ada diubah.
 */
class WadahSheetSync
{
    private const HEADER_SCAN_ROWS = 100;

    public function __construct(private GoogleSheets $sheets) {}

    /**
     * @return array<string, mixed>
     */
    public function run(bool $commit = false): array
    {
        $spreadsheetId = (string) config('services.google_sheets.wadah_spreadsheet_id', '');
        if ($spreadsheetId === '') {
            throw new RuntimeException('GOOGLE_SHEET_WADAH_ID belum diset.');
        }

        $gid = (int) config('services.google_sheets.wadah_gid', 0);
        $minNo = (int) config('services.google_sheets.wadah_sync_from', 2653);

        $org = Organization::where('slug', 'wadah')->first();
        if (! $org) {
            throw new RuntimeException('Organisasi WADAH tak jumpa.');
        }

        $title = $this->sheets->resolveSheetTitle($spreadsheetId, $gid);
        $values = $this->sheets->getValues($spreadsheetId, $title);

        [$headerIndex, $headers] = $this->locateHeader($values);
        $columns = $this->mapColumns($headers);
        $columnCount = count($headers);
        $dataRows = array_slice($values, $headerIndex + 1);

        $branchMap = $this->loadBranches((int) $org->id);

        $dbUsers = User::withoutGlobalScope(OrganizationScope::class)
            ->where('current_organization_id', $org->id)
            ->whereNull('deleted_at')
            ->get();

        $dbByIc = [];
        $dbByMemberNo = [];
        $dbByNameState = [];

        foreach ($dbUsers as $user) {
            $memberKey = strtoupper((string) $user->member_no);
            if ($memberKey !== '') {
                $dbByMemberNo[$memberKey] = $user;
            }

            $ic = $this->normalizeIc($user->ic_number);
            if ($ic !== null) {
                $dbByIc[$ic][] = $user;
            }

            $nameKey = $this->nameStateKey($user->name, $user->wadah_state ?: $user->state);
            if ($nameKey !== null) {
                $dbByNameState[$nameKey][] = $user;
            }
        }

        $sheetByIc = [];
        $sheetByNameState = [];
        $sheetByMemberNo = [];
        $parsedRows = [];
        $allSheetMaxNo = 0;
        $sheetMaxNo = 0;

        foreach ($dataRows as $offset => $rawRow) {
            $row = $this->extractRow($rawRow, $columns);
            if ($row['name'] === '' && $row['no_ahli'] === null) {
                continue;
            }

            $memberNo = $row['no_ahli'] !== null
                ? 'W'.str_pad((string) $row['no_ahli'], 4, '0', STR_PAD_LEFT)
                : null;
            $ic = $this->normalizeIc($row['ic']);
            $nameKey = $this->nameStateKey($row['name'], $row['wadah_state'] ?: $row['state']);

            if ($memberNo !== null) {
                $sheetByMemberNo[strtoupper($memberNo)] = true;
            }
            if ($ic !== null) {
                $sheetByIc[$ic] = true;
            }
            if ($nameKey !== null) {
                $sheetByNameState[$nameKey] = true;
            }

            if ($row['no_ahli'] !== null) {
                $allSheetMaxNo = max($allSheetMaxNo, $row['no_ahli']);
            }

            if ($row['no_ahli'] === null || $row['no_ahli'] < $minNo) {
                continue;
            }

            $sheetMaxNo = max($sheetMaxNo, $row['no_ahli']);
            $row['member_no'] = $memberNo;
            $row['unique_key'] = $memberNo;
            $row['sheet_row'] = $headerIndex + 2 + $offset;
            $parsedRows[] = $row;
        }

        $report = [
            'tab' => $title,
            'header_row' => $headerIndex + 1,
            'min_no' => $minNo,
            'sheet_max_no' => $allSheetMaxNo,
            'high_water_before' => (int) ($org->member_no_high_water_mark ?? 0),
            'high_water_after' => max((int) ($org->member_no_high_water_mark ?? 0), $sheetMaxNo),
            'imported' => [],
            'updated' => [],
            'appended' => [],
            'conflicts' => [],
            'skipped' => [],
            'commit' => $commit,
        ];

        $appendCandidates = $this->appendCandidates($dbUsers, $minNo, $sheetByMemberNo, $sheetByIc, $sheetByNameState);

        $process = function () use (
            $parsedRows, $org, $branchMap, $commit, &$dbByIc, &$dbByMemberNo, &$dbByNameState, &$report
        ): void {
            foreach ($parsedRows as $row) {
                $sheetNo = $row['no_ahli'];
                $memberNo = $row['member_no'];
                $ic = $this->normalizeIc($row['ic']);
                $nameKey = $this->nameStateKey($row['name'], $row['wadah_state'] ?: $row['state']);

                if ($row['name'] === '') {
                    $report['skipped'][] = [
                        'row' => $row['sheet_row'],
                        'no_ahli' => $sheetNo,
                        'name' => '',
                        'reason' => 'nama kosong',
                    ];

                    continue;
                }

                $match = null;
                $ambiguous = false;

                if ($ic !== null && ! empty($dbByIc[$ic])) {
                    $candidates = $dbByIc[$ic];
                    if (count($candidates) === 1) {
                        $match = $candidates[0];
                    } else {
                        $ambiguous = true;
                    }
                } elseif ($nameKey !== null && ! empty($dbByNameState[$nameKey])) {
                    $candidates = $dbByNameState[$nameKey];
                    if (count($candidates) === 1) {
                        $match = $candidates[0];
                    } else {
                        $ambiguous = true;
                    }
                }

                if ($ambiguous) {
                    $report['conflicts'][] = [
                        'row' => $row['sheet_row'],
                        'no_ahli' => $sheetNo,
                        'name' => $row['name'],
                        'reason' => 'padanan berganda dalam myWAP',
                    ];

                    continue;
                }

                if ($match) {
                    if (strtoupper((string) $match->member_no) !== strtoupper((string) $memberNo)) {
                        $report['conflicts'][] = [
                            'row' => $row['sheet_row'],
                            'no_ahli' => $sheetNo,
                            'name' => $row['name'],
                            'reason' => 'identiti sama tetapi no myWAP berbeza ('.$match->member_no.')',
                        ];

                        continue;
                    }

                    $changes = $this->updateUserFromRow($match, $row, $branchMap, $commit);
                    if ($changes !== []) {
                        $report['updated'][] = [
                            'row' => $row['sheet_row'],
                            'no_ahli' => $sheetNo,
                            'member_no' => $memberNo,
                            'name' => $row['name'],
                            'fields' => $changes,
                        ];
                    }

                    continue;
                }

                if (isset($dbByMemberNo[strtoupper((string) $memberNo)])) {
                    $report['conflicts'][] = [
                        'row' => $row['sheet_row'],
                        'no_ahli' => $sheetNo,
                        'name' => $row['name'],
                        'reason' => 'no ahli sudah dipakai ahli lain dalam myWAP',
                    ];

                    continue;
                }

                if ($commit) {
                    $user = $this->createUserFromRow($org, $row, $branchMap);
                    $key = strtoupper((string) $user->member_no);
                    $dbByMemberNo[$key] = $user;
                    if ($ic !== null) {
                        $dbByIc[$ic][] = $user;
                    }
                    if ($nameKey !== null) {
                        $dbByNameState[$nameKey][] = $user;
                    }
                }

                $report['imported'][] = [
                    'row' => $row['sheet_row'],
                    'no_ahli' => $sheetNo,
                    'member_no' => $memberNo,
                    'name' => $row['name'],
                    'ic' => $ic,
                    'wadah_state' => $row['wadah_state'],
                ];
            }
        };

        if ($commit) {
            DB::transaction(function () use ($process, $org, $report): void {
                $process();

                $highWater = $report['high_water_after'];
                if ($highWater > (int) ($org->member_no_high_water_mark ?? 0)) {
                    $org->member_no_high_water_mark = $highWater;
                    $org->save();
                }
            });
        } else {
            $process();
        }

        if ($commit && $appendCandidates !== []) {
            $rows = $appendCandidates
                ->map(fn (User $user) => $this->buildSheetRow($user, $columns, $columnCount))
                ->all();

            $lastCol = $this->columnLetter($columnCount - 1);
            $range = "'".str_replace("'", "''", $title)."'!A1:{$lastCol}1";
            $this->sheets->appendValues($spreadsheetId, $range, $rows);

            foreach ($appendCandidates as $user) {
                $report['appended'][] = [
                    'member_no' => $user->member_no,
                    'name' => $user->name,
                ];
            }
        } elseif (! $commit) {
            foreach ($appendCandidates as $user) {
                $report['appended'][] = [
                    'member_no' => $user->member_no,
                    'name' => $user->name,
                ];
            }
        }

        return $report;
    }

    /**
     * @return array{0: int, 1: array<int, string>}
     */
    private function locateHeader(array $values): array
    {
        $limit = min(count($values), self::HEADER_SCAN_ROWS);

        for ($i = 0; $i < $limit; $i++) {
            $cells = array_map(fn ($cell) => $this->normalizeHeader((string) $cell), $values[$i]);
            $hasNoAhli = false;
            $hasNama = false;
            $hasNoKp = false;

            foreach ($cells as $cell) {
                if ($cell === '') {
                    continue;
                }
                $hasNoAhli = $hasNoAhli || str_starts_with($cell, 'NO AHLI');
                $hasNama = $hasNama || $cell === 'NAMA';
                $hasNoKp = $hasNoKp || $cell === 'NO KP';
            }

            if ($hasNoAhli && $hasNama && $hasNoKp) {
                return [$i, array_map(fn ($cell) => (string) $cell, $values[$i])];
            }
        }

        throw new RuntimeException('Baris header Google Sheet (NO AHLI/NAMA/NO KP) tak jumpa.');
    }

    /**
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    private function mapColumns(array $headers): array
    {
        $columns = [
            'no_ahli' => null,
            'name' => null,
            'ic' => null,
            'birth_year' => null,
            'wadah_state' => null,
            'state' => null,
            'key_in_date' => null,
            'registration_year' => null,
            'address_1' => null,
            'address_2' => null,
            'postcode' => null,
            'city' => null,
            'phone' => null,
            'email' => null,
            'office_phone' => null,
            'home_phone' => null,
            'fax_number' => null,
            'current_profession' => null,
            'education_level' => null,
            'salutation' => null,
            'legacy_update_note' => null,
            'notes' => null,
        ];

        $catatanIndexes = [];

        foreach ($headers as $index => $header) {
            $normalized = $this->normalizeHeader((string) $header);
            if ($normalized === '') {
                continue;
            }

            if ($columns['no_ahli'] === null && str_starts_with($normalized, 'NO AHLI')) {
                $columns['no_ahli'] = $index;
            } elseif ($normalized === 'NAMA') {
                $columns['name'] = $index;
            } elseif ($normalized === 'NO KP') {
                $columns['ic'] = $index;
            } elseif ($normalized === 'TAHUN LAHIR') {
                $columns['birth_year'] = $index;
            } elseif ($normalized === 'WADAH NEGERI') {
                $columns['wadah_state'] = $index;
            } elseif ($normalized === 'STATE') {
                $columns['state'] = $index;
            } elseif ($normalized === 'TARIKH KEY-IN') {
                $columns['key_in_date'] = $index;
            } elseif ($normalized === 'TAHUN DAFTAR') {
                $columns['registration_year'] = $index;
            } elseif ($normalized === 'ALAMAT 1') {
                $columns['address_1'] = $index;
            } elseif ($normalized === 'ALAMAT 2') {
                $columns['address_2'] = $index;
            } elseif ($normalized === 'POSKOD') {
                $columns['postcode'] = $index;
            } elseif ($normalized === 'BANDAR') {
                $columns['city'] = $index;
            } elseif ($normalized === 'NO.H/P') {
                $columns['phone'] = $index;
            } elseif ($normalized === 'E-MEL') {
                $columns['email'] = $index;
            } elseif (str_starts_with($normalized, 'NO.TEL') && str_contains($normalized, '(P)')) {
                $columns['office_phone'] = $index;
            } elseif (str_starts_with($normalized, 'NO.TEL') && str_contains($normalized, '(R)')) {
                $columns['home_phone'] = $index;
            } elseif (str_starts_with($normalized, 'NO. FAKS')) {
                $columns['fax_number'] = $index;
            } elseif ($normalized === 'PEKERJAAN') {
                $columns['current_profession'] = $index;
            } elseif (str_starts_with($normalized, 'KELULUSAN AKADEMIK')) {
                $columns['education_level'] = $index;
            } elseif ($normalized === 'GELARAN') {
                $columns['salutation'] = $index;
            } elseif ($normalized === 'UPDATE') {
                $columns['legacy_update_note'] = $index;
            } elseif ($normalized === 'CATATAN') {
                $catatanIndexes[] = $index;
            }
        }

        if ($catatanIndexes !== []) {
            $updateIndex = $columns['legacy_update_note'];
            $afterUpdate = array_values(array_filter(
                $catatanIndexes,
                fn (int $index) => $updateIndex === null || $index > $updateIndex
            ));
            $columns['notes'] = $afterUpdate !== [] ? end($afterUpdate) : end($catatanIndexes);
        }

        return $columns;
    }

    /**
     * @param  array<int, mixed>  $rawRow
     * @param  array<string, int|null>  $columns
     * @return array<string, mixed>
     */
    private function extractRow(array $rawRow, array $columns): array
    {
        $cell = function (string $field) use ($rawRow, $columns): string {
            $index = $columns[$field] ?? null;

            return $index === null ? '' : trim((string) ($rawRow[$index] ?? ''));
        };

        $rawNoAhli = $cell('no_ahli');
        $noAhli = null;
        if ($rawNoAhli !== '') {
            if (preg_match('/^(\d+)(?:\.0+)?$/', $rawNoAhli, $matches)) {
                $noAhli = (int) $matches[1];
            } else {
                $digits = preg_replace('/\D/', '', $rawNoAhli);
                $noAhli = $digits === '' ? null : (int) $digits;
            }
        }

        return [
            'no_ahli' => $noAhli,
            'name' => $this->collapseWhitespace($cell('name')),
            'ic' => $cell('ic'),
            'birth_year' => $cell('birth_year'),
            'wadah_state' => $cell('wadah_state'),
            'state' => $cell('state'),
            'key_in_date' => $cell('key_in_date'),
            'registration_year' => $cell('registration_year'),
            'address_1' => $cell('address_1'),
            'address_2' => $cell('address_2'),
            'postcode' => $cell('postcode'),
            'city' => $cell('city'),
            'phone' => $cell('phone'),
            'email' => $cell('email'),
            'office_phone' => $cell('office_phone'),
            'home_phone' => $cell('home_phone'),
            'fax_number' => $cell('fax_number'),
            'current_profession' => $cell('current_profession'),
            'education_level' => $cell('education_level'),
            'salutation' => $cell('salutation'),
            'legacy_update_note' => $cell('legacy_update_note'),
            'notes' => $cell('notes'),
        ];
    }

    private function createUserFromRow(Organization $org, array $row, array $branchMap): User
    {
        $memberNo = (string) $row['member_no'];
        $formattedName = (string) User::formatName($this->collapseWhitespace($row['name']));
        $ic = $this->normalizeIc($row['ic']);
        $stateTitle = $this->canonicalState($row['wadah_state'] !== '' ? $row['wadah_state'] : $row['state']);
        $wadahState = $stateTitle;
        $branchId = $this->resolveBranchId($wadahState, $branchMap);
        $email = $this->cleanEmail($row['email']);

        if ($email !== null) {
            $taken = User::withoutGlobalScope(OrganizationScope::class)
                ->whereRaw('LOWER(email) = ?', [strtolower($email)])
                ->exists();
            if ($taken) {
                $email = null;
            }
        }

        if ($email === null) {
            $email = strtolower($memberNo).'@mywap.my';
        }

        $dob = User::parseDobFromIc($ic);
        $birthYear = $this->cleanText($row['birth_year']);
        if ($birthYear === null && $dob !== null) {
            $birthYear = substr($dob, 0, 4);
        }
        if ($dob === null && $birthYear !== null && ctype_digit($birthYear)) {
            $dob = sprintf('%04d-01-01', (int) $birthYear);
        }

        $user = User::create([
            'name' => $formattedName !== '' ? $formattedName : $row['name'],
            'email' => $email,
            'password' => Hash::make($memberNo),
            'phone' => $this->normalizePhone($row['phone']),
            'ic_number' => $ic,
            'dob' => $dob,
            'birth_year' => $birthYear,
            'gender' => User::guessGenderFromIc($ic),
            'current_organization_id' => $org->id,
            'branch_id' => $branchId,
            'member_no' => $memberNo,
            'member_no_sequence' => (int) $row['no_ahli'],
            'original_member_no' => $memberNo,
            'wadah_state' => $wadahState,
            'state' => $stateTitle,
            'key_in_date' => $this->parseDate($row['key_in_date']),
            'registration_year' => $this->cleanText($row['registration_year']),
            'address_1' => $this->cleanText($row['address_1']),
            'address_2' => $this->cleanText($row['address_2']),
            'postcode' => $this->cleanText($row['postcode']),
            'city' => $this->cleanText($row['city']),
            'office_phone' => $this->normalizePhone($row['office_phone']),
            'home_phone' => $this->normalizePhone($row['home_phone']),
            'fax_number' => $this->normalizePhone($row['fax_number']),
            'current_profession' => $this->cleanText($row['current_profession']),
            'education_level' => $this->cleanText($row['education_level']),
            'salutation' => $this->cleanText($row['salutation']),
            'legacy_update_note' => $this->cleanText($row['legacy_update_note']),
            'notes' => $this->cleanText($row['notes']),
            'is_active' => true,
            'membership_status' => 'active',
            'profile_completed_at' => now(),
        ]);

        if (Role::query()->where('name', 'Member')->where('guard_name', 'web')->exists()) {
            $user->assignRole('Member');
        }

        return $user;
    }

    /**
     * @return array<int, string> Senarai nama medan yang berubah.
     */
    private function updateUserFromRow(User $user, array $row, array $branchMap, bool $commit): array
    {
        $changes = [];
        $stateTitle = $this->canonicalState($row['wadah_state'] !== '' ? $row['wadah_state'] : $row['state']);
        $wadahState = $stateTitle;
        $branchId = $this->resolveBranchId($wadahState, $branchMap);
        $ic = $this->normalizeIc($row['ic']);
        $name = $this->collapseWhitespace($row['name']);
        $email = $this->cleanEmail($row['email']);

        if ($email !== null) {
            $takenByOther = User::withoutGlobalScope(OrganizationScope::class)
                ->whereRaw('LOWER(email) = ?', [strtolower($email)])
                ->where('id', '!=', $user->id)
                ->exists();
            if ($takenByOther) {
                $email = null;
            }
        }

        $candidates = [
            'name' => $name !== '' ? (string) User::formatName($name) : null,
            'ic_number' => $ic,
            'wadah_state' => $wadahState,
            'state' => $stateTitle,
            'branch_id' => $branchId,
            'key_in_date' => $this->parseDate($row['key_in_date']),
            'registration_year' => $this->cleanText($row['registration_year']),
            'birth_year' => $this->cleanText($row['birth_year']),
            'address_1' => $this->cleanText($row['address_1']),
            'address_2' => $this->cleanText($row['address_2']),
            'postcode' => $this->cleanText($row['postcode']),
            'city' => $this->cleanText($row['city']),
            'phone' => $this->normalizePhone($row['phone']),
            'email' => $email,
            'office_phone' => $this->normalizePhone($row['office_phone']),
            'home_phone' => $this->normalizePhone($row['home_phone']),
            'fax_number' => $this->normalizePhone($row['fax_number']),
            'current_profession' => $this->cleanText($row['current_profession']),
            'education_level' => $this->cleanText($row['education_level']),
            'salutation' => $this->cleanText($row['salutation']),
            'legacy_update_note' => $this->cleanText($row['legacy_update_note']),
            'notes' => $this->cleanText($row['notes']),
        ];

        if ($user->gender === null && $ic !== null) {
            $candidates['gender'] = User::guessGenderFromIc($ic);
        }
        if ($user->dob === null) {
            $candidates['dob'] = User::parseDobFromIc($ic);
        }

        foreach ($candidates as $field => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $current = $user->{$field};
            if ($field === 'dob' && $current !== null) {
                $current = $current instanceof \DateTimeInterface
                    ? $current->format('Y-m-d')
                    : (string) $current;
            }
            if ($field === 'key_in_date' && $current !== null) {
                $current = $current instanceof \DateTimeInterface
                    ? $current->format('Y-m-d')
                    : (string) $current;
            }

            if ((string) $current === (string) $value) {
                continue;
            }

            $user->{$field} = $value;
            $changes[] = $field;
        }

        if ($commit && $changes !== []) {
            $user->save();
        }

        return $changes;
    }

    /**
     * @param  Collection<int, User>  $dbUsers
     * @param  array<string, bool>  $sheetByMemberNo
     * @param  array<string, bool>  $sheetByIc
     * @param  array<string, bool>  $sheetByNameState
     * @return Collection<int, User>
     */
    private function appendCandidates(
        Collection $dbUsers,
        int $minNo,
        array $sheetByMemberNo,
        array $sheetByIc,
        array $sheetByNameState
    ): Collection {
        return $dbUsers->filter(function (User $user) use ($minNo, $sheetByMemberNo, $sheetByIc, $sheetByNameState): bool {
            $sequence = $this->sequenceFor($user);
            if ($sequence === null || $sequence < $minNo) {
                return false;
            }

            $memberKey = strtoupper((string) $user->member_no);
            if ($memberKey === '') {
                return false;
            }
            if (isset($sheetByMemberNo[$memberKey])) {
                return false;
            }

            $ic = $this->normalizeIc($user->ic_number);
            if ($ic !== null && isset($sheetByIc[$ic])) {
                return false;
            }

            $nameKey = $this->nameStateKey($user->name, $user->wadah_state ?: $user->state);
            if ($nameKey !== null && isset($sheetByNameState[$nameKey])) {
                return false;
            }

            return true;
        })->values();
    }

    /**
     * @param  array<string, int|null>  $columns
     * @return array<int, string>
     */
    private function buildSheetRow(User $user, array $columns, int $columnCount): array
    {
        $row = array_fill(0, $columnCount, '');
        $sequence = $this->sequenceFor($user);

        $values = [
            'no_ahli' => $sequence !== null ? str_pad((string) $sequence, 4, '0', STR_PAD_LEFT) : '',
            'name' => (string) $user->name,
            'ic' => (string) ($user->ic_number ?? ''),
            'birth_year' => (string) ($user->birth_year ?? ''),
            'wadah_state' => (string) ($user->wadah_state ?? ''),
            'state' => (string) ($user->state ?? ''),
            'key_in_date' => $user->key_in_date?->format('Y-m-d') ?? '',
            'registration_year' => (string) ($user->registration_year ?? ''),
            'address_1' => (string) ($user->address_1 ?? ''),
            'address_2' => (string) ($user->address_2 ?? ''),
            'postcode' => (string) ($user->postcode ?? ''),
            'city' => (string) ($user->city ?? ''),
            'phone' => (string) ($user->phone ?? ''),
            'email' => $this->emailForSheet($user),
            'office_phone' => (string) ($user->office_phone ?? ''),
            'home_phone' => (string) ($user->home_phone ?? ''),
            'fax_number' => (string) ($user->fax_number ?? ''),
            'current_profession' => (string) ($user->current_profession ?? ''),
            'education_level' => (string) ($user->education_level ?? ''),
            'salutation' => (string) ($user->salutation ?? ''),
            'legacy_update_note' => (string) ($user->legacy_update_note ?? ''),
            'notes' => (string) ($user->notes ?? ''),
        ];

        foreach ($values as $field => $value) {
            $index = $columns[$field] ?? null;
            if ($index !== null && $index < $columnCount) {
                $row[$index] = $value;
            }
        }

        return $row;
    }

    private function emailForSheet(User $user): string
    {
        $email = trim((string) ($user->email ?? ''));
        if ($email === '' || str_ends_with(strtolower($email), '@mywap.my')) {
            return '';
        }

        return $email;
    }

    private function sequenceFor(User $user): ?int
    {
        if ($user->member_no_sequence !== null) {
            return (int) $user->member_no_sequence;
        }

        if (preg_match('/^[A-Za-z]*(\d+)$/', (string) $user->member_no, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * @return array<string, object>
     */
    private function loadBranches(int $orgId): array
    {
        $branches = DB::table('branches')->where('organization_id', $orgId)->get();
        $map = [];

        foreach ($branches as $branch) {
            $map[$this->normalizePlace((string) $branch->name)] = $branch;
        }

        return $map;
    }

    private function resolveBranchId(?string $canonicalState, array $branchMap): ?int
    {
        if ($canonicalState === null || $canonicalState === '') {
            return $this->pusatBranchId($branchMap);
        }

        $normalized = $this->normalizePlace($canonicalState);

        if (str_starts_with($normalized, 'WILAYAH')) {
            foreach ($branchMap as $key => $branch) {
                if (str_starts_with($key, 'WILAYAH')) {
                    return (int) $branch->id;
                }
            }
        }

        if (isset($branchMap[$normalized])) {
            return (int) $branchMap[$normalized]->id;
        }

        $best = null;
        $bestScore = 0.0;

        foreach ($branchMap as $key => $branch) {
            similar_text($normalized, $key, $score);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $branch;
            }
        }

        if ($best !== null && $bestScore >= 80.0) {
            return (int) $best->id;
        }

        return $this->pusatBranchId($branchMap);
    }

    private function pusatBranchId(array $branchMap): ?int
    {
        return isset($branchMap['PUSAT']) ? (int) $branchMap['PUSAT']->id : null;
    }

    private function nameStateKey(?string $name, ?string $state): ?string
    {
        $nameKey = $this->normalizePersonName((string) $name);
        if ($nameKey === '') {
            return null;
        }

        $stateKey = $this->normalizePlace((string) ($this->canonicalState((string) $state) ?? $state));

        return $nameKey.'|'.$stateKey;
    }

    private function normalizePersonName(string $value): string
    {
        $value = strtoupper($value);
        $value = (string) preg_replace('/\b(BINTI|BIN|BT)\b/', ' ', $value);

        return (string) preg_replace('/[^A-Z]/', '', $value);
    }

    private function canonicalState(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $key = (string) preg_replace('/[^A-Z]/', '', strtoupper($raw));

        if ($key === '') {
            return null;
        }

        $map = [
            'JOHOR' => 'Johor',
            'KEDAH' => 'Kedah',
            'KELANTAN' => 'Kelantan',
            'MELAKA' => 'Melaka',
            'NEGERISEMBILAN' => 'Negeri Sembilan',
            'NSEMBILAN' => 'Negeri Sembilan',
            'PAHANG' => 'Pahang',
            'PERAK' => 'Perak',
            'PERLIS' => 'Perlis',
            'PULAUPINANG' => 'Pulau Pinang',
            'PPINANG' => 'Pulau Pinang',
            'PENANG' => 'Pulau Pinang',
            'SABAH' => 'Sabah',
            'SARAWAK' => 'Sarawak',
            'SELANGOR' => 'Selangor',
            'TERENGGANU' => 'Terengganu',
            'WILAYAHPERSEKUTUAN' => 'Wilayah Persekutuan',
            'WILAYAHPERSEKUTAN' => 'Wilayah Persekutuan',
            'WPERSEKUTUAN' => 'Wilayah Persekutuan',
            'WP' => 'Wilayah Persekutuan',
            'KUALALUMPUR' => 'Wilayah Persekutuan',
            'PUTRAJAYA' => 'Wilayah Persekutuan',
        ];

        return $map[$key] ?? Str::title(strtolower($raw));
    }

    private function normalizePlace(string $value): string
    {
        return (string) preg_replace('/[^A-Z]/', '', strtoupper(trim($value)));
    }

    private function normalizeHeader(string $value): string
    {
        $value = str_replace("\xc2\xa0", ' ', $value);

        return trim((string) preg_replace('/\s+/', ' ', strtoupper($value)));
    }

    private function collapseWhitespace(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private function normalizeIc(?string $value): ?string
    {
        $raw = strtoupper(trim((string) $value));
        if ($raw === '') {
            return null;
        }

        $raw = str_replace(['-', ' '], '', $raw);

        if (preg_match('/^(\d{12})\.0$/', $raw, $matches)) {
            return $matches[1];
        }

        $digits = (string) preg_replace('/\D/', '', $raw);

        return strlen($digits) === 12 ? $digits : null;
    }

    private function normalizePhone(?string $value): ?string
    {
        $text = strtoupper(trim((string) $value));
        if ($text === '' || in_array($text, ['TIADA', 'TIADA.', '-', 'N/A', 'NA'], true)) {
            return null;
        }

        return Malaysia::normalizePhone($value);
    }

    private function cleanEmail(?string $value): ?string
    {
        $email = strtolower(trim((string) $value));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $email;
    }

    private function cleanText(?string $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '' || in_array(strtoupper($text), ['TIADA', 'TIADA.', '-', 'N/A', 'NA'], true)) {
            return null;
        }

        return $text;
    }

    private function parseDate(?string $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '' || in_array(strtoupper($raw), ['TIADA', '-'], true)) {
            return null;
        }

        $months = [
            'JAN' => 1, 'FEB' => 2, 'MAC' => 3, 'MAR' => 3, 'APR' => 4,
            'MEI' => 5, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'OGOS' => 8,
            'AUG' => 8, 'SEP' => 9, 'OKT' => 10, 'OCT' => 10, 'NOV' => 11,
            'DIS' => 12, 'DEC' => 12,
        ];

        if (preg_match('/^(\d{1,2})[-\/ ]([A-Za-z]+)[-\/ ](\d{2,4})$/', $raw, $matches)) {
            $day = (int) $matches[1];
            $month = $months[strtoupper($matches[2])] ?? null;
            $year = (int) $matches[3];
            if ($year < 100) {
                $year += 2000;
            }

            if ($month !== null && checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        try {
            return Carbon::parse($raw)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $index++;

        while ($index > 0) {
            $remainder = ($index - 1) % 26;
            $letter = chr(65 + $remainder).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }
}
