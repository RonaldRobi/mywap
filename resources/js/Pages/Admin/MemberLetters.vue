<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({ members: Object, search: String, previewOrganizations: { type: Array, default: () => [] } });
const query = ref(props.search || '');
const previewOrganizationId = ref(props.previewOrganizations[0]?.id ?? null);
const form = useForm({ members: [] });
const eligible = computed(() => props.members.data.filter(m => m.enabled && m.email && !m.queued_at));
function search() { form.members = []; router.get(route('admin.member-letters.index'), { search: query.value }, { preserveState: true }); }
function selectAll(event) { form.members = event.target.checked ? eligible.value.map(m => m.id) : []; }
function send() { form.post(route('admin.member-letters.send'), { onSuccess: () => { form.members = []; } }); }
</script>

<template>
    <Head title="Surat keahlian" />
    <AppLayout>
        <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
            <div>
                <Link :href="route('admin.hub.manage')" class="text-sm font-semibold text-emerald-700">← Senarai ahli</Link>
                <h1 class="mt-3 text-2xl font-bold text-gray-900">Surat keahlian</h1>
                <p class="mt-1 text-sm text-gray-600">Pilih ahli untuk menghantar surat melalui emel. Ahli terdahulu tidak dihantar secara automatik.</p>
            </div>
            <div class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
                <div class="flex-1">
                    <p class="font-semibold text-gray-900">Pratonton surat</p>
                    <p class="mt-1 text-sm text-gray-600">Lihat contoh templat surat sebelum menghantarnya kepada ahli.</p>
                    <p v-if="!previewOrganizations.length" class="mt-2 text-sm text-amber-800">Surat keahlian belum diaktifkan untuk organisasi ini.</p>
                </div>
                <div v-if="previewOrganizations.length > 1">
                    <label for="preview-organization" class="mb-1 block text-sm font-medium text-gray-700">Organisasi</label>
                    <select id="preview-organization" v-model="previewOrganizationId" class="min-h-11 rounded-lg border-gray-300">
                        <option v-for="organization in previewOrganizations" :key="organization.id" :value="organization.id">{{ organization.name }}</option>
                    </select>
                </div>
                <a v-if="previewOrganizationId" :href="route('admin.member-letters.preview', previewOrganizationId)" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-semibold text-gray-800 hover:bg-gray-50">Lihat contoh surat <span class="sr-only">(dibuka dalam tab baharu)</span></a>
            </div>
            <div v-if="$page.props.flash?.success" role="status" class="rounded-lg bg-emerald-50 p-4 text-sm text-emerald-900">{{ $page.props.flash.success }}</div>
            <form @submit.prevent="search" class="flex flex-wrap gap-2">
                <label for="letter-search" class="sr-only">Cari nama atau nombor ahli</label>
                <input id="letter-search" v-model="query" placeholder="Cari nama atau nombor ahli" class="min-h-11 flex-1 rounded-lg border-gray-300" />
                <button class="rounded-lg border border-gray-300 px-4 font-semibold">Cari</button>
            </form>
            <form @submit.prevent="send" class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" :checked="eligible.length > 0 && eligible.every(m => form.members.includes(m.id))" :disabled="!eligible.length" @change="selectAll" /> Pilih semua yang boleh dihantar pada halaman ini</label>
                    <button type="submit" :disabled="!form.members.length || form.processing" class="min-h-11 rounded-lg bg-emerald-700 px-5 font-semibold text-white disabled:opacity-50">Hantar surat ({{ form.members.length }})</button>
                </div>
                <p v-if="form.errors.members" role="alert" class="text-sm text-red-700">{{ form.errors.members }}</p>
                <div class="divide-y rounded-lg border border-gray-200 bg-white">
                    <p v-if="!members.data.length" class="p-5 text-gray-600">Tiada ahli ditemui.</p>
                    <label v-for="member in members.data" :key="member.id" class="flex items-start gap-3 p-4">
                        <input v-model="form.members" type="checkbox" :value="member.id" :disabled="!member.enabled || !member.email || !!member.queued_at" class="mt-1" />
                        <span class="min-w-0 flex-1"><span class="block font-semibold text-gray-900">{{ member.name }} <span class="font-normal text-gray-600">{{ member.member_no }}</span></span><span class="block break-words text-sm text-gray-600">{{ member.organization }} · {{ member.email || 'Tiada emel' }} · Daftar {{ member.created_at }}</span><span class="block text-sm" :class="member.enabled ? 'text-gray-600' : 'text-amber-800'">{{ !member.enabled ? 'Surat organisasi belum aktif' : member.queued_at ? `Dimasukkan ke giliran: ${member.queued_at}` : !member.email ? 'Emel diperlukan' : 'Belum dihantar' }}</span><span v-if="member.address_incomplete" class="block text-sm font-medium text-amber-800">Alamat belum lengkap. Semak profil ahli sebelum menghantar.</span></span>
                    </label>
                </div>
            </form>
            <nav aria-label="Halaman ahli" class="flex flex-wrap gap-2"><template v-for="(link, index) in members.links" :key="index"><Link v-if="link.url" :href="link.url" class="rounded border px-3 py-2 text-sm" :class="link.active ? 'bg-emerald-700 text-white' : 'bg-white'" v-html="link.label" /><span v-else class="rounded border px-3 py-2 text-sm text-gray-400" v-html="link.label" /></template></nav>
        </div>
    </AppLayout>
</template>
