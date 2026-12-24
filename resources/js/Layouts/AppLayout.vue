<script setup>
import { ref, computed, reactive, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import MovementBranding from '@/Components/MovementBranding.vue';
import AppSplashScreen from '@/Components/AppSplashScreen.vue';
import ChatBot from '@/Components/ChatBot.vue';
import BackButton from '@/Components/BackButton.vue';
import { locale, t, toggleLocale } from '@/i18n';
import { useCart } from '@/composables/useCart';

const cart = useCart();

// ─── Auth & Theme ────────────────────────────────────────────────────────────

const page = usePage();
const auth = computed(() => page.props.auth);
const user = computed(() => auth.value?.user);
const org  = computed(() => user.value?.organization);
const currentUrl = computed(() => page.url ?? '');

function queryParam(key) {
    const query = currentUrl.value.includes('?')
        ? currentUrl.value.split('?')[1]
        : '';

    return new URLSearchParams(query).get(key);
}

/**
 * Dynamic theming: each NGO slug maps to a set of Tailwind utility classes.
 * The sidebar active highlight, badge colour, and bottom-nav indicator all
 * respect the currently authenticated user's organisation.
 */
const themeMap = {
    management: {
        accent:     'bg-[#071525]',
        accentText: 'text-[#071525]',
        accentBg:   'bg-[#F4F6F1]',
        badge:      'bg-[#E4EBE5] text-[#071525]',
        dot:        'bg-[#071525]',
        ring:       'ring-[#123D2A]',
    },
    pkpim: {
        accent:     'bg-[#6FBF8A]',
        accentText: 'text-[#2F6B32]',
        accentBg:   'bg-[#EDF5EE]',
        badge:      'bg-[#DCECDF] text-[#123D2A]',
        dot:        'bg-[#6FBF8A]',
        ring:       'ring-[#6FBF8A]',
    },
    abim: {
        accent:     'bg-[#2F6B32]',
        accentText: 'text-[#2F6B32]',
        accentBg:   'bg-[#EDF5EE]',
        badge:      'bg-[#DCECDF] text-[#123D2A]',
        dot:        'bg-[#2F6B32]',
        ring:       'ring-[#2F6B32]',
    },
    wadah: {
        accent:     'bg-[#123D2A]',
        accentText: 'text-[#123D2A]',
        accentBg:   'bg-[#E4EBE5]',
        badge:      'bg-[#D5E3D8] text-[#071525]',
        dot:        'bg-[#123D2A]',
        ring:       'ring-[#123D2A]',
    },
};

const theme = computed(() =>
    themeMap[org.value?.slug] ?? themeMap['abim']
);

const colorHoverMap = {
    'text-[#071525]': 'hover:bg-[#E4EBE5]',
    'text-[#123D2A]': 'hover:bg-[#E4EBE5]',
    'text-[#2F6B32]': 'hover:bg-[#EDF5EE]',
    'text-[#6FBF8A]': 'hover:bg-[#E4EBE5]',
};

const props = defineProps({
    hideMobileBell: { type: Boolean, default: false },
    hideMobileHeader: { type: Boolean, default: false },
    backRoute: { type: String, default: null },
    backLabel: { type: String, default: 'Kembali' },
});

// ─── State ───────────────────────────────────────────────────────────────────

const sidebarOpen      = ref(true);
const profileMenuOpen  = ref(false);
const notifMenuOpen    = ref(false);
const mobileMenuOpen   = ref(false);
const selectedNotification = ref(null);
const notificationModalOpen = ref(false);

function onWindowKeydown(event) {
    if (event.key === 'Escape') {
        notificationModalOpen.value = false;
        notifMenuOpen.value = false;
    }
}

let drawerHandler;
let notificationPoller;
onMounted(() => {
    drawerHandler = () => { mobileMenuOpen.value = true; };
    window.addEventListener('open-mobile-drawer', drawerHandler);
    window.addEventListener('keydown', onWindowKeydown);
    if (user.value) {
        notificationPoller = window.setInterval(() => {
            router.reload({
                only: ['notifications', 'order_badge_count'],
                preserveScroll: true,
                preserveState: true,
            });
        }, 30000);
    }
});
onUnmounted(() => {
    if (drawerHandler) window.removeEventListener('open-mobile-drawer', drawerHandler);
    window.removeEventListener('keydown', onWindowKeydown);
    if (notificationPoller) window.clearInterval(notificationPoller);
});
const navContainer   = ref(null);
function scrollToActive() {
    nextTick(() => {
        const dot = navContainer.value?.querySelector('.rounded-r-full');
        const el  = dot?.closest('a') ?? dot?.closest('button');
        el?.scrollIntoView?.({ block: 'nearest' });
    });
}
onMounted(scrollToActive);
watch(() => page.url, scrollToActive);

const groupOpenState   = reactive({
    ecommerce: true,
    facilities: true,
    adminFacilities: true,
});

// ─── Role helpers ───────────────────────────────────────────────────────────

const roles = computed(() => user.value?.roles ?? []);
const isSuperadmin = computed(() => roles.value.includes('Superadmin'));
const isAdmin      = computed(() => roles.value.includes('Admin') || roles.value.includes('org-admin'));
const isBranchAdmin = computed(() => roles.value.includes('Admin Cawangan'));
const isMember     = computed(() => roles.value.includes('Member'));
const isAdminPanel = computed(() => isSuperadmin.value || isAdmin.value || isBranchAdmin.value);
const notifications = computed(() => page.props.notifications ?? { unread_count: 0, recent: [] });
const orderBadgeCount = computed(() => page.props.order_badge_count ?? 0);

function openNotifications() {
    notifMenuOpen.value = !notifMenuOpen.value;
}

function openNotification(item) {
    notifMenuOpen.value = false;
    selectedNotification.value = item;
    notificationModalOpen.value = true;

    if (!item.is_read) {
        router.post(route('notifications.read', item.id), {}, {
            preserveScroll: true,
            preserveState: true,
        });
    }
}

function closeNotification() {
    notificationModalOpen.value = false;
    selectedNotification.value = null;
}

function markAllNotificationsRead() {
    if (!notifications.value.unread_count) return;

    router.post(route('notifications.read-all'), {}, {
        preserveScroll: true,
        preserveState: true,
    });
}

function isExternalUrl(url) {
    if (!url) return false;

    try {
        return new URL(url, window.location.origin).origin !== window.location.origin;
    } catch {
        return false;
    }
}

// ─── Navigation ──────────────────────────────────────────────────────────────

const ecommerceChildren = computed(() => {
    if (isAdmin.value || isSuperadmin.value) {
        return [
            {
                label: 'Produk',
                href: route('products.index'),
                active: route().current('products.*'),
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 12h18M3 17h18"/></svg>`,
            },
            {
                label: 'Kategori',
                href: route('categories.index'),
                active: route().current('categories.*'),
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>`,
            },
            {
                label: 'Pesanan',
                href: route('orders.index'),
                active: route().current('orders.*'),
                badge: orderBadgeCount.value,
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>`,
            },
        ];
    }

    if (isBranchAdmin.value && ! isAdmin.value && ! isSuperadmin.value) {
        return [
            {
                label: 'Produk',
                href: route('products.index'),
                active: route().current('products.*'),
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 12h18M3 17h18"/></svg>`,
            },
            {
                label: 'Pesanan',
                href: route('orders.index'),
                active: route().current('orders.*'),
                badge: orderBadgeCount.value,
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>`,
            },
        ];
    }

    if (isMember.value) {
        return [
            {
                label: 'Produk',
                href: route('products.index'),
                active: route().current('products.*'),
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 12h18M3 17h18"/></svg>`,
            },
            {
                label: 'Pesanan Saya',
                href: route('orders.index'),
                active: route().current('orders.*'),
                colorClass: 'text-[#2F6B32]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>`,
            },
        ];
    }

    return [];
});

const ecommerceActive = computed(() => ecommerceChildren.value.some((c) => c.active));
const memberFacilityChildren = computed(() => {
    // Admin/superadmin dilarang menempah ruang — menu tempahan hanya untuk
    // ahli & tetamu. Tetamu hanya nampak "Tempah", ahli juga nampak sejarah.
    if (isAdmin.value || isSuperadmin.value) {
        return [];
    }

    const children = [
        {
            label: 'Tempah Perkhidmatan/Fasiliti',
            href: route('member.facilities.index'),
            active: route().current('member.facilities.*') && queryParam('view') !== 'history',
            colorClass: 'text-[#123D2A]',
            icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M5 7v13h14V7M9 7V4h6v3M9 13h6"/></svg>`,
        },
    ];

    if (isMember.value) {
        children.push({
            label: 'Sejarah Tempahan',
            href: route('member.facilities.index', { view: 'history' }),
            active: route().current('member.facilities.index') && queryParam('view') === 'history',
            colorClass: 'text-[#123D2A]',
            icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l2.5 2.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
        });
    }

    return children;
});
const facilitiesActive = computed(() => memberFacilityChildren.value.some((c) => c.active));
const adminFacilityChildren = computed(() => {
    if (isAdmin.value || isSuperadmin.value || isBranchAdmin.value) {
        return [
            {
                label: 'Urus Perkhidmatan/Fasiliti',
                href: route('admin.facilities.manage'),
                active: route().current('admin.facilities.*'),
                colorClass: 'text-[#071525]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M5 7v13h14V7M9 7V4h6v3M9 13h6"/></svg>`,
            },
            {
                label: 'Senarai Tempahan',
                href: route('admin.facility-bookings.index'),
                active: route().current('admin.facility-bookings.*'),
                colorClass: 'text-[#071525]',
                icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>`,
            },
        ];
    }

    return [];
});
const adminFacilitiesActive = computed(() => adminFacilityChildren.value.some((c) => c.active));

function toggleGroup(groupKey) {
    if (!groupKey) return;
    groupOpenState[groupKey] = !groupOpenState[groupKey];
}

function isGroupOpen(groupKey) {
    if (!groupKey) return false;
    return !!groupOpenState[groupKey];
}

const navItems = computed(() => {
    const items = [
    // ═══════════════════════════════════
    //  PAPAN PEMUKA
    // ═══════════════════════════════════
    {
        label:  'Papan Pemuka',
        href:   route('dashboard'),
        active: route().current('dashboard') || route().current('admin.dashboard') || route().current('member.dashboard'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                </svg>`,
    },

    // ═══════════════════════════════════
    //  KANDUNGAN
    // ═══════════════════════════════════
    { type: 'section', label: 'Kandungan' },
    ...(org.value?.id ? [{
        label:  'Info Organisasi',
        href:   route('org.info'),
        active: route().current('org.info') || route().current('org.chart.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 17h18M7 7v10m10-10v10M8 17l8-10"/>
                </svg>`,
    }] : []),
    {
        label:  'Program & Acara',
        href:   (isAdmin.value || isSuperadmin.value || isBranchAdmin.value) ? route('admin.events.index') : route('events.index'),
        active: route().current('admin.events.*') || route().current('events.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>`,
    },
    ...(isMember.value ? [{
        label:  'Pendaftaran Saya',
        href:   route('member.registrations'),
        active: route().current('member.registrations'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>`,
    }] : []),
    ...(isAdmin.value || isSuperadmin.value || isBranchAdmin.value ? [{
        label:  'Peserta & Kehadiran',
        href:   route('admin.attendance'),
        active: route().current('admin.attendance*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                </svg>`,
    }] : []),
    {
        label:  'Info Terkini',
        href:   isAdmin.value || isSuperadmin.value ? route('admin.news.manage') : route('news.index'),
        active: route().current('news.*') || route().current('admin.news.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 21H9a2 2 0 01-2-2V5a2 2 0 012-2h10a2 2 0 012 2v14a2 2 0 01-2 2zM7 7H5a2 2 0 00-2 2v10a2 2 0 002 2h2M12 7h5M12 11h5M12 15h5"/>
                </svg>`,
    },
    {
        label:  'Undian',
        href:   isAdmin.value || isSuperadmin.value ? route('admin.polls.index') : route('member.polls.index'),
        active: route().current('*polls.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>`,
    },
    {
        label:  'Artikel',
        href:   isAdmin.value || isSuperadmin.value || isBranchAdmin.value ? route('admin.articles.index') : route('articles.index'),
        active: route().current('articles.*') || route().current('admin.articles.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9.5L18.5 7H20a2 2 0 012 2v10a2 2 0 01-2 2z"/>
                 </svg>`,
    },
    ...(isSuperadmin.value ? [{
        label:  'Kenyataan Media',
        href:   route('admin.media-statements.index'),
        active: route().current('admin.media-statements.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M6 4h12a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V6a2 2 0 012-2zm3 5h6m-6 4h6m-6 4h3"/>
                </svg>`,
    }] : []),
    ...(isSuperadmin.value || isMember.value ? [{
        label:  'Video',
        href:   isAdmin.value || isSuperadmin.value || isBranchAdmin.value ? route('admin.videos.manage') : route('member.videos.index'),
        active: route().current('admin.videos.*') || route().current('member.videos.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                </svg>`,
    }]: []),
    ...(isSuperadmin.value || isMember.value ? [{
        label:  'Usrah',
        href:   isMember.value ? route('member.usrah') : route('admin.usrah.index'),
        active: route().current('member.usrah') || route().current('admin.usrah.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-5.747-8.62h11.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/>
                </svg>`,
    }]: []),
    ...(isAdmin.value || isSuperadmin.value ? [{
        label:  'Borang',
        href:   route('admin.forms.index'),
        active: route().current('admin.forms.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  PENGURUSAN AHLI  (Admin/Superadmin)
    // ═══════════════════════════════════
    ...(isAdmin.value || isSuperadmin.value ? [{ type: 'section', label: 'Pengurusan Ahli' }] : []),
    ...(isAdmin.value || isSuperadmin.value ? [{
        label:  'Ahli',
        href:   route('admin.hub.manage'),
        active: route().current('admin.hub.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>`,
    }, {
        label:  'Surat Keahlian',
        href:   route('admin.member-letters.index'),
        active: route().current('admin.member-letters.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>`,
    }, {
        label:  'Pengurusan Admin',
        href:   route('admin.admins.index'),
        active: route().current('admin.admins.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>`,
    }, {
        label:  'Cawangan/Negeri',
        href:   route('branches.index'),
        active: route().current('branches.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>`,
    }, {
        label:  'Jawatan',
        href:   route('positions.index'),
        active: route().current('positions.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>`,
    }, {
        label:  'Tukar Cawangan/Negeri',
        href:   route('branch-change-requests.index'),
        active: route().current('branch-change-requests.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>`,
    }] : []),
    ...(isAdmin.value && !isSuperadmin.value ? [{
        label:  'Pustaka',
        href:   route('admin.library.manage'),
        active: route().current('admin.library.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-6.747-9.62h13.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/></svg>`,
    }] : []),
    ...(isBranchAdmin.value && !isAdmin.value && !isSuperadmin.value ? [{ type: 'section', label: 'Pengurusan Cawangan/Negeri' }] : []),
    ...(isBranchAdmin.value && !isAdmin.value && !isSuperadmin.value ? [{
        label:  'Ahli Cawangan/Negeri',
        href:   route('admin.hub.manage'),
        active: route().current('admin.hub.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>`,
    }, {
        label:  'Surat Keahlian',
        href:   route('admin.member-letters.index'),
        active: route().current('admin.member-letters.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>`,
    }, {
        label:  'Pergerakan Ahli',
        href:   route('admin.member-movements.index'),
        active: route().current('admin.member-movements.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h11m0 0l-3-3m3 3l-3 3M17 17H6m0 0l3 3m-3-3l3-3"/></svg>`,
    }, {
        label:  'Pustaka',
        href:   route('admin.library.manage'),
        active: route().current('admin.library.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-6.747-9.62h13.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/></svg>`,
    }, {
        label:  'Infaq & Penderma',
        href:   route('superadmin.infaq.index'),
        active: route().current('superadmin.infaq.*') || route().current('admin.donors.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8V7m0 1v8m0 0v1"/></svg>`,
    }, {
        label:  'Laporan Cawangan/Negeri',
        href:   route('admin.branch-report.index'),
        active: route().current('admin.branch-report.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>`,
    }, {
        label:  'Hebahan Cawangan/Negeri',
        href:   route('admin.broadcasts.index'),
        active: route().current('admin.broadcasts.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  LAPORAN
    // ═══════════════════════════════════
    ...(isAdmin.value || isSuperadmin.value || isBranchAdmin.value ? [{ type: 'section', label: 'Laporan' }] : []),
    ...(isAdmin.value || isSuperadmin.value || isBranchAdmin.value ? [{
        label:  'Laporan Program',
        href:   route('admin.program-report.index'),
        active: route().current('admin.program-report.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>`,
    }] : []),
    ...(isBranchAdmin.value && !isAdmin.value && !isSuperadmin.value ? [{
        label:  'Laporan Cawangan/Negeri',
        href:   route('admin.branch-report.index'),
        active: route().current('admin.branch-report.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  KEWANGAN
    // ═══════════════════════════════════
    ...((isAdmin.value || isSuperadmin.value || isMember.value) ? [{ type: 'section', label: 'Kewangan' }] : []),
    ...(isAdmin.value || isSuperadmin.value ? [{
        label:  'Ringkasan Kewangan',
        href:   route('admin.finance.index'),
        active: route().current('admin.finance.*'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
    }] : []),
    ...(isSuperadmin.value || isMember.value ? [{
        label:  'Yuran & Bayaran',
        href:   isSuperadmin.value
                    ? route('superadmin.fees.index')
                    : isAdmin.value
                        ? route('admin.transactions')
                        : route('member.financial.overview'),
        active: route().current('superadmin.fees.*')
             || route().current('superadmin.transactions')
             || route().current('admin.transactions')
             || route().current('member.financial.overview'),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                </svg>`,
    }]: []),
    ...(isSuperadmin.value || isAdmin.value || isMember.value ? [{
        label:  'Infaq',
        href:   (isSuperadmin.value || isAdmin.value) ? route('superadmin.infaq.index') : route('infaq.index'),
        active: (isSuperadmin.value || isAdmin.value)
            ? route().current('superadmin.infaq.*')
            : (route().current('infaq.index') || route().current('infaq.show') || route().current('infaq.donate*') || route().current('infaq.success')),
        colorClass: 'text-[#2F6B32]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 1.12-3 2.5S10.343 13 12 13s3 1.12 3 2.5S13.657 18 12 18m0-10v10m0-10c1.11 0 2.08.402 2.599 1M12 8c-1.11 0-2.08.402-2.599 1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>`,
    }] : []),
    ...(isAdmin.value || isSuperadmin.value ? [{
        label:  'Penderma',
        href:   route('admin.donors.index'),
        active: route().current('admin.donors.*'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  MYWAP MALL  (group)
    // ═══════════════════════════════════
    ...(ecommerceChildren.value.length ? [{
        type: 'group',
        label: 'MyWAP Mall',
        groupKey: 'ecommerce',
        active: ecommerceActive.value,
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13l-1.5 7H19M7 13l-2-8m5 15a1 1 0 100-2 1 1 0 000 2zm10 0a1 1 0 100-2 1 1 0 000 2z"/></svg>`,
        children: ecommerceChildren.value,
    }] : []),

    // ═══════════════════════════════════
    //  KANDUNGAN & KOMUNIKASI  (Admin/Superadmin)
    // ═══════════════════════════════════
    ...(isAdmin.value || isSuperadmin.value || isBranchAdmin.value ? [{ type: 'section', label: 'Kandungan & Komunikasi' }] : []),
    ...(isAdmin.value || isSuperadmin.value ? [{
        label:  'Popup',
        href:   route('admin.popups.index'),
        active: route().current('admin.popups.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 9l5-5 5 5m-5-5v12"/>
                </svg>`,
    }, {
        label:  'Direktori',
        href:   route('directory.index'),
        active: route().current('directory.index'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M12 12a4 4 0 100-8 4 4 0 000 8zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>`,
    }, {
        label: 'Push Notification',
        href: route('admin.broadcasts.index', { tab: 'broadcast' }),
        active: route().current('admin.broadcasts.*') && (page.url.includes('tab=broadcast') || !page.url.includes('tab=')),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                </svg>`,
    }, {
        label: 'Pengumuman',
        href: route('admin.broadcasts.index', { tab: 'announcement' }),
        active: route().current('admin.broadcasts.*') && page.url.includes('tab=announcement'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M11 5h2m-6 4h10M6 13h12M8 17h8"/>
                </svg>`,
    }, {
        label: 'Pendukung',
        href: route('admin.supporters.index'),
        active: route().current('admin.supporters.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/>
                </svg>`,
    }] : []),
    ...(isBranchAdmin.value && !isAdmin.value && !isSuperadmin.value ? [{
        label: 'Pendukung',
        href: route('admin.supporters.index'),
        active: route().current('admin.supporters.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z"/></svg>`,
    }] : []),
    ...(isSuperadmin.value ? [{
        label:  'Urus Pustaka',
        href:   route('admin.library.manage'),
        active: route().current('admin.library.manage'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-6.747-9.62h13.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/>
                </svg>`,
    }, {
        label:  'Urus Banner',
        href:   route('superadmin.banners.index'),
        active: route().current('superadmin.banners.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 17h18M7 3v18m10-18v18"/>
                </svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  KEMUDAHAN  (group)
    // ═══════════════════════════════════
    ...(adminFacilityChildren.value.length ? [{
        type: 'group',
        label: 'Perkhidmatan/Fasiliti',
        groupKey: 'adminFacilities',
        active: adminFacilitiesActive.value,
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M5 7v13h14V7M9 7V4h6v3M9 13h6"/></svg>`,
        children: adminFacilityChildren.value,
    }] : []),
    ...(memberFacilityChildren.value.length ? [{
        type: 'group',
        label: 'Perkhidmatan/Fasiliti',
        groupKey: 'facilities',
        active: facilitiesActive.value,
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M5 7v13h14V7M9 7V4h6v3M9 13h6"/></svg>`,
        children: memberFacilityChildren.value,
    }] : []),

    // ═══════════════════════════════════
    //  SISTEM  (Superadmin only)
    // ═══════════════════════════════════
    ...(isSuperadmin.value ? [{ type: 'section', label: 'Sistem' }] : []),
    ...(isSuperadmin.value ? [{
        label:  'Audit Log',
        href:   route('superadmin.audit-log.index'),
        active: route().current('superadmin.audit-log.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>`,
    }, {
        label:  'Organisasi',
        href:   route('superadmin.organizations.index'),
        active: route().current('superadmin.organizations.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 17h18M7 7v10m10-10v10M8 17l8-10"/>
                </svg>`,
    }, {
        label:  'Onboarding Aplikasi',
        href:   route('superadmin.onboarding.index'),
        active: route().current('superadmin.onboarding.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-5.747-8.62h11.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/></svg>`,
    }, {
        label:  'Tetapan Aplikasi',
        href:   route('superadmin.app-settings.index'),
        active: route().current('superadmin.app-settings.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M4 4h16a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1V5a1 1 0 011-1zm0 10h16a1 1 0 011 1v4a1 1 0 01-1 1H4a1 1 0 01-1-1v-4a1 1 0 011-1zM9 8v8m-2-8v8"/>
                </svg>`,
    }, {
        label:  'Tetapan myWAP',
        href:   route('superadmin.settings.index'),
        active: route().current('superadmin.settings.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317a1.724 1.724 0 013.35 0 1.724 1.724 0 002.573 1.066 1.724 1.724 0 012.36 2.36 1.724 1.724 0 001.065 2.572 1.724 1.724 0 010 3.35 1.724 1.724 0 00-1.066 2.573 1.724 1.724 0 01-2.36 2.36 1.724 1.724 0 00-2.572 1.065 1.724 1.724 0 01-3.35 0 1.724 1.724 0 00-2.573-1.066 1.724 1.724 0 01-2.36-2.36 1.724 1.724 0 00-1.065-2.572 1.724 1.724 0 010-3.35 1.724 1.724 0 001.066-2.573 1.724 1.724 0 012.36-2.36 1.724 1.724 0 002.572-1.065z"/>
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>`,
    }, {
        label:  'Template Emel',
        href:   route('admin.email-templates.index'),
        active: route().current('admin.email-templates.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>`,
    }, {
        label:  'Pangkalan Ilmu',
        href:   route('admin.knowledge-base.index'),
        active: route().current('admin.knowledge-base.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"/>
                </svg>`,
    }, {
        label:  'Manual Pengguna',
        href:   route('admin.manuals.index'),
        active: route().current('admin.manuals.*'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-5.747-8.62h11.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/>
                </svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  SUMBER & KEAHLIAN  (Member only)
    // ═══════════════════════════════════
    ...(isMember.value && !isAdminPanel.value ? [{ type: 'section', label: 'Sumber & Keahlian' }] : []),
    ...(isMember.value && !isAdminPanel.value ? [{
        label: 'Pustaka',
        href: route('member.library'),
        active: route().current('member.library'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v11.494m-6.747-9.62h13.494M4.5 19.5h15a2 2 0 002-2v-11a2 2 0 00-2-2h-15a2 2 0 00-2 2v11a2 2 0 002 2z"/></svg>`,
    }, {
        label: 'Pengumuman',
        href: route('member.announcements'),
        active: route().current('member.announcements') || route().current('member.hub'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5h2m-6 4h10M6 13h12M8 17h8"/></svg>`,
    }, {
        label: 'Kad Ahli',
        href: route('member.card'),
        active: route().current('member.card'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8h18M7 15h1m3 0h2m-9 5h16a2 2 0 002-2V6a2 2 0 00-2-2H4a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>`,
    }, {
        label: 'Jemput Ahli',
        href: route('member.referral'),
        active: route().current('member.referral'),
        colorClass: 'text-[#123D2A]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>`,
    }] : []),

    // ═══════════════════════════════════
    //  AKAUN
    // ═══════════════════════════════════
    { type: 'section', label: 'Akaun' },
    {
        label:  'Profil',
        href:   route('profile.edit'),
        active: route().current('profile.edit'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>`,
    },
    {
        label:  'Perjalanan',
        href:   route('profile.show'),
        active: route().current('profile.show'),
        colorClass: 'text-[#071525]',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>`,
    },
    ];

    if (isBranchAdmin.value && !isMember.value && !isAdmin.value && !isSuperadmin.value) {
        const blocked = new Set([
            'Info Organisasi', 'Info Terkini', 'Undian',
            'Pustaka', 'Kad Ahli', 'Jemput Ahli', 'Pengumuman',
        ]);

        const filtered = items.filter((item) => item.type === 'section' || !blocked.has(item.label));

        return filtered.filter((item, index) => {
            if (item.type !== 'section') return true;

            const next = filtered[index + 1];

            return next && next.type !== 'section';
        });
    }

    return items;
});

// Auto-open grouped menus when inside them
if (ecommerceActive.value) {
    groupOpenState.ecommerce = true;
}
if (adminFacilitiesActive.value) {
    groupOpenState.adminFacilities = true;
}
if (facilitiesActive.value) {
    groupOpenState.facilities = true;
}

// Bottom nav items (mobile) — keep concise: 4 items max
const bottomNavItems = computed(() => {
    const find = (label) => navItems.value.find(i => i.type !== 'section' && i.label === label);
    return [
        { label: 'Utama',     href: route('dashboard'),     active: route().current('dashboard') || route().current('admin.dashboard') || route().current('member.dashboard'),   icon: find('Papan Pemuka')?.icon },
        { label: 'Program',  href: route('events.index'),  active: route().current('events.*'),    icon: find('Program')?.icon },
        ...(isMember.value ? [{ label: 'Pustaka', href: route('member.library'), active: route().current('member.library'), icon: find('Pustaka')?.icon }] : []),
        { label: isMember.value ? 'Kad' : 'Profil',  href: isMember.value ? route('member.card') : route('profile.edit'),  active: isMember.value ? route().current('member.card') : route().current('profile.edit'), icon: isMember.value ? find('Kad Ahli')?.icon : find('Profil')?.icon },
    ];
});
</script>

<template>
    <div class="min-h-screen bg-[#F4F6F1] flex flex-col">

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!--  DESKTOP SIDEBAR  (hidden on mobile)                             -->
        <!-- ══════════════════════════════════════════════════════════════════ -->
        <aside
            :class="[
                'hidden md:flex flex-col fixed inset-y-0 left-0 z-40 transition-all duration-300',
                sidebarOpen ? 'w-64' : 'w-16',
                'bg-white border-r border-[#DDE5DF] shadow-sm'
            ]"
        >
            <!-- Logo / Brand -->
            <div class="flex justify-center px-3 pt-4 pb-3 border-b border-gray-100 shrink-0">
                <MovementBranding v-if="sidebarOpen" stacked />
                <MovementBranding v-else compact :mini="true" />
            </div>

            <!-- Organisation badge -->
            <div v-if="sidebarOpen && org" class="mx-3 mt-3 mb-1">
                <span :class="['inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full', theme.badge]">
                    <span :class="['w-1.5 h-1.5 rounded-full', theme.dot]"></span>
                    {{ org.name }}
                </span>
            </div>

            <!-- Nav Links -->
            <nav ref="navContainer" class="flex-1 overflow-y-auto py-3 px-2 space-y-0.5">
                <template v-for="item in navItems" :key="`${item.type}-${item.label}`">
                    <div v-if="item.type === 'section'" class="px-3 pt-5 pb-1.5 mt-1.5 border-t border-gray-100/60">
                        <span class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-widest text-gray-400/70">
                            <span class="w-1 h-1 rounded-full" :class="theme.accent"></span>
                            {{ t(item.label) }}
                        </span>
                    </div>
                    <template v-else-if="item.type === 'group'">
                        <button
                            type="button"
                            @click="toggleGroup(item.groupKey)"
                            :class="[
                            'relative w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors duration-150 text-left',
                                item.active
                                    ? [theme.accentBg, theme.accentText, 'font-semibold']
                                    : ['text-gray-500 hover:text-gray-800', colorHoverMap[item.colorClass] ?? 'hover:bg-gray-50']
                        ]"
                        >
                            <span
                                v-if="item.active"
                                :class="['absolute left-0 w-1 h-6 rounded-r-full', theme.accent]"
                            ></span>
                            <span class="shrink-0" :class="item.colorClass ?? 'text-gray-400'" v-html="item.icon" />
                            <transition name="fade">
                                <span v-if="sidebarOpen" class="truncate">{{ t(item.label) }}</span>
                            </transition>
                            <span class="ms-auto shrink-0 text-gray-400" v-if="sidebarOpen">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform duration-200" :class="isGroupOpen(item.groupKey) ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </span>
                        </button>

                        <div v-if="isGroupOpen(item.groupKey) && sidebarOpen" class="ml-5 space-y-0.5">
                            <Link
                                v-for="child in item.children"
                                :key="`${item.label}-${child.label}`"
                                :href="child.href"
                                :class="[
                                    'relative flex items-center gap-3 px-3 py-2 rounded-xl text-sm font-medium transition-colors duration-150',
                                    child.active
                                        ? [theme.accentBg, theme.accentText, 'font-semibold']
                                        : ['text-gray-500 hover:text-gray-800', colorHoverMap[child.colorClass] ?? 'hover:bg-gray-50']
                                ]"
                            >
                                <span
                                    v-if="child.active"
                                    :class="['absolute left-0 w-1 h-5 rounded-r-full', theme.accent]"
                                ></span>
                                <span class="shrink-0" :class="child.colorClass ?? 'text-gray-400'" v-html="child.icon" />
                                <span class="truncate">{{ t(child.label) }}</span>
                                <span v-if="child.badge > 0" class="ms-auto inline-flex min-w-5 items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">
                                    {{ child.badge > 99 ? '99+' : child.badge }}
                                </span>
                            </Link>
                        </div>
                    </template>

                    <Link
                        v-else
                        :href="item.href"
                        :class="[
                            'relative flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors duration-150',
                            item.active
                                ? [theme.accentBg, theme.accentText, 'font-semibold']
                                : ['text-gray-500 hover:text-gray-800', colorHoverMap[item.colorClass] ?? 'hover:bg-gray-50']
                        ]"
                    >
                        <span
                            v-if="item.active"
                            :class="['absolute left-0 w-1 h-6 rounded-r-full', theme.accent]"
                        ></span>
                        <span class="shrink-0" :class="item.colorClass ?? 'text-gray-400'" v-html="item.icon" />
                        <transition name="fade">
                            <span v-if="sidebarOpen" class="truncate">{{ t(item.label) }}</span>
                        </transition>
                    </Link>
                </template>
            </nav>

            <!-- Sidebar Toggle -->
            <div class="border-t border-gray-100 p-3">
                <button
                    @click="sidebarOpen = !sidebarOpen"
                    class="w-full flex items-center justify-center p-2 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-50 transition-colors"
                    :title="sidebarOpen ? t('Gulung sidebar') : t('Kembangkan sidebar')"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 transition-transform duration-300" :class="sidebarOpen ? '' : 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/>
                    </svg>
                </button>
            </div>
        </aside>

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!--  MAIN CONTENT AREA  (offset by sidebar on desktop)               -->
        <!-- ══════════════════════════════════════════════════════════════════ -->
        <div
            :class="[
                'flex flex-col flex-1 transition-all duration-300',
                'md:pl-64', // always reserve full sidebar width for layout simplicity
            ]"
        >
            <!-- ─── TOP HEADER (glassmorphism) ─────────────────────────────── -->
            <header :class="[hideMobileHeader ? 'hidden md:block' : '', 'sticky top-0 z-30 backdrop-blur-md bg-white/90 border-b border-[#DDE5DF] shadow-sm']">
                <div class="flex items-center justify-between h-16 px-4 md:px-6">

                    <!-- Left: back button + hamburger (mobile) + page title -->
                    <div class="flex items-center gap-3 min-w-0">
                        <!-- Back button -->
                        <slot name="back">
                            <BackButton v-if="backRoute" :href="backRoute" :label="backLabel" />
                        </slot>
                        <!-- Hamburger button — mobile only -->
                        <button
                            @click="mobileMenuOpen = true"
                            class="md:hidden p-2 rounded-xl text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition-colors shrink-0"
                            aria-label="Open navigation menu"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                            </svg>
                        </button>
                        <MovementBranding compact :mini="true" class="shrink-0 md:hidden" />
                        <h1 class="text-base font-semibold text-gray-800 truncate">
                            <slot name="header">{{ t('Papan Pemuka') }}</slot>
                        </h1>
                    </div>

                    <div class="flex items-center gap-2 md:gap-3">

                        <!-- Language Toggle -->

                        <!-- Cart Icon (MyWAP Mall) -->
                        <a
                            :href="route('mall.cart')"
                            class="relative p-2 rounded-xl text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition-colors"
                            title="Bakul Beli-belah"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13l-1.5 7H19M7 13l-2-8m5 15a1 1 0 100-2 1 1 0 000 2zm10 0a1 1 0 100-2 1 1 0 000 2z"/>
                            </svg>
                            <span
                                v-if="cart.count > 0"
                                class="absolute -top-0.5 -right-0.5 flex items-center justify-center h-4 min-w-[16px] px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold leading-none"
                            >{{ cart.count }}</span>
                        </a>
                        <!-- Language Toggle -->
                        <button
                            @click="toggleLocale"
                            class="relative p-2 rounded-xl text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition-colors"
                            :title="locale === 'ms' ? 'English' : 'Bahasa Melayu'"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span class="absolute -bottom-0.5 left-1/2 -translate-x-1/2 rounded-sm bg-[#2F6B32] px-1 text-[8px] font-black leading-none text-white">
                                {{ locale === 'ms' ? 'BM' : 'EN' }}
                            </span>
                        </button>

                        <!-- Notification Bell -->
                        <div :class="hideMobileBell ? 'hidden md:block' : ''" class="relative">
                            <button @click="openNotifications" class="relative p-2 rounded-xl text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                                </svg>
                                <span
                                    v-if="notifications.unread_count > 0"
                                    class="absolute top-1.5 right-1.5 h-2.5 w-2.5 rounded-full bg-red-500"
                                ></span>
                            </button>

                            <transition
                                enter-active-class="transition ease-out duration-100"
                                enter-from-class="opacity-0 scale-95"
                                enter-to-class="opacity-100 scale-100"
                                leave-active-class="transition ease-in duration-75"
                                leave-from-class="opacity-100 scale-100"
                                leave-to-class="opacity-0 scale-95"
                            >
                                <div
                                    v-if="notifMenuOpen"
                                    v-click-outside="() => notifMenuOpen = false"
                                    class="absolute right-0 mt-2 w-80 rounded-2xl border border-white/60 backdrop-blur-md bg-white/90 shadow-lg z-50 overflow-hidden"
                                >
                                    <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between gap-2">
                                        <p class="text-sm font-bold text-gray-800">{{ t('Notifikasi') }}</p>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs text-gray-500">{{ notifications.unread_count }} {{ t('belum dibaca') }}</span>
                                            <button
                                                v-if="notifications.unread_count > 0"
                                                type="button"
                                                @click="markAllNotificationsRead"
                                                class="text-[11px] font-bold text-[#2F6B32] hover:underline underline-offset-2"
                                            >
                                                {{ t('Tanda semua') }}
                                            </button>
                                        </div>
                                    </div>
                                    <div class="max-h-80 overflow-y-auto">
                                        <button
                                            v-for="item in notifications.recent"
                                            :key="item.id"
                                            type="button"
                                            @click="openNotification(item)"
                                            class="block w-full border-b border-gray-50 px-4 py-3 text-left transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#2F6B32]"
                                            :class="item.is_read ? 'bg-white' : 'bg-[#EDF5EE]'"
                                        >
                                            <span class="flex items-start gap-2">
                                                <span v-if="!item.is_read" class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#2F6B32]"></span>
                                                <span class="min-w-0">
                                                    <span class="block text-sm font-semibold text-gray-800">{{ item.title }}</span>
                                                    <span class="mt-1 block text-xs text-gray-600 line-clamp-2">{{ item.content }}</span>
                                                    <span class="mt-1 block text-[11px] text-gray-400">{{ item.created_at }}</span>
                                                </span>
                                            </span>
                                        </button>
                                        <div v-if="!notifications.recent.length" class="px-4 py-8 text-center text-sm text-gray-500">
                                            {{ t('Tiada notifikasi.') }}
                                        </div>
                                    </div>
                                </div>
                            </transition>
                        </div>

                        <!-- Profile Dropdown -->
                        <div v-if="user" class="relative">
                            <button
                                @click="profileMenuOpen = !profileMenuOpen"
                                class="flex items-center gap-2 pl-2 pr-3 py-1.5 rounded-xl hover:bg-gray-100 transition-colors"
                            >
                                <!-- Avatar initials -->
                                <span :class="['flex h-8 w-8 items-center justify-center rounded-full text-white text-xs font-bold shrink-0', theme.accent]">
                                    {{ user?.name?.charAt(0)?.toUpperCase() ?? 'U' }}
                                </span>
                                <div class="hidden sm:block text-left">
                                    <p class="text-xs font-semibold text-gray-800 leading-none">{{ user?.name ?? 'User' }}</p>
                                    <p class="text-[11px] text-gray-400 mt-0.5 leading-none">{{ org?.name ?? '—' }}</p>
                                </div>
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 text-gray-400 hidden sm:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <!-- Dropdown panel -->
                            <transition
                                enter-active-class="transition ease-out duration-100"
                                enter-from-class="opacity-0 scale-95"
                                enter-to-class="opacity-100 scale-100"
                                leave-active-class="transition ease-in duration-75"
                                leave-from-class="opacity-100 scale-100"
                                leave-to-class="opacity-0 scale-95"
                            >
                                <div
                                    v-if="profileMenuOpen"
                                    v-click-outside="() => profileMenuOpen = false"
                                    class="absolute right-0 mt-2 w-52 bg-white rounded-2xl shadow-lg border border-gray-100 py-1 z-50"
                                >
                                    <Link
                                        :href="route('profile.edit')"
                                        class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-50"
                                        @click="profileMenuOpen = false"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                        </svg>
                                        {{ t('Profil Saya') }}
                                    </Link>
                                    <div class="my-1 border-t border-gray-100"></div>
                                    <Link
                                        :href="route('logout')"
                                        method="post"
                                        as="button"
                                        class="flex w-full items-center gap-2.5 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50"
                                        @click="profileMenuOpen = false"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                        </svg>
                                        {{ t('Log Keluar') }}
                                    </Link>
                                </div>
                            </transition>
                        </div>
                    </div>
                </div>
            </header>

            <!-- ─── PAGE SLOT ──────────────────────────────────────────────── -->
            <main class="flex-1 pb-20 md:pb-6">
                <slot />
            </main>

            <!-- ─── FOOTER ──────────────────────────────────────────────────── -->
            <footer class="hidden md:block border-t border-gray-100 bg-white/50 py-4 px-6">
                <div class="flex flex-col items-center gap-2 border-b border-[#D5E3D8] pb-5">
                    <MovementBranding compact />
                    <p class="mt-1 text-sm font-black text-[#123D2A]">Tiga wadah, satu keluarga gerakan.</p>
                    <p class="text-[11px] font-bold tracking-[0.18em] text-[#2F6B32]">PKPIM <span class="text-[#6FBF8A]">→</span> ABIM <span class="text-[#6FBF8A]">→</span> WADAH</p>
                </div>
                <div class="flex items-center justify-between text-xs text-gray-400 pt-4">
                    <p>&copy; {{ new Date().getFullYear() }} myWAP. {{ t('Hak Cipta Terpelihara') }}.</p>
                    <div class="flex items-center gap-4">
                        <a v-if="org?.website_url" :href="org.website_url" target="_blank" rel="noopener" class="hover:text-[#2F6B32] transition" title="Laman Web">{{ t('Laman Web') }}</a>
                        <a v-if="org?.facebook_url" :href="org.facebook_url" target="_blank" rel="noopener" class="hover:text-[#2F6B32] transition">
                            <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                        </a>
                        <a v-if="org?.instagram_url" :href="org.instagram_url" target="_blank" rel="noopener" class="hover:text-[#2F6B32] transition">
                            <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg>
                        </a>
                        <a v-if="org?.twitter_url" :href="org.twitter_url" target="_blank" rel="noopener" class="hover:text-[#2F6B32] transition">
                            <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                        </a>
                        <a v-if="org?.youtube_url" :href="org.youtube_url" target="_blank" rel="noopener" class="hover:text-[#2F6B32] transition">
                            <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 24 24"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
                        </a>
                        <a v-if="org?.tiktok_url" :href="org.tiktok_url" target="_blank" rel="noopener" class="hover:text-[#2F6B32] transition">
                            <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 24 24"><path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/></svg>
                        </a>
                        <Link :href="route('terms')" class="hover:text-[#2F6B32] transition">{{ t('Terma & Syarat') }}</Link>
                        <Link :href="route('privacy')" class="hover:text-[#2F6B32] transition">{{ t('Privasi') }}</Link>
                    </div>
                </div>
            </footer>
        </div>

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!--  MOBILE DRAWER — full slide-out menu (hidden on desktop)         -->
        <!-- ══════════════════════════════════════════════════════════════════ -->

        <!-- Backdrop overlay -->
        <transition
            enter-active-class="transition-opacity duration-300 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="mobileMenuOpen"
                class="fixed inset-0 z-40 bg-black/50 backdrop-blur-sm md:hidden"
                @click="mobileMenuOpen = false"
                aria-hidden="true"
            />
        </transition>

        <!-- Slide-out drawer panel -->
        <transition
            enter-active-class="transition-transform duration-300 ease-out"
            enter-from-class="-translate-x-full"
            enter-to-class="translate-x-0"
            leave-active-class="transition-transform duration-200 ease-in"
            leave-from-class="translate-x-0"
            leave-to-class="-translate-x-full"
        >
            <aside
                v-if="mobileMenuOpen"
                class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col bg-white shadow-2xl md:hidden"
            >
                <!-- Drawer header: logo + close button -->
                <div class="flex items-center justify-between px-4 h-16 border-b border-gray-100 shrink-0">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <MovementBranding compact :mini="true" class="shrink-0" />
                        <div class="min-w-0 border-l border-[#D5E3D8] pl-2.5">
                            <p class="truncate text-[10px] font-black uppercase tracking-[0.08em] text-[#123D2A]">myWAP</p>
                            <p class="truncate text-[9px] font-bold text-[#2F6B32]">Ekosistem Gerakan</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <button
                            @click="toggleLocale"
                            class="p-2 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors"
                            aria-label="Toggle language"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </button>
                        <button
                            @click="mobileMenuOpen = false"
                            class="p-2 rounded-xl text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors"
                            aria-label="Close menu"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Org badge -->
                <div v-if="org" class="mx-3 mt-3 mb-1">
                    <span :class="['inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full', theme.badge]">
                        <span :class="['w-1.5 h-1.5 rounded-full', theme.dot]"></span>
                        {{ org.name }}
                    </span>
                </div>

                <!-- Nav links -->
                <nav class="flex-1 overflow-y-auto py-3 px-2 space-y-0.5">
                    <template v-for="item in navItems" :key="`${item.type}-${item.label}`">
                    <div v-if="item.type === 'section'" class="px-3 pt-5 pb-1.5 mt-1.5 border-t border-gray-100/60">
                        <span class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-widest text-gray-400/70">
                            <span class="w-1 h-1 rounded-full" :class="theme.accent"></span>
                            {{ t(item.label) }}
                        </span>
                    </div>
                    <template v-else-if="item.type === 'group'">
                        <button
                            type="button"
                            @click="toggleGroup(item.groupKey)"
                            :class="[
                                'relative w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors duration-150 text-left',
                                item.active
                                    ? [theme.accentBg, theme.accentText, 'font-semibold']
                                    : ['text-gray-500 hover:text-gray-800', colorHoverMap[item.colorClass] ?? 'hover:bg-gray-50']
                            ]"
                        >
                            <span
                                v-if="item.active"
                                :class="['absolute left-0 w-1 h-6 rounded-r-full', theme.accent]"
                            ></span>
                            <span class="shrink-0" :class="item.colorClass ?? 'text-gray-400'" v-html="item.icon" />
                            <span class="truncate">{{ t(item.label) }}</span>
                            <span class="ms-auto shrink-0 text-gray-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform duration-200" :class="isGroupOpen(item.groupKey) ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </span>
                        </button>

                        <div v-if="isGroupOpen(item.groupKey)" class="ml-5 space-y-0.5">
                            <Link
                                v-for="child in item.children"
                                :key="`${item.label}-${child.label}`"
                                :href="child.href"
                                @click="mobileMenuOpen = false"
                                :class="[
                                    'relative flex items-center gap-3 px-3 py-2 rounded-xl text-sm font-medium transition-colors duration-150',
                                    child.active
                                        ? [theme.accentBg, theme.accentText, 'font-semibold']
                                        : ['text-gray-500 hover:text-gray-800', colorHoverMap[child.colorClass] ?? 'hover:bg-gray-50']
                                ]"
                            >
                                <span
                                    v-if="child.active"
                                    :class="['absolute left-0 w-1 h-5 rounded-r-full', theme.accent]"
                                ></span>
                                <span class="shrink-0" :class="child.colorClass ?? 'text-gray-400'" v-html="child.icon" />
                                <span class="truncate">{{ t(child.label) }}</span>
                                <span v-if="child.badge > 0" class="ms-auto inline-flex min-w-5 items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white">
                                    {{ child.badge > 99 ? '99+' : child.badge }}
                                </span>
                            </Link>
                        </div>
                    </template>

                    <Link
                        v-else
                        :href="item.href"
                        @click="mobileMenuOpen = false"
                        :class="[
                            'relative flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-colors duration-150',
                            item.active
                                ? [theme.accentBg, theme.accentText, 'font-semibold']
                                : ['text-gray-500 hover:text-gray-800', colorHoverMap[item.colorClass] ?? 'hover:bg-gray-50']
                        ]"
                    >
                        <span
                            v-if="item.active"
                            :class="['absolute left-0 w-1 h-6 rounded-r-full', theme.accent]"
                        ></span>
                        <span class="shrink-0" :class="item.colorClass ?? 'text-gray-400'" v-html="item.icon" />
                        <span class="truncate">{{ t(item.label) }}</span>
                    </Link>
                    </template>
                </nav>

                <!-- Logout at the bottom -->
                <div class="border-t border-gray-100 p-3 shrink-0 safe-area-bottom">
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="flex w-full items-center gap-2.5 px-3 py-2.5 rounded-xl text-sm text-red-600 hover:bg-red-50 transition-colors"
                        @click="mobileMenuOpen = false"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        {{ t('Log Keluar') }}
                    </Link>
                </div>
            </aside>
        </transition>

        <!-- ══════════════════════════════════════════════════════════════════ -->
        <!--  MOBILE BOTTOM NAVIGATION  (hidden on desktop)                   -->
        <!-- ══════════════════════════════════════════════════════════════════ -->
        <nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/80 backdrop-blur-md border-t border-gray-100 safe-area-bottom">
            <div class="grid grid-cols-4 h-16">
                <Link
                    v-for="item in bottomNavItems"
                    :key="item.label"
                    :href="item.href"
                    :class="[
                        'flex flex-col items-center justify-center gap-1 text-[10px] font-medium transition-colors duration-150',
                        item.active ? [theme.accentText, 'font-semibold'] : 'text-gray-400 hover:text-gray-600'
                    ]"
                >
                    <span :class="item.active ? theme.accentText : ''" v-html="item.icon" />
                    {{ t(item.label) }}
                    <!-- Active dot indicator -->
                    <span v-if="item.active" :class="['w-1 h-1 rounded-full', theme.dot]"></span>
                </Link>
            </div>
        </nav>

        <!-- Notification Detail Modal -->
        <transition
            enter-active-class="transition ease-out duration-150"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition ease-in duration-100"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="notificationModalOpen && selectedNotification"
                class="fixed inset-0 z-[60] flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
                @click.self="closeNotification"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="notification-modal-title"
                    class="flex max-h-[85vh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl bg-white shadow-xl sm:rounded-3xl"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500">{{ t('Notifikasi') }}</p>
                        <button
                            type="button"
                            @click="closeNotification"
                            class="rounded-full p-1.5 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2F6B32]"
                            aria-label="Tutup notifikasi"
                        >
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                        </button>
                    </div>

                    <div class="overflow-y-auto px-5 py-5">
                        <p id="notification-modal-title" class="text-lg font-bold leading-snug text-gray-900">{{ selectedNotification.title }}</p>
                        <p class="mt-1 text-xs text-gray-400">{{ selectedNotification.created_at }}</p>
                        <p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-gray-700">{{ selectedNotification.content }}</p>
                    </div>

                    <div v-if="selectedNotification.action_url" class="border-t border-gray-100 px-5 py-4">
                        <a
                            v-if="isExternalUrl(selectedNotification.action_url)"
                            :href="selectedNotification.action_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            @click="closeNotification"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#2F6B32] px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-[#255628] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2F6B32] focus-visible:ring-offset-2"
                        >
                            {{ selectedNotification.action_label || t('Buka Pautan') }}
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H18m0 0v4.5M18 6l-7.5 7.5M6 6h5M6 18h12" /></svg>
                        </a>
                        <Link
                            v-else
                            :href="selectedNotification.action_url"
                            @click="closeNotification"
                            class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#2F6B32] px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-[#255628] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2F6B32] focus-visible:ring-offset-2"
                        >
                            {{ selectedNotification.action_label || t('Buka Pautan') }}
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12h16m0 0l-6-6m6 6l-6 6" /></svg>
                        </Link>
                    </div>
                </div>
            </div>
        </transition>

        <AppSplashScreen />

        <!-- AI Chatbot -->
        <ChatBot v-if="user" />
    </div>
</template>

<style scoped>
/* Smooth sidebar text fade */
.fade-enter-active, .fade-leave-active { transition: opacity 0.15s ease; }
.fade-enter-from, .fade-leave-to        { opacity: 0; }

/* Ensure bottom nav avoids iPhone home indicator */
.safe-area-bottom { padding-bottom: env(safe-area-inset-bottom, 0px); }
</style>
