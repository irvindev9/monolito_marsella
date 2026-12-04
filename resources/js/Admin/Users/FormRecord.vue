<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { ref, onMounted, computed, reactive } from 'vue';
import { useAdminStore } from '@/Stores/adminStore';
import { toast } from 'vue3-toastify';

const props = defineProps({
    editUser: {
        type: Object,
        default: null,
    },
});

const store = useAdminStore();

const address = ref('');
const addresses = ref([]);
const selectAddress = ref(0);
const emit = defineEmits(['close']);

onMounted(async () => {
    store.setIsLoading(true);
    const { data } = await axios.get('/api/addresses');
    store.setIsLoading(false);
    addresses.value = data.map(address => {
        return {
            id: address.id,
            address: `${address.street.name} ${address.house_number}`
        }
    });

    if (props.editUser.house_id) {
        setAddress(props.editUser.house_id);
    }
    if (!props.editUser.resident_type) {
        props.editUser.resident_type = 'inquilino';
    }
});

const filterAddress = computed(() => {
    return address.value.length > 0 ? addresses.value.filter(item => item.address.toLowerCase().includes(address.value.toLowerCase())) : [];
});

function setAddress(id) {
    selectAddress.value = id;
    if (id > 0) {
        address.value = addresses.value.find(item => item.id === id).address;
    }
}

function validateAddress() {
    selectAddress.value = 0;

    if (filterAddress.value.length === 1 && address.value.toLowerCase() === filterAddress.value[0].address.toLowerCase()) {
        selectAddress.value = filterAddress.value[0].id;
        address.value = filterAddress.value[0].address;
    }
}

async function saveAddress() {
    if (address.value.trim() !== '' && selectAddress.value === 0) {
        toast.error('Debes seleccionar una dirección válida');
        return;
    }

    const payload = {
        phone: props.editUser.phone,
        password: props.editUser.password,
        is_primary: props.editUser.is_primary ?? false,
        resident_type: props.editUser.resident_type || 'inquilino',
    };

    if (selectAddress.value > 0) {
        payload.house_id = selectAddress.value;
    }

    await axios.put(`/api/users/${props.editUser.id}`, payload);

    toast.success('Usuario actualizado');

    emit('close');
}
</script>

<template>
    <div>
        <div class="flex">
            <div class="w-1/2 px-1">
                <div class="flex flex-col">
                    <label class="font-bold my-3">
                        Nombre
                    </label>
                    <input type="text" class="border rounded p-2 read-only:bg-gray-100" readonly disabled
                        :value="editUser.name" />
                </div>
            </div>
            <div class="w-1/2 px-1">
                <div class="flex flex-col">
                    <label class="font-bold my-3">
                        Correo
                    </label>
                    <input type="text" class="border rounded p-2 read-only:bg-gray-100" readonly disabled
                        :value="editUser.email" />
                </div>
            </div>
        </div>
        <div class="flex">
            <div class="w-1/2 px-1">
                <div class="flex flex-col">
                    <label class="font-bold my-3">
                        Asignar domicilio
                    </label>
                    <input type="text" class="border rounded p-2 read-only:bg-gray-100" v-model="address"
                        @keyup="validateAddress" />
                    <div class="autocomplete" v-if="filterAddress.length > 0 && !selectAddress">
                        <ul class="autocomplete-items">
                            <li class="autocomplete-item" v-for="(item, index) in filterAddress" :key="index"
                                @click="setAddress(item.id)">
                                {{ item.address }}
                            </li>
                        </ul>
                    </div>
                    <div v-if="selectAddress === 0 && filterAddress.length === 0 && address.length > 0">
                        <span class="text-xs">No hay resultados, agregue el domicilio</span>
                    </div>
                </div>
            </div>
            <div class="w-1/2 px-1">
                <div class="flex flex-col">
                    <label class="font-bold my-3">
                        Teléfono
                    </label>
                    <input type="text" class="border rounded p-2 read-only:bg-gray-100" v-model="editUser.phone" />
                </div>
            </div>
            <div class="w-1/2 px-1">
                <div class="flex flex-col">
                    <label class="font-bold my-3">
                        Nuevo Password
                    </label>
                    <input type="password" class="border rounded p-2 read-only:bg-gray-100" v-model="editUser.password" />
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-6 px-1 my-3">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" v-model="editUser.is_primary" class="w-4 h-4" />
                <span class="font-bold">Usuario principal del domicilio</span>
            </label>
            <div class="flex items-center gap-2">
                <label class="font-bold">Rol secundario (Contabilidad):</label>
                <select v-model="editUser.resident_type" class="border rounded px-3 py-1.5 text-sm">
                    <option value="inquilino">Inquilino</option>
                    <option value="residente">Residente</option>
                </select>
            </div>
        </div>
        <div class="flex flex-row-reverse">
            <PrimaryButton class="mt-1" @click="saveAddress">
                Guardar
            </PrimaryButton>
            <DangerButton class="mt-1 mx-1" @click="emit('close')">
                Cancelar
            </DangerButton>
        </div>
    </div>
</template>