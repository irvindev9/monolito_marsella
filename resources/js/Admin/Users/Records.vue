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
        return [user.name, user.email, address, user.phone]
            .some((field) => field?.toLowerCase().includes(q));
    });
});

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
    <table class="table-fixed border table-records table-responsive-cards">
        <thead>
            <tr>
                <th class="px-4 py-2">Nombre</th>
                <th class="px-4 py-2">Email</th>
                <th class="px-4 py-2">Domicilio</th>
                <th class="px-4 py-2">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="user in filteredUsers" :key="user.id">
                <td class="border px-4 py-2" data-label="Nombre">
                    {{ user.name }}
                    <span v-if="user.is_primary" class="inline-flex items-center gap-1 text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full ml-1" title="Usuario principal">
                        <i class="bi bi-star-fill"></i> Principal
                    </span>
                </td>
                <td class="border px-4 py-2" data-label="Email">{{ user.email }}</td>
                <td class="border px-4 py-2" data-label="Domicilio">
                    <button
                        v-if="user.house"
                        type="button"
                        class="text-blue-600 hover:underline text-left"
                        @click="store.openAddressDetail(user.house.id)"
                    >
                        {{ `${user.house.street.name} ${user.house.house_number}` }}
                    </button>
                </td>
                <td class="border px-4 py-2 text-center" data-label="Acciones">
                    <PrimaryButton class="m-1" @click="editUser(user.id)">
                        <i class="bi bi-pencil"></i>
                        Editar
                    </PrimaryButton>
                    <DangerButton v-if="!user.house" @click="deleteUser(user.id)">
                        <i class="bi bi-trash"></i>
                        Borrar
                    </DangerButton>
                </td>
            </tr>
            <tr v-if="filteredUsers.length === 0">
                <td colspan="4" class="border px-4 py-4 text-center text-gray-500">
                    No se encontraron usuarios
                </td>
            </tr>
        </tbody>
    </table>
</template>