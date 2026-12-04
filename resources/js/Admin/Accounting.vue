<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import axios from 'axios';
import { toast } from 'vue3-toastify';
import { useAdminStore } from '@/Stores/adminStore';
import { formatCurrency, formatPeriod } from '@/Utils/accountingFormat';

const store = useAdminStore();

const categories = ref([]);
const statements = ref([]);
const publishedAccountBalance = ref(null);
const selectedPeriod = ref('');
const currentStatement = ref(null);
const categoryBreakdown = ref([]);

const showNewMonthForm = ref(false);
const newMonth = reactive({ period: '', initial_balance: '' });

const showCategoriesModal = ref(false);
const newCategoryName = ref('');

const initialBalanceDraft = ref(0);

const search = ref('');
const filterCategory = ref('');
const filterDirection = ref('all');

const showMovementForm = ref(false);
const editingMovementId = ref(null);
const movementForm = reactive({
    movement_date: '',
    type: 'expense',
    accounting_category_id: '',
    amount: '',
    normalized_concept: '',
    original_concept: '',
    is_unlocked: false,
});

const filteredMovements = computed(() => {
    const list = currentStatement.value?.movements || [];
    const q = search.value.trim().toLowerCase();

    return list.filter((m) => {
        if (filterDirection.value !== 'all' && m.type !== filterDirection.value) return false;
        if (filterCategory.value && Number(m.accounting_category_id) !== Number(filterCategory.value)) return false;
        if (q) {
            const haystack = [m.normalized_concept, m.original_concept, m.category?.name, m.movement_date]
                .filter(Boolean)
                .join(' ')
                .toLowerCase();
            if (!haystack.includes(q)) return false;
        }
        return true;
    });
});

async function fetchOverview(targetPeriod = null) {
    const [{ data: catData }, { data: stmtData }] = await Promise.all([
        axios.get('/api/accounting/categories'),
        axios.get('/api/accounting/statements'),
    ]);

    categories.value = catData;
    statements.value = stmtData.statements || [];
    publishedAccountBalance.value = stmtData.published_account_balance;

    const periodToLoad = targetPeriod || selectedPeriod.value || statements.value[0]?.period || '';
    if (periodToLoad) {
        selectedPeriod.value = periodToLoad;
        await fetchStatementDetail(periodToLoad);
    } else {
        currentStatement.value = null;
        categoryBreakdown.value = [];
    }
}

async function fetchStatementDetail(period) {
    if (!period) return;
    const { data } = await axios.get(`/api/accounting/statements/${period}`);
    currentStatement.value = data.statement;
    categoryBreakdown.value = data.category_breakdown || [];
    initialBalanceDraft.value = data.statement.initial_balance;
}

onMounted(async () => {
    store.setIsLoading(true);
    try {
        await fetchOverview();
    } catch {
        toast.error('No se pudo cargar la contabilidad');
    } finally {
        store.setIsLoading(false);
    }
});

async function selectPeriod(period) {
    selectedPeriod.value = period;
    showMovementForm.value = false;
    store.setIsLoading(true);
    try {
        await fetchStatementDetail(period);
    } catch {
        toast.error('Error al cargar el mes seleccionado');
    } finally {
        store.setIsLoading(false);
    }
}

async function createMonth() {
    if (!newMonth.period) {
        toast.error('Selecciona el mes');
        return;
    }
    store.setIsLoading(true);
    try {
        await axios.post('/api/accounting/statements', {
            period: newMonth.period,
            initial_balance: Number(newMonth.initial_balance || 0),
        });
        toast.success('Mes creado en versión preliminar');
        const createdPeriod = newMonth.period;
        newMonth.period = '';
        newMonth.initial_balance = '';
        showNewMonthForm.value = false;
        await fetchOverview(createdPeriod);
    } catch (error) {
        toast.error(error?.response?.data?.message || 'No se pudo crear el mes');
    } finally {
        store.setIsLoading(false);
    }
}

async function addCategory() {
    if (!newCategoryName.value.trim()) return;
    try {
        await axios.post('/api/accounting/categories', { name: newCategoryName.value.trim() });
        newCategoryName.value = '';
        toast.success('Tipo agregado');
        const { data } = await axios.get('/api/accounting/categories');
        categories.value = data;
    } catch (error) {
        toast.error(error?.response?.data?.message || 'No se pudo agregar el tipo');
    }
}

async function saveInitialBalance() {
    if (!currentStatement.value) return;
    store.setIsLoading(true);
    try {
        await axios.put(`/api/accounting/statements/${currentStatement.value.id}`, {
            initial_balance: Number(initialBalanceDraft.value || 0),
        });
        toast.success('Saldo inicial actualizado y totales recalculados');
        await fetchOverview(currentStatement.value.period);
    } catch {
        toast.error('Error al actualizar saldo inicial');
    } finally {
        store.setIsLoading(false);
    }
}

async function togglePublish(newStatus) {
    if (!currentStatement.value) return;
    store.setIsLoading(true);
    try {
        await axios.put(`/api/accounting/statements/${currentStatement.value.id}`, {
            status: newStatus,
        });
        toast.success(newStatus === 'published' ? 'Estado de cuenta publicado' : 'Estado regresado a preliminar');
        await fetchOverview(currentStatement.value.period);
    } catch {
        toast.error('No se pudo actualizar el estado');
    } finally {
        store.setIsLoading(false);
    }
}

function openAddMovement() {
    editingMovementId.value = null;
    const defaultDate = currentStatement.value ? `${currentStatement.value.period}-01` : '';
    Object.assign(movementForm, {
        movement_date: defaultDate,
        type: 'expense',
        accounting_category_id: categories.value[0]?.id || '',
        amount: '',
        normalized_concept: '',
        original_concept: '',
        is_unlocked: false,
    });
    showMovementForm.value = true;
}

function openEditMovement(m) {
    editingMovementId.value = m.id;
    Object.assign(movementForm, {
        movement_date: m.movement_date,
        type: m.type,
        accounting_category_id: m.accounting_category_id,
        amount: m.amount,
        normalized_concept: m.normalized_concept,
        original_concept: m.original_concept || '',
        is_unlocked: !!m.is_unlocked,
    });
    showMovementForm.value = true;
}

async function saveMovement() {
    if (!currentStatement.value) return;
    store.setIsLoading(true);
    try {
        const payload = {
            movement_date: movementForm.movement_date,
            type: movementForm.type,
            accounting_category_id: Number(movementForm.accounting_category_id),
            amount: Number(movementForm.amount),
            normalized_concept: movementForm.normalized_concept,
            original_concept: movementForm.original_concept || null,
            is_unlocked: !!movementForm.is_unlocked,
        };

        if (editingMovementId.value) {
            await axios.put(`/api/accounting/movements/${editingMovementId.value}`, payload);
            toast.success('Movimiento actualizado');
        } else {
            await axios.post(`/api/accounting/statements/${currentStatement.value.id}/movements`, payload);
            toast.success('Movimiento agregado');
        }

        showMovementForm.value = false;
        await fetchOverview(currentStatement.value.period);
    } catch (error) {
        toast.error(error?.response?.data?.message || 'Error al guardar el movimiento');
    } finally {
        store.setIsLoading(false);
    }
}

async function toggleUnlock(m) {
    const previous = m.is_unlocked;
    m.is_unlocked = !previous;
    try {
        await axios.put(`/api/accounting/movements/${m.id}`, { is_unlocked: m.is_unlocked });
        toast.success(m.is_unlocked ? 'Concepto desbloqueado para residentes' : 'Concepto oculto para residentes');
    } catch {
        m.is_unlocked = previous;
        toast.error('No se pudo cambiar la visibilidad');
    }
}

async function deleteMovement(m) {
    store.setIsLoading(true);
    try {
        await axios.delete(`/api/accounting/movements/${m.id}`);
        toast.success('Movimiento eliminado');
        await fetchOverview(currentStatement.value.period);
    } catch {
        toast.error('Error al eliminar movimiento');
    } finally {
        store.setIsLoading(false);
    }
}
</script>

<template>
    <Head title="Contabilidad" />

    <div class="pb-8 space-y-4">
        <!-- Header & Controls -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-3">
            <h4 class="font-bold text-lg">Contabilidad</h4>

            <div class="flex flex-wrap items-center gap-2">
                <select
                    v-if="statements.length > 0"
                    :value="selectedPeriod"
                    @change="selectPeriod($event.target.value)"
                    class="border border-gray-300 rounded pl-3 pr-9 py-1.5 text-sm font-medium bg-white"
                >
                    <option v-for="s in statements" :key="s.id" :value="s.period">
                        {{ formatPeriod(s.period) }} ({{ s.status === 'published' ? 'Publicado' : 'Preliminar' }})
                    </option>
                </select>

                <button
                    type="button"
                    @click="showNewMonthForm = !showNewMonthForm"
                    class="px-3 py-1.5 rounded bg-slate-800 text-white text-xs font-semibold hover:bg-slate-700 transition"
                >
                    <i class="bi bi-plus-lg"></i> Nuevo mes
                </button>

                <button
                    type="button"
                    @click="showCategoriesModal = !showCategoriesModal"
                    class="px-3 py-1.5 rounded border border-gray-300 text-gray-700 text-xs font-semibold hover:bg-gray-50 transition"
                >
                    <i class="bi bi-tags"></i> Tipos ({{ categories.length }})
                </button>
            </div>
        </div>

        <!-- Create Month Panel -->
        <div v-if="showNewMonthForm" class="p-4 border rounded-lg bg-slate-50 space-y-3">
            <h5 class="font-bold text-sm">Crear mes manualmente (preliminar)</h5>
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-xs font-semibold mb-1">Mes (YYYY-MM)</label>
                    <input v-model="newMonth.period" type="month" class="border rounded px-3 py-1.5 text-sm bg-white" />
                </div>
                <div>
                    <label class="block text-xs font-semibold mb-1">Saldo inicial</label>
                    <input v-model="newMonth.initial_balance" type="number" step="0.01" placeholder="0.00" class="border rounded px-3 py-1.5 text-sm bg-white" />
                </div>
                <PrimaryButton @click="createMonth">Crear</PrimaryButton>
                <DangerButton @click="showNewMonthForm = false">Cancelar</DangerButton>
            </div>
        </div>

        <!-- Categories Manager Panel -->
        <div v-if="showCategoriesModal" class="p-4 border rounded-lg bg-slate-50 space-y-3">
            <div class="flex items-center justify-between">
                <h5 class="font-bold text-sm">Tipos de movimiento</h5>
                <button type="button" @click="showCategoriesModal = false" class="text-xs text-gray-500 hover:text-gray-800">Cerrar</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <span
                    v-for="cat in categories"
                    :key="cat.id"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-white border border-gray-200"
                >
                    {{ cat.name }}
                    <span class="text-gray-400">({{ cat.movements_count ?? 0 }})</span>
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <input
                    v-model="newCategoryName"
                    type="text"
                    placeholder="Nuevo tipo (ej. Seguridad)"
                    class="border rounded px-3 py-1.5 text-sm bg-white w-64"
                    @keyup.enter="addCategory"
                />
                <PrimaryButton @click="addCategory">Agregar tipo</PrimaryButton>
            </div>
        </div>

        <!-- Empty state -->
        <div v-if="!currentStatement" class="border rounded-lg p-8 text-center text-gray-500 text-sm">
            No hay estados de cuenta registrados todavía. Crea uno con <strong>+ Nuevo mes</strong> o impórtalo desde el MCP.
        </div>

        <template v-else>
            <!-- Approval / Status Banner -->
            <div
                v-if="currentStatement.status === 'draft'"
                class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-lg border border-amber-300 bg-amber-50 text-amber-900"
            >
                <div class="text-sm">
                    <span class="font-bold">Versión preliminar</span> — Aún no visible para los residentes. Revisa y desbloquea los conceptos que desees antes o después de publicar.
                </div>
                <button
                    type="button"
                    @click="togglePublish('published')"
                    class="px-4 py-1.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition"
                >
                    <i class="bi bi-check-circle"></i> Aprobar y publicar
                </button>
            </div>

            <div
                v-else
                class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-900"
            >
                <div class="text-sm">
                    <span class="font-bold"><i class="bi bi-check-circle-fill"></i> Publicado</span>
                    <span v-if="currentStatement.approver" class="text-xs ml-2 text-emerald-700">
                        Aprobado por {{ currentStatement.approver.name }}
                    </span>
                </div>
                <button
                    type="button"
                    @click="togglePublish('draft')"
                    class="px-3 py-1.5 rounded border border-emerald-300 bg-white hover:bg-emerald-100 text-emerald-800 text-xs font-semibold transition"
                >
                    Cambiar a preliminar
                </button>
            </div>

            <!-- KPI Strip -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                <div class="border rounded-lg p-3 bg-slate-800 text-white">
                    <div class="text-xs text-slate-300">Saldo actual publicado</div>
                    <div class="text-lg font-bold tabular-nums mt-1">
                        {{ publishedAccountBalance !== null ? formatCurrency(publishedAccountBalance) : '—' }}
                    </div>
                </div>

                <div class="border rounded-lg p-3 bg-white">
                    <div class="text-xs text-gray-500 mb-1">Saldo inicial del mes</div>
                    <div class="flex items-center gap-1">
                        <input
                            v-model="initialBalanceDraft"
                            type="number"
                            step="0.01"
                            class="border rounded px-2 py-1 text-sm font-bold tabular-nums w-full"
                        />
                        <button
                            type="button"
                            @click="saveInitialBalance"
                            title="Guardar saldo inicial"
                            class="px-2 py-1 rounded bg-slate-800 text-white text-xs hover:bg-slate-700 shrink-0"
                        >
                            <i class="bi bi-check-lg"></i>
                        </button>
                    </div>
                </div>

                <div class="border rounded-lg p-3 bg-emerald-50 border-emerald-200">
                    <div class="text-xs text-emerald-700">Total ingresos (+)</div>
                    <div class="text-lg font-bold text-emerald-700 tabular-nums mt-1">
                        +{{ formatCurrency(currentStatement.total_income) }}
                    </div>
                </div>

                <div class="border rounded-lg p-3 bg-rose-50 border-rose-200">
                    <div class="text-xs text-rose-700">Total egresos (-)</div>
                    <div class="text-lg font-bold text-rose-700 tabular-nums mt-1">
                        -{{ formatCurrency(currentStatement.total_expense) }}
                    </div>
                </div>

                <div class="border rounded-lg p-3 bg-white col-span-2 lg:col-span-1">
                    <div class="text-xs text-gray-500">Saldo final calculado</div>
                    <div class="text-lg font-bold text-gray-900 tabular-nums mt-1">
                        {{ formatCurrency(currentStatement.final_balance) }}
                    </div>
                </div>
            </div>

            <!-- 2 Desktop Informative Tables (collapsible on mobile) -->
            <div class="hidden lg:grid lg:grid-cols-2 gap-4">
                <div class="border rounded-lg p-3 bg-white">
                    <h5 class="font-bold text-sm mb-2">Resumen por tipo ({{ formatPeriod(currentStatement.period) }})</h5>
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-gray-50 text-gray-600">
                                <th class="border px-2 py-1.5 text-left">Tipo</th>
                                <th class="border px-2 py-1.5 text-center">Movs</th>
                                <th class="border px-2 py-1.5 text-right">Ingresos</th>
                                <th class="border px-2 py-1.5 text-right">Egresos</th>
                                <th class="border px-2 py-1.5 text-right">% Gasto</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in categoryBreakdown" :key="row.category_id">
                                <td class="border px-2 py-1.5 font-medium">{{ row.category_name }}</td>
                                <td class="border px-2 py-1.5 text-center">{{ row.movements_count }}</td>
                                <td class="border px-2 py-1.5 text-right tabular-nums text-emerald-700">
                                    {{ row.income > 0 ? formatCurrency(row.income) : '—' }}
                                </td>
                                <td class="border px-2 py-1.5 text-right tabular-nums text-rose-700">
                                    {{ row.expense > 0 ? formatCurrency(row.expense) : '—' }}
                                </td>
                                <td class="border px-2 py-1.5 text-right tabular-nums">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <div class="w-14 bg-gray-100 rounded-full h-1.5 overflow-hidden">
                                            <div class="bg-rose-500 h-full" :style="{ width: `${row.expense_percent}%` }"></div>
                                        </div>
                                        <span>{{ row.expense_percent }}%</span>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="categoryBreakdown.length === 0">
                                <td colspan="5" class="border px-2 py-3 text-center text-gray-400">Sin movimientos</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="border rounded-lg p-3 bg-white">
                    <h5 class="font-bold text-sm mb-2">Histórico mensual</h5>
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-gray-50 text-gray-600">
                                <th class="border px-2 py-1.5 text-left">Mes</th>
                                <th class="border px-2 py-1.5 text-right">Inicial</th>
                                <th class="border px-2 py-1.5 text-right">Ingresos</th>
                                <th class="border px-2 py-1.5 text-right">Egresos</th>
                                <th class="border px-2 py-1.5 text-right">Neto</th>
                                <th class="border px-2 py-1.5 text-right">Final</th>
                                <th class="border px-2 py-1.5 text-center">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="s in statements"
                                :key="s.id"
                                @click="selectPeriod(s.period)"
                                class="cursor-pointer hover:bg-sky-50"
                                :class="s.period === currentStatement.period ? 'bg-sky-50 font-semibold' : ''"
                            >
                                <td class="border px-2 py-1.5">{{ formatPeriod(s.period) }}</td>
                                <td class="border px-2 py-1.5 text-right tabular-nums">{{ formatCurrency(s.initial_balance) }}</td>
                                <td class="border px-2 py-1.5 text-right tabular-nums text-emerald-700">{{ formatCurrency(s.total_income) }}</td>
                                <td class="border px-2 py-1.5 text-right tabular-nums text-rose-700">{{ formatCurrency(s.total_expense) }}</td>
                                <td
                                    class="border px-2 py-1.5 text-right tabular-nums"
                                    :class="(s.total_income - s.total_expense) >= 0 ? 'text-emerald-700' : 'text-rose-700'"
                                >
                                    {{ formatCurrency(s.total_income - s.total_expense) }}
                                </td>
                                <td class="border px-2 py-1.5 text-right tabular-nums">{{ formatCurrency(s.final_balance) }}</td>
                                <td class="border px-2 py-1.5 text-center">
                                    <span
                                        class="px-1.5 py-0.5 rounded text-[11px]"
                                        :class="s.status === 'published' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                                    >
                                        {{ s.status === 'published' ? 'Publicado' : 'Preliminar' }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <details class="lg:hidden border rounded-lg p-3 bg-white">
                <summary class="text-sm font-bold cursor-pointer">Ver resumen por tipo e histórico</summary>
                <div class="mt-3 space-y-4 text-xs">
                    <div>
                        <div class="font-bold mb-1">Por tipo</div>
                        <div v-for="row in categoryBreakdown" :key="row.category_id" class="flex justify-between py-1 border-b">
                            <span>{{ row.category_name }} ({{ row.movements_count }})</span>
                            <span class="tabular-nums">
                                <span v-if="row.income > 0" class="text-emerald-700 mr-2">+{{ formatCurrency(row.income) }}</span>
                                <span v-if="row.expense > 0" class="text-rose-700">-{{ formatCurrency(row.expense) }}</span>
                            </span>
                        </div>
                    </div>
                    <div>
                        <div class="font-bold mb-1">Histórico</div>
                        <div
                            v-for="s in statements"
                            :key="s.id"
                            @click="selectPeriod(s.period)"
                            class="flex justify-between py-1 border-b cursor-pointer"
                        >
                            <span>{{ formatPeriod(s.period) }} ({{ s.status === 'published' ? 'Pub' : 'Prel' }})</span>
                            <span class="font-semibold tabular-nums">{{ formatCurrency(s.final_balance) }}</span>
                        </div>
                    </div>
                </div>
            </details>

            <!-- Movements Toolbar -->
            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                <div class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Buscar concepto o referencia..."
                        class="border rounded px-3 py-1.5 text-sm w-56"
                    />
                    <select v-model="filterCategory" class="border rounded pl-2.5 pr-8 py-1.5 text-sm bg-white">
                        <option value="">Todos los tipos</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                    </select>
                    <select v-model="filterDirection" class="border rounded pl-2.5 pr-8 py-1.5 text-sm bg-white">
                        <option value="all">Ingresos y egresos</option>
                        <option value="income">Solo ingresos</option>
                        <option value="expense">Solo egresos</option>
                    </select>
                </div>

                <PrimaryButton @click="openAddMovement">
                    <i class="bi bi-plus-lg"></i> Agregar movimiento
                </PrimaryButton>
            </div>

            <!-- Add / Edit Movement Form -->
            <div v-if="showMovementForm" class="p-4 border rounded-lg bg-slate-50 space-y-3">
                <h5 class="font-bold text-sm">
                    {{ editingMovementId ? 'Editar movimiento' : 'Agregar movimiento' }}
                </h5>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Fecha</label>
                        <input v-model="movementForm.movement_date" type="date" class="w-full border rounded px-2.5 py-1.5 text-sm bg-white" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Dirección</label>
                        <select v-model="movementForm.type" class="w-full border rounded pl-2.5 pr-8 py-1.5 text-sm bg-white">
                            <option value="expense">Egreso</option>
                            <option value="income">Ingreso</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Tipo</label>
                        <select v-model="movementForm.accounting_category_id" class="w-full border rounded pl-2.5 pr-8 py-1.5 text-sm bg-white">
                            <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Monto</label>
                        <input v-model="movementForm.amount" type="number" step="0.01" min="0.01" class="w-full border rounded px-2.5 py-1.5 text-sm bg-white" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold mb-1">Concepto normalizado (visible si se desbloquea)</label>
                        <input
                            v-model="movementForm.normalized_concept"
                            type="text"
                            placeholder="Ej. Jardinería mensual noviembre"
                            class="w-full border rounded px-2.5 py-1.5 text-sm bg-white"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold mb-1">Concepto original del PDF (solo admin)</label>
                        <input
                            v-model="movementForm.original_concept"
                            type="text"
                            placeholder="Referencia cruda del estado de cuenta"
                            class="w-full border rounded px-2.5 py-1.5 text-sm bg-white"
                        />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                        <input v-model="movementForm.is_unlocked" type="checkbox" class="w-4 h-4" />
                        <span>Mostrar concepto normalizado a residentes</span>
                    </label>
                    <div class="flex gap-2">
                        <DangerButton @click="showMovementForm = false">Cancelar</DangerButton>
                        <PrimaryButton @click="saveMovement">Guardar movimiento</PrimaryButton>
                    </div>
                </div>
            </div>

            <!-- Movements Table -->
            <table class="border table-records table-responsive-cards text-sm">
                <thead>
                    <tr>
                        <th class="px-3 py-2 text-left">Fecha</th>
                        <th class="px-3 py-2 text-left">Tipo</th>
                        <th class="px-3 py-2 text-left">Concepto</th>
                        <th class="px-3 py-2 text-right">Monto</th>
                        <th class="px-3 py-2 text-center">Concepto público</th>
                        <th class="px-3 py-2 text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="m in filteredMovements" :key="m.id">
                        <td class="border px-3 py-2 whitespace-nowrap tabular-nums" data-label="Fecha">
                            {{ m.movement_date }}
                        </td>
                        <td class="border px-3 py-2" data-label="Tipo">
                            <div class="font-medium">{{ m.category?.name }}</div>
                            <span
                                class="inline-block text-[11px] px-1.5 py-0.5 rounded"
                                :class="m.type === 'income' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
                            >
                                {{ m.type === 'income' ? 'Ingreso' : 'Egreso' }}
                            </span>
                        </td>
                        <td class="border px-3 py-2" data-label="Concepto">
                            <div class="font-medium text-gray-900">{{ m.normalized_concept }}</div>
                            <div v-if="m.original_concept" class="text-xs text-gray-400 font-mono break-all mt-0.5">
                                PDF: {{ m.original_concept }}
                            </div>
                        </td>
                        <td
                            class="border px-3 py-2 text-right font-semibold tabular-nums whitespace-nowrap"
                            :class="m.type === 'income' ? 'text-emerald-700' : 'text-rose-700'"
                            data-label="Monto"
                        >
                            {{ m.type === 'income' ? '+' : '-' }}{{ formatCurrency(m.amount) }}
                        </td>
                        <td class="border px-3 py-2 text-center" data-label="Concepto público">
                            <button
                                type="button"
                                @click="toggleUnlock(m)"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold transition"
                                :class="m.is_unlocked
                                    ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200'
                                    : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                            >
                                <i :class="m.is_unlocked ? 'bi bi-unlock-fill' : 'bi bi-lock-fill'"></i>
                                {{ m.is_unlocked ? 'Desbloqueado' : 'Oculto' }}
                            </button>
                        </td>
                        <td class="border px-3 py-2 text-center whitespace-nowrap" data-label="Acciones">
                            <PrimaryButton class="m-0.5" @click="openEditMovement(m)">
                                <i class="bi bi-pencil"></i>
                            </PrimaryButton>
                            <DangerButton class="m-0.5" @click="deleteMovement(m)">
                                <i class="bi bi-trash"></i>
                            </DangerButton>
                        </td>
                    </tr>
                    <tr v-if="filteredMovements.length === 0">
                        <td colspan="6" class="border px-4 py-6 text-center text-gray-500">
                            No hay movimientos que coincidan con el filtro.
                        </td>
                    </tr>
                </tbody>
            </table>
        </template>
    </div>
</template>
