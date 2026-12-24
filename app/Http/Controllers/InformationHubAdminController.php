<?php

namespace App\Http\Controllers;

use App\Events\UserOrganizationTransitioned;
use App\Imports\MembersImport;
use App\Jobs\SendAnnouncementJob;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\AnnouncementImage;
use App\Models\Branch;
use App\Models\BranchAdmin;
use App\Models\BranchChangeRequest;
use App\Models\BranchTransitionHistory;
use App\Models\LibraryItem;
use App\Models\Organization;
use App\Models\OrganizationPosition;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use App\Models\UsrahGroup;
use App\Services\FeeService;
use App\Support\MalaysiaStates;
use App\Support\MemberNumber;
use App\Support\MemberSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

class InformationHubAdminController extends Controller
{
    public function libraryIndex(Request $request): Response
    {
        $user = $request->user()->load('organization');
        $isSuperadmin = $user->hasRole('Superadmin');
        $branchIds = $user->isBranchAdmin() ? $user->managedBranchIds() : [];

        $libraryItems = LibraryItem::query()
            ->with('organization:id,name,slug')
            ->when(! $isSuperadmin, fn ($q) => $q->where('organization_id', $user->current_organization_id))
            ->when($branchIds !== [], fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->latest()
            ->take(100)
            ->get()
            ->map(fn (LibraryItem $item) => [
                'id' => $item->id,
                'organization_id' => $item->organization_id,
                'organization_name' => $item->organization?->name,
                'branch_id' => $item->branch_id,
                'title' => $item->title,
                'description' => $item->description,
                'file_path' => $item->file_path,
                'cover_image_path' => $item->cover_image_path,
                'category' => $item->category,
                'created_at' => $item->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Admin/LibraryManage', [
            'isSuperadmin' => $isSuperadmin,
            'isBranchAdmin' => $user->isBranchAdmin(),
            'canManage' => $user->hasRole(['Superadmin', 'Admin', 'org-admin', 'Admin Cawangan']),
            'defaultOrganizationId' => $user->current_organization_id,
            'organizations' => $isSuperadmin
                ? Organization::query()->orderBy('min_age')->get(['id', 'name', 'slug', 'min_age', 'max_age'])
                : collect([[
                    'id' => $user->organization?->id,
                    'name' => $user->organization?->name,
                    'slug' => $user->organization?->slug,
                    'min_age' => $user->organization?->min_age,
                    'max_age' => $user->organization?->max_age,
                ]]),
            'libraryItems' => $libraryItems,
        ]);
    }

    public function index(Request $request, FeeService $feeService): Response
    {
        $user = $request->user()->load('organization');
        $isSuperadmin = $user->hasRole('Superadmin');
        $isBranchAdmin = $user->isBranchAdmin();
        $managedBranchId = $isBranchAdmin ? $user->managedBranchId() : null;
        $managedBranchIds = $isBranchAdmin ? $user->managedBranchIds() : [];

        $search = $request->input('search');
        $organizationIdFilter = $request->input('organization_id');
        $roleFilter = $request->input('role');
        $branchIdFilter = $request->input('branch_id');
        $stateFilter = $request->input('state');
        $activeFilter = $request->input('active');
        $appUsageFilter = $request->input('app_usage');
        $feeStatusFilter = $request->input('fee_status');
        $registeredFrom = $request->input('registered_from');
        $registeredTo = $request->input('registered_to');
        $sort = $request->input('sort', 'member_no_desc');
        $trashed = $request->boolean('trashed');
        $perPage = (int) ($request->input('per_page', 25));
        $perPage = in_array($perPage, [25, 50, 100]) ? $perPage : 25;

        $year = now()->year;
        $startYear = $feeService->startYear();

        $query = ($trashed ? User::onlyTrashed() : User::query())
            ->excludeAdminPanel()
            ->with([
                'organization:id,name,color_theme',
                'organizationPosition',
                'branch:id,name,organization_id',
                'roles',
                'membershipFees',
                'transitionHistory.fromOrganization',
                'transitionHistory.toOrganization',
            ]);

        if (! $isSuperadmin) {
            $query->where('current_organization_id', $user->current_organization_id);
        } elseif ($organizationIdFilter) {
            $query->where('current_organization_id', $organizationIdFilter);
        }

        if ($profileId = $request->integer('member_id')) {
            $query->whereKey($profileId);
        }

        if ($isBranchAdmin) {
            $requestedBranchId = $branchIdFilter ? (int) $branchIdFilter : null;

            if ($requestedBranchId && in_array($requestedBranchId, $managedBranchIds, true)) {
                $query->where('branch_id', $requestedBranchId);
            } else {
                $query->whereIn('branch_id', $managedBranchIds);
            }
        } elseif ($branchIdFilter) {
            $query->where('branch_id', $branchIdFilter);
        } elseif ($stateFilter) {
            // Padankan sama ada melalui cawangan atau negeri ahli sendiri, supaya
            // ahli tanpa cawangan tetapi ada negeri tetap muncul dalam filter.
            $query->where(function ($q) use ($stateFilter) {
                $q->whereHas('branch', fn ($branchQuery) => $branchQuery->where('state', $stateFilter))
                    ->orWhere('state', $stateFilter);
            });
        }

        if ($search) {
            // Padanan tidak sensitif huruf besar/kecil + tahan NBSP / berbilang
            // ruang, dan OR antara token supaya nama penuh tetap muncul walaupun
            // ada perkataan tambahan (cth. "bin Abdullah").
            MemberSearch::apply($query, $search, MemberSearch::COLUMNS, in_array($sort, ['newest', 'member_no_desc']));
        }

        if ($roleFilter) {
            $query->whereHas('roles', function ($q) use ($roleFilter) {
                $q->where('name', $roleFilter);
            });
        }

        if ($activeFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($activeFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if ($appUsageFilter === 'used') {
            $query->whereNotNull('first_login_at');
        } elseif ($appUsageFilter === 'never') {
            $query->whereNull('first_login_at');
        }

        if ($feeStatusFilter) {
            if ($year < $startYear) {
                if (in_array($feeStatusFilter, ['due', 'pending'], true)) {
                    $query->whereRaw('1 = 0');
                } elseif ($feeStatusFilter === 'life_member') {
                    $query->whereHas('membershipFees', fn ($q) => $q->where('status', 'life_member'));
                } elseif ($feeStatusFilter === 'exempted') {
                    $query->whereHas('membershipFees', fn ($q) => $q->where('status', 'exempted'));
                }
            } elseif ($feeStatusFilter === 'paid') {
                $query->whereHas('membershipFees', fn ($q) => $q->where('year', $year)->whereIn('status', ['paid', 'exempted']));
            } elseif ($feeStatusFilter === 'life_member') {
                $query->whereHas('membershipFees', fn ($q) => $q->where('status', 'life_member'));
            } elseif ($feeStatusFilter === 'exempted') {
                $query->whereHas('membershipFees', fn ($q) => $q->where('status', 'exempted'));
            } elseif ($feeStatusFilter === 'due') {
                $query->whereDoesntHave('membershipFees', fn ($q) => $q->where('year', $year)->whereIn('status', ['paid', 'exempted', 'life_member']));
            }
        }

        if ($registeredFrom) {
            $query->where('created_at', '>=', $registeredFrom.' 00:00:00');
        }

        if ($registeredTo) {
            $query->where('created_at', '<=', $registeredTo.' 23:59:59');
        }

        $branches = $isSuperadmin
            ? Branch::where('is_active', true)
                ->when($organizationIdFilter, fn ($q) => $q->where('organization_id', $organizationIdFilter))
                ->orderBy('state')->orderBy('name')
                ->get(['id', 'name', 'state', 'organization_id'])
            : Branch::where('organization_id', $user->current_organization_id)
                ->when($isBranchAdmin, fn ($q) => $q->whereKey($managedBranchIds))
                ->where('is_active', true)
                ->orderBy('state')->orderBy('name')
                ->get(['id', 'name', 'state', 'organization_id']);

        $numericMemberNo = match (DB::getDriverName()) {
            'pgsql' => "CASE WHEN member_no ~ '^[A-Za-z]+[0-9]{1,18}$' THEN CAST(substring(member_no from '[0-9]+$') AS BIGINT) END",
            'sqlite' => "CASE WHEN ltrim(upper(member_no), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') <> '' AND ltrim(upper(member_no), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') NOT GLOB '*[^0-9]*' THEN CAST(ltrim(upper(member_no), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') AS INTEGER) END",
            default => "CAST(NULLIF(REGEXP_SUBSTR(member_no, '[0-9]+$'), '') AS UNSIGNED)",
        };
        $memberNumberOrder = "COALESCE(member_no_sequence, {$numericMemberNo})";

        $members = $query->when($sort === 'recent_activation', fn ($q) => $q->orderByDesc('first_login_at')->orderByDesc('id'))
            ->when($sort === 'name_asc', fn ($q) => $q->orderBy('name')->orderBy('id'))
            ->when($sort === 'name_desc', fn ($q) => $q->orderByDesc('name')->orderByDesc('id'))
            ->when($sort === 'oldest', fn ($q) => $q->orderBy('created_at')->orderBy('id'))
            ->when($sort === 'newest', fn ($q) => $q->orderByDesc('created_at')->orderByDesc('id'))
            ->when(! in_array($sort, ['name_asc', 'name_desc', 'recent_activation', 'oldest', 'newest']), fn ($q) => $q
                ->orderByRaw("CASE WHEN {$memberNumberOrder} IS NULL THEN 1 ELSE 0 END")
                ->orderByRaw("{$memberNumberOrder} DESC")
                ->orderByDesc('id'))
            ->paginate($perPage)->withQueryString()
            ->through(function (User $u) use ($year, $startYear) {
                $fee = $u->membershipFees->where('year', $year)->first();
                $feeStatus = $fee?->status;

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'member_no' => $u->member_no,
                    'original_member_no' => $u->original_member_no,
                    'created_at' => $u->created_at?->format('d M Y'),
                    'first_login_at' => $u->first_login_at?->format('d M Y'),
                    'has_used_app' => $u->first_login_at !== null,
                    'ic_number' => $u->ic_number ?: '-',
                    'phone' => $u->phone,
                    'dob' => $u->dob?->format('d M Y'),
                    'gender' => $u->gender,
                    'marital_status' => $u->marital_status,
                    'education_level' => $u->education_level,
                    'current_profession' => $u->current_profession,
                    'industry' => $u->industry,
                    'expertise' => $u->expertise,
                    'position' => $u->position,
                    'position_id' => $u->position_id,
                    'position_badge' => $u->positionBadgePayload(),
                    'membership_status' => $u->membership_status,
                    'topics' => $u->topics,
                    'organization_name' => $u->organization?->name ?? 'Tiada Organisasi',
                    'organization_id' => $u->current_organization_id,
                    'organization_color' => $u->organization?->color_theme,
                    'branch_name' => $u->branch?->name ?? 'Tiada Cawangan/Negeri',
                    'branch_id' => $u->branch_id,
                    'locality' => $u->locality,
                    'linkedin_url' => $u->linkedin_url,
                    'profile_photo_path' => $u->profile_photo_path,
                    'address_1' => $u->address_1,
                    'address_2' => $u->address_2,
                    'postcode' => $u->postcode,
                    'city' => $u->city,
                    'state' => $u->state,
                    'emergency_contact_name' => $u->emergency_contact_name,
                    'emergency_contact_phone' => $u->emergency_contact_phone,
                    'role' => $u->roles->pluck('name')->first() ?? 'Member',
                    'has_role_admin_cawangan' => $u->roles->pluck('name')->contains('Admin Cawangan'),
                    'is_active' => (bool) $u->is_active,
                    'deleted_at' => $u->deleted_at?->format('d M Y H:i'),
                    'transition_history' => $u->transitionHistory->map(fn ($h) => [
                        'from' => $h->fromOrganization?->name ?? 'Pendaftaran',
                        'to' => $h->toOrganization->name,
                        'from_member_no' => $h->from_member_no,
                        'to_member_no' => $h->to_member_no,
                        'date' => $h->transitioned_at->format('d M Y'),
                        'color' => $h->toOrganization?->color_theme ?? '#6b7280',
                    ])->values(),
                    'fee_status' => $u->isFeeExcluded()
                        ? 'exempted'
                        : ($feeStatus?->value ?? $feeStatus ?? ($year < $startYear ? 'paid' : 'unpaid')),
                ];
            });

        $positions = OrganizationPosition::where('organization_id', $user->current_organization_id)
            ->orderBy('display_order')->get(['id', 'name']);

        $userQuery = User::withoutGlobalScope(OrganizationScope::class)
            ->excludeAdminPanel()
            ->when(! $isSuperadmin, fn ($q) => $q->where('current_organization_id', $user->current_organization_id))
            ->when($isBranchAdmin, fn ($q) => $q->whereIn('branch_id', $managedBranchIds));
        $stats = [
            'total' => (clone $userQuery)->count(),
            'aktif' => (clone $userQuery)->where('is_active', true)->count(),
            'tidak_aktif' => (clone $userQuery)->where('is_active', false)->count(),
            'sudah_guna_app' => (clone $userQuery)->whereNotNull('first_login_at')->count(),
            'belum_guna_app' => (clone $userQuery)->whereNull('first_login_at')->count(),
            'trashed' => (clone $userQuery)->onlyTrashed()->count(),
        ];

        $orgStats = [];
        if ($isSuperadmin) {
            $orgStats = Organization::query()->orderBy('min_age')->get(['id', 'name', 'slug'])
                ->map(fn ($org) => [
                    'id' => $org->id,
                    'name' => $org->name,
                    'slug' => $org->slug,
                    'member_count' => User::where('current_organization_id', $org->id)->excludeAdminPanel()->count(),
                ])->values();
        }

        return Inertia::render('Admin/InformationHubManage', [
            'profileId' => $request->integer('member_id') ?: null,
            'isSuperadmin' => $isSuperadmin,
            'isBranchAdmin' => $isBranchAdmin,
            'managedBranchId' => $managedBranchId,
            'managedBranchIds' => $managedBranchIds,
            'defaultOrganizationId' => $user->current_organization_id,
            'organizations' => $isSuperadmin
                ? Organization::query()->orderBy('min_age')->get(['id', 'name', 'slug', 'min_age', 'max_age'])
                : collect([[
                    'id' => $user->organization?->id,
                    'name' => $user->organization?->name,
                    'slug' => $user->organization?->slug,
                    'min_age' => $user->organization?->min_age,
                    'max_age' => $user->organization?->max_age,
                ]]),
            'members' => $members,
            'branches' => $branches,
            'states' => MalaysiaStates::all(),
            'orgPositions' => $positions,
            'stats' => $stats,
            'orgStats' => $orgStats,
            'filters' => [
                'search' => $search,
                'organization_id' => $organizationIdFilter,
                'role' => $roleFilter,
                'branch_id' => $branchIdFilter,
                'state' => $stateFilter,
                'active' => $activeFilter,
                'app_usage' => $appUsageFilter,
                'fee_status' => $feeStatusFilter,
                'registered_from' => $registeredFrom,
                'registered_to' => $registeredTo,
                'sort' => $sort,
                'per_page' => $perPage,
                'trashed' => $trashed,
            ],
        ]);
    }

    public function adminManagement(Request $request): Response
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);

        $isSuperadmin = $authUser->hasRole('Superadmin');
        $organizations = $isSuperadmin
            ? Organization::query()->orderBy('min_age')->get(['id', 'name', 'slug'])
            : collect();

        $requestedOrganizationId = $request->input('organization_id');
        $organizationId = $isSuperadmin
            ? (($requestedOrganizationId !== null && $requestedOrganizationId !== '' && (int) $requestedOrganizationId > 0)
                ? (int) $requestedOrganizationId
                : null)
            : (int) $authUser->current_organization_id;

        $adminRoles = $isSuperadmin
            ? ['Superadmin', 'Admin', 'org-admin', 'Admin Cawangan']
            : ['Admin', 'org-admin', 'Admin Cawangan'];

        $admins = User::withoutGlobalScope(OrganizationScope::class)
            ->whereHas('roles', fn ($query) => $query->whereIn('name', $adminRoles))
            ->when($isSuperadmin && $organizationId !== null, fn ($query) => $query->where('current_organization_id', $organizationId))
            ->when(! $isSuperadmin, fn ($query) => $query->where('current_organization_id', $authUser->current_organization_id))
            ->with([
                'roles',
                'organization:id,name,slug',
                'branch:id,name,state',
                'branchAdminAssignments.branch:id,name,state',
            ])
            ->orderBy('name')
            ->get()
            ->map(function (User $admin) use ($authUser, $isSuperadmin) {
                $canManageTarget = $admin->id !== $authUser->id
                    && ($isSuperadmin || $admin->isBranchAdmin());

                return [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'is_active' => (bool) $admin->is_active,
                    'roles' => $admin->getRoleNames()->sort()->values(),
                    'organization_name' => $admin->organization?->name,
                    'branch_name' => $admin->branch?->name,
                    'managed_branches' => $admin->isBranchAdmin()
                        ? $admin->branchAdminAssignments
                            ->where('role', BranchAdmin::ROLE_MANAGER)
                            ->map(fn (BranchAdmin $assignment) => [
                                'id' => $assignment->branch?->id,
                                'name' => $assignment->branch?->name,
                                'state' => $assignment->branch?->state,
                            ])
                            ->filter(fn (array $branch) => $branch['id'] !== null)
                            ->values()
                        : [],
                    'is_superadmin' => $admin->hasRole('Superadmin'),
                    'is_branch_admin' => $admin->isBranchAdmin(),
                    'is_self' => $admin->id === $authUser->id,
                    'can_toggle' => $canManageTarget,
                    'can_reset_password' => $canManageTarget,
                ];
            })
            ->values();

        return Inertia::render('Admin/AdminManage', [
            'admins' => $admins,
            'organizations' => $organizations,
            'organization_id' => $organizationId,
            'isSuperadmin' => $isSuperadmin,
        ]);
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole('Superadmin'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
        ]);

        $admin = User::withoutGlobalScopes()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'current_organization_id' => $data['organization_id'],
            'is_active' => true,
            'is_public_in_directory' => false,
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $admin->assignRole('Admin');

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $data['organization_id'],
            'target_type' => User::class,
            'target_id' => $admin->id,
            'action' => 'create_admin',
            'description' => "Akaun admin organisasi {$admin->name} dicipta oleh {$authUser->name}.",
        ]);

        return back()->with('success', 'Akaun admin organisasi berjaya dicipta.');
    }

    public function updateMember(Request $request, User $user): RedirectResponse
    {
        $authUser = $request->user();
        $isSuperadmin = $authUser->hasRole('Superadmin');

        if (! $isSuperadmin && $user->current_organization_id !== $authUser->current_organization_id) {
            abort(403);
        }

        if ($authUser->isBranchAdmin() && ! $authUser->canManageBranch($user->branch_id)) {
            abort(403);
        }

        if ($request->has('ic_number')) {
            $request->merge(['ic_number' => User::normalizeIc($request->input('ic_number'))]);
        }

        $normalizedIc = $request->input('ic_number');
        $icChanged = $normalizedIc !== User::normalizeIc($user->ic_number);
        $icRule = ['nullable', 'string', 'max:32'];
        if ($icChanged) {
            $icRule[] = 'regex:'.User::IC_VALIDATION_REGEX;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'ic_number' => $icRule,
            'member_no' => ['nullable', 'string', 'max:12', Rule::unique('users', 'member_no')->ignore($user->id)],
            'dob' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:lelaki,perempuan'],
            'marital_status' => ['nullable', 'in:bujang,berkahwin,bercerai,duda/janda'],
            'education_level' => ['nullable', 'string', 'max:120'],
            'current_profession' => ['nullable', 'string', 'max:120'],
            'industry' => ['nullable', 'string', 'max:120'],
            'expertise' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'topics' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'locality' => ['nullable', 'string', 'max:120'],
            'linkedin_url' => ['nullable', 'url', 'max:255'],
            'address_1' => ['nullable', 'string', 'max:255'],
            'address_2' => ['nullable', 'string', 'max:255'],
            'postcode' => ['nullable', 'string', 'max:5'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'is_public_in_directory' => ['nullable', 'boolean'],
        ]);

        if ($authUser->isBranchAdmin()) {
            unset($validated['branch_id']);
        }

        if ($icChanged && $normalizedIc !== null && User::icExistsInOrganization($normalizedIc, (int) $user->current_organization_id, (int) $user->id)) {
            throw ValidationException::withMessages([
                'ic_number' => 'No. Kad Pengenalan ini sudah digunakan dalam organisasi ini.',
            ]);
        }

        $originalMemberNo = $user->getOriginal('member_no');
        $originalBranchId = $user->getOriginal('branch_id');

        if (array_key_exists('position', $validated)) {
            $positionName = trim((string) $validated['position']);

            if ($positionName === '') {
                $validated['position'] = null;
                $validated['position_id'] = null;
            } else {
                $validated['position_id'] = OrganizationPosition::where('organization_id', $user->current_organization_id)
                    ->where('name', $positionName)
                    ->value('id');
            }
        }

        if (! empty($validated['member_no'])) {
            $no = Str::upper(trim($validated['member_no']));
            $validated['member_no'] = $no;
            $seq = (int) preg_replace('/^[A-Z]+/', '', $no);
            if ($seq > 0) {
                $validated['member_no_sequence'] = $seq;
            }
        }

        $user->update($validated);

        $desc = 'Profil ahli dikemas kini.';
        if (! empty($validated['member_no']) && $validated['member_no'] !== $originalMemberNo) {
            $desc = "No Ahli ditukar dari {$originalMemberNo} ke {$validated['member_no']}.";
        }

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => $desc !== 'Profil ahli dikemas kini.' ? 'update_member_no' : 'update_profile',
            'description' => $desc,
        ]);

        // If admin changed branch directly → bypass: auto-reject pending + record audit
        if (array_key_exists('branch_id', $validated) && $validated['branch_id'] != $originalBranchId) {
            BranchChangeRequest::where('user_id', $user->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $authUser->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => 'Ditukar terus oleh admin.',
                ]);

            BranchTransitionHistory::create([
                'user_id' => $user->id,
                'from_branch_id' => $originalBranchId,
                'to_branch_id' => $validated['branch_id'] ?: null,
                'changed_by' => $authUser->id,
                'change_type' => 'admin_direct',
            ]);
        }

        return back()->with('success', 'Profil ahli berjaya dikemas kini.');
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'is_pinned' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'target_criteria' => ['nullable', 'in:all,unpaid_fees,specific_usrah'],
            'usrah_group_id' => ['nullable', 'integer', 'exists:usrah_groups,id'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'gallery_images' => ['nullable', 'array'],
            'gallery_images.*' => ['image', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
        ]);

        if (($data['target_criteria'] ?? 'all') === 'specific_usrah' && empty($data['usrah_group_id'])) {
            return back()->withErrors(['usrah_group_id' => 'Sila pilih kumpulan usrah sasaran.'])->withInput();
        }

        $organizationId = $this->resolveOrganizationId($user, $data['organization_id'] ?? null);
        $branchId = $user->isBranchAdmin()
            ? $user->resolveManagedBranchId($request->integer('branch_id') ?: null)
            : null;

        if (($data['target_criteria'] ?? 'all') === 'specific_usrah' && ! empty($data['usrah_group_id']) && $branchId) {
            $usrahGroup = UsrahGroup::query()->find($data['usrah_group_id']);

            abort_unless($usrahGroup && $user->canManageBranch($usrahGroup->branch_id), 403);
        }

        $coverPath = $request->hasFile('cover_image')
            ? '/storage/'.ltrim($request->file('cover_image')->store('announcements/covers', 'public'), '/')
            : null;

        $announcement = Announcement::create([
            'organization_id' => $organizationId,
            'branch_id' => $branchId,
            'author_id' => $user->id,
            'title' => $data['title'],
            'content' => $data['content'],
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'published_at' => $data['published_at'] ?? now(),
            'cover_image_path' => $coverPath,
            'target_criteria' => $data['target_criteria'] ?? 'all',
            'usrah_group_id' => ($data['target_criteria'] ?? 'all') === 'specific_usrah'
                ? $data['usrah_group_id']
                : null,
        ]);

        if ($request->hasFile('gallery_images')) {
            foreach ($request->file('gallery_images') as $order => $image) {
                $path = $image->store('announcements/gallery', 'public');
                $announcement->images()->create([
                    'image_path' => '/storage/'.ltrim($path, '/'),
                    'display_order' => $order,
                ]);
            }
        }

        SendAnnouncementJob::dispatch($announcement->id);

        return back()->with('success', 'Pengumuman berjaya diterbitkan.');
    }

    public function togglePinned(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeAnnouncementAccess($request->user(), $announcement);

        $announcement->update([
            'is_pinned' => ! $announcement->is_pinned,
        ]);

        return back()->with('success', 'Status pinned pengumuman dikemas kini.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeAnnouncementAccess($request->user(), $announcement);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'is_pinned' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
            'target_criteria' => ['nullable', 'in:all,unpaid_fees,specific_usrah'],
            'usrah_group_id' => ['nullable', 'integer', 'exists:usrah_groups,id'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'remove_cover_image' => ['nullable', 'boolean'],
            'gallery_images' => ['nullable', 'array'],
            'gallery_images.*' => ['image', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => ['integer', 'exists:announcement_images,id'],
        ]);

        $coverPath = $announcement->cover_image_path;

        if ($request->hasFile('cover_image')) {
            $oldPath = ltrim(str_replace('/storage/', '', parse_url($announcement->cover_image_path ?? '', PHP_URL_PATH) ?? ''), '/');
            if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
            $coverPath = '/storage/'.ltrim($request->file('cover_image')->store('announcements/covers', 'public'), '/');
        } elseif ($request->boolean('remove_cover_image')) {
            $oldPath = ltrim(str_replace('/storage/', '', parse_url($announcement->cover_image_path ?? '', PHP_URL_PATH) ?? ''), '/');
            if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
            $coverPath = null;
        }

        $announcement->update([
            'title' => $data['title'],
            'content' => $data['content'],
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'published_at' => $data['published_at'] ?? $announcement->published_at,
            'cover_image_path' => $coverPath,
            'target_criteria' => $data['target_criteria'] ?? $announcement->target_criteria ?? 'all',
            'usrah_group_id' => ($data['target_criteria'] ?? $announcement->target_criteria ?? 'all') === 'specific_usrah'
                ? ($data['usrah_group_id'] ?? $announcement->usrah_group_id)
                : null,
        ]);

        // Remove gallery images
        if ($removeIds = $request->input('remove_image_ids')) {
            $images = AnnouncementImage::whereIn('id', $removeIds)
                ->where('announcement_id', $announcement->id)
                ->get();
            foreach ($images as $img) {
                $path = ltrim(str_replace('/storage/', '', parse_url($img->image_path ?? '', PHP_URL_PATH) ?? ''), '/');
                if ($path !== '' && Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
                $img->delete();
            }
        }

        // Add new gallery images
        if ($request->hasFile('gallery_images')) {
            $maxOrder = $announcement->images()->max('display_order') ?? -1;
            foreach ($request->file('gallery_images') as $order => $image) {
                $path = $image->store('announcements/gallery', 'public');
                $announcement->images()->create([
                    'image_path' => '/storage/'.ltrim($path, '/'),
                    'display_order' => $maxOrder + 1 + $order,
                ]);
            }
        }

        return back()->with('success', 'Pengumuman berjaya dikemas kini.');
    }

    public function destroyAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeAnnouncementAccess($request->user(), $announcement);

        $coverPath = ltrim(str_replace('/storage/', '', parse_url($announcement->cover_image_path ?? '', PHP_URL_PATH) ?? ''), '/');
        if ($coverPath !== '' && Storage::disk('public')->exists($coverPath)) {
            Storage::disk('public')->delete($coverPath);
        }

        foreach ($announcement->images as $img) {
            $path = ltrim(str_replace('/storage/', '', parse_url($img->image_path ?? '', PHP_URL_PATH) ?? ''), '/');
            if ($path !== '' && Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        $announcement->delete();

        return back()->with('success', 'Pengumuman berjaya dipadam.');
    }

    public function storeLibraryItem(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'pdf_file' => ['required', 'file', 'mimes:pdf', 'max:15360'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
        ]);

        $organizationId = $this->resolveOrganizationId($user, $data['organization_id'] ?? null);

        $path = $request->file('pdf_file')->store('library', 'public');
        $coverPath = $request->hasFile('cover_image')
            ? '/storage/'.ltrim($request->file('cover_image')->store('library/covers', 'public'), '/')
            : null;

        LibraryItem::create([
            'organization_id' => $organizationId,
            'branch_id' => $user->isBranchAdmin()
                ? $user->resolveManagedBranchId($request->integer('branch_id') ?: null)
                : null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? 'Umum',
            'file_path' => '/storage/'.ltrim($path, '/'),
            'cover_image_path' => $coverPath,
        ]);

        return back()->with('success', 'Dokumen PDF berjaya dimuat naik.');
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);

        $normalizedIcNumber = (string) User::normalizeIc($request->input('ic_number'));
        $request->merge(['ic_number' => $normalizedIcNumber]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'ic_number' => ['required', 'string', 'max:32', 'regex:'.User::IC_VALIDATION_REGEX],
            'phone' => ['nullable', 'string', 'max:255'],
            'dob' => ['required', 'date'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $dob = $request->date('dob');

        // Superadmin boleh pilih organisasi ikut umur; Admin dikunci pada
        // organisasi sendiri supaya tiada penciptaan ahli merentas organisasi.
        if ($authUser->isSuperadmin()) {
            $organization = $dob ? Organization::forAge($dob->age) : null;
            $organization ??= Organization::query()->orderBy('min_age')->first();
        } else {
            $organization = Organization::find($authUser->current_organization_id);
        }

        abort_if(! $organization, 422, 'Organisasi admin tidak sah.');

        if (User::icExistsInOrganization($normalizedIcNumber, (int) $organization->id)) {
            throw ValidationException::withMessages([
                'ic_number' => 'No. Kad Pengenalan ini sudah didaftarkan dalam organisasi ini.',
            ]);
        }

        $prefix = match ($organization?->slug) {
            'pkpim' => 'P',
            'abim' => 'A',
            'wadah' => 'W',
            default => 'M',
        };
        $padding = $prefix === 'W' ? 4 : 5;

        $max = User::where('member_no', 'like', $prefix.'%')
            ->max('member_no_sequence');
        $next = ($max ?? 0) + 1;
        $memberNo = $prefix.str_pad($next, $padding, '0', STR_PAD_LEFT);

        $user = User::withoutGlobalScope(OrganizationScope::class)->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'ic_number' => $data['ic_number'],
            'phone' => $data['phone'] ?? null,
            'dob' => $dob,
            'current_organization_id' => $organization?->id,
            'member_no' => $memberNo,
            'member_no_sequence' => $next,
            'original_member_no' => $memberNo,
            'password' => Hash::make($data['password'] ?: 'password123'),
        ]);

        if (Role::query()->where('name', 'Member')->where('guard_name', 'web')->exists()) {
            $user->assignRole('Member');
        }

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'organization_id' => $organization?->id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'create_member',
            'description' => "Ahli baharu {$user->name} ({$user->member_no}) ditambah oleh {$request->user()->name}.",
        ]);

        return back()->with('success', 'Ahli baharu berjaya ditambah.');
    }

    public function destroyLibraryItem(Request $request, LibraryItem $libraryItem): RedirectResponse
    {
        $this->authorizeLibraryItemAccess($request->user(), $libraryItem);

        $path = ltrim(str_replace('/storage/', '', parse_url($libraryItem->file_path, PHP_URL_PATH) ?? ''), '/');

        if ($path !== '' && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }

        $coverPath = ltrim(str_replace('/storage/', '', parse_url($libraryItem->cover_image_path ?? '', PHP_URL_PATH) ?? ''), '/');

        if ($coverPath !== '' && Storage::disk('public')->exists($coverPath)) {
            Storage::disk('public')->delete($coverPath);
        }

        $libraryItem->delete();

        return back()->with('success', 'Dokumen PDF berjaya dipadam.');
    }

    public function updateLibraryItem(Request $request, LibraryItem $libraryItem): RedirectResponse
    {
        $this->authorizeLibraryItemAccess($request->user(), $libraryItem);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'pdf_file' => ['nullable', 'file', 'mimes:pdf', 'max:15360'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
        ]);

        $filePath = $libraryItem->file_path;
        $coverImagePath = $libraryItem->cover_image_path;

        if ($request->hasFile('pdf_file')) {
            $oldPath = ltrim(str_replace('/storage/', '', parse_url($libraryItem->file_path, PHP_URL_PATH) ?? ''), '/');
            if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }

            $newPath = $request->file('pdf_file')->store('library', 'public');
            $filePath = '/storage/'.ltrim($newPath, '/');
        }

        if ($request->hasFile('cover_image')) {
            $oldCoverPath = ltrim(str_replace('/storage/', '', parse_url($libraryItem->cover_image_path ?? '', PHP_URL_PATH) ?? ''), '/');
            if ($oldCoverPath !== '' && Storage::disk('public')->exists($oldCoverPath)) {
                Storage::disk('public')->delete($oldCoverPath);
            }

            $newCoverPath = $request->file('cover_image')->store('library/covers', 'public');
            $coverImagePath = '/storage/'.ltrim($newCoverPath, '/');
        }

        $libraryItem->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? 'Umum',
            'file_path' => $filePath,
            'cover_image_path' => $coverImagePath,
        ]);

        return back()->with('success', 'Dokumen PDF berjaya dikemas kini.');
    }

    public function updateIcNumber(Request $request, User $user): RedirectResponse
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);
        $this->authorizeOrganizationAccess($authUser, (int) ($user->current_organization_id ?? 0));

        $normalizedIcNumber = (string) User::normalizeIc($request->input('ic_number'));
        $request->merge(['ic_number' => $normalizedIcNumber]);

        $data = $request->validate([
            'ic_number' => ['required', 'string', 'max:32', 'regex:'.User::IC_VALIDATION_REGEX],
        ]);

        if (User::icExistsInOrganization($data['ic_number'], (int) $user->current_organization_id, (int) $user->id)) {
            throw ValidationException::withMessages([
                'ic_number' => 'No. Kad Pengenalan ini sudah digunakan dalam organisasi ini.',
            ]);
        }

        $user->update([
            'ic_number' => $data['ic_number'],
        ]);

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'update_ic',
            'description' => 'No IC/Passport dikemas kini.',
        ]);

        return back()->with('success', 'No IC/Passport berjaya dikemas kini.');
    }

    /**
     * Pindah ahli ke organisasi lain secara manual — SUPERADMIN SAHAJA.
     * Direkod dalam history perjalanan ahli + notifikasi in-app (tiada emel).
     */
    public function moveOrganization(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('Superadmin'), 403);

        $data = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
        ]);

        $targetOrg = Organization::find((int) $data['organization_id']);

        if (! $targetOrg || $targetOrg->slug === 'management') {
            return back()->with('error', 'Organisasi sasaran tidak sah.');
        }

        $fromOrgId = $user->current_organization_id;

        if ((int) $fromOrgId === (int) $targetOrg->id) {
            return back()->with('error', 'Ahli ini sudah berada dalam organisasi tersebut.');
        }

        $fromMemberNo = $user->member_no;
        $newNumber = MemberNumber::allocate($targetOrg);

        $user->update([
            'current_organization_id' => $targetOrg->id,
            'branch_id' => null,
            'position' => null,
            'position_id' => null,
            'member_no' => $newNumber['member_no'] ?? $user->member_no,
            'member_no_sequence' => $newNumber['sequence'] ?? $user->member_no_sequence,
        ]);

        UserOrganizationTransitioned::dispatch(
            $user,
            $fromOrgId,
            $targetOrg->id,
            $fromMemberNo,
            $newNumber['member_no'] ?? null,
        );

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'organization_id' => $targetOrg->id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'move_organization',
            'description' => "Ahli {$user->name} dipindahkan ke {$targetOrg->name} secara manual.",
        ]);

        return back()->with('success', "Ahli {$user->name} berjaya dipindahkan ke {$targetOrg->name}.");
    }

    public function importStart(Request $request)
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
        ]);

        $organization = Organization::findOrFail(
            $authUser->isSuperadmin()
                ? (int) $request->input('organization_id')
                : (int) $authUser->current_organization_id
        );
        $prefix = '';
        if ($organization->slug === 'wadah') {
            $prefix = 'W';
        } elseif ($organization->slug === 'abim') {
            $prefix = 'A';
        } elseif ($organization->slug === 'pkpim') {
            $prefix = 'P';
        }

        $filePath = $request->file('excel_file')->store('imports', 'local');

        return response()->json(['filename' => $filePath, 'prefix' => $prefix]);
    }

    public function importChunk(Request $request)
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);
        $request->validate([
            'filename' => ['required', 'string'],
            'organization_id' => ['required', 'integer'],
            'prefix' => ['nullable', 'string'],
            'start_row' => ['required', 'integer'],
            'chunk_size' => ['required', 'integer'],
        ]);

        $organizationId = $authUser->isSuperadmin()
            ? (int) $request->organization_id
            : (int) $authUser->current_organization_id;

        ini_set('memory_limit', '512M');
        set_time_limit(120);

        try {
            $import = new MembersImport(
                $organizationId,
                $request->prefix ?? '',
                $request->start_row,
                $request->chunk_size
            );
            Excel::import($import, $request->filename, 'local');

            return response()->json([
                'processed' => $import->processedCount,
                'errors' => $import->errors,
            ]);
        } catch (\Exception $e) {
            Log::error('CHUNK IMPORT ERROR: '.$e->getMessage()."\n".$e->getTraceAsString());

            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function importFinish(Request $request)
    {
        abort_unless($request->user()?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);
        if ($request->filename && Storage::disk('local')->exists($request->filename)) {
            Storage::disk('local')->delete($request->filename);
        }

        return response()->json(['success' => true]);
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $authUser = $request->user();
        $this->authorizeAccountManagement($authUser, $user);

        if ($authUser->id === $user->id && $user->is_active) {
            return back()->with('error', 'Anda tidak boleh menyahaktifkan akaun sendiri.');
        }

        if ($user->is_active && $user->hasRole('Superadmin')) {
            $activeSuperadmins = User::withoutGlobalScope(OrganizationScope::class)
                ->whereHas('roles', fn ($query) => $query->where('name', 'Superadmin'))
                ->where('is_active', true)
                ->count();

            if ($activeSuperadmins <= 1) {
                return back()->with('error', 'Superadmin terakhir tidak boleh dinyahaktifkan.');
            }
        }

        $user->update(['is_active' => ! $user->is_active]);

        if (! $user->is_active) {
            $user->tokens()->delete();
        }

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => $user->is_active ? 'activate_member' : 'deactivate_member',
            'description' => $user->is_active
                ? 'Akaun diaktifkan semula.'
                : 'Akaun dinyahaktifkan.',
        ]);

        $status = $user->is_active ? 'diaktifkan' : 'dinyahaktifkan';

        return back()->with('success', "Akaun berjaya {$status}.");
    }

    public function activateAccount(Request $request, User $user): RedirectResponse
    {
        $authUser = $request->user();
        $this->authorizeAccountManagement($authUser, $user);

        if (! is_null($user->first_login_at)) {
            return back()->with('error', 'Akaun ini telah diaktifkan sebelum ini. Gunakan Tukar Kata Laluan jika pengguna tidak dapat log masuk.');
        }

        $temporaryPassword = 'Ahli'.random_int(1000, 9999);

        $user->update([
            'password' => Hash::make($temporaryPassword),
            'first_login_at' => now(),
            'must_change_password' => true,
            'is_active' => true,
        ]);
        $user->tokens()->delete();

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'activate_account_by_admin',
            'description' => 'Akaun diaktifkan oleh admin dengan kata laluan sementara.',
        ]);

        return back()
            ->with('success', "Akaun {$user->name} telah diaktifkan. Berikan kata laluan sementara ini kepada pengguna.")
            ->with('temporary_password', $temporaryPassword);
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $authUser = $request->user();
        $this->authorizeAccountManagement($authUser, $user);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);

        $user->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => true,
        ]);
        $user->tokens()->delete();

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'reset_password',
            'description' => 'Kata laluan ditetapkan semula oleh admin.',
        ]);

        return back()->with('success', 'Kata laluan berjaya ditetapkan. Pengguna perlu menukarnya selepas log masuk.');
    }

    private function authorizeAccountManagement(?User $authUser, User $user): void
    {
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin', 'Admin Cawangan']), 403);
        $this->authorizeOrganizationAccess($authUser, (int) ($user->current_organization_id ?? 0));

        if (! $authUser->hasRole('Superadmin') && $user->hasRole('Superadmin')) {
            abort(403);
        }

        // Admin organisasi hanya mengurus ahli dan Admin Cawangan. Admin
        // organisasi lain hanya boleh diurus oleh Superadmin.
        if (! $authUser->hasRole('Superadmin') && $user->isAdminPanelUser() && ! $user->isBranchAdmin()) {
            abort(403);
        }

        if ($authUser->isBranchAdmin() && ! $authUser->canManageBranch($user->branch_id)) {
            abort(403);
        }
    }

    /**
     * Pindahkan ahli ke Tong Sampah (soft delete). Rekod & sejarah kekal.
     * Superadmin (semua org) atau Admin (org sendiri) sahaja.
     */
    public function destroyMember(Request $request, User $user): RedirectResponse
    {
        $authUser = $request->user();
        $isSuperadmin = (bool) $authUser?->hasRole('Superadmin');

        abort_unless($isSuperadmin || $authUser?->hasRole(['Admin', 'org-admin']), 403);

        if (! $isSuperadmin && $user->current_organization_id !== $authUser->current_organization_id) {
            abort(403);
        }

        if ($authUser->id === $user->id) {
            return back()->with('error', 'Anda tidak boleh memadam akaun anda sendiri.');
        }

        if ($user->isAdminPanelUser()) {
            return back()->with('error', 'Akaun pentadbir tidak boleh dipadam. Nyahaktifkan akaun sahaja.');
        }

        $name = $user->name;

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'delete_member',
            'description' => "Ahli \"{$name}\" dipindahkan ke Tong Sampah.",
        ]);

        BranchAdmin::query()
            ->where('user_id', $user->id)
            ->where('role', BranchAdmin::ROLE_MANAGER)
            ->delete();

        $user->delete();

        return back()->with('success', "Ahli \"{$name}\" telah dipindahkan ke Tong Sampah.");
    }

    /**
     * Pindahkan beberapa ahli ke Tong Sampah sekaligus.
     */
    public function bulkDestroyMembers(Request $request): RedirectResponse
    {
        $authUser = $request->user();
        $isSuperadmin = (bool) $authUser?->hasRole('Superadmin');
        abort_unless($isSuperadmin || $authUser?->hasRole(['Admin', 'org-admin']), 403);

        $validated = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        $query = User::query()->whereIn('id', $validated['ids']);
        if (! $isSuperadmin) {
            $query->where('current_organization_id', $authUser->current_organization_id);
        }

        $count = 0;
        foreach ($query->get() as $user) {
            if ($user->id === $authUser->id || $user->isAdminPanelUser()) {
                continue;
            }

            ActivityLog::create([
                'user_id' => $authUser->id,
                'organization_id' => $user->current_organization_id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'action' => 'delete_member',
                'description' => "Ahli \"{$user->name}\" dipindahkan ke Tong Sampah (pukal).",
            ]);

            $user->delete();
            $count++;
        }

        return back()->with('success', "{$count} ahli telah dipindahkan ke Tong Sampah.");
    }

    /**
     * Pulihkan ahli dari Tong Sampah. Superadmin sahaja.
     */
    public function restoreMember(Request $request, int $id): RedirectResponse
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);

        $user = User::onlyTrashed()->findOrFail($id);
        $this->authorizeOrganizationAccess($authUser, (int) ($user->current_organization_id ?? 0));

        $user->restore();

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $user->current_organization_id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'restore_member',
            'description' => "Ahli \"{$user->name}\" dipulihkan dari Tong Sampah.",
        ]);

        return back()->with('success', "Ahli \"{$user->name}\" telah dipulihkan.");
    }

    /**
     * Padam ahli secara KEKAL dari Tong Sampah. Superadmin sahaja.
     *
     * AMARAN: rekod berkaitan yang mempunyai FK cascade (yuran, pembayaran,
     * tempahan, respons undian, dll.) turut dipadam.
     */
    public function forceDeleteMember(Request $request, int $id): RedirectResponse
    {
        $authUser = $request->user();
        abort_unless($authUser?->hasRole(['Superadmin', 'Admin', 'org-admin']), 403);

        $user = User::onlyTrashed()->findOrFail($id);
        $this->authorizeOrganizationAccess($authUser, (int) ($user->current_organization_id ?? 0));

        if ($user->isAdminPanelUser()) {
            return back()->with('error', 'Akaun pentadbir tidak boleh dipadam. Nyahaktifkan akaun sahaja.');
        }

        $name = $user->name;
        $organizationId = $user->current_organization_id;

        ActivityLog::create([
            'user_id' => $authUser->id,
            'organization_id' => $organizationId,
            'target_type' => User::class,
            'target_id' => $user->id,
            'action' => 'force_delete_member',
            'description' => "Ahli \"{$name}\" dipadam secara kekal dari Tong Sampah.",
        ]);

        $user->forceDelete();

        return back()->with('success', "Ahli \"{$name}\" telah dipadam secara kekal.");
    }

    public function activityLog(Request $request, User $targetUser): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole(['Superadmin', 'Admin', 'org-admin', 'Admin Cawangan'])) {
            abort(403);
        }

        if (! $user->hasRole('Superadmin') && $targetUser->current_organization_id !== $user->current_organization_id) {
            abort(403);
        }

        if ($user->isBranchAdmin() && ! $user->canManageBranch($targetUser->branch_id)) {
            abort(403);
        }

        $logs = ActivityLog::with('user:id,name')
            ->where('target_type', User::class)
            ->where('target_id', $targetUser->id)
            ->when(! $user->hasRole('Superadmin'), fn ($q) => $q->whereNotIn('action', [
                'branch_admin_account_created',
                'branch_admin_account_assigned',
                'branch_admin_password_reset',
                'branch_admin_account_revoked',
                'branch_secretary_appointed',
                'branch_secretary_removed',
            ]))
            ->latest()
            ->take(20)
            ->get()
            ->map(fn (ActivityLog $log) => [
                'action' => $log->action,
                'description' => $log->description,
                'performed_by' => $log->user?->name,
                'created_at' => $log->created_at?->toISOString(),
            ]);

        return response()->json(['data' => $logs]);
    }

    /**
     * Program yang dihadiri oleh ahli — dimuatkan secara lazy apabila tab
     * "Aktiviti" panel profil dibuka (elak muat berat pada senarai utama).
     */
    public function memberPrograms(Request $request, User $targetUser): JsonResponse
    {
        $user = $request->user();
        if (! $user->hasRole(['Superadmin', 'Admin', 'org-admin', 'Admin Cawangan'])) {
            abort(403);
        }

        if (! $user->hasRole('Superadmin') && $targetUser->current_organization_id !== $user->current_organization_id) {
            abort(403);
        }

        if ($user->isBranchAdmin() && ! $user->canManageBranch($targetUser->branch_id)) {
            abort(403);
        }

        $programs = $targetUser->rsvps()
            ->with('event.organization:id,name,color_theme')
            ->where('status', 'attended')
            ->orderByDesc('attended_at')
            ->get()
            ->map(fn ($rsvp) => [
                'title' => $rsvp->event?->title ?? 'Program tidak wujud',
                'date' => $rsvp->attended_at?->format('d M Y'),
                'year' => $rsvp->attended_at?->year,
                'org' => $rsvp->event?->organization?->name ?? '—',
                'color' => $rsvp->event?->organization?->color_theme ?? '#6b7280',
            ])
            ->values();

        return response()->json(['data' => $programs]);
    }

    public function bulkBranch(Request $request): Response
    {
        $user = $request->user()->load('organization');
        $isSuperadmin = $user->hasRole('Superadmin');

        $search = $request->input('search');
        $organizationIdFilter = $request->input('organization_id');
        $branchIdFilter = $request->input('branch_id');
        $perPage = (int) ($request->input('per_page', 50));
        $perPage = in_array($perPage, [25, 50, 100]) ? $perPage : 50;

        $query = User::query()
            ->with(['branch:id,name,organization_id', 'organization:id,name,slug']);

        if (! $isSuperadmin) {
            $query->where('current_organization_id', $user->current_organization_id);
        } elseif ($organizationIdFilter) {
            $query->where('current_organization_id', $organizationIdFilter);
        }

        if ($branchIdFilter) {
            $query->where('branch_id', $branchIdFilter);
        }

        if ($search) {
            MemberSearch::apply($query, $search);
        }

        $members = $query->orderBy('name')->paginate($perPage)->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'member_no' => $u->member_no,
                'branch_id' => $u->branch_id,
                'branch_name' => $u->branch?->name ?? 'Tiada Cawangan/Negeri',
                'organization_name' => $u->organization?->name ?? '—',
                'organization_id' => $u->current_organization_id,
            ]);

        $branches = $isSuperadmin
            ? Branch::where('is_active', true)->orderBy('name')->get(['id', 'name', 'organization_id'])
            : Branch::where('organization_id', $user->current_organization_id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'organization_id']);

        return Inertia::render('Admin/BulkBranch', [
            'isSuperadmin' => $isSuperadmin,
            'defaultOrganizationId' => $user->current_organization_id,
            'organizations' => $isSuperadmin
                ? Organization::query()->orderBy('min_age')->get(['id', 'name', 'slug'])
                : collect([['id' => $user->organization?->id, 'name' => $user->organization?->name, 'slug' => $user->organization?->slug]]),
            'members' => $members,
            'branches' => $branches,
            'filters' => [
                'search' => $search,
                'organization_id' => $organizationIdFilter,
                'branch_id' => $branchIdFilter,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function bulkBranchUpdate(Request $request): JsonResponse
    {
        $authUser = $request->user();
        $isSuperadmin = $authUser->hasRole('Superadmin');

        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'member_ids' => ['required', 'array', 'max:100'],
            'member_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $targetBranch = Branch::find($data['branch_id']);

        if (! $isSuperadmin) {
            if ($targetBranch->organization_id !== $authUser->current_organization_id) {
                return response()->json(['message' => 'Cawangan/Negeri di luar organisasi anda.'], 403);
            }
        }

        $members = User::whereIn('id', $data['member_ids'])
            ->when(! $isSuperadmin, fn ($q) => $q->where('current_organization_id', $authUser->current_organization_id))
            ->get();

        $successCount = 0;
        $errors = [];

        foreach ($members as $member) {
            if ($member->branch_id === $targetBranch->id) {
                $errors[] = "{$member->name} ({$member->member_no}) sudah berada di cawangan/negeri ini.";

                continue;
            }

            $originalBranchId = $member->branch_id;
            $member->update(['branch_id' => $targetBranch->id]);

            BranchTransitionHistory::create([
                'user_id' => $member->id,
                'from_branch_id' => $originalBranchId,
                'to_branch_id' => $targetBranch->id,
                'changed_by' => $authUser->id,
                'change_type' => 'admin_bulk',
            ]);

            BranchChangeRequest::where('user_id', $member->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'rejected',
                    'reviewed_by' => $authUser->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => 'Ditukar secara pukal oleh admin.',
                ]);

            ActivityLog::create([
                'user_id' => $authUser->id,
                'organization_id' => $member->current_organization_id,
                'target_type' => User::class,
                'target_id' => $member->id,
                'action' => 'bulk_branch_change',
                'description' => "Cawangan/Negeri ditukar secara pukal ke {$targetBranch->name}.",
            ]);

            $successCount++;
        }

        return response()->json([
            'success_count' => $successCount,
            'errors' => $errors,
        ]);
    }

    private function resolveOrganizationId($user, ?int $submittedOrganizationId): int
    {
        if ($user->hasRole('Superadmin')) {
            return $submittedOrganizationId ?: (int) $user->current_organization_id;
        }

        return (int) $user->current_organization_id;
    }

    private function authorizeOrganizationAccess($user, int $organizationId): void
    {
        if ($user->hasRole('Superadmin')) {
            return;
        }

        abort_if((int) $user->current_organization_id !== (int) $organizationId, 403);
    }

    private function authorizeLibraryItemAccess($user, LibraryItem $item): void
    {
        if ($user->hasRole('Superadmin')) {
            return;
        }

        abort_if((int) $user->current_organization_id !== (int) $item->organization_id, 403);

        if ($user->isBranchAdmin() && ! $user->canManageBranch($item->branch_id)) {
            abort(403);
        }
    }

    private function authorizeAnnouncementAccess($user, Announcement $announcement): void
    {
        if ($user->hasRole('Superadmin')) {
            return;
        }

        abort_if((int) $user->current_organization_id !== (int) $announcement->organization_id, 403);

        if ($user->isBranchAdmin() && ! $user->canManageBranch($announcement->branch_id)) {
            abort(403);
        }
    }
}
