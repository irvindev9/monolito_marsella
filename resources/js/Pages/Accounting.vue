<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import axios from 'axios';
import { formatCurrency, formatPeriod, formatShortDate } from '@/Utils/accountingFormat';

const loading = ref(true);
const error = ref(null);
const authorized = ref(false);
const blockedMessage = ref('');
const accountBalance = ref(null);
const latestPeriod = ref(null);
const availablePeriods = ref([]);
const selectedPeriod = ref('');
const statement = ref(null);
const directionFilter = ref('all');

const filteredMovements = computed(() => {
    const movements = statement.value?.movements || [];
    if (directionFilter.value === 'all') return movements;
    return movements.filter((m) => m.type === directionFilter.value);
});

const groupedMovements = computed(() => {
    const groups = new Map();
    for (const m of filteredMovements.value) {
        const key = `${m.type}:${m.category_name}`;
        if (!groups.has(key)) {
            groups.set(key, {
                key,
                type: m.type,
                category_name: m.category_name,
                total: 0,
                movements: [],
            });
        }
        const group = groups.get(key);
        group.total = Math.round((group.total + Number(m.amount || 0)) * 100) / 100;
        group.movements.push(m);
    }
    return Array.from(groups.values()).sort((a, b) => b.total - a.total);
});

async function fetchAccounting(period = '') {
    loading.value = true;
    error.value = null;
    try {
        const params = period ? { period } : {};
        const { data } = await axios.get('/api/accounting/public', { params });
        authorized.value = !!data.authorized;

        if (!data.authorized) {
            blockedMessage.value = data.message;
            return;
        }

        accountBalance.value = data.account_balance;
        latestPeriod.value = data.latest_period;
        availablePeriods.value = data.available_periods || [];
        statement.value = data.statement;
        selectedPeriod.value = data.statement?.period || '';
    } catch {
        error.value = 'No se pudo cargar la información de contabilidad.';
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    fetchAccounting();
});
</script>

<template>
    <Head title="Contabilidad" />

    <AuthenticatedLayout>
        <div class="max-w-lg mx-auto px-4 py-5 space-y-4">
            <div v-if="loading" class="bg-white rounded-xl p-6 shadow-sm border border-gray-100 text-center text-sm text-gray-500">
                Cargando información contable...
            </div>

            <div v-else-if="error" class="bg-rose-50 border border-rose-200 text-rose-800 rounded-xl p-4 text-sm text-center">
                {{ error }}
            </div>

            <!-- Inquilino / Unauthorized -->
            <div v-else-if="!authorized" class="bg-white rounded-xl p-6 shadow-sm border border-amber-200 text-center space-y-3">
                <div class="w-12 h-12 rounded-full bg-amber-100 text-amber-700 flex items-center justify-center mx-auto text-xl">
                    <i class="bi bi-shield-lock"></i>
                </div>
                <h2 class="text-base font-bold text-gray-900">
                    Información exclusiva para residentes
                </h2>
                <p class="text-sm text-gray-600 leading-relaxed">
                    {{ blockedMessage }}
                </p>
            </div>

            <!-- Residente / Authorized -->
            <template v-else>
                <!-- Hero Card: Total Account Balance -->
                <div class="bg-black text-white rounded-xl p-5 shadow-sm">
                    <div class="text-xs uppercase tracking-wider text-sky-200 font-semibold">
                        Monto total en la cuenta
                    </div>
                    <div class="text-3xl font-bold tabular-nums mt-1">
                        {{ accountBalance !== null ? formatCurrency(accountBalance) : '—' }}
                    </div>
                    <div class="text-xs text-sky-100 mt-1.5">
                        {{ latestPeriod ? `Corte: ${formatPeriod(latestPeriod)}` : 'Aún no hay estados de cuenta publicados' }}
                    </div>
                </div>

                <!-- Month Filter & Monthly Summary -->
                <div v-if="availablePeriods.length > 0 && statement" class="bg-white rounded-xl p-4 shadow-sm border border-gray-100 space-y-3">
                    <div>
                        <label for="period-filter" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1">
                            Mes a consultar
                        </label>
                        <select
                            id="period-filter"
                            v-model="selectedPeriod"
                            @change="fetchAccounting(selectedPeriod)"
                            class="w-full border border-gray-300 rounded-lg pl-3 pr-9 py-2 text-sm font-medium text-gray-800 bg-white focus:ring-1 focus:ring-blue-600 outline-none"
                        >
                            <option v-for="period in availablePeriods" :key="period" :value="period">
                                {{ formatPeriod(period) }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-1 text-xs">
                        <div class="bg-gray-50 rounded-lg p-2.5">
                            <div class="text-gray-500">Saldo inicial</div>
                            <div class="font-bold text-gray-800 tabular-nums mt-0.5">{{ formatCurrency(statement.initial_balance) }}</div>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-2.5">
                            <div class="text-gray-500">Cierre del mes</div>
                            <div class="font-bold text-gray-900 tabular-nums mt-0.5">{{ formatCurrency(statement.final_balance) }}</div>
                        </div>
                        <div class="bg-emerald-50 rounded-lg p-2.5">
                            <div class="text-emerald-700">Ingresos</div>
                            <div class="font-bold text-emerald-700 tabular-nums mt-0.5">+{{ formatCurrency(statement.total_income) }}</div>
                        </div>
                        <div class="bg-rose-50 rounded-lg p-2.5">
                            <div class="text-rose-700">Egresos</div>
                            <div class="font-bold text-rose-700 tabular-nums mt-0.5">-{{ formatCurrency(statement.total_expense) }}</div>
                        </div>
                    </div>
                </div>

                <!-- Movements Breakdown -->
                <div v-if="statement" class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="p-4 border-b border-gray-100 space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-gray-900">Desglose de movimientos</h3>
                            <span class="text-xs text-gray-500">
                                {{ groupedMovements.length }} {{ groupedMovements.length === 1 ? 'tipo' : 'tipos' }} · {{ filteredMovements.length }} movs
                            </span>
                        </div>

                        <div class="flex gap-1 p-1 bg-gray-100 rounded-lg text-xs font-semibold">
                            <button
                                type="button"
                                @click="directionFilter = 'all'"
                                class="flex-1 py-1.5 rounded-md transition"
                                :class="directionFilter === 'all' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600'"
                            >
                                Todos
                            </button>
                            <button
                                type="button"
                                @click="directionFilter = 'income'"
                                class="flex-1 py-1.5 rounded-md transition"
                                :class="directionFilter === 'income' ? 'bg-white text-emerald-700 shadow-sm' : 'text-gray-600'"
                            >
                                Ingresos
                            </button>
                            <button
                                type="button"
                                @click="directionFilter = 'expense'"
                                class="flex-1 py-1.5 rounded-md transition"
                                :class="directionFilter === 'expense' ? 'bg-white text-rose-700 shadow-sm' : 'text-gray-600'"
                            >
                                Egresos
                            </button>
                        </div>
                    </div>

                    <div v-if="filteredMovements.length === 0" class="p-6 text-center text-sm text-gray-500">
                        No hay movimientos en esta vista.
                    </div>

                    <div v-else class="divide-y divide-gray-100">
                        <details
                            v-for="group in groupedMovements"
                            :key="`${selectedPeriod}-${directionFilter}-${group.key}`"
                            class="group"
                        >
                            <summary class="px-4 py-3 flex items-center justify-between gap-3 cursor-pointer select-none list-none [&::-webkit-details-marker]:hidden hover:bg-gray-50/70 transition">
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-gray-900 truncate">
                                        {{ group.category_name }}
                                    </div>
                                    <div class="text-xs text-gray-500 mt-0.5">
                                        {{ group.movements.length }} {{ group.movements.length === 1 ? 'movimiento' : 'movimientos' }}
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <span
                                        class="text-sm font-bold tabular-nums whitespace-nowrap"
                                        :class="group.type === 'income' ? 'text-emerald-600' : 'text-rose-600'"
                                    >
                                        {{ group.type === 'income' ? '+' : '-' }}{{ formatCurrency(group.total) }}
                                    </span>
                                    <i class="bi bi-chevron-down text-xs text-gray-400 transition-transform duration-150 group-open:rotate-180"></i>
                                </div>
                            </summary>

                            <ul class="bg-gray-50/70 border-t border-gray-100 divide-y divide-gray-100">
                                <li v-for="m in group.movements" :key="m.id" class="px-4 py-2.5 flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <span class="text-xs font-medium text-gray-500 tabular-nums">
                                            {{ formatShortDate(m.movement_date) }}
                                        </span>
                                        <p
                                            class="text-sm break-words mt-0.5"
                                            :class="m.is_unlocked && m.concept ? 'text-gray-800' : 'text-gray-500'"
                                        >
                                            {{ m.is_unlocked && m.concept ? m.concept : m.category_name }}
                                        </p>
                                    </div>

                                    <div
                                        class="text-sm font-medium tabular-nums whitespace-nowrap shrink-0"
                                        :class="m.type === 'income' ? 'text-emerald-600' : 'text-rose-600'"
                                    >
                                        {{ m.type === 'income' ? '+' : '-' }}{{ formatCurrency(m.amount) }}
                                    </div>
                                </li>
                            </ul>
                        </details>
                    </div>
                </div>

                <div v-else class="bg-white rounded-xl p-6 shadow-sm border border-gray-100 text-center text-sm text-gray-500">
                    Todavía no hay estados de cuenta publicados para consultar.
                </div>
            </template>
        </div>
    </AuthenticatedLayout>
</template>
