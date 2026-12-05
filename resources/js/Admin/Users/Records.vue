<script setup>
import { computed, ref } from 'vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { useAdminStore } from '@/Stores/adminStore';
import { toast } from 'vue3-toastify';

const store = useAdminStore();
const search = ref('');

const props = defineProps({
    users: {
        type: Array,
        required: true,
    },
});

const emit = defineEmits(['close', 'refresh']);

const filteredUsers = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.users;

    return props.users.filter((user) => {
        const address = user.house ? `${user.house.street?.name ?? ''} ${user.house.house_number ?? ''}` : '';
        return [user.name, user.email, address, user.phone, user.resident_type]
            .some((field) => field?.toLowerCase().includes(q));
    });
});

async function changeResidentType(user, newType) {
    const previous = user.resident_type || 'inquilino';
    if (previous === newType) return;

    user.resident_type = newType;
    try {
        await axios.put(`/api/users/${user.id}`, { resident_type: newType });
        toast.success('Rol actualizado');
    } catch (error) {
        user.resident_type = previous;
        toast.error('Error al actualizar rol');
    }
}

function editUser(id) {
    emit('close', id);
}

async function deleteUser(id) {
    try {
        await axios.delete(`/api/users/${id}`);
        toast.success('Usuario eliminado');
        emit('refresh');
    } catch (error) {
        console.log(error);
        toast.error('Error al eliminar usuario');
    }
}
</script>

<template>
    <div class="flex items-center gap-2 my-2">
        <label for="user-search" class="font-bold text-sm">Buscar:</label>
        <input
            id="user-search"
            v-model="search"
            type="search"
            class="border rounded px-3 py-1.5 text-sm w-full sm:w-72"
            placeholder="Nombre, email o domicilio..."
        />
    </div>
    <div class="w-full overflow-x-auto">
        <table class="table-auto border table-records table-responsive-cards">
            <thead>
                <tr>
                    <th class="px-3 py-2.5 text-left">Nombre</th>
                    <th class="px-3 py-2.5 text-left">Email</th>
                    <th class="px-3 py-2.5 text-left">Domicilio</th>
                    <th class="px-3 py-2.5 md:text-center whitespace-nowrap">Rol secundario</th>
                    <th class="px-3 py-2.5 md:text-center whitespace-nowrap">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="user in filteredUsers" :key="user.id">
                    <td class="border px-3 py-2" data-label="Nombre">
                        {{ user.name }}
                        <span v-if="user.is_primary" class="inline-flex items-center gap-1 text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full ml-1" title="Usuario principal">
                            <i class="bi bi-star-fill"></i> Principal
                        </span>
                    </td>
                    <td class="border px-3 py-2 break-all" data-label="Email">{{ user.email }}</td>
                    <td class="border px-3 py-2" data-label="Domicilio">
                        <button
                            v-if="user.house"
                            type="button"
                            class="text-blue-600 hover:underline text-left"
                            @click="store.openAddressDetail(user.house.id)"
                        >
                            {{ `${user.house.street.name} ${user.house.house_number}` }}
                        </button>
                    </td>
                    <td class="border px-3 py-2 md:text-center whitespace-nowrap" data-label="Rol secundario">
                        <div class="relative inline-flex items-center">
                            <span
                                class="pointer-events-none absolute left-2.5 h-2 w-2 rounded-full"
                                :class="(user.resident_type || 'inquilino') === 'residente' ? 'bg-emerald-500' : 'bg-slate-400'"
                            ></span>
                            <select
                                :value="user.resident_type || 'inquilino'"
                                @change="changeResidentType(user, $event.target.value)"
                                aria-label="Cambiar rol secundario"
                                class="appearance-none bg-none rounded-full border pl-6 pr-7 py-1 text-xs font-semibold leading-4 cursor-pointer shadow-sm transition-colors focus:outline-none focus:ring-2"
                                :class="(user.resident_type || 'inquilino') === 'residente'
                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100 focus:ring-emerald-500/30 focus:border-emerald-400'
                                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 focus:ring-slate-400/30 focus:border-slate-300'"
                            >
                                <option value="inquilino" class="bg-white text-slate-800 font-medium">Inquilino</option>
                                <option value="residente" class="bg-white text-slate-800 font-medium">Residente</option>
                            </select>
                            <i
                                class="bi bi-chevron-down pointer-events-none absolute right-2.5 text-[10px]"
                                :class="(user.resident_type || 'inquilino') === 'residente' ? 'text-emerald-700' : 'text-slate-500'"
                            ></i>
                        </div>
                    </td>
                    <td class="border px-3 py-2 md:text-center whitespace-nowrap" data-label="Acciones">
                        <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                            <PrimaryButton @click="editUser(user.id)">
                                <i class="bi bi-pencil"></i>
                                Editar
                            </PrimaryButton>
                            <DangerButton v-if="!user.house" @click="deleteUser(user.id)">
                                <i class="bi bi-trash"></i>
                                Borrar
                            </DangerButton>
                        </div>
                    </td>
                </tr>
                <tr v-if="filteredUsers.length === 0">
                    <td colspan="5" class="border px-4 py-4 text-center text-gray-500">
                        No se encontraron usuarios
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>