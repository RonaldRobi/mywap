<script setup>
import { ref, computed, onBeforeUnmount } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Modal from '@/Components/Modal.vue';
import SocialShareButtons from '@/Components/SocialShareButtons.vue';

const shareItem = ref(null);
function openShare(item) { shareItem.value = item; }
function closeShare() { shareItem.value = null; }

const sharePreviewUrl = computed(() => {
    if (!shareItem.value) return '';
    return route('share.infaq', shareItem.value.slug, true);
});

const qrUrl = computed(() => {
    if (!shareItem.value) return '';
    return route('superadmin.infaq.qr', shareItem.value.slug);
});

const linkCopied = ref(false);
async function copyShareLink() {
    try {
        await navigator.clipboard.writeText(sharePreviewUrl.value);
        linkCopied.value = true;
        setTimeout(() => { linkCopied.value = false; }, 2000);
    } catch {
        const ta = document.createElement('textarea');
        ta.value = sharePreviewUrl.value;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        linkCopied.value = true;
        setTimeout(() => { linkCopied.value = false; }, 2000);
    }
}

function downloadQr() {
    if (!shareItem.value) return;
    const link = document.createElement('a');
    link.href = qrUrl.value;
    link.download = `qr-infaq-${shareItem.value.slug}.png`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

const props = defineProps({
    organizations: { type: Array, default: () => [] },
    infaqItems:    { type: Array, default: () => [] },
    isSuperadmin:  { type: Boolean, default: false },
});

// ─── Create form ─────────────────────────────────────────────────────────────
const showCreateModal = ref(false);
const createForm = useForm({
    organization_id: '',
    title:           '',
    description:     '',
    external_url:    '',
    type:            'one_off',
    allow_recurring: false,
    target_amount:   '',
    is_active:       true,
    infaq_image:     null,
    gallery_images:  [],
});

const imagePreview = ref(null);
const galleryPreviews = ref([]);
const createUploadError = ref('');

function validImageFile(file) {
    return file && file.size <= 2 * 1024 * 1024 && ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'].includes(file.type);
}

function onImageChange(e) {
    const file = e.target.files[0] ?? null;
    createUploadError.value = '';
    if (file && !validImageFile(file)) {
        createUploadError.value = 'Pilih imej JPG, PNG, WebP atau SVG yang tidak melebihi 2MB.';
        e.target.value = '';
        if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
        createForm.infaq_image = null;
        imagePreview.value = null;
        return;
    }
    if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
    createForm.infaq_image = file ?? null;
    imagePreview.value = file ? URL.createObjectURL(file) : null;
}

function onGalleryChange(e) {
    const files = Array.from(e.target.files ?? []);
    createUploadError.value = '';
    if (createForm.gallery_images.length + files.length > 10 || files.some((file) => !validImageFile(file) || file.type === 'image/svg+xml')) {
        createUploadError.value = 'Pilih sehingga 10 imej JPG, PNG atau WebP, maksimum 2MB setiap satu.';
        e.target.value = '';
        return;
    }
    createForm.clearErrors(...Object.keys(createForm.errors).filter((key) => key === 'gallery_images' || key.startsWith('gallery_images.')));
    createForm.gallery_images = [...createForm.gallery_images, ...files];
    galleryPreviews.value = [...galleryPreviews.value, ...files.map((file) => URL.createObjectURL(file))];
    e.target.value = '';
}

function removeCreateGalleryImage(index) {
    URL.revokeObjectURL(galleryPreviews.value[index]);
    createForm.gallery_images.splice(index, 1);
    galleryPreviews.value.splice(index, 1);
}

function submitCreate() {
    createForm.post(route('superadmin.infaq.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset();
            showCreateModal.value = false;
            if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
            imagePreview.value = null;
            createUploadError.value = '';
            galleryPreviews.value.forEach((preview) => URL.revokeObjectURL(preview));
            galleryPreviews.value = [];
        },
    });
}

// ─── Edit forms ──────────────────────────────────────────────────────────────
const editingId    = ref(null);
const editForms    = {};
const editImagePreviews = ref({});
const editGalleryPreviews = ref({});
const editRemovedGalleryIds = ref({});

function getEditForm(item) {
    if (!editForms[item.id]) {
        editForms[item.id] = useForm({
            organization_id: item.organization_id ?? '',
            title:           item.title,
            description:     item.description ?? '',
            external_url:    item.external_url ?? '',
            type:            item.type,
            allow_recurring: item.allow_recurring ?? false,
            target_amount:   item.target_amount ?? '',
            is_active:       item.is_active,
            infaq_image:     null,
            gallery_images:  [],
        });
    }
    return editForms[item.id];
}

function startEdit(item) {
    getEditForm(item).clearErrors();
    editRemovedGalleryIds.value[item.id] = [];
    editingId.value = item.id;
}

function clearEditGalleryPreviews(item) {
    (editGalleryPreviews.value[item.id] ?? []).forEach((preview) => URL.revokeObjectURL(preview));
    delete editGalleryPreviews.value[item.id];
    if (editImagePreviews.value[item.id]) URL.revokeObjectURL(editImagePreviews.value[item.id]);
    delete editImagePreviews.value[item.id];
}

function cancelEdit(item) {
    clearEditGalleryPreviews(item);
    delete editRemovedGalleryIds.value[item.id];
    getEditForm(item).reset();
    getEditForm(item).clearErrors();
    editingId.value = null;
}

function onEditImageChange(e, item) {
    const file = e.target.files[0] ?? null;
    const form = getEditForm(item);
    if (!file) return;
    if (!validImageFile(file)) {
        form.errors.infaq_image = 'Pilih imej JPG, PNG, WebP atau SVG yang tidak melebihi 2MB.';
        e.target.value = '';
        return;
    }
    form.clearErrors('infaq_image');
    if (editImagePreviews.value[item.id]) URL.revokeObjectURL(editImagePreviews.value[item.id]);
    form.infaq_image = file;
    editImagePreviews.value[item.id] = URL.createObjectURL(file);
    e.target.value = '';
}

function onEditGalleryChange(e, item) {
    const files = Array.from(e.target.files ?? []);
    const form = getEditForm(item);
    if (form.gallery_images.length + files.length > 10 || files.some((file) => !validImageFile(file) || file.type === 'image/svg+xml')) {
        form.errors.gallery_images = 'Pilih sehingga 10 imej JPG, PNG atau WebP, maksimum 2MB setiap satu.';
        e.target.value = '';
        return;
    }
    form.clearErrors(...Object.keys(form.errors).filter((key) => key === 'gallery_images' || key.startsWith('gallery_images.')));
    form.gallery_images = [...form.gallery_images, ...files];
    editGalleryPreviews.value[item.id] = [
        ...(editGalleryPreviews.value[item.id] ?? []),
        ...files.map((file) => URL.createObjectURL(file)),
    ];
    e.target.value = '';
}

function removeEditGalleryImage(item, index) {
    const form = getEditForm(item);
    URL.revokeObjectURL(editGalleryPreviews.value[item.id][index]);
    form.gallery_images.splice(index, 1);
    editGalleryPreviews.value[item.id].splice(index, 1);
}

function removeSavedGalleryImage(item, index) {
    const imageId = item.gallery_image_ids?.[index];
    if (!imageId) return;
    const removed = editRemovedGalleryIds.value[item.id] ?? [];
    if (!removed.includes(imageId)) editRemovedGalleryIds.value[item.id] = [...removed, imageId];
}

function submitEdit(item) {
    getEditForm(item)
        .transform((data) => ({ ...data, _method: 'put', remove_gallery_image_ids: editRemovedGalleryIds.value[item.id] ?? [] }))
        .post(route('superadmin.infaq.update', item.slug), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => { clearEditGalleryPreviews(item); delete editRemovedGalleryIds.value[item.id]; editingId.value = null; },
        });
}

onBeforeUnmount(() => {
    if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
    galleryPreviews.value.forEach((preview) => URL.revokeObjectURL(preview));
    Object.values(editGalleryPreviews.value).flat().forEach((preview) => URL.revokeObjectURL(preview));
    Object.values(editImagePreviews.value).forEach((preview) => URL.revokeObjectURL(preview));
});

// ─── Delete ──────────────────────────────────────────────────────────────────
const deleteForms = {};
function getDeleteForm(id) {
    if (!deleteForms[id]) deleteForms[id] = useForm({});
    return deleteForms[id];
}
function deleteItem(item) {
    if (!confirm(`Padam infaq "${item.title}"?`)) return;
    getDeleteForm(item.id).delete(route('superadmin.infaq.destroy', item.slug), {
        preserveScroll: true,
    });
}

// ─── Seed demo ────────────────────────────────────────────────────────────────
const seedForm = useForm({});
function seedDemo() {
    if (!confirm('Jana 5 demo infaq? Data sedia ada dengan tajuk yang sama akan dikemas kini.')) return;
    seedForm.post(route('superadmin.infaq.seed'), { preserveScroll: true });
}

// ─── Helpers ─────────────────────────────────────────────────────────────────
function formatMYR(val) {
    return new Intl.NumberFormat('ms-MY', { style: 'currency', currency: 'MYR', maximumFractionDigits: 2 }).format(val ?? 0);
}
</script>

<template>
    <Head title="Urus Infaq" />
    <AppLayout :back-route="route('admin.dashboard')" back-label="Kembali ke Dashboard">
        <template #header>Urus Infaq</template>

        <div class="mx-auto max-w-6xl px-4 py-6 md:px-6">

            <!-- Flash messages -->
            <div v-if="$page.props.flash?.success" class="mb-5 rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-700">
                {{ $page.props.flash.success }}
            </div>
            <div v-if="$page.props.flash?.error" class="mb-5 rounded-2xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                {{ $page.props.flash.error }}
            </div>

            <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-black text-gray-900">Senarai kempen infaq</h2>
                    <p class="mt-1 text-sm text-gray-600">Kempen terbaru dipaparkan dahulu.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button v-if="isSuperadmin" type="button" @click="seedDemo" :disabled="seedForm.processing" class="inline-flex min-h-11 items-center rounded-xl border border-indigo-200 bg-indigo-50 px-4 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100 disabled:opacity-60">Jana demo</button>
                    <button type="button" @click="showCreateModal = true" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-emerald-700 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" /></svg>
                        Tambah kempen
                    </button>
                </div>
            </div>

            <div class="space-y-8">

                <Modal :show="showCreateModal" maxWidth="4xl" @close="showCreateModal = false">
                <section class="rounded-2xl border border-gray-200 bg-white p-5 sm:p-7">
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-xl font-black text-gray-900">Cipta kempen infaq</h2>
                            <p class="mt-1 text-sm text-gray-600">Isi maklumat kempen, tetapan kutipan dan gambar sebelum disimpan.</p>
                        </div>
                        <button type="button" @click="showCreateModal = false" aria-label="Tutup borang" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl text-gray-500 hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-700">×</button>
                    </div>

                    <form @submit.prevent="submitCreate" enctype="multipart/form-data" class="max-h-[70vh] space-y-5 overflow-y-auto pr-1">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2 border-b border-gray-200 pb-2">
                                <h3 class="text-sm font-bold text-gray-900">Maklumat kempen</h3>
                            </div>
                            <!-- Title -->
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-semibold text-gray-700 mb-1">Nama kempen *</label>
                                <input v-model="createForm.title" type="text" placeholder="Contoh: Infaq pembinaan surau"
                                    class="min-h-11 w-full rounded-xl border border-gray-300 px-3 py-2 text-sm focus:border-emerald-700 focus:ring-2 focus:ring-emerald-700/20 outline-none transition"/>
                                <p v-if="createForm.errors.title" class="mt-1 text-xs text-red-500">{{ createForm.errors.title }}</p>
                            </div>

                            <!-- Description -->
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-semibold text-gray-700 mb-1">Penerangan kempen</label>
                                <textarea v-model="createForm.description" rows="2" placeholder="Huraian ringkas infaq ini..."
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0 outline-none transition resize-none"></textarea>
                            </div>

                            <div class="sm:col-span-2 border-b border-gray-200 pb-2 pt-1">
                                <h3 class="text-sm font-bold text-gray-900">Tetapan kutipan</h3>
                            </div>
                            <!-- External payment URL (DOKU link) -->
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-semibold text-gray-700 mb-1">Pautan bayaran luar <span class="font-normal text-gray-500">(pilihan)</span></label>
                                <input v-model="createForm.external_url" type="url" placeholder="https://..."
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0 outline-none transition"/>
                                <p class="mt-1 text-xs leading-5 text-gray-600">Isi jika penderma perlu dibawa ke halaman bayaran luar. Jika kosong, myWAP gunakan aliran derma dalaman.</p>
                                <p v-if="createForm.errors.external_url" class="mt-1 text-xs text-red-500">{{ createForm.errors.external_url }}</p>
                            </div>

                            <!-- Organisation -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-1">Organisasi</label>
                                <select v-model="createForm.organization_id"
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0 outline-none transition">
                                    <option value="">Global (semua org)</option>
                                    <option v-for="org in organizations" :key="org.id" :value="org.id">{{ org.name }}</option>
                                </select>
                            </div>

                            <!-- Type -->
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-1">Jenis kempen *</label>
                                <select v-model="createForm.type"
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0 outline-none transition">
                                    <option value="one_off">Derma bebas</option>
                                    <option value="progress">Kutipan bersasaran</option>
                                </select>
                            </div>

                            <!-- Allow Recurring -->
                            <div class="flex items-center gap-2 pt-5">
                                <input type="checkbox" id="create-recurring" v-model="createForm.allow_recurring" class="rounded accent-emerald-600"/>
                                <label for="create-recurring" class="text-sm text-gray-700">Benarkan sumbangan bulanan</label>
                            </div>

                            <!-- Target Amount (only for progress) -->
                            <div v-if="createForm.type === 'progress'">
                                <label class="block text-xs font-semibold text-gray-600 mb-1">Sasaran (RM) *</label>
                                <input v-model="createForm.target_amount" type="number" min="1" step="0.01" placeholder="cth: 50000"
                                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-emerald-400 focus:ring-0 outline-none transition"/>
                                <p v-if="createForm.errors.target_amount" class="mt-1 text-xs text-red-500">{{ createForm.errors.target_amount }}</p>
                            </div>

                            <!-- Is active -->
                            <div class="flex items-center gap-2 pt-5">
                                <input type="checkbox" id="create-active" v-model="createForm.is_active" class="rounded accent-emerald-600"/>
                                <label for="create-active" class="text-sm text-gray-700">Aktif (papar kepada ahli)</label>
                            </div>

                            <div class="sm:col-span-2 border-b border-gray-200 pb-2 pt-1">
                                <h3 class="text-sm font-bold text-gray-900">Imej kempen</h3>
                                <p class="mt-1 text-xs text-gray-600">Imej utama muncul pada kad kempen. Galeri memaparkan gambar tambahan dalam halaman kempen.</p>
                            </div>
                            <!-- Image upload -->
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-semibold text-gray-700 mb-1">Imej utama <span class="font-normal text-gray-500">(pilihan)</span></label>
                                <div class="flex items-start gap-4">
                                    <div v-if="imagePreview" class="shrink-0">
                                        <img :src="imagePreview" class="h-20 w-32 rounded-xl object-cover border border-gray-200"/>
                                    </div>
                                    <div class="flex-1">
                                        <input type="file" accept="image/jpeg,image/png,image/webp,image/svg+xml" @change="onImageChange"
                                            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-emerald-700"/>
                                    </div>
                                </div>
                                <p class="mt-1 text-xs text-gray-600">Imej utama muncul pada kad kempen. JPG, PNG, WebP atau SVG; maksimum 2MB.</p>
                                <p v-if="createForm.errors.infaq_image" class="mt-1 text-xs text-red-500">{{ createForm.errors.infaq_image }}</p>
                                <p v-if="createUploadError" class="mt-1 text-xs text-red-600">{{ createUploadError }}</p>
                            </div>
                            <div class="sm:col-span-2 rounded-xl border border-gray-200 p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <label class="block text-sm font-semibold text-gray-700">Galeri gambar <span class="font-normal text-gray-500">(pilihan)</span></label>
                                    <span class="text-xs font-medium text-gray-600">{{ createForm.gallery_images.length }}/10</span>
                                </div>
                                <p class="mt-1 text-xs leading-5 text-gray-600">Pilih beberapa gambar serentak atau tambah gambar lagi selepas pilihan pertama. JPG, PNG atau WebP; maksimum 2MB setiap satu.</p>
                                <input id="create-gallery-images" type="file" accept="image/jpeg,image/png,image/webp" multiple @change="onGalleryChange"
                                    class="mt-3 block w-full text-sm text-gray-700 file:mr-3 file:min-h-10 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:font-semibold file:text-emerald-800" />
                                <ul v-if="galleryPreviews.length" class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    <li v-for="(preview, index) in galleryPreviews" :key="preview" class="relative overflow-hidden rounded-lg border border-gray-200">
                                        <img :src="preview" :alt="`Pratonton gambar galeri ${index + 1}`" class="aspect-[4/3] w-full object-cover" />
                                        <button type="button" @click="removeCreateGalleryImage(index)" :aria-label="`Buang gambar galeri ${index + 1}`" class="absolute right-1 top-1 inline-flex h-9 w-9 items-center justify-center rounded-full bg-white text-lg text-gray-800 shadow-sm hover:bg-red-50 hover:text-red-700">×</button>
                                    </li>
                                </ul>
                                <p v-if="createUploadError || createForm.errors.gallery_images || createForm.errors['gallery_images.0']" class="mt-2 text-sm text-red-700">{{ createUploadError || createForm.errors.gallery_images || createForm.errors['gallery_images.0'] }}</p>
                            </div>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="button" @click="showCreateModal = false" class="min-h-11 rounded-xl border border-gray-300 bg-white px-5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                            <button type="submit" :disabled="createForm.processing"
                                class="min-h-11 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-60">
                                {{ createForm.processing ? 'Menyimpan kempen…' : 'Simpan kempen' }}
                            </button>
                        </div>
                    </form>
                </section>
                </Modal>

                <!-- ── Infaq list ───────────────────────────────────────────── -->
                <section>
                    <h2 class="mb-4 text-base font-black text-gray-900">
                        Senarai Infaq
                        <span class="ml-1 text-sm font-medium text-gray-400">({{ infaqItems.length }})</span>
                    </h2>

                    <div v-if="!infaqItems.length" class="rounded-2xl border border-gray-100 bg-white px-4 py-10 text-center text-sm text-gray-500">
                        Tiada kempen infaq lagi. Gunakan butang “Tambah kempen” untuk bermula.
                    </div>

                    <div class="space-y-4">
                        <div
                            v-for="item in infaqItems"
                            :key="item.id"
                            class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm"
                        >
                            <!-- ── View mode ──────────────────────────────── -->
                            <div v-if="editingId !== item.id" class="flex flex-col gap-4 p-4 sm:flex-row sm:items-start">
                                <!-- Image -->
                                <div class="shrink-0">
                                    <img v-if="item.image_path" :src="item.image_path" :alt="item.title"
                                        class="h-20 w-28 rounded-xl object-cover border border-gray-100"/>
                                    <div v-else class="flex h-20 w-28 items-center justify-center rounded-xl bg-gray-100 text-gray-400">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4-4a3 3 0 014 0l4 4m-4-8h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                        </svg>
                                    </div>
                                </div>

                                <!-- Info -->
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-start gap-2">
                                        <p class="font-bold text-gray-900 leading-snug">{{ item.title }}</p>
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                            :class="item.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                                            {{ item.is_active ? 'Aktif' : 'Tidak Aktif' }}
                                        </span>
                                        <span class="inline-flex rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                            {{ item.type === 'one_off' ? 'One-Off' : 'Progress' }}
                                        </span>
                                        <span v-if="item.allow_recurring" class="inline-flex rounded-full bg-purple-50 px-2 py-0.5 text-[10px] font-semibold text-purple-700">
                                            Recurring
                                        </span>
                                        <span class="inline-flex rounded-full bg-gray-50 px-2 py-0.5 text-[10px] font-medium text-gray-500">
                                            {{ item.organization_name }}
                                        </span>
                                    </div>
                                    <p v-if="item.description" class="mt-1 text-xs text-gray-500 line-clamp-2">{{ item.description }}</p>

                                    <!-- Progress bar for progress type -->
                                    <div v-if="item.type === 'progress'" class="mt-2">
                                        <div class="flex items-center justify-between text-xs text-gray-600 mb-1">
                                            <span class="font-semibold">{{ formatMYR(item.collected_amount) }}</span>
                                            <span class="text-gray-400">/ {{ formatMYR(item.target_amount) }}</span>
                                        </div>
                                        <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100">
                                            <div class="h-2 rounded-full bg-emerald-500 transition-all duration-500"
                                                :style="{ width: item.progress_percent + '%' }"></div>
                                        </div>
                                        <p class="mt-0.5 text-[10px] text-gray-400">{{ item.progress_percent }}% terkumpul</p>
                                    </div>
                                    <div v-else class="mt-2 text-xs text-gray-600">
                                        Terkumpul: <span class="font-semibold">{{ formatMYR(item.collected_amount) }}</span>
                                        <span class="ml-2 text-gray-400">{{ item.donations_count }} penderma</span>
                                    </div>
                                </div>

                                <!-- Actions -->
                                <div class="flex shrink-0 gap-2 sm:flex-col">
                                    <Link :href="route('superadmin.infaq.donors', item.slug)"
                                        class="rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100 text-center">
                                        Penderma
                                    </Link>
                                    <button @click="openShare(item)"
                                        class="rounded-xl border border-emerald-200 px-3 py-1.5 text-xs font-semibold text-emerald-600 transition hover:bg-emerald-50">
                                        Kongsi
                                    </button>
                                    <button @click="startEdit(item)"
                                        class="rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-semibold text-gray-600 transition hover:bg-gray-50">
                                        Edit
                                    </button>
                                    <button @click="deleteItem(item)"
                                        :disabled="getDeleteForm(item.id).processing"
                                        class="rounded-xl border border-red-100 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50 disabled:opacity-60">
                                        Padam
                                    </button>
                                </div>
                            </div>

                            <!-- ── Edit mode ───────────────────────────────── -->
                            <Modal v-else :show="editingId === item.id" maxWidth="4xl" @close="cancelEdit(item)">
                                <section class="flex max-h-[90vh] flex-col bg-white" :aria-labelledby="`edit-infaq-title-${item.id}`">
                                    <header class="flex items-start justify-between gap-4 border-b border-gray-200 px-5 py-4 sm:px-7">
                                        <div class="min-w-0">
                                            <h2 :id="`edit-infaq-title-${item.id}`" class="text-xl font-black text-gray-900">Kemaskini kempen infaq</h2>
                                            <p class="mt-1 truncate text-sm text-gray-600">{{ item.title }}</p>
                                        </div>
                                        <button type="button" @click="cancelEdit(item)" :aria-label="'Tutup borang edit'" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-xl text-gray-500 hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-700">×</button>
                                    </header>
                                    <form @submit.prevent="submitEdit(item)" enctype="multipart/form-data" class="flex min-h-0 flex-col">
                                      <div class="max-h-[70vh] overflow-y-auto px-5 py-5 sm:px-7">
                                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                        <div class="sm:col-span-2 border-b border-gray-200 pb-2">
                                            <h3 class="text-sm font-bold text-gray-900">Maklumat kempen</h3>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label :for="`edit-infaq-name-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Nama kempen *</label>
                                            <input :id="`edit-infaq-name-${item.id}`" v-model="getEditForm(item).title" type="text" required maxlength="255"
                                                class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-700/20"/>
                                            <p v-if="getEditForm(item).errors.title" class="mt-1 text-sm text-red-700">{{ getEditForm(item).errors.title }}</p>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label :for="`edit-infaq-description-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Penerangan kempen</label>
                                            <textarea :id="`edit-infaq-description-${item.id}`" v-model="getEditForm(item).description" rows="3" maxlength="2000"
                                                class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:border-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-700/20"></textarea>
                                        </div>
                                        <div class="sm:col-span-2 border-b border-gray-200 pb-2 pt-1">
                                            <h3 class="text-sm font-bold text-gray-900">Tetapan kutipan</h3>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label :for="`edit-infaq-url-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Pautan bayaran luar <span class="font-normal text-gray-500">(pilihan)</span></label>
                                            <input :id="`edit-infaq-url-${item.id}`" v-model="getEditForm(item).external_url" type="url" placeholder="https://..."
                                                class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-3 text-sm text-gray-900 placeholder:text-gray-500 focus:border-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-700/20"/>
                                            <p class="mt-1 text-xs leading-5 text-gray-600">Isi jika penderma perlu dibawa ke halaman bayaran luar. Jika kosong, myWAP gunakan aliran derma dalaman.</p>
                                            <p v-if="getEditForm(item).errors.external_url" class="mt-1 text-sm text-red-700">{{ getEditForm(item).errors.external_url }}</p>
                                        </div>
                                        <div>
                                            <label :for="`edit-infaq-organization-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Organisasi</label>
                                            <select :id="`edit-infaq-organization-${item.id}`" v-model="getEditForm(item).organization_id"
                                                class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-3 text-sm focus:border-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-700/20">
                                                <option value="">Global (semua organisasi)</option>
                                                <option v-for="org in organizations" :key="org.id" :value="org.id">{{ org.name }}</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label :for="`edit-infaq-type-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Jenis kempen</label>
                                            <select :id="`edit-infaq-type-${item.id}`" v-model="getEditForm(item).type"
                                                class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-3 text-sm focus:border-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-700/20">
                                                <option value="one_off">Derma bebas</option>
                                                <option value="progress">Kutipan bersasaran</option>
                                            </select>
                                        </div>
                                        <div v-if="getEditForm(item).type === 'progress'">
                                            <label :for="`edit-infaq-target-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Sasaran kutipan (RM)</label>
                                            <input :id="`edit-infaq-target-${item.id}`" v-model="getEditForm(item).target_amount" type="number" min="1" max="9999999" step="0.01"
                                                class="min-h-11 w-full rounded-xl border border-gray-300 bg-white px-3 text-sm focus:border-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-700/20"/>
                                            <p v-if="getEditForm(item).errors.target_amount" class="mt-1 text-sm text-red-700">{{ getEditForm(item).errors.target_amount }}</p>
                                        </div>
                                        <label class="flex min-h-11 items-center gap-3 rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-700">
                                            <input type="checkbox" :id="'edit-recurring-' + item.id" v-model="getEditForm(item).allow_recurring" class="h-4 w-4 rounded border-gray-300 accent-emerald-700"/>
                                            Benarkan sumbangan bulanan
                                        </label>
                                        <label class="flex min-h-11 items-center gap-3 rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-700">
                                            <input type="checkbox" :id="'edit-active-' + item.id" v-model="getEditForm(item).is_active" class="h-4 w-4 rounded border-gray-300 accent-emerald-700"/>
                                            Aktifkan kempen
                                        </label>
                                        <div class="sm:col-span-2 border-b border-gray-200 pb-2 pt-1">
                                            <h3 class="text-sm font-bold text-gray-900">Imej kempen</h3>
                                            <p class="mt-1 text-xs leading-5 text-gray-600">Imej utama digunakan pada kad kempen. Gambar galeri muncul pada halaman kempen.</p>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label :for="`edit-infaq-image-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Imej utama <span class="font-normal text-gray-500">(pilihan)</span></label>
                                            <div class="flex flex-col gap-3 rounded-xl border border-gray-200 p-3 sm:flex-row sm:items-center">
                                                <img v-if="editImagePreviews[item.id] || item.image_path" :src="editImagePreviews[item.id] || item.image_path" :alt="`Pratonton imej utama ${item.title}`" class="h-28 w-full rounded-lg object-cover sm:w-44" />
                                                <p v-else class="flex min-h-28 flex-1 items-center justify-center rounded-lg bg-gray-50 px-4 text-center text-sm text-gray-600">Tiada imej utama dipilih</p>
                                                <input :id="`edit-infaq-image-${item.id}`" type="file" accept="image/jpeg,image/png,image/webp,image/svg+xml" @change="(e) => onEditImageChange(e, item)"
                                                    class="min-w-0 flex-1 text-sm text-gray-700 file:mr-3 file:min-h-10 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:font-semibold file:text-emerald-800"/>
                                            </div>
                                            <p class="mt-1 text-xs text-gray-600">JPG, PNG, WebP atau SVG; maksimum 2MB.</p>
                                            <p v-if="getEditForm(item).errors.infaq_image" class="mt-1 text-sm text-red-700">{{ getEditForm(item).errors.infaq_image }}</p>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <div class="flex items-center justify-between gap-3">
                                                <label :for="`edit-infaq-gallery-${item.id}`" class="block text-sm font-semibold text-gray-700 mb-1">Galeri <span class="font-normal text-gray-500">(pilihan)</span></label>
                                                <span class="text-xs font-medium text-gray-600">{{ (item.gallery_image_ids?.length ?? 0) - (editRemovedGalleryIds[item.id]?.length ?? 0) + getEditForm(item).gallery_images.length }} gambar</span>
                                            </div>
                                            <div class="mt-2 rounded-xl border border-dashed border-emerald-300 bg-emerald-50/60 p-4">
                                                <p class="text-sm font-semibold text-gray-800">Tambah gambar galeri</p>
                                                <p class="mt-1 text-xs leading-5 text-gray-600">Pilih beberapa gambar serentak, atau buka semula pilihan untuk tambah lagi. JPG, PNG atau WebP; sehingga 10 gambar baharu setiap simpanan, maksimum 2MB setiap satu.</p>
                                                <input :id="`edit-infaq-gallery-${item.id}`" type="file" accept="image/jpeg,image/png,image/webp" multiple @change="(e) => onEditGalleryChange(e, item)"
                                                    class="mt-3 block w-full text-sm text-gray-700 file:mr-3 file:min-h-10 file:rounded-lg file:border-0 file:bg-white file:px-3 file:font-semibold file:text-emerald-800 file:ring-1 file:ring-emerald-700/30"/>
                                            </div>
                                            <div v-if="item.gallery_urls?.length || editGalleryPreviews[item.id]?.length" class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                                <template v-for="(url, index) in item.gallery_urls" :key="url">
                                                <div v-if="!(editRemovedGalleryIds[item.id] ?? []).includes(item.gallery_image_ids?.[index])" class="relative overflow-hidden rounded-lg border border-gray-200">
                                                    <img :src="url" :alt="`Gambar galeri sedia ada ${index + 1}`" class="aspect-[4/3] w-full rounded-lg border border-gray-200 object-cover" />
                                                    <button type="button" @click="removeSavedGalleryImage(item, index)" :aria-label="`Buang gambar galeri sedia ada ${index + 1}`" class="flex min-h-10 w-full items-center justify-center gap-1 bg-white px-2 text-xs font-semibold text-red-700 hover:bg-red-50"><span aria-hidden="true">×</span> Buang gambar</button>
                                                </div>
                                                </template>
                                                <div v-for="(preview, index) in editGalleryPreviews[item.id] ?? []" :key="preview" class="relative">
                                                    <img :src="preview" :alt="`Pratonton gambar galeri baharu ${index + 1}`" class="aspect-[4/3] w-full rounded-lg border border-emerald-200 object-cover" />
                                                    <button type="button" @click="removeEditGalleryImage(item, index)" :aria-label="`Buang gambar galeri baharu ${index + 1}`" class="mt-1 flex min-h-10 w-full items-center justify-center gap-1 rounded-lg bg-red-50 px-2 text-xs font-semibold text-red-700 hover:bg-red-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700"><span aria-hidden="true">×</span> Buang gambar</button>
                                                </div>
                                            </div>
                                            <p v-if="getEditForm(item).errors.gallery_images || getEditForm(item).errors['gallery_images.0']" class="mt-1 text-xs text-red-500">{{ getEditForm(item).errors.gallery_images || getEditForm(item).errors['gallery_images.0'] }}</p>
                                        </div>
                                        </div>
                                      </div>
                                      <footer class="flex flex-col-reverse gap-2 border-t border-gray-200 bg-gray-50 px-5 py-4 sm:flex-row sm:justify-end sm:px-7">
                                        <button type="button" @click="cancelEdit(item)" class="min-h-11 rounded-xl border border-gray-300 bg-white px-5 text-sm font-semibold text-gray-700 hover:bg-gray-100">Batal</button>
                                        <button type="submit" :disabled="getEditForm(item).processing" class="min-h-11 rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-60">
                                            {{ getEditForm(item).processing ? 'Menyimpan kempen…' : 'Simpan perubahan' }}
                                        </button>
                                      </footer>
                                    </form>
                                </section>
                            </Modal>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <!-- Share Modal -->
        <Modal :show="!!shareItem" @close="closeShare" maxWidth="md">
            <div class="p-6">
                <div class="flex items-center justify-between mb-5">
                    <h3 class="text-lg font-bold text-gray-900">Kongsi Kempen</h3>
                    <button @click="closeShare" class="text-gray-400 hover:text-gray-600">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                
                <div v-if="shareItem" class="text-center">
                    <!-- QR Code -->
                    <div class="mx-auto bg-white p-2 border border-gray-200 rounded-xl inline-block shadow-sm mb-4">
                        <img :src="qrUrl" alt="QR Code" class="w-40 h-40"/>
                    </div>
                    
                    <h4 class="font-bold text-gray-900 mb-1">{{ shareItem.title }}</h4>
                    
                    <!-- Share Link with Copy -->
                    <div class="mt-4 flex items-center justify-between rounded-xl bg-gray-50 border border-gray-200 p-2 mb-3">
                        <span class="truncate text-sm text-gray-600 px-2">{{ sharePreviewUrl }}</span>
                        <button
                            @click="copyShareLink"
                            class="shrink-0 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                            :class="linkCopied ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600 hover:bg-gray-300'"
                        >
                            {{ linkCopied ? 'Disalin!' : 'Salin' }}
                        </button>
                    </div>

                    <!-- Download QR Button -->
                    <button
                        @click="downloadQr"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white transition hover:bg-slate-800 mb-5"
                    >
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        Muat Turun QR
                    </button>
                    
                    <!-- Social Buttons -->
                    <div class="border-t border-gray-100 pt-5">
                        <SocialShareButtons 
                            :title="shareItem.title" 
                            :url="sharePreviewUrl"
                            text="Sumbang untuk kempen ini!" 
                        />
                    </div>
                </div>
            </div>
        </Modal>

    </AppLayout>
</template>
