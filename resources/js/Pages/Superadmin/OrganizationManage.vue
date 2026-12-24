<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import MemberCardFlip from '@/Components/MemberCard/MemberCardFlip.vue';

const props = defineProps({
    organizations: {
        type: Array,
        default: () => [],
    },
    capabilities: {
        type: Object,
        default: () => ({
            logo: false,
            sort_order: false,
            member_card: false,
        }),
    },
    memberCardBackPath: {
        type: String,
        default: null,
    },
    memberCardFrontPath: {
        type: String,
        default: null,
    },
});

// ─── Kad Keahlian (depan & belakang per organisasi + lalai) ─
const cardFrontForms = Object.fromEntries(
    props.organizations.map((organization) => [
        organization.id,
        useForm({ card_front: null }),
    ])
);
const cardBackForms = Object.fromEntries(
    props.organizations.map((organization) => [
        organization.id,
        useForm({ card_back: null }),
    ])
);
const cardFrontDefaultForm = useForm({ card_front: null });
const cardBackDefaultForm = useForm({ card_back: null });

function updateCardFront(organization) {
    cardFrontForms[organization.id].post(route('superadmin.organizations.card-front.update', organization.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => cardFrontForms[organization.id].reset('card_front'),
    });
}

function removeCardFront(organization) {
    if (!confirm(`Buang design depan kad ${organization.name}?`)) return;
    useForm({}).delete(route('superadmin.organizations.card-front.destroy', organization.id), { preserveScroll: true });
}

function updateCardBack(organization) {
    cardBackForms[organization.id].post(route('superadmin.organizations.card-back.update', organization.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => cardBackForms[organization.id].reset('card_back'),
    });
}

function removeCardBack(organization) {
    if (!confirm(`Buang design belakang kad ${organization.name}?`)) return;
    useForm({}).delete(route('superadmin.organizations.card-back.destroy', organization.id), { preserveScroll: true });
}

function updateCardFrontDefault() {
    cardFrontDefaultForm.post(route('superadmin.organizations.card-front-default.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => cardFrontDefaultForm.reset('card_front'),
    });
}

function removeCardFrontDefault() {
    if (!confirm('Buang design depan kad lalai?')) return;
    useForm({}).delete(route('superadmin.organizations.card-front-default.destroy'), { preserveScroll: true });
}

function updateCardBackDefault() {
    cardBackDefaultForm.post(route('superadmin.organizations.card-back-default.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => cardBackDefaultForm.reset('card_back'),
    });
}

function removeCardBackDefault() {
    if (!confirm('Buang design belakang kad lalai?')) return;
    useForm({}).delete(route('superadmin.organizations.card-back-default.destroy'), { preserveScroll: true });
}

// ─── Preview kad keahlian (contoh dengan data ahli dummy) ─
const previewOrg = ref(null);

const previewCard = computed(() => {
    const organization = previewOrg.value;
    if (!organization) return null;

    return {
        id: 0,
        name: 'Ahmad Faiz bin Abdullah',
        member_no: `${(organization.slug || 'ORG').toUpperCase()}-0001`,
        photo_url: null,
        position_badge: { name: 'Ahli Biasa', color: organization.color_theme || '#147a3d' },
        organization: { name: organization.name, slug: organization.slug, logo_path: organization.logo_path },
        card_front_path: organization.card_front_path || props.memberCardFrontPath || null,
        card_back_path: organization.card_back_path || props.memberCardBackPath || null,
    };
});

const previewQrSvg = computed(() => buildSampleQrSvg(previewOrg.value?.slug));

function openPreview(organization) {
    previewOrg.value = organization;
}

function closePreview() {
    previewOrg.value = null;
}

function onPreviewKeydown(e) {
    if (e.key === 'Escape') closePreview();
}

watch(previewOrg, (open) => {
    if (open) {
        window.addEventListener('keydown', onPreviewKeydown);
    } else {
        window.removeEventListener('keydown', onPreviewKeydown);
    }
});

function buildSampleQrSvg(seed = 'mywap') {
    const n = 21;
    const cell = 4;
    let h = 2166136261;
    for (let i = 0; i < seed.length; i++) {
        h = (h ^ seed.charCodeAt(i)) >>> 0;
        h = (h * 16777619) >>> 0;
    }
    const rand = () => {
        h = (h * 1103515245 + 12345) & 0x7fffffff;
        return h / 0x7fffffff;
    };

    const grid = Array.from({ length: n }, () => Array(n).fill(false));

    function finder(r, c) {
        for (let i = 0; i < 7; i++) {
            for (let j = 0; j < 7; j++) {
                const edge = i === 0 || i === 6 || j === 0 || j === 6;
                const core = i >= 2 && i <= 4 && j >= 2 && j <= 4;
                grid[r + i][c + j] = edge || core;
            }
        }
    }
    finder(0, 0);
    finder(0, n - 7);
    finder(n - 7, 0);

    for (let i = 8; i < n - 8; i++) {
        grid[i][6] = i % 2 === 0;
        grid[6][i] = i % 2 === 0;
    }

    for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
            if (r === 6 || c === 6) continue;
            if ((r < 9 && c < 9) || (r < 9 && c >= n - 8) || (r >= n - 8 && c < 9)) continue;
            grid[r][c] = rand() > 0.5;
        }
    }

    const size = n * cell;
    const rects = [];
    for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
            if (grid[r][c]) rects.push(`<rect x="${c * cell}" y="${r * cell}" width="${cell}" height="${cell}"/>`);
        }
    }

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}" shape-rendering="crispEdges"><rect width="${size}" height="${size}" fill="#ffffff"/><g fill="#000000">${rects.join('')}</g></svg>`;
}

const editForms = Object.fromEntries(
    props.organizations.map((organization) => [
        organization.id,
        useForm({
            name: organization.name,
            description: organization.description ?? '',
            email: organization.email ?? '',
            phone: organization.phone ?? '',
            color_theme: organization.color_theme,
            min_age: organization.min_age,
            max_age: organization.max_age,
            sort_order: organization.sort_order,
            payment_gateway: organization.payment_gateway ?? '',
            bayarcash_api_token: organization.bayarcash_api_token ?? '',
            bayarcash_portal_key: organization.bayarcash_portal_key ?? '',
            bayarcash_secret_key: organization.bayarcash_secret_key ?? '',
            bayarcash_environment: organization.bayarcash_environment ?? 'sandbox',
            doku_client_id: organization.doku_client_id ?? '',
            doku_api_key: organization.doku_api_key ?? '',
            doku_secret_key: organization.doku_secret_key ?? '',
            doku_environment: organization.doku_environment ?? 'sandbox',
            senangpay_merchant_id: organization.senangpay_merchant_id ?? '',
            senangpay_secret_key: organization.senangpay_secret_key ?? '',
            senangpay_environment: organization.senangpay_environment ?? 'sandbox',
            website_url: organization.website_url ?? '',
            facebook_url: organization.facebook_url ?? '',
            instagram_url: organization.instagram_url ?? '',
            twitter_url: organization.twitter_url ?? '',
            youtube_url: organization.youtube_url ?? '',
            tiktok_url: organization.tiktok_url ?? '',
            membership_letter_enabled: !!organization.membership_letter_enabled,
            membership_letter_subject: organization.membership_letter_subject ?? '',
            membership_letter_body: organization.membership_letter_body ?? '',
            membership_letter_signatory_name: organization.membership_letter_signatory_name ?? '',
            membership_letter_signatory_position: organization.membership_letter_signatory_position ?? '',
        }),
    ])
);

const logoForms = Object.fromEntries(
    props.organizations.map((organization) => [
        organization.id,
        useForm({ organization_logo: null }),
    ])
);

const letterheadForms = Object.fromEntries(
    props.organizations.map((organization) => [
        organization.id,
        useForm({ membership_letter_letterhead: null }),
    ])
);

function updateLetterhead(organization) {
    letterheadForms[organization.id].post(route('superadmin.organizations.letterhead.update', organization.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => letterheadForms[organization.id].reset('membership_letter_letterhead'),
    });
}

function removeLetterhead(organization) {
    if (!confirm(`Buang letterhead surat ${organization.name}?`)) return;
    useForm({}).delete(route('superadmin.organizations.letterhead.destroy', organization.id), { preserveScroll: true });
}

// ─── Carta Organisasi ─────────────────────────────────────────────────────
const chartAddForms = Object.fromEntries(
    props.organizations.map((organization) => [
        organization.id,
        useForm({ name: '', position: '', email: '', image: null }),
    ])
);

const editingChart = ref(null);
const chartEditForm = useForm({ name: '', position: '', email: '', image: null });
const confirmDeleteChart = ref(null);

function openEditChart(organizationId, member) {
    editingChart.value = { organizationId, member };
    chartEditForm.reset();
    chartEditForm.clearErrors();
    Object.assign(chartEditForm, {
        name: member.name,
        position: member.position,
        email: member.email || '',
        image: null,
    });
}

function closeEditChart() {
    editingChart.value = null;
    chartEditForm.reset();
}

function submitAddChart(organization) {
    chartAddForms[organization.id].post(route('superadmin.organizations.chart.store', organization.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => chartAddForms[organization.id].reset(),
    });
}

function submitEditChart(organization) {
    chartEditForm.put(route('superadmin.organizations.chart.update', [organization.id, editingChart.value.member.id]), {
        preserveScroll: true,
        onSuccess: closeEditChart,
    });
}

function requestDeleteChart(member) {
    confirmDeleteChart.value = member;
}

function confirmDeleteChartMember() {
    const member = confirmDeleteChart.value;
    useForm({}).delete(route('superadmin.organizations.chart.destroy', [member.organization_id, member.id]), {
        preserveScroll: true,
        onSuccess: () => { confirmDeleteChart.value = null; },
        onError: () => { confirmDeleteChart.value = null; },
    });
}

const dokuWebhookUrl = computed(() => {
    if (typeof window === 'undefined') return '/doku/callback';
    return `${window.location.origin}/doku/callback`;
});

const senangpayCallbackUrl = computed(() => {
    if (typeof window === 'undefined') return '/senangpay/callback';
    return `${window.location.origin}/senangpay/callback`;
});

const sortedOrganizations = computed(() =>
    [...props.organizations].sort((left, right) => {
        const leftOrder = left.sort_order ?? Number.MAX_SAFE_INTEGER;
        const rightOrder = right.sort_order ?? Number.MAX_SAFE_INTEGER;

        if (leftOrder !== rightOrder) return leftOrder - rightOrder;
        return left.min_age - right.min_age;
    })
);

function updateOrganization(organization) {
    editForms[organization.id].put(route('superadmin.organizations.update', organization.id), {
        preserveScroll: true,
    });
}

function updateOrganizationLogo(organization) {
    logoForms[organization.id].post(route('superadmin.organizations.logo.update', organization.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => logoForms[organization.id].reset('organization_logo'),
    });
}
</script>

<template>
    <AppLayout :back-route="route('admin.dashboard')" back-label="Kembali ke Dashboard">
        <Head title="Organization Management" />

        <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 md:px-6">
            <div>
                <h1 class="text-2xl font-black text-gray-900">Organization Management</h1>
                <p class="mt-1 text-sm text-gray-500">Urus nama organisasi, penerangan (Info), logo, umur tier, warna tema, susunan paparan, payment gateway (BayarCash / DOKU), Carta Organisasi, dan semak jumlah ahli.</p>
            </div>

            <div v-if="$page.props.flash?.success" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                {{ $page.props.flash.success }}
            </div>

            <div v-if="$page.props.flash?.error" class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $page.props.flash.error }}
            </div>

            <div v-if="!capabilities.logo || !capabilities.sort_order" class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                Sebahagian fungsi belum aktif kerana migration belum dijalankan sepenuhnya. Jalankan <strong>php artisan migrate</strong>.
            </div>

            <!-- Design depan kad keahlian lalai (sama untuk semua organisasi) -->
            <section v-if="capabilities.member_card" class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-5 md:flex-row md:items-center">
                    <div class="w-28 shrink-0 overflow-hidden rounded-xl border border-gray-200 bg-gray-50" style="aspect-ratio: 638 / 1004;">
                        <img v-if="memberCardFrontPath" :src="memberCardFrontPath" alt="Depan kad (lalai)" class="h-full w-full object-cover">
                        <div v-else class="flex h-full items-center justify-center p-2 text-center text-[10px] font-semibold text-gray-400">Tiada design</div>
                    </div>
                    <form class="flex-1 space-y-2" @submit.prevent="updateCardFrontDefault">
                        <p class="text-sm font-black text-gray-800">Kad Keahlian — Depan (Lalai)</p>
                        <p class="text-[11px] text-gray-500">
                            Satu design untuk semua organisasi. Organisasi yang upload design depan sendiri akan guna design mereka, selainnya guna design lalai ini.
                            Saiz: <strong>638 × 1004 px</strong>. Kosongkan ruang foto, nama, organisasi, no. ahli &amp; QR.
                        </p>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            @change="cardFrontDefaultForm.card_front = $event.target.files[0]"
                            class="w-full max-w-md rounded-xl border border-gray-200 px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700"
                        >
                        <div class="flex gap-2">
                            <button type="submit" :disabled="cardFrontDefaultForm.processing || !cardFrontDefaultForm.card_front" class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                                {{ cardFrontDefaultForm.processing ? 'Memuat naik...' : 'Simpan Design Depan Lalai' }}
                            </button>
                            <button v-if="memberCardFrontPath" type="button" @click="removeCardFrontDefault" class="rounded-xl px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Buang</button>
                        </div>
                        <p v-if="cardFrontDefaultForm.errors.card_front" class="text-xs text-red-500">{{ cardFrontDefaultForm.errors.card_front }}</p>
                    </form>
                </div>
            </section>

            <!-- Design belakang kad keahlian lalai (untuk organisasi tanpa design sendiri) -->
            <section v-if="capabilities.member_card" class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-5 md:flex-row md:items-center">
                    <div class="w-28 shrink-0 overflow-hidden rounded-xl border border-gray-200 bg-gray-50" style="aspect-ratio: 638 / 1004;">
                        <img v-if="memberCardBackPath" :src="memberCardBackPath" alt="Belakang kad (lalai)" class="h-full w-full object-cover">
                        <div v-else class="flex h-full items-center justify-center p-2 text-center text-[10px] font-semibold text-gray-400">Tiada design</div>
                    </div>
                    <form class="flex-1 space-y-2" @submit.prevent="updateCardBackDefault">
                        <p class="text-sm font-black text-gray-800">Kad Keahlian: Belakang (Lalai)</p>
                        <p class="text-[11px] text-gray-500">
                            Satu design untuk organisasi yang tiada design belakang sendiri (static, tiada data ahli).
                            Saiz: <strong>638 × 1004 px</strong> (kad TNG 54 × 85 mm, menegak). JPG/PNG/WEBP, maks 5MB.
                        </p>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            @change="cardBackDefaultForm.card_back = $event.target.files[0]"
                            class="w-full max-w-md rounded-xl border border-gray-200 px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700"
                        >
                        <div class="flex gap-2">
                            <button type="submit" :disabled="cardBackDefaultForm.processing || !cardBackDefaultForm.card_back" class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                                {{ cardBackDefaultForm.processing ? 'Memuat naik...' : 'Simpan Design Belakang Lalai' }}
                            </button>
                            <button v-if="memberCardBackPath" type="button" @click="removeCardBackDefault" class="rounded-xl px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Buang</button>
                        </div>
                        <p v-if="cardBackDefaultForm.errors.card_back" class="text-xs text-red-500">{{ cardBackDefaultForm.errors.card_back }}</p>
                    </form>
                </div>
            </section>

            <div class="grid gap-4 lg:grid-cols-3">
                <article
                    v-for="organization in sortedOrganizations"
                    :key="organization.id"
                    class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm"
                >
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-lg font-black text-gray-800">{{ organization.name }}</p>
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">{{ organization.slug }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-600">
                                Ahli: {{ organization.member_count }}
                            </span>
                            <button
                                v-if="capabilities.member_card"
                                type="button"
                                @click="openPreview(organization)"
                                class="rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-100"
                            >
                                Pratonton
                            </button>
                        </div>
                    </div>

                    <div class="mt-4 flex items-center gap-4">
                        <div class="flex h-20 w-20 items-center justify-center rounded-2xl border border-gray-200 bg-gray-50">
                            <img v-if="organization.logo_path" :src="organization.logo_path" :alt="organization.name + ' logo'" class="h-16 w-16 object-contain">
                            <span v-else class="text-xs font-semibold text-gray-400">No logo</span>
                        </div>

                        <form class="flex-1 space-y-2" @submit.prevent="updateOrganizationLogo(organization)">
                            <p class="text-[11px] text-gray-500">Cadangan saiz logo: <strong>512 × 512px</strong> (PNG/SVG transparen).</p>
                            <input
                                type="file"
                                accept="image/*"
                                :disabled="!capabilities.logo"
                                @change="logoForms[organization.id].organization_logo = $event.target.files[0]"
                                class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700"
                            >
                            <button
                                type="submit"
                                :disabled="logoForms[organization.id].processing || !capabilities.logo"
                                class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-60"
                            >
                                {{ logoForms[organization.id].processing ? 'Memuat naik...' : 'Simpan Logo' }}
                            </button>
                            <p v-if="logoForms[organization.id].errors.organization_logo" class="text-xs text-red-500">
                                {{ logoForms[organization.id].errors.organization_logo }}
                            </p>
                        </form>
                    </div>

                    <!-- Design depan kad keahlian (per organisasi) -->
                    <div v-if="capabilities.member_card" class="mt-4 flex items-start gap-4 rounded-2xl border border-gray-100 bg-gray-50/60 p-3">
                        <div class="w-20 shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-white" style="aspect-ratio: 638 / 1004;">
                            <img v-if="organization.card_front_path" :src="organization.card_front_path" :alt="'Kad depan ' + organization.name" class="h-full w-full object-cover">
                            <div v-else class="flex h-full items-center justify-center p-1 text-center text-[9px] font-semibold text-gray-400">Tiada design</div>
                        </div>
                        <form class="flex-1 space-y-2" @submit.prevent="updateCardFront(organization)">
                            <p class="text-xs font-bold text-gray-700">Kad Keahlian — Depan</p>
                            <p class="text-[11px] text-gray-500">
                                Saiz: <strong>638 × 1004 px</strong>. Kosongkan ruang foto, nama, organisasi, no. ahli &amp; QR.
                            </p>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                @change="cardFrontForms[organization.id].card_front = $event.target.files[0]"
                                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700"
                            >
                            <div class="flex gap-2">
                                <button type="submit" :disabled="cardFrontForms[organization.id].processing || !cardFrontForms[organization.id].card_front" class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                                    {{ cardFrontForms[organization.id].processing ? 'Memuat naik...' : 'Simpan Design Depan' }}
                                </button>
                                <button v-if="organization.card_front_path" type="button" @click="removeCardFront(organization)" class="rounded-xl px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Buang</button>
                            </div>
                            <p v-if="cardFrontForms[organization.id].errors.card_front" class="text-xs text-red-500">{{ cardFrontForms[organization.id].errors.card_front }}</p>
                        </form>
                    </div>

                    <!-- Design belakang kad keahlian (per organisasi) -->
                    <div v-if="capabilities.member_card" class="mt-3 flex items-start gap-4 rounded-2xl border border-gray-100 bg-gray-50/60 p-3">
                        <div class="w-20 shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-white" style="aspect-ratio: 638 / 1004;">
                            <img v-if="organization.card_back_path" :src="organization.card_back_path" :alt="'Kad belakang ' + organization.name" class="h-full w-full object-cover">
                            <div v-else class="flex h-full items-center justify-center p-1 text-center text-[9px] font-semibold text-gray-400">Guna lalai</div>
                        </div>
                        <form class="flex-1 space-y-2" @submit.prevent="updateCardBack(organization)">
                            <p class="text-xs font-bold text-gray-700">Kad Keahlian: Belakang</p>
                            <p class="text-[11px] text-gray-500">
                                Saiz: <strong>638 × 1004 px</strong>. Kosongkan jika guna design belakang lalai.
                            </p>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                @change="cardBackForms[organization.id].card_back = $event.target.files[0]"
                                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700"
                            >
                            <div class="flex gap-2">
                                <button type="submit" :disabled="cardBackForms[organization.id].processing || !cardBackForms[organization.id].card_back" class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                                    {{ cardBackForms[organization.id].processing ? 'Memuat naik...' : 'Simpan Design Belakang' }}
                                </button>
                                <button v-if="organization.card_back_path" type="button" @click="removeCardBack(organization)" class="rounded-xl px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Buang</button>
                            </div>
                            <p v-if="cardBackForms[organization.id].errors.card_back" class="text-xs text-red-500">{{ cardBackForms[organization.id].errors.card_back }}</p>
                        </form>
                    </div>

                    <!-- Letterhead surat pengesahan keahlian (per organisasi) -->
                    <div class="mt-4 flex items-start gap-3 rounded-2xl border border-gray-100 bg-gray-50/60 p-3">
                        <div class="w-24 shrink-0 overflow-hidden rounded-lg border border-gray-200 bg-white">
                            <img v-if="organization.membership_letter_letterhead_path" :src="organization.membership_letter_letterhead_path" :alt="'Letterhead ' + organization.name" class="h-auto w-full object-contain">
                            <div v-else class="flex h-16 items-center justify-center p-1 text-center text-[9px] font-semibold text-gray-400">Tiada letterhead</div>
                        </div>
                        <form class="flex-1 space-y-2" @submit.prevent="updateLetterhead(organization)">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-bold text-gray-700">Letterhead Surat Keahlian</p>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                    :class="organization.membership_letter_enabled ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600'"
                                >
                                    {{ organization.membership_letter_enabled ? 'Aktif' : 'Mati' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-gray-500">
                                Imej kop surat muncul di bahagian atas PDF. Jika tiada, logo organisasi digunakan.
                                Cadangan: lebar 1200 px, tinggi sehingga 400 px, JPG/PNG/WEBP, maks 4MB.
                            </p>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                aria-label="Muat naik letterhead surat keahlian"
                                @change="letterheadForms[organization.id].membership_letter_letterhead = $event.target.files[0]"
                                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700"
                            >
                            <div class="flex gap-2">
                                <button type="submit" :disabled="letterheadForms[organization.id].processing || !letterheadForms[organization.id].membership_letter_letterhead" class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                                    {{ letterheadForms[organization.id].processing ? 'Memuat naik...' : 'Simpan Letterhead' }}
                                </button>
                                <button v-if="organization.membership_letter_letterhead_path" type="button" @click="removeLetterhead(organization)" class="rounded-xl px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50">Buang</button>
                            </div>
                            <p v-if="letterheadForms[organization.id].errors.membership_letter_letterhead" class="text-xs text-red-500">{{ letterheadForms[organization.id].errors.membership_letter_letterhead }}</p>
                        </form>
                    </div>

                    <form class="mt-5 space-y-3" @submit.prevent="updateOrganization(organization)">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-500">Nama Organisasi</label>
                            <input v-model="editForms[organization.id].name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                            <p v-if="editForms[organization.id].errors.name" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.name }}</p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-500">Penerangan (Info Organisasi)</label>
                            <textarea
                                v-model="editForms[organization.id].description"
                                rows="4"
                                class="w-full resize-none rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0"
                                placeholder="Penerangan ringkas tentang organisasi — dipaparkan pada page Info."
                            ></textarea>
                            <p v-if="editForms[organization.id].errors.description" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.description }}</p>
                        </div>

                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-500">Emel Hubungan</label>
                                <input v-model="editForms[organization.id].email" type="email" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="info@organisasi.com">
                                <p v-if="editForms[organization.id].errors.email" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.email }}</p>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-500">No. Telefon</label>
                                <input v-model="editForms[organization.id].phone" type="tel" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="03-1234 5678 / 0123456789">
                                <p v-if="editForms[organization.id].errors.phone" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.phone }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-500">Min Umur</label>
                                <input v-model.number="editForms[organization.id].min_age" type="number" min="0" max="120" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-gray-500">Max Umur</label>
                                <input v-model.number="editForms[organization.id].max_age" type="number" min="0" max="120" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="Kosong = tiada had">
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-gray-500">Tema Warna (Hex)</label>
                            <input v-model="editForms[organization.id].color_theme" type="text" placeholder="#10b981" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                        </div>

                        <div v-if="capabilities.sort_order">
                            <label class="mb-1 block text-xs font-semibold text-gray-500">Susunan Paparan</label>
                            <input v-model.number="editForms[organization.id].sort_order" type="number" min="1" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                        </div>

                        <div class="rounded-xl border border-gray-200 p-3">
                            <label class="mb-1 block text-xs font-semibold text-gray-500">Payment Gateway Aktif</label>
                            <select v-model="editForms[organization.id].payment_gateway" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                                <option value="">Auto (guna yang dikonfigur)</option>
                                <option value="bayarcash">BayarCash (FPX + Direct Debit)</option>
                                <option value="doku">DOKU (FPX + E-Wallet)</option>
                                <option value="senangpay">senangPay (FPX + QR Pay)</option>
                            </select>
                            <p class="mt-1 text-[11px] text-gray-500">
                                Gateway yang akan menerima wang untuk organisasi ini.
                                <span v-if="organization.active_gateway" class="font-semibold text-emerald-600">Sedang aktif: {{ organization.active_gateway.toUpperCase() }}</span>
                                <span v-else class="font-semibold text-amber-600">Tiada gateway dikonfigur — mod dummy.</span>
                            </p>
                            <p v-if="editForms[organization.id].errors.payment_gateway" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.payment_gateway }}</p>
                            <p class="mt-1 text-[11px] text-amber-600">Nota: Sumbangan berkala (recurring) hanya disokong oleh BayarCash.</p>
                        </div>

                        <details class="rounded-xl border border-gray-200">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">BayarCash Payment Gateway</summary>
                            <div class="space-y-3 border-t border-gray-100 p-3">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">API Token</label>
                                    <input v-model="editForms[organization.id].bayarcash_api_token" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="Personal Access Token">
                                    <p v-if="editForms[organization.id].errors.bayarcash_api_token" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.bayarcash_api_token }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Portal Key</label>
                                    <input v-model="editForms[organization.id].bayarcash_portal_key" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="Portal key dari BayarCash console">
                                    <p v-if="editForms[organization.id].errors.bayarcash_portal_key" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.bayarcash_portal_key }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Secret Key</label>
                                    <input v-model="editForms[organization.id].bayarcash_secret_key" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="API Secret Key untuk checksum">
                                    <p v-if="editForms[organization.id].errors.bayarcash_secret_key" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.bayarcash_secret_key }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Environment</label>
                                    <select v-model="editForms[organization.id].bayarcash_environment" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                                        <option value="sandbox">Sandbox (Ujian)</option>
                                        <option value="live">Live (Produksi)</option>
                                    </select>
                                </div>
                            </div>
                        </details>

                        <details class="rounded-xl border border-gray-200">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">DOKU Payment Gateway</summary>
                            <div class="space-y-3 border-t border-gray-100 p-3">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Client ID</label>
                                    <input v-model="editForms[organization.id].doku_client_id" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="BRN-XXXX-XXXXXXXXXX">
                                    <p v-if="editForms[organization.id].errors.doku_client_id" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.doku_client_id }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">API Key</label>
                                    <input v-model="editForms[organization.id].doku_api_key" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="doku_ak_...">
                                    <p v-if="editForms[organization.id].errors.doku_api_key" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.doku_api_key }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Secret Key</label>
                                    <input v-model="editForms[organization.id].doku_secret_key" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="Secret key untuk signature (disulitkan)">
                                    <p v-if="editForms[organization.id].errors.doku_secret_key" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.doku_secret_key }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Environment</label>
                                    <select v-model="editForms[organization.id].doku_environment" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                                        <option value="sandbox">Sandbox (Ujian)</option>
                                        <option value="production">Production (Produksi)</option>
                                    </select>
                                </div>
                                <p class="text-[11px] text-gray-500">
                                    Webhook URL (Notification): salin ke DOKU Back Office &rarr; Settings &rarr; Webhook:
                                    <code class="rounded bg-gray-100 px-1 py-0.5 text-[10px]">{{ dokuWebhookUrl }}</code>
                                </p>
                            </div>
                        </details>

                        <details class="rounded-xl border border-gray-200">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">senangPay Payment Gateway</summary>
                            <div class="space-y-3 border-t border-gray-100 p-3">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Merchant ID</label>
                                    <input v-model="editForms[organization.id].senangpay_merchant_id" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="cth. 14222653788472">
                                    <p v-if="editForms[organization.id].errors.senangpay_merchant_id" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.senangpay_merchant_id }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Secret Key</label>
                                    <input v-model="editForms[organization.id].senangpay_secret_key" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="Dari Dashboard &rarr; Settings &rarr; Profile (disulitkan)">
                                    <p v-if="editForms[organization.id].errors.senangpay_secret_key" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.senangpay_secret_key }}</p>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Environment</label>
                                    <select v-model="editForms[organization.id].senangpay_environment" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0">
                                        <option value="sandbox">Sandbox (Ujian — dev2.senangpay.my)</option>
                                        <option value="production">Production (Produksi — app.senangpay.my)</option>
                                    </select>
                                </div>
                                <p class="text-[11px] text-gray-500">
                                    Menyokong FPX &amp; QR Pay melalui hosted page senangPay.
                                    Callback URL:
                                    <code class="rounded bg-gray-100 px-1 py-0.5 text-[10px">{{ senangpayCallbackUrl }}</code>
                                </p>
                            </div>
                        </details>

                        <details class="rounded-xl border border-gray-200">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">Pautan & Media Sosial</summary>
                            <div class="space-y-3 border-t border-gray-100 p-3">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Laman Web (URL)</label>
                                    <input v-model="editForms[organization.id].website_url" type="url" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="https://www.contoh.com">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">Facebook</label>
                                        <input v-model="editForms[organization.id].facebook_url" type="url" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="https://facebook.com/...">
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">Instagram</label>
                                        <input v-model="editForms[organization.id].instagram_url" type="url" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="https://instagram.com/...">
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">Twitter / X</label>
                                        <input v-model="editForms[organization.id].twitter_url" type="url" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="https://x.com/...">
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">YouTube</label>
                                        <input v-model="editForms[organization.id].youtube_url" type="url" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="https://youtube.com/@...">
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">TikTok</label>
                                        <input v-model="editForms[organization.id].tiktok_url" type="url" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="https://tiktok.com/@...">
                                    </div>
                                </div>
                            </div>
                        </details>

                        <details class="rounded-xl border border-gray-200">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">Surat Pengesahan Keahlian</summary>
                            <div class="space-y-3 border-t border-gray-100 p-3">
                                <label class="flex items-start gap-3 rounded-xl border border-gray-200 bg-gray-50/60 p-3">
                                    <input v-model="editForms[organization.id].membership_letter_enabled" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-gray-900 focus:ring-0">
                                    <span>
                                        <span class="block text-xs font-semibold text-gray-700">Hantar surat automatik</span>
                                        <span class="block text-[11px] text-gray-500">Surat PDF dihantar melalui emel selepas keahlian diaktifkan. Lalai: mati.</span>
                                    </span>
                                </label>

                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Subjek Emel</label>
                                    <input v-model="editForms[organization.id].membership_letter_subject" type="text" maxlength="255" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" :placeholder="'Surat Pengesahan Keahlian - ' + organization.name">
                                    <p class="mt-1 text-[11px] text-gray-500">Kosongkan untuk guna subjek lalai.</p>
                                    <p v-if="editForms[organization.id].errors.membership_letter_subject" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.membership_letter_subject }}</p>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-gray-500">Badan Surat</label>
                                    <textarea
                                        v-model="editForms[organization.id].membership_letter_body"
                                        rows="8"
                                        class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-mono focus:border-gray-500 focus:ring-0"
                                        placeholder="Kosongkan untuk guna badan surat lalai. Anda boleh masukkan template rasmi organisasi di sini."
                                    ></textarea>
                                    <p class="mt-1 text-[11px] leading-relaxed text-gray-500">
                                        Placeholder: <code class="rounded bg-gray-100 px-1" v-pre>{{name}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{member_no}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{ic_number}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{organization}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{branch}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{state}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{joined_at}}</code>,
                                        <code class="rounded bg-gray-100 px-1" v-pre>{{date}}</code>
                                    </p>
                                    <p v-if="editForms[organization.id].errors.membership_letter_body" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.membership_letter_body }}</p>
                                </div>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">Nama Penandatangan</label>
                                        <input v-model="editForms[organization.id].membership_letter_signatory_name" type="text" maxlength="120" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="cth. Ahmad bin Ali">
                                        <p v-if="editForms[organization.id].errors.membership_letter_signatory_name" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.membership_letter_signatory_name }}</p>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-semibold text-gray-500">Jawatan Penandatangan</label>
                                        <input v-model="editForms[organization.id].membership_letter_signatory_position" type="text" maxlength="120" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-gray-500 focus:ring-0" placeholder="cth. Setiausaha">
                                        <p v-if="editForms[organization.id].errors.membership_letter_signatory_position" class="mt-1 text-xs text-red-500">{{ editForms[organization.id].errors.membership_letter_signatory_position }}</p>
                                    </div>
                                </div>
                            </div>
                        </details>

                        <details class="rounded-xl border border-gray-200">
                            <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900">
                                Carta Organisasi
                                <span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">{{ organization.chart_members.length }}</span>
                            </summary>
                            <div class="space-y-4 border-t border-gray-100 p-3">
                                <!-- List -->
                                <div v-if="organization.chart_members.length" class="space-y-2">
                                    <div
                                        v-for="member in organization.chart_members"
                                        :key="member.id"
                                        class="flex items-center gap-3 rounded-xl border border-gray-100 bg-gray-50 p-2"
                                    >
                                        <div class="h-12 w-12 shrink-0 overflow-hidden rounded-lg bg-gray-200">
                                            <img v-if="member.image_path" :src="member.image_path" :alt="member.name" class="h-full w-full object-cover object-center">
                                            <div v-else class="grid h-full w-full place-items-center text-sm font-black text-gray-400">
                                                {{ (member.name || '?').charAt(0).toUpperCase() }}
                                            </div>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-semibold text-gray-900">{{ member.name }}</p>
                                            <p class="truncate text-xs text-gray-500">{{ member.position }}</p>
                                            <a v-if="member.email" :href="`mailto:${member.email}`" class="text-[11px] font-medium text-emerald-700 hover:underline">{{ member.email }}</a>
                                        </div>
                                        <button
                                            type="button"
                                            @click="openEditChart(organization.id, member)"
                                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white text-gray-500 shadow-sm hover:text-gray-800"
                                            title="Edit"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                        </button>
                                        <button
                                            type="button"
                                            @click="requestDeleteChart({ ...member, organization_id: organization.id })"
                                            class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white text-red-500 shadow-sm hover:text-red-600"
                                            title="Padam"
                                        >
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                        </button>
                                    </div>
                                </div>
                                <p v-else class="text-xs text-gray-400">Tiada entri carta organisasi untuk organisasi ini.</p>

                                <!-- Edit form -->
                                <div v-if="editingChart && editingChart.organizationId === organization.id" class="rounded-xl border border-emerald-200 bg-emerald-50/50 p-3">
                                    <div class="mb-2 flex items-center justify-between">
                                        <p class="text-xs font-bold text-emerald-800">Edit — {{ editingChart.member.name }}</p>
                                        <button type="button" @click="closeEditChart" class="text-xs font-semibold text-gray-500 hover:text-gray-800">Batal</button>
                                    </div>
                                    <div class="space-y-2">
                                        <input v-model="chartEditForm.name" type="text" placeholder="Nama" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0">
                                        <input v-model="chartEditForm.position" type="text" placeholder="Jawatan" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0">
                                        <input v-model="chartEditForm.email" type="email" placeholder="Emel" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0">
                                        <input type="file" accept="image/jpeg,image/png,image/webp" @change="chartEditForm.image = $event.target.files[0]" class="w-full text-xs file:mr-2 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700">
                                        <button type="button" @click="submitEditChart(organization)" :disabled="chartEditForm.processing" class="w-full rounded-xl bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60">
                                            {{ chartEditForm.processing ? 'Menyimpan...' : 'Kemas Kini' }}
                                        </button>
                                    </div>
                                </div>

                                <!-- Add form -->
                                <div class="space-y-2 rounded-xl border border-gray-100 bg-gray-50 p-3">
                                    <p class="text-xs font-bold text-gray-600">Tambah Ahli Baharu</p>
                                    <input v-model="chartAddForms[organization.id].name" type="text" placeholder="Nama" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0">
                                    <p v-if="chartAddForms[organization.id].errors.name" class="text-xs text-red-500">{{ chartAddForms[organization.id].errors.name }}</p>
                                    <input v-model="chartAddForms[organization.id].position" type="text" placeholder="Jawatan" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0">
                                    <p v-if="chartAddForms[organization.id].errors.position" class="text-xs text-red-500">{{ chartAddForms[organization.id].errors.position }}</p>
                                    <input v-model="chartAddForms[organization.id].email" type="email" placeholder="Emel (mailto)" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0">
                                    <p v-if="chartAddForms[organization.id].errors.email" class="text-xs text-red-500">{{ chartAddForms[organization.id].errors.email }}</p>
                                    <input type="file" accept="image/jpeg,image/png,image/webp" @change="chartAddForms[organization.id].image = $event.target.files[0]" class="w-full text-xs file:mr-2 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gray-700">
                                    <p v-if="chartAddForms[organization.id].errors.image" class="text-xs text-red-500">{{ chartAddForms[organization.id].errors.image }}</p>
                                    <button type="button" @click="submitAddChart(organization)" :disabled="chartAddForms[organization.id].processing" class="w-full rounded-xl bg-gray-900 px-3 py-2 text-xs font-semibold text-white hover:bg-gray-800 disabled:opacity-60">
                                        {{ chartAddForms[organization.id].processing ? 'Menyimpan...' : 'Tambah' }}
                                    </button>
                                </div>
                            </div>
                        </details>

                        <button
                            type="submit"
                            :disabled="editForms[organization.id].processing"
                            class="w-full rounded-xl bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800 disabled:opacity-60"
                        >
                            {{ editForms[organization.id].processing ? 'Menyimpan...' : 'Simpan Organisasi' }}
                        </button>
                    </form>
                </article>
            </div>
        </div>

        <!-- ── Confirm Delete Chart Modal ─────────────────────────────────── -->
        <transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div v-if="confirmDeleteChart" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-sm" @click.self="confirmDeleteChart = null">
                <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl" @click.stop>
                    <h3 class="text-base font-bold text-gray-900">Padam entri carta?</h3>
                    <p class="mt-2 text-sm text-gray-600">
                        Anda pasti mahu memadam <strong>"{{ confirmDeleteChart.name }}"</strong> daripada Carta Organisasi? Tindakan ini tidak boleh dibatalkan.
                    </p>
                    <div class="mt-5 flex items-center gap-3">
                        <button @click="confirmDeleteChartMember" class="flex-1 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700 transition-colors">
                            Ya, Padam
                        </button>
                        <button @click="confirmDeleteChart = null" class="flex-1 rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition-colors">
                            Batal
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- ── Preview Kad Keahlian (contoh dengan data dummy) ───────────── -->
        <Teleport to="body">
            <transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="previewOrg" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 backdrop-blur-sm" @click.self="closePreview">
                    <div class="w-full max-w-sm rounded-3xl bg-white p-6 shadow-2xl" @click.stop>
                        <div class="mb-4 flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Pratonton Kad: {{ previewOrg.name }}</h3>
                                <p class="mt-0.5 text-xs text-gray-500">Contoh dengan data ahli dummy. Tekan kad untuk lihat belakang.</p>
                            </div>
                            <button type="button" @click="closePreview" class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-gray-100 text-gray-500 hover:bg-gray-200" aria-label="Tutup">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                            </button>
                        </div>

                        <div class="mx-auto w-full max-w-[300px]">
                            <MemberCardFlip v-if="previewCard" :card="previewCard" :qr-svg="previewQrSvg" />
                        </div>

                        <p class="mt-4 text-center text-[11px] text-gray-400">
                            Depan: {{ previewOrg.card_front_path ? 'design organisasi' : (memberCardFrontPath ? 'design lalai' : 'tiada (gradient)') }}
                            &middot;
                            Belakang: {{ previewOrg.card_back_path ? 'design organisasi' : (memberCardBackPath ? 'design lalai' : 'tiada') }}
                        </p>
                    </div>
                </div>
            </transition>
        </Teleport>
    </AppLayout>
</template>
