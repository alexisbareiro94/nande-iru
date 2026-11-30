import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { UserRole } from '../types/auth';

export function usePermissions() {
    const page = usePage();

    const currentRole = computed<string>(() => {
        const rawRol = page.props.auth?.user?.rol;
        if (typeof rawRol === 'object' && rawRol !== null && 'value' in rawRol) {
            return (rawRol as { value: string }).value;
        }
        return typeof rawRol === 'string' ? rawRol : '';
    });

    const isAdmin = computed(() => currentRole.value === 'admin');
    const isJefeTaller = computed(() => currentRole.value === 'jefe_taller');
    const isCajero = computed(() => currentRole.value === 'cajero');
    const isVendedor = computed(() => currentRole.value === 'vendedor');
    const isLectura = computed(() => currentRole.value === 'lectura');

    // Granular mutation permissions:
    // Operational catalogs, products, services, suppliers, categories, brands, purchases, clients and vehicles
    // are strictly mutable by Admin and Jefe de Taller.
    const canManageOperationalCatalogs = computed(() => isAdmin.value || isJefeTaller.value);
    const canManageInventory = computed(() => isAdmin.value || isJefeTaller.value);
    const canManageClients = computed(() => isAdmin.value || isJefeTaller.value);
    const canManageVehicles = computed(() => isAdmin.value || isJefeTaller.value);

    // Workshop work orders: Admin, Jefe de Taller, Cajero and Vendedor can create
    const canCreateWorkOrder = computed(() => isAdmin.value || isJefeTaller.value || isCajero.value || isVendedor.value);
    // Technical modifications in workshop (items, completion, voiding) are restricted to Admin and Jefe de Taller
    const canModifyWorkOrderItems = computed(() => isAdmin.value || isJefeTaller.value);

    // Cash and invoicing: Admin and Cajero
    const canAccessCash = computed(() => isAdmin.value || isCajero.value);

    const hasRole = (...roles: UserRole[]): boolean => {
        if (isAdmin.value) {
            return true;
        }
        return roles.includes(currentRole.value as UserRole);
    };

    return {
        currentRole,
        isAdmin,
        isJefeTaller,
        isCajero,
        isVendedor,
        isLectura,
        canManageOperationalCatalogs,
        canManageInventory,
        canManageClients,
        canManageVehicles,
        canCreateWorkOrder,
        canModifyWorkOrderItems,
        canAccessCash,
        hasRole,
    };
}
