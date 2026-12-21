<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    private const WADAH_STATE_ORDER = [
        'Johor',
        'Kedah',
        'Kelantan',
        'Melaka',
        'Negeri Sembilan',
        'Pahang',
        'Perak',
        'Perlis',
        'Pulau Pinang',
        'Sabah',
        'Sarawak',
        'Selangor',
        'Terengganu',
        'Wilayah Persekutuan',
        'Tidak Dinyatakan',
    ];

    /**
     * Report of total membership overall and broken down by state (CSV).
     */
    public function exportMembersByState(Request $request): StreamedResponse
    {
        $admin = $request->user();

        abort_unless($admin->hasRole(['Admin', 'Superadmin', 'org-admin', 'Admin Cawangan']), 403);

        $query = $this->scopedMembers($request);

        $total = (clone $query)->count();

        $orgId = $admin->hasRole('Superadmin')
            ? ((int) $request->input('organization_id') ?: null)
            : (int) $admin->current_organization_id;

        $states = $this->stateReportRows(clone $query, $orgId);

        $fileName = 'laporan-keahlian-'.$this->scopeSuffix($request).now()->format('Ymd-His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
        ];

        return response()->stream(function () use ($total, $states): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['Laporan Jumlah Keahlian']);
            fputcsv($handle, ['Jumlah Keseluruhan Ahli', $total]);
            fputcsv($handle, []);
            fputcsv($handle, ['Negeri', 'Jumlah Ahli', 'Peratus']);
            fputcsv($handle, ['Semua Negeri', $total, '100%']);

            foreach ($states as $state) {
                $percent = $total > 0 ? round(($state->total / $total) * 100, 1) : 0;
                fputcsv($handle, [$state->state, $state->total, $percent.'%']);
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Export senarai ahli (CSV).
     *
     * - `type`            : `simple` (ringkas) atau `full` (penuh — termasuk alamat & maklumat lain).
     * - `organization_id` : hanya untuk Superadmin. Kosong = semua organisasi.
     * - `branch_id`       : Admin organisasi boleh tapis cawangan/negeri sendiri.
     * - `state`           : Admin organisasi boleh tapis mengikut negeri.
     *
     * Admin Cawangan sentiasa dihadkan kepada ahli cawangan sendiri.
     * Admin organisasi dihadkan kepada organisasi sendiri.
     */
    public function exportMembers(Request $request): StreamedResponse
    {
        $admin = $request->user();

        abort_unless($admin->hasRole(['Admin', 'Superadmin', 'org-admin', 'Admin Cawangan']), 403);

        $isFull = $request->input('type') === 'full';

        $numericMemberNo = match (DB::getDriverName()) {
            'pgsql' => "CASE WHEN member_no ~ '^[A-Za-z]+[0-9]{1,18}$' THEN CAST(substring(member_no from '[0-9]+$') AS BIGINT) END",
            'sqlite' => "CASE WHEN ltrim(upper(member_no), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') <> '' AND ltrim(upper(member_no), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') NOT GLOB '*[^0-9]*' THEN CAST(ltrim(upper(member_no), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') AS INTEGER) END",
            default => "CAST(NULLIF(REGEXP_SUBSTR(member_no, '[0-9]+$'), '') AS UNSIGNED)",
        };
        $memberNumberOrder = "COALESCE(member_no_sequence, {$numericMemberNo})";

        $query = $this->scopedMembers($request)
            ->with(['organization', 'branch', 'membershipFees' => fn ($q) => $q->where('year', now()->year)])
            ->orderByRaw("CASE WHEN {$memberNumberOrder} IS NULL THEN 1 ELSE 0 END")
            ->orderByRaw($memberNumberOrder)
            ->orderBy('member_no')
            ->orderBy('name');

        $label = $isFull ? 'members-full' : 'members';
        $fileName = $label.'-export-'.$this->scopeSuffix($request).now()->format('Ymd-His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
        ];

        return response()->stream(function () use ($query, $isFull): void {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM supaya Excel membuka aksara dengan betul.
            fwrite($handle, "\xEF\xBB\xBF");

            $columns = $isFull
                ? $this->fullColumns()
                : $this->simpleColumns();

            fputcsv($handle, $columns);

            $query->lazy(500)->each(function ($member) use ($handle, $isFull): void {
                $fee = $member->membershipFees->first();

                if ($isFull) {
                    fputcsv($handle, $this->fullRow($member, $fee));
                } else {
                    fputcsv($handle, $this->simpleRow($member, $fee));
                }
            });

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Had skop eksport mengikut peranan pengguna.
     *
     * - Superadmin : semua ahli; boleh tapis `organization_id` / `branch_id` / `state`.
     * - Admin Cawangan : hanya ahli cawangan sendiri (tidak boleh ditapis ke cawangan lain).
     * - Admin / org-admin : hanya organisasi sendiri; boleh tapis cawangan/negeri.
     */
    private function scopedMembers(Request $request): Builder
    {
        $admin = $request->user();

        $query = User::withoutGlobalScope(OrganizationScope::class)->excludeAdminPanel();

        $organizationId = (int) $request->input('organization_id');
        $branchId = (int) $request->input('branch_id');
        $state = trim((string) $request->input('state'));

        if ($admin->hasRole('Superadmin')) {
            if ($organizationId) {
                $query->where('current_organization_id', $organizationId);
            }

            if ($branchId) {
                $query->where('branch_id', $branchId);
            }

            if ($state !== '') {
                $query->whereHas('branch', fn (Builder $q) => $q->where('state', $state));
            }

            return $query;
        }

        abort_if(! $admin->current_organization_id, 403, 'Akses ditolak.');

        $query->where('current_organization_id', $admin->current_organization_id);

        if ($admin->isBranchAdmin()) {
            $branchIds = $admin->managedBranchIds();
            abort_if($branchIds === [], 403, 'Akaun admin cawangan/negeri ini tiada cawangan/negeri.');

            return $query->whereIn('branch_id', $branchIds);
        }

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if ($state !== '') {
            $query->whereHas('branch', fn (Builder $q) => $q->where('state', $state));
        }

        return $query;
    }

    /**
     * Akhiran nama fail supaya jelas skop eksport (cawangan/negeri).
     */
    private function scopeSuffix(Request $request): string
    {
        $admin = $request->user();

        if ($admin->isBranchAdmin() && $admin->managedBranchIds() !== []) {
            $ids = $admin->managedBranchIds();

            return count($ids) === 1
                ? 'cawangan-'.$ids[0].'-'
                : 'cawangan-'.count($ids).'cawangan-';
        }

        $branchId = (int) $request->input('branch_id');
        if ($branchId) {
            return 'cawangan-'.$branchId.'-';
        }

        $state = trim((string) $request->input('state'));
        if ($state !== '') {
            return preg_replace('/[^A-Za-z0-9]+/', '-', $state).'-';
        }

        return '';
    }

    private function stateReportRows(Builder $query, ?int $orgId): Collection
    {
        if ($orgId && Organization::whereKey($orgId)->value('slug') === 'wadah') {
            return $this->wadahStateRows($query, $orgId);
        }

        return $this->genericStateRows($query);
    }

    private function wadahStateRows(Builder $query, int $orgId): Collection
    {
        $branchCounts = (clone $query)
            ->selectRaw('branch_id, COUNT(*) as total')
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id');

        $labels = Branch::query()
            ->where('organization_id', $orgId)
            ->pluck('name', 'id')
            ->map(fn ($name) => $this->canonicalStateLabel((string) $name))
            ->all();

        $counts = array_fill_keys(self::WADAH_STATE_ORDER, 0);

        foreach ($branchCounts as $branchId => $total) {
            $label = $branchId ? ($labels[$branchId] ?? 'Tidak Dinyatakan') : 'Tidak Dinyatakan';
            if (! array_key_exists($label, $counts)) {
                $counts[$label] = 0;
            }
            $counts[$label] += (int) $total;
        }

        return collect(self::WADAH_STATE_ORDER)
            ->map(fn ($state) => (object) ['state' => $state, 'total' => $counts[$state] ?? 0]);
    }

    private function genericStateRows(Builder $query): Collection
    {
        $rows = (clone $query)
            ->selectRaw("COALESCE(NULLIF(TRIM(state), ''), 'Tidak Dinyatakan') as state, COUNT(*) as total")
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $label = $this->canonicalStateLabel((string) $row->state);
            $counts[$label] = ($counts[$label] ?? 0) + (int) $row->total;
        }

        return collect($counts)
            ->map(fn ($count, $state) => (object) ['state' => $state, 'total' => $count])
            ->sort(function ($a, $b) {
                return $b->total <=> $a->total ?: strcmp($a->state, $b->state);
            })
            ->values();
    }

    private function canonicalStateLabel(string $value): string
    {
        $key = (string) preg_replace('/[^A-Z]/', '', strtoupper(trim($value)));

        $labels = [
            'JOHOR' => 'Johor',
            'KEDAH' => 'Kedah',
            'KELANTAN' => 'Kelantan',
            'MELAKA' => 'Melaka',
            'NEGERISEMBILAN' => 'Negeri Sembilan',
            'PAHANG' => 'Pahang',
            'PERAK' => 'Perak',
            'PERLIS' => 'Perlis',
            'PULAUPINANG' => 'Pulau Pinang',
            'PENANG' => 'Pulau Pinang',
            'SABAH' => 'Sabah',
            'SARAWAK' => 'Sarawak',
            'SELANGOR' => 'Selangor',
            'TERENGGANU' => 'Terengganu',
            'WILAYAHPERSEKUTUAN' => 'Wilayah Persekutuan',
            'WILAYAHPERSEKUTAN' => 'Wilayah Persekutuan',
            'PUSAT' => 'Tidak Dinyatakan',
            'TIADANEGERI' => 'Tidak Dinyatakan',
            'TIDAKDINYATAKAN' => 'Tidak Dinyatakan',
        ];

        if ($key === '') {
            return 'Tidak Dinyatakan';
        }

        return $labels[$key] ?? Str::title(strtolower(trim($value)));
    }

    private function simpleColumns(): array
    {
        return ['No Ahli', 'Nama', 'Email', 'Phone', 'IC', 'DOB', 'Organisasi', 'Cawangan/Negeri', 'Status Yuran'];
    }

    private function fullColumns(): array
    {
        return [
            'No Ahli', 'Nama', 'Email', 'Phone', 'IC', 'DOB', 'Jantina', 'Status Perkahwinan',
            'Organisasi', 'Cawangan/Negeri', 'Alamat 1', 'Alamat 2', 'Poskod', 'Bandar', 'Negeri',
            'Telefon Rumah', 'Telefon Pejabat', 'No Faks',
            'Tahap Pendidikan', 'Bidang Kerjaya', 'Industri', 'Kepakaran', 'Jawatan',
            'Nama Kontak Kecemasan', 'Telefon Kontak Kecemasan',
            'Lokaliti', 'LinkedIn', 'Status Yuran', 'Status Aktif', 'Tarikh Daftar',
        ];
    }

    private function simpleRow(User $member, $fee): array
    {
        return [
            $member->member_no,
            $member->name,
            $member->email,
            $this->excelText($member->phone),
            $member->ic_number,
            optional($member->dob)->format('Y-m-d'),
            $member->organization?->name,
            $member->branch?->name,
            $this->feeStatusLabel($fee),
        ];
    }

    private function fullRow(User $member, $fee): array
    {
        return [
            $member->member_no,
            $member->name,
            $member->email,
            $this->excelText($member->phone),
            $member->ic_number,
            optional($member->dob)->format('Y-m-d'),
            $member->gender,
            $member->marital_status,
            $member->organization?->name,
            $member->branch?->name,
            $member->address_1,
            $member->address_2,
            $member->postcode,
            $member->city,
            $member->state,
            $this->excelText($member->home_phone),
            $this->excelText($member->office_phone),
            $this->excelText($member->fax_number),
            $member->education_level,
            $member->current_profession,
            $member->industry,
            $member->expertise,
            $member->position,
            $member->emergency_contact_name,
            $this->excelText($member->emergency_contact_phone),
            $member->locality,
            $member->linkedin_url,
            $this->feeStatusLabel($fee),
            $member->is_active ? 'Aktif' : 'Tidak Aktif',
            $member->created_at?->format('Y-m-d'),
        ];
    }

    private function feeStatusLabel($fee): string
    {
        $status = $fee?->status?->value ?? $fee?->status ?? 'unpaid';

        return match ($status) {
            'paid' => 'Sudah Bayar',
            'exempted' => 'Dikecualikan',
            'life_member' => 'Seumur Hidup',
            default => 'Belum Bayar',
        };
    }

    /** Keep phone numbers as text when Excel opens the CSV, including leading zeroes. */
    private function excelText(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '';

        return '="'.str_replace('"', '""', $value).'"';
    }
}
