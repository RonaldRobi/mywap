<script setup>
import { parseDobFromIc } from '@/composables/useDob';
import MalaysianDateInput from '@/Components/MalaysianDateInput.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import axios from 'axios';

const page = usePage();
const parsedDob = page.props.parsedDob || '';
const parsedGender = page.props.parsedGender || '';
const branches = page.props.branches || [];
const currentBranchId = page.props.currentBranchId ?? '';
const educationLevels = page.props.educationLevels || [];
const salutations = page.props.salutations || [];
const states = page.props.states || [];
const districts = page.props.districts || {};

function guessGenderFromIc(ic) {
    if (!ic) return '';
    const digits = ic.replace(/[^0-9]/g, '');
    if (digits.length < 12) return '';
    return parseInt(digits.slice(-1)) % 2 === 1 ? 'lelaki' : 'perempuan';
}

const form = useForm({
    salutation: '',
    education_level: '',
    current_profession: '',
    phone: '',
    branch_id: currentBranchId,
    dob: parsedDob,
    gender: parsedGender,
    marital_status: '',
    address_1: '',
    address_2: '',
    postcode: '',
    district: '',
    city: '',
    state: '',
    emergency_contact_name: '',
    emergency_contact_phone: '',
    topics: '',
});

function withCurrent(options, current) {
    if (!current || options.includes(current)) return options;
    return [...options, current];
}

const salutationOptions = computed(() => withCurrent(salutations, form.salutation));
const educationLevelOptions = computed(() => withCurrent(educationLevels, form.education_level));
const stateOptions = computed(() => withCurrent(states, form.state));
const districtOptions = computed(() => withCurrent(districts[form.state] || [], form.district));

watch(() => form.state, (state) => {
    if (form.district && !(districts[state] || []).includes(form.district)) {
        form.district = '';
    }
});

const postcodeLoading = ref(false);

watch(() => form.postcode, async (val) => {
    if (!val || val.length !== 5) return;
    postcodeLoading.value = true;
    try {
        const res = await axios.get(route('postcode.lookup'), { params: { postcode: val } });
        if (res.data.found) {
            form.city = res.data.city || form.city;
            form.state = res.data.state || form.state;
            const district = res.data.city || '';
            if ((districts[form.state] || []).includes(district)) {
                form.district = district;
            }
        }
    } catch {
    } finally {
        postcodeLoading.value = false;
    }
});

const submit = () => {
    form.post(route('member.complete-profile.store'));
};
</script>

<template>
    <Head title="Lengkapkan Profil" />

    <div class="min-h-screen bg-gradient-to-br from-gray-50 to-gray-100 px-4 py-10">
        <div class="bg-white rounded-3xl p-8 max-w-2xl shadow-2xl mx-auto mt-10">
            <h1 class="text-2xl font-black text-gray-800 text-center">Lengkapkan Profil Anda</h1>
            <p class="mt-2 text-sm text-gray-500 text-center">Sila kemas kini maklumat terkini anda untuk meneruskan</p>

            <form class="mt-8 space-y-5 text-left" @submit.prevent="submit">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Cawangan/Negeri *</label>
                        <select v-model="form.branch_id" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" required>
                            <option value="">Pilih Cawangan/Negeri</option>
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                {{ branch.name }}{{ branch.state && branch.state !== branch.name ? ' — ' + branch.state : '' }}
                            </option>
                        </select>
                        <p class="mt-1 text-xs text-gray-400">Cawangan/Negeri diperlukan untuk pengurusan keahlian.</p>
                        <p v-if="form.errors.branch_id" class="mt-1 text-xs text-red-500">{{ form.errors.branch_id }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Gelaran</label>
                        <select v-model="form.salutation" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0">
                            <option value="">Tiada</option>
                            <option v-for="option in salutationOptions" :key="option" :value="option">{{ option }}</option>
                        </select>
                        <p v-if="form.errors.salutation" class="mt-1 text-xs text-red-500">{{ form.errors.salutation }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Nombor Telefon *</label>
                        <input v-model="form.phone" type="text" inputmode="numeric" maxlength="11" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="0123456789" required>
                        <p v-if="form.errors.phone" class="mt-1 text-xs text-red-500">{{ form.errors.phone }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Tarikh Lahir</label>
                        <MalaysianDateInput id="complete_dob" v-model="form.dob" />
                        <p class="mt-1 text-xs text-gray-400">Auto-fill dari nombor IC</p>
                        <p v-if="form.errors.dob" class="mt-1 text-xs text-red-500">{{ form.errors.dob }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Jantina</label>
                        <select v-model="form.gender" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0">
                            <option value="">Pilih</option>
                            <option value="lelaki">Lelaki</option>
                            <option value="perempuan">Perempuan</option>
                        </select>
                        <p v-if="form.errors.gender" class="mt-1 text-xs text-red-500">{{ form.errors.gender }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Status Perkahwinan</label>
                        <select v-model="form.marital_status" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0">
                            <option value="">Pilih</option>
                            <option value="bujang">Bujang</option>
                            <option value="berkahwin">Berkahwin</option>
                            <option value="bercerai">Bercerai</option>
                            <option value="duda/janda">Duda / Janda</option>
                        </select>
                        <p v-if="form.errors.marital_status" class="mt-1 text-xs text-red-500">{{ form.errors.marital_status }}</p>
                    </div>
                </div>

                <div class="border-t border-gray-100 pt-5">
                    <h3 class="mb-3 text-sm font-bold text-gray-700">Alamat</h3>
                    <div class="space-y-4">
                        <input v-model="form.address_1" type="text" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="Alamat baris 1">
                        <input v-model="form.address_2" type="text" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="Alamat baris 2 (optional)">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Poskod *</label>
                                <input v-model="form.postcode" type="text" inputmode="numeric" maxlength="5" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="56000" required>
                                <p v-if="postcodeLoading" class="mt-1 text-xs text-gray-400">Mencari...</p>
                                <p v-if="form.errors.postcode" class="mt-1 text-xs text-red-500">{{ form.errors.postcode }}</p>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Negeri *</label>
                                <select v-model="form.state" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" required>
                                    <option value="">Pilih negeri</option>
                                    <option v-for="option in stateOptions" :key="option" :value="option">{{ option }}</option>
                                </select>
                                <p v-if="form.errors.state" class="mt-1 text-xs text-red-500">{{ form.errors.state }}</p>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Daerah *</label>
                                <select v-model="form.district" :disabled="!form.state" :required="!!form.state" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0 disabled:bg-gray-100">
                                    <option value="">{{ form.state ? 'Pilih daerah' : 'Pilih negeri dahulu' }}</option>
                                    <option v-for="option in districtOptions" :key="option" :value="option">{{ option }}</option>
                                </select>
                                <p v-if="form.errors.district" class="mt-1 text-xs text-red-500">{{ form.errors.district }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="border-t border-gray-100 pt-5">
                    <h3 class="mb-3 text-sm font-bold text-gray-700">Pendidikan & Pekerjaan</h3>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Pendidikan *</label>
                            <select v-model="form.education_level" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" required>
                                <option value="">Pilih tahap pendidikan</option>
                                <option v-for="option in educationLevelOptions" :key="option" :value="option">{{ option }}</option>
                            </select>
                            <p v-if="form.errors.education_level" class="mt-1 text-xs text-red-500">{{ form.errors.education_level }}</p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Bidang kerjaya *</label>
                            <input v-model="form.current_profession" type="text" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="Guru" required>
                            <p v-if="form.errors.current_profession" class="mt-1 text-xs text-red-500">{{ form.errors.current_profession }}</p>
                        </div>
                    </div>
                    <div class="mt-4">
                        <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Bidang Kepakaran / Topik</label>
                        <textarea v-model="form.topics" rows="2" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="Pengurusan, Kewangan, Pendidikan, IT, ..."></textarea>
                    </div>
                </div>

                <div class="border-t border-gray-100 pt-5">
                    <h3 class="mb-3 text-sm font-bold text-gray-700">Contact Kecemasan</h3>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Nama Waris / Hubungi</label>
                            <input v-model="form.emergency_contact_name" type="text" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="Nama">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">No. Telefon</label>
                            <input v-model="form.emergency_contact_phone" type="text" inputmode="numeric" maxlength="11" class="w-full rounded-2xl border border-gray-200 px-4 py-3 text-sm focus:border-gray-500 focus:ring-0" placeholder="0123456789">
                        </div>
                    </div>
                </div>

                <button type="submit" :disabled="form.processing" class="w-full rounded-2xl bg-gray-900 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-gray-300 transition hover:bg-gray-800 disabled:opacity-60">
                    {{ form.processing ? 'Menyimpan...' : 'Kemas Kini & Teruskan' }}
                </button>
            </form>
        </div>
    </div>
</template>
