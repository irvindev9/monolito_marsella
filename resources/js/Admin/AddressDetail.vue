<script setup>
import { Head } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { useAdminStore } from '@/Stores/adminStore';
import { toast } from 'vue3-toastify';

const store = useAdminStore();
const address = ref(null);

async function getAddressDetail(houseId) {
    if (!houseId) {
        return;
    }

    store.setIsLoading(true);
    try {
        const { data } = await axios.get(`/api/addresses/${houseId}`);
        address.value = data;
    } catch (error) {
        console.log(error);
        toast.error('Error al cargar los detalles del domicilio');
    } finally {
        store.setIsLoading(false);
    }
}

function goBack() {
    store.setActiveTab(store.previousTab || 'address');
}

watch(() => store.selectedAddressId, (houseId) => {
    getAddressDetail(houseId);
}, { immediate: true });
</script>

<template>
    <Head title="Detalle de domicilio" />

    <div class="my-3 flex items-center justify-between">
        <div>
            <p class="text-xs uppercase tracking-wide text-gray-500">Domicilio</p>
            <h3 class="text-xl font-bold text-gray-900">
                {{ address ? `${address.street?.name ?? ''} ${address.house_number}` : 'Cargando...' }}
            </h3>
        </div>
        <button
            type="button"
            class="inline-flex items-center gap-1 text-sm font-semibold text-gray-700 hover:text-blue-600"
            @click="goBack"
        >
            <i class="bi bi-arrow-return-left text-xl"></i>
            Volver
        </button>
    </div>

    <template v-if="address">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5">
            <div class="border rounded-md p-4 bg-gray-50">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">
                    Reservaciones totales
                </p>
                <p class="text-2xl font-bold text-gray-900 mt-1">
                    {{ address.total_reservations }}
                </p>
            </div>
            <div class="border rounded-md p-4 bg-gray-50">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">
                    Reservaciones periodo actual
                </p>
                <p class="text-2xl font-bold text-gray-900 mt-1">
                    {{ address.current_period_reservations }}
                </p>
                <p class="text-xs text-gray-500 mt-1">
                    {{ address.current_period_label }}
                </p>
            </div>
        </div>

        <h4 class="font-bold my-3">
            Residentes ({{ address.users.length }})
        </h4>

        <table class="table-fixed border table-records table-responsive-cards mb-4">
            <thead>
                <tr>
                    <th class="px-4 py-2">Nombre</th>
                    <th class="px-4 py-2">Email</th>
                    <th class="px-4 py-2">Teléfono</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="resident in address.users" :key="resident.id">
                    <td class="border px-4 py-2" data-label="Nombre">
                        {{ resident.name }}
                        <span
                            v-if="resident.is_primary"
                            class="inline-flex items-center gap-1 text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full ml-1"
                            title="Usuario principal"
                        >
                            <i class="bi bi-star-fill"></i> Principal
                        </span>
                    </td>
                    <td class="border px-4 py-2" data-label="Email">{{ resident.email }}</td>
                    <td class="border px-4 py-2" data-label="Teléfono">{{ resident.phone || '-' }}</td>
                </tr>
                <tr v-if="address.users.length === 0">
                    <td colspan="3" class="border px-4 py-4 text-center text-gray-500">
                        No hay residentes registrados en este domicilio
                    </td>
                </tr>
            </tbody>
        </table>
    </template>
</template>
