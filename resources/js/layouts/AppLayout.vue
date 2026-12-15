<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppIcon from '../components/ui/AppIcon.vue';
import type { Tenant, User } from '../types';

defineProps<{
    title?: string;
}>();

const page = usePage();
const mobileOpen = ref(false);

const authUser = computed(() => page.props.auth?.user as User | undefined);
const tenant = computed(() => page.props.auth?.tenant as Tenant | undefined);
const flash = computed(() => page.props.flash as { success?: string; error?: string } | undefined);

interface AlertaFinDeMes {
    activo: boolean;
    dias_restantes: number;
    dias_texto: string;
    fecha_fin_mes: string;
    ordenes_count: number;
    total_monto: number;
    clientes_count: number;
    ordenes_cuenta_corriente: number;
    monto_cuenta_corriente: number;
    titulo: string;
    mensaje: string;
    top_clientes?: Array<{
        cliente_id: number;
        nombre_razon_social: string;
        ruc_ci: string;
        ordenes_count: number;
        total_monto: number;
    }>;
    url: string;
}

const alertaFinDeMes = computed(() => page.props.alertaFinDeMes as AlertaFinDeMes | null | undefined);

interface OrdenesPendientesFicha {
    count: number;
    items: Array<{
        id: number;
        numero_orden: string;
        total_general: number;
        fecha_emision: string;
        cliente_nombre: string;
        faltantes: string[];
    }>;
}

const ordenesPendientesFicha = computed(() => page.props.ordenesPendientesFicha as OrdenesPendientesFicha | null | undefined);
const totalNotificaciones = computed(() => {
    let total = 0;
    if (alertaFinDeMes.value?.activo) {
        total += alertaFinDeMes.value.ordenes_count;
    }
    if (ordenesPendientesFicha.value?.count) {
        total += ordenesPendientesFicha.value.count;
    }
    return total;
});
const hasNotifications = computed(() => Boolean(alertaFinDeMes.value?.activo) || Boolean(ordenesPendientesFicha.value?.count));
const notificationDropdownOpen = ref(false);
const bannerDismissed = ref(false);

const formatGs = (val: number | string | null | undefined): string => {
    return new Intl.NumberFormat('es-PY').format(Math.round(Number(val || 0))) + ' Gs.';
};

const currentUrl = computed(() => page.url);

const userRole = computed(() => {
    const r = authUser.value?.rol;
    return typeof r === 'string' ? r : ((r as unknown as { value?: string })?.value || 'admin');
});

const isAdmin = computed(() => userRole.value === 'admin');


interface NavItem {
    name: string;
    href: string;
    icon: string;
    exact: boolean;
    roles?: string[];
}

interface NavGroup {
    id: string;
    title: string;
    icon: string;
    items: NavItem[];
}

const dashboardItem: NavItem = {
    name: 'Dashboard',
    href: '/',
    icon: 'home',
    exact: true,
};

const rawGroups: NavGroup[] = [
    {
        id: 'operaciones',
        title: 'Taller y Operaciones',
        icon: 'wrench',
        items: [
            { name: 'Taller / Órdenes', href: '/taller', icon: 'wrench', exact: false, roles: ['admin', 'jefe_taller', 'cajero', 'vendedor'] },
            { name: 'Presupuestos', href: '/presupuestos', icon: 'file-text', exact: false, roles: ['admin', 'jefe_taller', 'cajero', 'vendedor'] },
            { name: 'Clientes', href: '/clientes', icon: 'users', exact: false },
            { name: 'Vehículos', href: '/vehiculos', icon: 'car', exact: false },
            { name: 'Servicios', href: '/servicios', icon: 'settings', exact: false },
        ],
    },
    {
        id: 'finanzas',
        title: 'Caja y Finanzas',
        icon: 'wallet',
        items: [
            { name: 'Caja y Cobros', href: '/caja', icon: 'credit-card', exact: false, roles: ['admin', 'cajero'] },
            { name: 'Facturación', href: '/facturas', icon: 'file-text', exact: false, roles: ['admin', 'cajero'] },
            { name: 'Cuentas Corrientes', href: '/cuentas-corrientes', icon: 'calculator', exact: false, roles: ['admin', 'cajero'] },
            { name: 'Cuentas por Pagar', href: '/cuentas-pagar', icon: 'dollar-sign', exact: false, roles: ['admin', 'jefe_taller', 'cajero'] },
            { name: 'Gastos Operativos', href: '/gastos', icon: 'wallet', exact: false, roles: ['admin', 'cajero'] },
            { name: 'Liquidación Sueldos', href: '/liquidaciones', icon: 'dollar-sign', exact: false, roles: ['admin'] },
        ],
    },
    {
        id: 'inventario',
        title: 'Inventario y Compras',
        icon: 'package',
        items: [
            { name: 'Productos / Stock', href: '/productos', icon: 'package', exact: false },
            { name: 'Precios', href: '/precios', icon: 'dollar-sign', exact: false },
            { name: 'Compras', href: '/compras', icon: 'shopping-cart', exact: false, roles: ['admin', 'jefe_taller'] },
            { name: 'Kardex', href: '/kardex', icon: 'clipboard-list', exact: false, roles: ['admin', 'jefe_taller'] },
            { name: 'Proveedores', href: '/proveedores', icon: 'truck', exact: false, roles: ['admin', 'jefe_taller'] },
            { name: 'Categorías', href: '/categorias', icon: 'layers', exact: false, roles: ['admin', 'jefe_taller'] },
            { name: 'Marcas', href: '/marcas', icon: 'tag', exact: false, roles: ['admin', 'jefe_taller'] },
        ],
    },
    {
        id: 'administracion',
        title: 'Administración',
        icon: 'bar-chart',
        items: [
            { name: 'Reportes y Utilidad', href: '/reportes', icon: 'bar-chart', exact: false, roles: ['admin'] },
            { name: 'Usuarios', href: '/usuarios', icon: 'users', exact: false, roles: ['admin'] },
            { name: 'Empleados', href: '/empleados', icon: 'user-check', exact: false, roles: ['admin'] },
            { name: 'Configuración', href: '/configuracion', icon: 'settings', exact: false, roles: ['admin'] },
            { name: 'Auditoría', href: '/auditorias', icon: 'shield', exact: false, roles: ['admin'] },
        ],
    },
];

const canAccessItem = (item: NavItem): boolean => {
    if (!item.roles) {
        return true;
    }
    if (isAdmin.value) {
        return true;
    }
    return item.roles.includes(userRole.value);
};

const navigationGroups = computed<NavGroup[]>(() => {
    return rawGroups
        .map((group) => ({
            ...group,
            items: group.items.filter(canAccessItem),
        }))
        .filter((group) => group.items.length > 0);
});

const isNavActive = (item: { href: string; exact: boolean }): boolean => {
    if (item.exact) {
        return currentUrl.value === item.href;
    }
    return currentUrl.value.startsWith(item.href);
};

const isGroupActive = (group: NavGroup): boolean => {
    return group.items.some((item) => isNavActive(item));
};

const activeGroupId = computed<string | null>(() => {
    const found = navigationGroups.value.find((group) => isGroupActive(group));
    return found?.id ?? null;
});

const STORAGE_KEY = 'nande_iru_sidebar_open_groups';

const loadOpenGroups = (): Record<string, boolean> => {
    if (typeof window !== 'undefined') {
        try {
            const saved = window.sessionStorage.getItem(STORAGE_KEY);
            if (saved) {
                return JSON.parse(saved) as Record<string, boolean>;
            }
        } catch {
            // Ignore storage errors
        }
    }
    return {
        [activeGroupId.value || 'operaciones']: true,
    };
};

const openGroups = ref<Record<string, boolean>>(loadOpenGroups());

if (activeGroupId.value && openGroups.value[activeGroupId.value] === undefined) {
    openGroups.value[activeGroupId.value] = true;
}

const persistOpenGroups = (): void => {
    if (typeof window !== 'undefined') {
        try {
            window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(openGroups.value));
        } catch {
            // Ignore storage errors
        }
    }
};

watch(activeGroupId, (newGroupId) => {
    if (newGroupId && !openGroups.value[newGroupId]) {
        openGroups.value[newGroupId] = true;
        persistOpenGroups();
    }
});

const isGroupOpen = (groupId: string): boolean => {
    return Boolean(openGroups.value[groupId]);
};

const toggleGroup = (groupId: string): void => {
    openGroups.value[groupId] = !isGroupOpen(groupId);
    persistOpenGroups();
};
</script>

<template>
    <div class="min-h-screen bg-[#F5F5F5] text-[#1A1A1A] flex flex-col md:flex-row font-sans">
        <Head :title="title ? `${title} - Ñande Irũ` : 'Ñande Irũ'" />

        <!-- Sidebar (Desktop) -->
        <aside
            class="hidden md:sticky md:top-0 md:flex md:h-dvh md:w-64 md:shrink-0 md:flex-col border-r border-[#E5E5E5] bg-white px-3 py-4"
        >
            <!-- Brand / App Title -->
            <div class="mb-5 flex shrink-0 items-center gap-3 px-2">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#221BE7] text-white font-bold text-base shadow-xs">
                    ÑI
                </div>
                <div class="min-w-0">
                    <h1 class="text-sm font-bold text-[#1A1A1A] tracking-tight leading-tight">Ñande Irũ</h1>
                    <p class="text-[11px] text-[#757575] truncate">
                        {{ tenant?.nombre_comercial || 'Centro Automotriz' }}
                    </p>
                </div>
            </div>

            <!-- Navigation Links -->
            <nav class="flex-1 space-y-4 overflow-y-auto overscroll-contain pr-0.5" aria-label="Navegación principal">
                <!-- Direct Access: Dashboard -->
                <div>
                    <Link
                        :href="dashboardItem.href"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors"
                        :class="[
                            isNavActive(dashboardItem)
                                ? 'bg-[#221BE7] text-white shadow-xs'
                                : 'text-[#1A1A1A] hover:bg-[#F5F5F5] hover:text-[#221BE7]'
                        ]"
                    >
                        <AppIcon :name="dashboardItem.icon" class-name="h-4 w-4 shrink-0" />
                        <span>{{ dashboardItem.name }}</span>
                    </Link>
                </div>

                <!-- Collapsible Module Groups -->
                <div class="space-y-1.5">
                    <div class="px-3 pb-1 text-[10px] font-bold uppercase tracking-wider text-[#757575]">
                        Módulos
                    </div>

                    <div
                        v-for="group in navigationGroups"
                        :key="group.id"
                        class="rounded-xl transition-colors"
                    >
                        <button
                            type="button"
                            class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-semibold transition-colors"
                            :class="[
                                isGroupActive(group)
                                    ? 'bg-[#ecebfe]/70 text-[#221BE7]'
                                    : 'text-[#525252] hover:bg-[#F5F5F5] hover:text-[#1A1A1A]'
                            ]"
                            :aria-expanded="isGroupOpen(group.id)"
                            @click="toggleGroup(group.id)"
                        >
                            <span class="flex items-center gap-2.5 min-w-0">
                                <AppIcon :name="group.icon" class-name="h-4 w-4 shrink-0" />
                                <span class="truncate">{{ group.title }}</span>
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span
                                    v-if="isGroupActive(group) && !isGroupOpen(group.id)"
                                    class="h-1.5 w-1.5 rounded-full bg-[#221BE7]"
                                />
                                <AppIcon
                                    name="chevron-right"
                                    class-name="h-3.5 w-3.5 shrink-0 transition-transform duration-200"
                                    :class="isGroupOpen(group.id) ? 'rotate-90' : ''"
                                />
                            </span>
                        </button>

                        <ul
                            v-show="isGroupOpen(group.id)"
                            class="mt-1 ml-4 space-y-0.5 border-l border-[#E5E5E5] pl-2.5"
                        >
                            <li v-for="item in group.items" :key="item.href">
                                <Link
                                    :href="item.href"
                                    class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-[13px] font-medium transition-colors"
                                    :class="[
                                        isNavActive(item)
                                            ? 'bg-[#221BE7] text-white font-semibold shadow-xs'
                                            : 'text-[#525252] hover:bg-[#F5F5F5] hover:text-[#221BE7]'
                                    ]"
                                >
                                    <AppIcon :name="item.icon" class-name="h-4 w-4 shrink-0" />
                                    <span class="truncate">{{ item.name }}</span>
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </nav>

            <!-- Tenant & User Info Footer -->
            <div class="mt-auto shrink-0 border-t border-[#E5E5E5] pt-3">
                <div class="flex items-center justify-between gap-2 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5]/70 p-1.5 pr-2">
                    <Link
                        href="/perfil"
                        class="flex items-center gap-2.5 min-w-0 flex-1 rounded-lg px-1.5 py-1 hover:bg-white transition-colors"
                        title="Ver mi perfil"
                    >
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#221BE7]/10 text-xs font-bold text-[#221BE7]">
                            {{ authUser?.name ? authUser.name.charAt(0).toUpperCase() : 'U' }}
                        </div>
                        <div class="min-w-0 text-left">
                            <p class="truncate text-xs font-semibold text-[#1A1A1A] leading-tight hover:text-[#221BE7]">
                                {{ authUser?.name || 'Usuario' }}
                            </p>
                            <p class="truncate text-[11px] text-[#757575] capitalize leading-tight mt-0.5">
                                {{ userRole }}
                            </p>
                        </div>
                    </Link>
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        aria-label="Cerrar Sesión"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#E5E5E5] bg-white text-[#525252] hover:border-red-200 hover:bg-red-50 hover:text-red-600 transition-colors"
                    >
                        <AppIcon name="log-out" class-name="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </aside>

        <!-- Mobile Header -->
        <header class="flex md:hidden items-center justify-between border-b border-[#E5E5E5] bg-white px-4 py-3">
            <div class="flex items-center gap-2">
                <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#221BE7] text-white font-bold text-sm">
                    ÑI
                </div>
                <span class="font-bold text-[#1A1A1A]">Ñande Irũ</span>
            </div>
            <div class="flex items-center gap-2">
                <Link
                    v-if="alertaFinDeMes?.activo"
                    href="/facturas"
                    class="relative flex h-8 w-8 items-center justify-center rounded-lg border border-amber-300 bg-amber-50 text-amber-700"
                    title="Aviso de cierre de mes"
                >
                    <AppIcon name="bell" class-name="h-4 w-4" />
                    <span class="absolute -top-1 -right-1 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-amber-500 px-0.5 text-[9px] font-bold text-white shadow-2xs">
                        {{ alertaFinDeMes.ordenes_count }}
                    </span>
                </Link>
                <button
                    type="button"
                    class="rounded-lg p-2 text-[#1A1A1A] hover:bg-[#F5F5F5]"
                    aria-label="Toggle navigation"
                    @click="mobileOpen = !mobileOpen"
                >
                    <AppIcon name="menu" class-name="h-6 w-6" />
                </button>
            </div>
        </header>


        <!-- Mobile Dropdown Navigation -->
        <div
            v-if="mobileOpen"
            class="md:hidden border-b border-[#E5E5E5] bg-white p-4 space-y-3"
        >
            <Link
                :href="dashboardItem.href"
                class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium"
                :class="[
                    isNavActive(dashboardItem)
                        ? 'bg-[#221BE7] text-white'
                        : 'text-[#1A1A1A] hover:bg-[#F5F5F5]'
                ]"
                @click="mobileOpen = false"
            >
                <AppIcon :name="dashboardItem.icon" class-name="h-4 w-4" />
                <span>{{ dashboardItem.name }}</span>
            </Link>

            <div class="space-y-1.5">
                <div
                    v-for="group in navigationGroups"
                    :key="group.id"
                    class="rounded-xl border border-[#E5E5E5]/70 p-1.5"
                >
                    <button
                        type="button"
                        class="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-xs font-semibold"
                        :class="[
                            isGroupActive(group)
                                ? 'text-[#221BE7]'
                                : 'text-[#525252]'
                        ]"
                        :aria-expanded="isGroupOpen(group.id)"
                        @click="toggleGroup(group.id)"
                    >
                        <span class="flex items-center gap-2">
                            <AppIcon :name="group.icon" class-name="h-4 w-4" />
                            <span>{{ group.title }}</span>
                        </span>
                        <AppIcon
                            name="chevron-right"
                            class-name="h-3.5 w-3.5 transition-transform duration-200"
                            :class="isGroupOpen(group.id) ? 'rotate-90' : ''"
                        />
                    </button>
                    <div v-show="isGroupOpen(group.id)" class="mt-1 space-y-0.5 pl-2">
                        <Link
                            v-for="item in group.items"
                            :key="item.name"
                            :href="item.href"
                            class="flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium"
                            :class="[
                                isNavActive(item)
                                    ? 'bg-[#221BE7] text-white'
                                    : 'text-[#1A1A1A] hover:bg-[#F5F5F5]'
                            ]"
                            @click="mobileOpen = false"
                        >
                            <AppIcon :name="item.icon" class-name="h-4 w-4" />
                            <span>{{ item.name }}</span>
                        </Link>
                    </div>
                </div>
            </div>

            <div class="border-t border-[#E5E5E5] pt-3 space-y-2">
                <Link
                    href="/perfil"
                    class="flex w-full items-center justify-center gap-2 rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] px-3 py-2 text-xs font-medium text-[#1A1A1A] hover:bg-white transition-colors"
                    @click="mobileOpen = false"
                >
                    <AppIcon name="user" class-name="h-4 w-4 text-[#221BE7]" />
                    <span>Mi Perfil</span>
                </Link>
                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    class="flex w-full items-center justify-center gap-2 rounded-xl border border-[#E5E5E5] bg-white px-3 py-2 text-xs font-medium text-[#1A1A1A]"
                >
                    <AppIcon name="log-out" class-name="h-4 w-4" />
                    <span>Cerrar Sesión</span>
                </Link>
            </div>
        </div>

        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col min-w-0">
            <!-- Topbar (Desktop) -->
            <header class="hidden md:flex h-16 items-center justify-between border-b border-[#E5E5E5] bg-white px-8">
                <div class="flex items-center gap-2">
                    <span class="text-xs uppercase font-bold tracking-wider text-[#757575]">Taller:</span>
                    <span class="text-sm font-semibold text-[#1A1A1A] bg-[#F5F5F5] px-2.5 py-1 rounded-lg border border-[#E5E5E5]">
                        {{ tenant?.nombre_comercial || 'Ñande Irũ' }}
                    </span>
                    <span class="text-xs text-[#757575] ml-2">RUC: {{ tenant?.ruc }}</span>
                </div>
                <div class="flex items-center gap-3">
                    <!-- Notifications Bell & Dropdown -->
                    <div class="relative">
                        <button
                            type="button"
                            class="relative flex h-9 w-9 items-center justify-center rounded-xl border border-[#E5E5E5] bg-[#F5F5F5] text-[#1A1A1A] hover:bg-white hover:text-[#221BE7] transition-colors"
                            :class="hasNotifications ? 'border-amber-300 bg-amber-50 text-amber-700' : ''"
                            title="Notificaciones y avisos del sistema"
                            aria-label="Notificaciones del sistema"
                            @click="notificationDropdownOpen = !notificationDropdownOpen"
                        >
                            <AppIcon name="bell" class-name="h-4 w-4" />
                            <span
                                v-if="hasNotifications"
                                class="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold text-white shadow-xs animate-pulse"
                            >
                                {{ totalNotificaciones }}
                            </span>
                        </button>

                        <!-- Notification Dropdown Menu -->
                        <div
                            v-if="notificationDropdownOpen"
                            class="absolute right-0 mt-2 w-80 sm:w-96 rounded-2xl border border-[#E5E5E5] bg-white p-4 shadow-xl z-50 text-left max-h-[80vh] overflow-y-auto"
                        >
                            <div class="flex items-center justify-between border-b border-[#E5E5E5] pb-2.5">
                                <div class="flex items-center gap-2">
                                    <AppIcon name="bell" class-name="h-4 w-4 text-[#221BE7]" />
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-[#1A1A1A]">
                                        Notificaciones
                                    </h3>
                                </div>
                                <span
                                    v-if="hasNotifications"
                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800 border border-amber-200"
                                >
                                    {{ totalNotificaciones }} pendientes
                                </span>
                            </div>

                            <!-- Órdenes rápidas pendientes de completar datos -->
                            <div v-if="ordenesPendientesFicha?.count" class="mt-3 space-y-2.5">
                                <div class="rounded-xl border border-[#221BE7]/20 bg-[#221BE7]/5 p-3 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-xs font-bold text-[#1A1A1A]">
                                            Órdenes rápidas sin ficha completa ({{ ordenesPendientesFicha.count }})
                                        </p>
                                    </div>
                                    <p class="text-[11px] text-[#757575] leading-snug">
                                        Se registraron solo con ítems. Completa vehículo, cliente o técnico cuando tengas los datos.
                                    </p>

                                    <div class="space-y-1.5 max-h-48 overflow-y-auto">
                                        <Link
                                            v-for="item in ordenesPendientesFicha.items"
                                            :key="item.id"
                                            :href="`/taller/${item.id}`"
                                            class="flex items-center justify-between gap-2 rounded-lg border border-[#E5E5E5] bg-white px-2.5 py-2 text-xs hover:border-[#221BE7] hover:bg-[#221BE7]/5 transition"
                                            @click="notificationDropdownOpen = false"
                                        >
                                            <div class="min-w-0">
                                                <p class="font-mono font-bold text-[#221BE7]">
                                                    {{ item.numero_orden }}
                                                </p>
                                                <p class="text-[10px] text-[#757575] truncate">
                                                    Falta: {{ item.faltantes.join(', ') }}
                                                </p>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <p class="font-bold text-[#1A1A1A]">{{ formatGs(item.total_general) }}</p>
                                                <p class="text-[10px] text-[#757575]">{{ item.fecha_emision }}</p>
                                            </div>
                                        </Link>
                                    </div>

                                    <Link
                                        href="/taller?pendientes_ficha=1"
                                        class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#221BE7] px-3 py-1.5 text-xs font-bold text-white shadow-xs hover:bg-[#1a14b8] transition"
                                        @click="notificationDropdownOpen = false"
                                    >
                                        <span>Ver todas en Taller</span>
                                        <AppIcon name="chevron-right" class-name="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </div>

                            <!-- Alert Body -->
                            <div v-if="alertaFinDeMes?.activo" class="mt-3 space-y-3">
                                <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-3">
                                    <div class="flex items-start gap-2.5">
                                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber-500 text-white font-bold text-[10px] mt-0.5">
                                            !
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-amber-950">
                                                {{ alertaFinDeMes.titulo }}
                                            </p>
                                            <p class="mt-1 text-[11px] text-amber-800 leading-snug">
                                                {{ alertaFinDeMes.mensaje }}
                                            </p>
                                            <div class="mt-2.5 flex items-center justify-between text-[11px]">
                                                <span class="font-bold text-amber-900">
                                                    Total: {{ formatGs(alertaFinDeMes.total_monto) }}
                                                </span>
                                                <span class="text-amber-700">
                                                    {{ alertaFinDeMes.clientes_count }} clientes
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <Link
                                    href="/facturas"
                                    class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#221BE7] px-3 py-2 text-xs font-bold text-white shadow-xs hover:bg-[#1a14b8] transition"
                                    @click="notificationDropdownOpen = false"
                                >
                                    <span>Ir a Facturar Órdenes</span>
                                    <AppIcon name="chevron-right" class-name="h-3.5 w-3.5" />
                                </Link>
                            </div>

                            <div v-if="!hasNotifications" class="py-6 text-center">
                                <AppIcon name="check" class-name="mx-auto h-8 w-8 text-[#757575]/40" />
                                <p class="mt-2 text-xs font-medium text-[#757575]">
                                    No hay avisos urgentes en este momento.
                                </p>
                            </div>
                        </div>
                    </div>

                    <Link
                        href="/perfil"
                        class="flex items-center gap-2 rounded-xl p-1.5 hover:bg-[#F5F5F5] transition-colors"
                        title="Ver mi perfil"
                    >
                        <div class="h-8 w-8 rounded-full bg-[#221BE7]/10 text-[#221BE7] flex items-center justify-center font-bold text-xs">
                            {{ authUser?.name ? authUser.name.charAt(0).toUpperCase() : 'U' }}
                        </div>
                        <div class="text-right">
                            <p class="text-xs font-semibold text-[#1A1A1A] leading-tight hover:text-[#221BE7]">{{ authUser?.name }}</p>
                            <p class="text-[11px] text-[#757575] leading-tight">{{ authUser?.email }}</p>
                        </div>
                    </Link>
                </div>
            </header>

            <!-- Alerta In-App de Fin de Mes (Banner) -->
            <div
                v-if="alertaFinDeMes?.activo && !bannerDismissed"
                class="border-b border-amber-200 bg-gradient-to-r from-amber-50 via-orange-50 to-amber-50 px-4 md:px-8 py-3 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-3 shadow-2xs"
            >
                <div class="flex items-center gap-3 min-w-0">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-amber-500 text-white font-extrabold text-xs shadow-xs">
                        !
                    </span>
                    <div class="min-w-0">
                        <p class="font-bold text-amber-950 leading-tight">
                            Aviso de Cierre de Mes ({{ alertaFinDeMes.fecha_fin_mes }}) &bull; Quedan {{ alertaFinDeMes.dias_texto }}
                        </p>
                        <p class="text-amber-800 text-[11px] mt-0.5 leading-tight">
                            Se registran <strong>{{ alertaFinDeMes.ordenes_count }} órdenes acumuladas</strong> pendientes de facturar por un total estimado de <strong>{{ formatGs(alertaFinDeMes.total_monto) }}</strong> ({{ alertaFinDeMes.clientes_count }} clientes).
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0 ml-auto">
                    <Link
                        href="/facturas"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#221BE7] px-3.5 py-1.5 text-xs font-bold text-white hover:bg-[#1a14b8] transition shadow-xs"
                    >
                        <span>Facturar Órdenes</span>
                        <AppIcon name="chevron-right" class-name="h-3.5 w-3.5" />
                    </Link>
                    <button
                        type="button"
                        class="rounded-lg p-1 text-amber-700 hover:bg-amber-100 transition"
                        title="Ocultar aviso por esta sesión"
                        @click="bannerDismissed = true"
                    >
                        <AppIcon name="x" class-name="h-4 w-4" />
                    </button>
                </div>
            </div>


            <!-- Flash alerts -->
            <div v-if="flash?.success || flash?.error" class="p-6 pb-0">
                <div
                    v-if="flash?.success"
                    class="flex items-center gap-3 rounded-xl border border-[#221BE7]/30 bg-[#ecebfe] p-4 text-sm font-medium text-[#221BE7]"
                >
                    <AppIcon name="check" class-name="h-5 w-5 shrink-0" />
                    <span>{{ flash.success }}</span>
                </div>
                <div
                    v-if="flash?.error"
                    class="flex items-center gap-3 rounded-xl border border-red-300 bg-red-50 p-4 text-sm font-medium text-red-700"
                >
                    <AppIcon name="alert-circle" class-name="h-5 w-5 shrink-0" />
                    <span>{{ flash.error }}</span>
                </div>
            </div>

            <!-- Page Body -->
            <main class="flex-1 p-6 md:p-8">
                <slot />
            </main>
        </div>
    </div>
</template>
