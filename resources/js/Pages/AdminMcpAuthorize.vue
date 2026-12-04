<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import axios from 'axios';

const props = defineProps({
    code: {
        type: String,
        default: '',
    },
});

const submitting = ref(false);
const approved = ref(false);
const message = ref('');
const error = ref('');

async function authorizeMcp() {
    if (!props.code || submitting.value) return;
    submitting.value = true;
    error.value = '';
    try {
        const { data } = await axios.post('/api/mcp/auth/approve', { code: props.code });
        approved.value = true;
        message.value = data.message;
    } catch (err) {
        error.value = err?.response?.data?.message || 'No se pudo autorizar el código.';
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <Head title="Autorizar MCP" />

    <AuthenticatedLayout>
        <div class="max-w-md mx-auto px-4 py-10">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 space-y-4 text-center">
                <div class="w-12 h-12 rounded-full bg-sky-100 text-sky-700 flex items-center justify-center mx-auto text-xl">
                    <i class="bi bi-key-fill"></i>
                </div>

                <h2 class="text-lg font-bold text-gray-900">Autorizar conector MCP de Contabilidad</h2>

                <p class="text-sm text-gray-600">
                    Sesión activa como <strong>{{ $page.props.auth.user.name }}</strong>.
                    Estás autorizando al asistente para subir estados de cuenta preliminares y consultar o crear tipos contables.
                </p>

                <div v-if="code" class="bg-gray-50 border rounded-lg py-2 px-4 font-mono text-base tracking-widest font-bold text-gray-800">
                    {{ code }}
                </div>

                <div v-if="!code" class="bg-rose-50 border border-rose-200 text-rose-700 rounded-lg p-3 text-sm">
                    Falta el código de autorización en el enlace.
                </div>

                <div v-else-if="approved" class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg p-3 text-sm font-medium">
                    {{ message }}
                </div>

                <template v-else>
                    <div v-if="error" class="bg-rose-50 border border-rose-200 text-rose-700 rounded-lg p-3 text-sm">
                        {{ error }}
                    </div>

                    <PrimaryButton :disabled="submitting" @click="authorizeMcp" class="w-full justify-center py-2.5">
                        {{ submitting ? 'Autorizando...' : 'Autorizar acceso MCP' }}
                    </PrimaryButton>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
