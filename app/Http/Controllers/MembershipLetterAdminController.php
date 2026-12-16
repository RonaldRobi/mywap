<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Organization;
use App\Services\MembershipLetterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MembershipLetterAdminController extends Controller
{
    private function members(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $actor = $request->user();
        return User::query()->excludeAdminPanel()->with('organization:id,name,slug,membership_letter_enabled')
            ->when(! $actor->isSuperadmin(), fn ($q) => $q->where('current_organization_id', $actor->current_organization_id))
            ->when($actor->isBranchAdmin(), fn ($q) => $q->whereIn('branch_id', $actor->managedBranchIds()));
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search'));
        $members = $this->members($request)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('member_no', 'like', "%{$search}%")))
            ->latest('created_at')->paginate(30)->withQueryString()
            ->through(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'member_no' => $u->member_no,
                'email' => $u->emailIsPlaceholder() || ! filter_var($u->email, FILTER_VALIDATE_EMAIL) ? null : $u->email,
                'organization' => $u->organization?->name,
                'enabled' => (bool) $u->organization?->membership_letter_enabled,
                'address_incomplete' => $u->organization?->slug === 'wadah' && collect([$u->address_1, $u->postcode, $u->city, $u->state])->contains(fn ($part) => trim((string) $part) === ''),
                'queued_at' => $u->membership_letter_sent_at?->format('d/m/Y H:i'),
                'created_at' => $u->created_at?->format('d/m/Y'),
            ]);

        $actor = $request->user();
        $organizations = Organization::query()
            ->where('membership_letter_enabled', true)
            ->when(! $actor->isSuperadmin(), fn ($q) => $q->whereKey($actor->current_organization_id))
            ->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Admin/MemberLetters', ['members' => $members, 'search' => $search, 'previewOrganizations' => $organizations]);
    }

    public function preview(Request $request, Organization $organization, MembershipLetterService $letters): \Symfony\Component\HttpFoundation\Response
    {
        $actor = $request->user();
        abort_unless($actor->isSuperadmin() || (int) $actor->current_organization_id === (int) $organization->id, 403);
        abort_unless($organization->membership_letter_enabled, 404);

        $sample = new User;
        $sample->setRawAttributes([
            'name' => '[NAMA AHLI]', 'member_no' => '[NO. AHLI]',
            'ic_number' => '[NO. KAD PENGENALAN]', 'phone' => '[NO. TELEFON]',
            'address_1' => '[ALAMAT AHLI]', 'postcode' => '[POSKOD]',
            'city' => '[BANDAR]', 'state' => '[NEGERI]',
        ]);
        $sample->setRelation('organization', $organization);
        $sample->setRelation('branch', null);

        $response = $letters->pdf($sample, true)->stream('pratonton-surat-keahlian.pdf');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function send(Request $request, MembershipLetterService $letters): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['members' => ['required', 'array', 'min:1', 'max:100'], 'members.*' => ['required', 'integer', 'distinct']]);
        $queued = 0;
        $skipped = 0;
        foreach ($data['members'] as $id) {
            try {
                $sent = DB::transaction(function () use ($request, $letters, $id) {
                    $member = $this->members($request)->whereKey($id)->lockForUpdate()->first();
                    return $member && $letters->sendIfEligible($member);
                });
                $sent ? $queued++ : $skipped++;
            } catch (\Throwable $exception) {
                report($exception);
                $skipped++;
            }
        }

        return back()->with('success', "{$queued} surat dimasukkan ke giliran emel; {$skipped} tidak dihantar (tiada akses, surat tidak aktif, emel tidak sah atau sudah dihantar).");
    }
}
