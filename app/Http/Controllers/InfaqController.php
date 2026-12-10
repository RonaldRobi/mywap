<?php

namespace App\Http\Controllers;

use App\Models\Infaq;
use App\Models\InfaqDonation;
use App\Models\Organization;
use App\Rules\NoEmojiInTitle;
use App\Services\BayarCashService;
use App\Services\DonorService;
use App\Services\InfaqService;
use App\Services\PaymentGatewayManager;
use App\Support\QrPng;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class InfaqController extends Controller
{
    public function __construct(
        protected BayarCashService $bayarCashService,
        protected DonorService $donorService,
        protected PaymentGatewayManager $gateways,
        protected InfaqService $infaqService,
    ) {}

    // ─── Superadmin: list all infaq ─────────────────────────────────────────

    public function manage(Request $request): Response
    {
        $user = $request->user();
        $isSuperadmin = $user->isSuperadmin();
        $branchIds = $user->isBranchAdmin() ? $user->managedBranchIds() : [];

        $items = Infaq::query()
            ->when(! $isSuperadmin, fn ($q) => $q->where('organization_id', $user->current_organization_id))
            ->when($branchIds !== [], fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->with('organization:id,name,slug')
            ->with('images:id,infaq_id,path,sort_order')
            ->withCount('donations')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Infaq $infaq) => [
                'id' => $infaq->id,
                'title' => $infaq->title,
                'slug' => $infaq->slug,
                'description' => $infaq->description,
                'external_url' => $infaq->external_url,
                'is_external' => $infaq->is_external,
                'image_path' => $infaq->image_path,
                'gallery_urls' => $infaq->images->map(fn ($image) => asset('storage/'.$image->path))->all(),
                'gallery_image_ids' => $infaq->images->pluck('id')->all(),
                'type' => $infaq->type,
                'allow_recurring' => $infaq->allow_recurring,
                'target_amount' => $infaq->target_amount,
                'collected_amount' => $infaq->collected_amount,
                'progress_percent' => $infaq->progress_percent,
                'is_active' => $infaq->is_active,
                'display_order' => $infaq->display_order,
                'organization_id' => $infaq->organization_id,
                'organization_name' => $infaq->organization?->name ?? 'Global',
                'donations_count' => $infaq->donations_count,
                'public_url' => $infaq->public_url,
            ]);

        return Inertia::render('Superadmin/InfaqManage', [
            'isSuperadmin' => $isSuperadmin,
            'organizations' => $isSuperadmin
                ? Organization::query()->orderBy('min_age')->get(['id', 'name', 'slug'])
                : Organization::query()->whereKey($user->current_organization_id)->get(['id', 'name', 'slug']),
            'infaqItems' => $items,
        ]);
    }

    // ─── Superadmin: create ──────────────────────────────────────────────────

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'title' => ['required', 'string', 'max:255', new NoEmojiInTitle],
            'description' => ['nullable', 'string', 'max:2000'],
            'external_url' => ['nullable', 'url', 'max:1000'],
            'type' => ['required', 'in:one_off,progress'],
            'allow_recurring' => ['nullable', 'boolean'],
            'target_amount' => ['nullable', 'numeric', 'min:1', 'max:9999999'],
            'is_active' => ['nullable', 'boolean'],
            'infaq_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'gallery_images' => ['nullable', 'array', 'max:10'],
            'gallery_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $isExternal = filled($data['external_url'] ?? null);

        $user = $request->user();
        $organizationId = $user->isSuperadmin()
            ? ($data['organization_id'] ?? null)
            : $user->current_organization_id;

        $imagePath = null;
        if ($request->hasFile('infaq_image')) {
            $storedPath = $request->file('infaq_image')->store('infaq', 'public');
            $imagePath = '/storage/'.ltrim($storedPath, '/');
        }

        $infaq = Infaq::create([
            'organization_id' => $organizationId,
            'branch_id' => $user->isBranchAdmin()
                ? $user->resolveManagedBranchId($request->integer('branch_id') ?: null)
                : null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'external_url' => $data['external_url'] ?? null,
            'image_path' => $imagePath,
            'type' => $data['type'],
            // External campaigns never use internal recurring donation.
            'allow_recurring' => $isExternal ? false : (bool) ($data['allow_recurring'] ?? false),
            'target_amount' => $data['type'] === 'progress' ? ($data['target_amount'] ?? null) : null,
            'collected_amount' => 0,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->storeGalleryImages($infaq, $request->file('gallery_images', []));

        return back()->with('success', 'Infaq berjaya dicipta.');
    }

    // ─── Superadmin: update ──────────────────────────────────────────────────

    public function update(Request $request, Infaq $infaq): RedirectResponse
    {
        $user = $request->user();
        abort_if(
            ! $user->isSuperadmin() && (int) $infaq->organization_id !== (int) $user->current_organization_id,
            403
        );

        if ($user->isBranchAdmin() && ! $user->canManageBranch($infaq->branch_id)) {
            abort(403);
        }

        $data = $request->validate([
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'title' => ['required', 'string', 'max:255', new NoEmojiInTitle],
            'description' => ['nullable', 'string', 'max:2000'],
            'external_url' => ['nullable', 'url', 'max:1000'],
            'type' => ['required', 'in:one_off,progress'],
            'allow_recurring' => ['nullable', 'boolean'],
            'target_amount' => ['nullable', 'numeric', 'min:1', 'max:9999999'],
            'is_active' => ['nullable', 'boolean'],
            'infaq_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'gallery_images' => ['nullable', 'array', 'max:10'],
            'gallery_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_gallery_image_ids' => ['nullable', 'array'],
            'remove_gallery_image_ids.*' => ['integer', 'distinct'],
        ]);

        $isExternal = filled($data['external_url'] ?? null);

        $imagePath = $infaq->image_path;

        if ($request->hasFile('infaq_image')) {
            // Delete old image
            if ($imagePath) {
                $oldRel = ltrim(str_replace('/storage/', '', parse_url($imagePath, PHP_URL_PATH) ?? ''), '/');
                if ($oldRel && Storage::disk('public')->exists($oldRel)) {
                    Storage::disk('public')->delete($oldRel);
                }
            }
            $newPath = $request->file('infaq_image')->store('infaq', 'public');
            $imagePath = '/storage/'.ltrim($newPath, '/');
        }

        $infaq->update([
            'organization_id' => $user->isSuperadmin()
                ? ($data['organization_id'] ?? null)
                : $user->current_organization_id,
            'branch_id' => $user->isBranchAdmin()
                ? ($user->canManageBranch($infaq->branch_id)
                    ? (int) $infaq->branch_id
                    : $user->managedBranchId())
                : $infaq->branch_id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'external_url' => $data['external_url'] ?? null,
            'image_path' => $imagePath,
            'type' => $data['type'],
            'allow_recurring' => $isExternal ? false : (bool) ($data['allow_recurring'] ?? false),
            'target_amount' => $data['type'] === 'progress' ? ($data['target_amount'] ?? null) : null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        if ($request->filled('remove_gallery_image_ids')) {
            $images = $infaq->images()->whereIn('id', $request->input('remove_gallery_image_ids'))->get();
            foreach ($images as $image) {
                Storage::disk('public')->delete($image->path);
                $image->delete();
            }
        }
        $this->storeGalleryImages($infaq, $request->file('gallery_images', []));

        return back()->with('success', 'Infaq berjaya dikemas kini.');
    }

    // ─── Superadmin: delete ──────────────────────────────────────────────────

    public function destroy(Request $request, Infaq $infaq): RedirectResponse
    {
        $user = $request->user();
        abort_if(
            ! $user->isSuperadmin() && (int) $infaq->organization_id !== (int) $user->current_organization_id,
            403
        );

        if ($user->isBranchAdmin() && ! $user->canManageBranch($infaq->branch_id)) {
            abort(403);
        }

        if ($infaq->image_path) {
            $oldRel = ltrim(str_replace('/storage/', '', parse_url($infaq->image_path, PHP_URL_PATH) ?? ''), '/');
            if ($oldRel && Storage::disk('public')->exists($oldRel)) {
                Storage::disk('public')->delete($oldRel);
            }
        }

        foreach ($infaq->images as $image) {
            Storage::disk('public')->delete($image->path);
        }

        $infaq->delete();

        return back()->with('success', 'Infaq berjaya dipadam.');
    }

    private function storeGalleryImages(Infaq $infaq, array $files): void
    {
        $nextOrder = ((int) $infaq->images()->max('sort_order')) + 1;

        foreach ($files as $index => $file) {
            if (! $file) continue;

            $infaq->images()->create([
                'path' => $file->store('infaq/gallery', 'public'),
                'sort_order' => $nextOrder + $index,
            ]);
        }
    }

    // ─── Superadmin: seed demo data ──────────────────────────────────────────

    public function seedDemo(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperadmin(), 403);

        $seeds = [
            [
                'title' => 'Infaq Masjid Al-Iman',
                'description' => 'Bantu kami membina kemudahan solat yang lebih selesa untuk komuniti.',
                'type' => 'progress',
                'target_amount' => 50000,
                'collected_amount' => 23750,
                'display_order' => 1,
            ],
            [
                'title' => 'Infaq Anak Yatim Ramadan',
                'description' => 'Sumbangan untuk anak-anak yatim sempena bulan Ramadan yang mulia.',
                'type' => 'one_off',
                'target_amount' => null,
                'collected_amount' => 8100,
                'display_order' => 2,
            ],
            [
                'title' => 'Dana Pendidikan Islam',
                'description' => 'Tajaan kelas Quran & fardhu ain untuk pelajar kurang berkemampuan.',
                'type' => 'progress',
                'target_amount' => 15000,
                'collected_amount' => 9600,
                'display_order' => 3,
            ],
            [
                'title' => 'Infaq Buku & Pustaka',
                'description' => 'Sumbangkan untuk pengembangan koleksi buku perpustakaan komuniti.',
                'type' => 'progress',
                'target_amount' => 8000,
                'collected_amount' => 4200,
                'display_order' => 4,
            ],
            [
                'title' => 'Infaq Am — Derma Bebas',
                'description' => 'Sumbangan am untuk kegunaan operasi pertubuhan.',
                'type' => 'one_off',
                'target_amount' => null,
                'collected_amount' => 3300,
                'display_order' => 5,
            ],
        ];

        $palettes = [
            ['from' => '#059669', 'to' => '#065f46', 'text' => '#d1fae5'],
            ['from' => '#6366f1', 'to' => '#3730a3', 'text' => '#e0e7ff'],
            ['from' => '#f59e0b', 'to' => '#b45309', 'text' => '#fef3c7'],
            ['from' => '#0ea5e9', 'to' => '#0369a1', 'text' => '#e0f2fe'],
            ['from' => '#ec4899', 'to' => '#9d174d', 'text' => '#fce7f3'],
        ];

        foreach ($seeds as $i => $seed) {
            $palette = $palettes[$i % count($palettes)];
            $shortTitle = mb_substr($seed['title'], 0, 30);

            $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="800" height="600" viewBox="0 0 800 600">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" style="stop-color:{$palette['from']};stop-opacity:1"/>
      <stop offset="100%" style="stop-color:{$palette['to']};stop-opacity:1"/>
    </linearGradient>
  </defs>
  <rect width="800" height="600" fill="url(#bg)"/>
  <circle cx="700" cy="80" r="180" fill="white" fill-opacity="0.06"/>
  <circle cx="120" cy="520" r="140" fill="white" fill-opacity="0.06"/>
  <text x="60" y="200" font-family="Arial, sans-serif" font-size="26" font-weight="bold" fill="{$palette['text']}" opacity="0.8">INFAQ</text>
  <text x="60" y="260" font-family="Arial, sans-serif" font-size="38" font-weight="900" fill="white">{$shortTitle}</text>
  <text x="60" y="320" font-family="Arial, sans-serif" font-size="20" fill="white" opacity="0.75">Derma &amp; Sumbangan</text>
  <rect x="60" y="380" width="120" height="4" rx="2" fill="white" fill-opacity="0.5"/>
</svg>
SVG;

            $filename = 'infaq/demo_infaq_'.($i + 1).'.svg';
            Storage::disk('public')->put($filename, $svg);
            $imagePath = '/storage/'.ltrim($filename, '/');

            Infaq::updateOrCreate(
                ['title' => $seed['title']],
                array_merge($seed, [
                    'organization_id' => null,
                    'image_path' => $imagePath,
                    'is_active' => true,
                ])
            );
        }

        return back()->with('success', 'Demo infaq berjaya dijana ('.count($seeds).' item).');
    }

    // ─── Public: list page ────────────────────────────────────────────────

    public function index()
    {
        return Inertia::render('Infaq/Index', $this->infaqService->index());
    }

    // ─── Member: detail page ────────────────────────────────────────────────

    public function show(Request $request, $year, $month, $day, Infaq $infaq): Response
    {
        abort_unless((bool) $infaq->is_active, 404);

        return Inertia::render('Infaq/Show', $this->infaqService->showDetail($infaq));
    }

    // ─── Member: submit a donation ───────────────────────────────────────────

    public function donateForm(Request $request, $year, $month, $day, Infaq $infaq)
    {
        abort_unless((bool) $infaq->is_active, 404);

        // External campaigns have no internal donation form — send them to DOKU.
        if ($infaq->is_external) {
            return Inertia::location($infaq->external_url);
        }

        $infaq->load('organization:id,name');

        return Inertia::render('Infaq/Donate', [
            'infaq' => [
                'id' => $infaq->id,
                'title' => $infaq->title,
                'image_path' => $infaq->image_path,
                'allow_recurring' => $infaq->allow_recurring,
                'public_url' => $infaq->public_url,
            ],
        ]);
    }

    public function donate(Request $request, $year, $month, $day, Infaq $infaq): \Symfony\Component\HttpFoundation\Response
    {
        $result = $this->infaqService->donate($request, $infaq, $request->user());

        if ($result['status'] === 'redirect') {
            return Inertia::location($result['payment_url']);
        }

        if ($result['status'] === 'error') {
            return back()->with('error', $result['message']);
        }

        return redirect()->route('infaq.success', [
            'year' => $year,
            'month' => $month,
            'day' => $day,
            'infaq' => $infaq->slug,
        ]);
    }

    public function qrCode($year, $month, $day, Infaq $infaq)
    {
        return $this->renderInfaqQr($infaq);
    }

    public function qrCodeSuperadmin(Infaq $infaq)
    {
        return $this->renderInfaqQr($infaq);
    }

    private function renderInfaqQr(Infaq $infaq)
    {
        $shortUrl = route('infaq.short', ['infaq' => $infaq->slug]);

        $png = QrPng::render($shortUrl, 300, 1);

        return response($png, 200, ['Content-Type' => 'image/png']);
    }

    public function donors(Request $request, Infaq $infaq): Response
    {
        $user = $request->user();
        abort_if(
            ! $user->isSuperadmin() && (int) $infaq->organization_id !== (int) $user->current_organization_id,
            403
        );

        if ($user->isBranchAdmin() && ! $user->canManageBranch($infaq->branch_id)) {
            abort(403);
        }

        $donations = InfaqDonation::query()
            ->where('infaq_id', $infaq->id)
            ->with('user:id,name,email')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (InfaqDonation $d) => [
                'id' => $d->id,
                'donor_name' => $d->is_anonymous ? 'Hamba Allah' : ($d->donor_name ?? $d->user?->name ?? 'Tanpa Nama'),
                'donor_email' => $d->donor_email,
                'donor_phone' => $d->donor_phone,
                'amount' => (float) $d->amount,
                'status' => $d->status,
                'reference' => $d->reference,
                'is_anonymous' => $d->is_anonymous,
                'is_recurring' => $d->is_recurring,
                'frequency' => $d->frequency,
                'recurring_status' => $d->recurring_status,
                'prayer_message' => $d->prayer_message,
                'wants_updates' => $d->wants_updates,
                'created_at' => $d->created_at->format('d M Y, h:i A'),
                'created_at_iso' => $d->created_at->toISOString(),
            ]);

        return Inertia::render('Superadmin/InfaqDonors', [
            'infaq' => [
                'id' => $infaq->id,
                'title' => $infaq->title,
                'slug' => $infaq->slug,
                'type' => $infaq->type,
                'target_amount' => (float) $infaq->target_amount,
                'collected_amount' => (float) $infaq->collected_amount,
                'progress_percent' => $infaq->progress_percent,
                'organization_name' => $infaq->organization?->name ?? 'Global',
                'public_url' => $infaq->public_url,
            ],
            'donations' => $donations,
        ]);
    }

    public function success(Request $request, $year, $month, $day, Infaq $infaq): Response
    {
        return Inertia::render('Infaq/Success', [
            'infaq' => [
                'id' => $infaq->id,
                'slug' => $infaq->slug,
                'title' => $infaq->title,
                'public_url' => $infaq->public_url,
                'year' => $year,
                'month' => $month,
                'day' => $day,
            ],
        ]);
    }
}
