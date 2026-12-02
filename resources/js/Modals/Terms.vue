<script setup>
import { onMounted, ref, computed } from 'vue';
import { VueFinalModal } from 'vue-final-modal';
import { usePage } from '@inertiajs/vue3';
import { fmtLong, MONTHS_ES_LONG } from '@/Utils/dateFormat';

const emit = defineEmits(['close', 'confirm']);
const accept = ref(false);
const submitting = ref(false);

const user = usePage().props.auth.user;
const house = ref(null);
const payment = ref({ fee: '', mdtpr: 7 });

const props = defineProps({
    selectedDate: Date,
});

onMounted(async () => {
    try {
        const [houseRes, paymentRes] = await Promise.all([
            axios.get('/api/house'),
            axios.get('/api/configs/payment'),
        ]);
        house.value = houseRes.data;
        payment.value = paymentRes.data;
    } catch (error) {
        console.log(error);
    }
});

const paymentFee = computed(() => {
    const raw = (payment.value?.fee ?? '').toString().trim();
    if (!raw) return '$300 MXN';
    return /^\d+([.,]\d+)?$/.test(raw) ? `$${raw} MXN` : raw;
});
const daysToPay = computed(() => payment.value?.mdtpr || 7);

const today = new Date();
const year = today.getFullYear();
const monthName = MONTHS_ES_LONG[today.getMonth()];
const day = today.getDate();

const selectedDate = computed(() => new Date(props.selectedDate));
const selectedYear = computed(() => selectedDate.value.getFullYear());
const selectedMonthName = computed(() => MONTHS_ES_LONG[selectedDate.value.getMonth()]);
const selectedDay = computed(() => selectedDate.value.getDate());
const formattedSelectedDate = computed(() => `${fmtLong(selectedDate.value)} de ${selectedYear.value}`);
const houseAddress = computed(() =>
    house.value ? `${house.value.street?.name ?? ''} ${house.value.house_number ?? ''}`.trim() : '—'
);

function handleConfirm() {
    if (!accept.value || submitting.value) return;
    submitting.value = true;
    emit('confirm');
}
</script>

<template>
    <VueFinalModal
        class="flex justify-center items-end sm:items-center p-0 sm:p-4"
        content-class="flex flex-col w-full max-w-xl max-h-[92vh] sm:max-h-[88vh] bg-white rounded-t-2xl sm:rounded-xl shadow-2xl overflow-hidden"
    >
        <!-- Header -->
        <div class="flex items-start justify-between gap-3 px-4 sm:px-6 py-4 border-b border-gray-200 bg-gray-50">
            <div>
                <h2 class="text-lg font-bold text-gray-900 leading-tight">
                    Términos y condiciones
                </h2>
                <p class="text-xs sm:text-sm text-gray-600 mt-0.5 capitalize">
                    Salón Marsella · {{ formattedSelectedDate }}
                </p>
            </div>
            <button
                type="button"
                aria-label="Cerrar"
                class="text-gray-400 hover:text-gray-700 p-1 -mr-1 text-2xl leading-none"
                @click="emit('close')"
            >
                &times;
            </button>
        </div>

        <!-- Scrollable Body -->
        <div class="overflow-y-auto flex-1 px-4 sm:px-6 py-4 space-y-4 text-sm text-gray-700">
            <!-- Summary -->
            <div class="rounded-lg border border-blue-100 bg-blue-50/50 p-4 space-y-3">
                <p class="text-xs font-bold uppercase tracking-wider text-[#2A4B6D]">
                    Resumen de puntos importantes
                </p>
                <ul class="space-y-3">
                    <li class="flex items-start gap-3">
                        <span class="flex-shrink-0 w-8 h-8 rounded-full bg-[#2A4B6D]/10 text-[#2A4B6D] flex items-center justify-center mt-0.5">
                            <i class="bi bi-cash-coin text-base"></i>
                        </span>
                        <p class="leading-relaxed">
                            <strong class="text-gray-900">Cuota de {{ paymentFee }}:</strong>
                            Deberás realizar el pago dentro de los <strong>{{ daysToPay }} días naturales</strong> a partir de la fecha de solicitud de reserva.
                            <em class="text-gray-600">De no cubrirse en ese plazo, la solicitud se cancelará.</em>
                        </p>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="flex-shrink-0 w-8 h-8 rounded-full bg-[#2A4B6D]/10 text-[#2A4B6D] flex items-center justify-center mt-0.5">
                            <i class="bi bi-stars text-base"></i>
                        </span>
                        <p class="leading-relaxed">
                            <strong class="text-gray-900">Limpieza del Salón:</strong>
                            Entregar el Salón limpio y retirar toda la basura <strong>antes de las 12:00 p.m. (mediodía)</strong> del día siguiente al evento,
                            <em class="text-gray-600">enviando evidencia al comité</em>.
                        </p>
                    </li>
                    <li class="flex items-start gap-3">
                        <span class="flex-shrink-0 w-8 h-8 rounded-full bg-[#2A4B6D]/10 text-[#2A4B6D] flex items-center justify-center mt-0.5">
                            <i class="bi bi-volume-down text-base"></i>
                        </span>
                        <p class="leading-relaxed">
                            <strong class="text-gray-900">Música y ruido:</strong>
                            La música a volumen alto está permitida <strong>únicamente hasta las 2:00 a.m.</strong>
                            Después de ese horario podrás continuar <em class="text-gray-600">solo con volumen bajo que permita descansar a los vecinos</em>.
                        </p>
                    </li>
                </ul>
            </div>

            <!-- Collapsible Full Terms -->
            <details class="group rounded-lg border border-gray-200 bg-white">
                <summary class="flex items-center justify-between gap-2 px-4 py-3 cursor-pointer select-none font-semibold text-gray-800 hover:bg-gray-50 rounded-lg list-none">
                    <span class="inline-flex items-center gap-2">
                        <i class="bi bi-file-earmark-text text-[#2A4B6D]"></i>
                        Ver términos y condiciones completos
                    </span>
                    <i class="bi bi-chevron-down text-gray-500 transition-transform duration-200 group-open:rotate-180"></i>
                </summary>

                <div class="px-4 pb-4 pt-3 border-t border-gray-200 space-y-4 text-[13px] sm:text-sm leading-relaxed text-gray-700">
                    <div class="space-y-1">
                        <h3 class="font-bold text-gray-900 text-sm sm:text-base">
                            Contrato de Reservación Marsella
                        </h3>
                        <p>
                            Contrato de reservación para uso de área común que celebran, por una parte, el
                            <strong>Comité de Vecinos Marsella</strong> (en adelante <em>"El Comité de Vecinos"</em>) y, por otra parte,
                            el C. <strong>{{ user.name }}</strong> (en adelante <em>"El Residente"</em>), y de manera conjunta como
                            <em>"Las Partes"</em>, sujetándose a los siguientes antecedentes, declaraciones y cláusulas:
                        </p>
                    </div>

                    <div class="space-y-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-[#2A4B6D]">
                            Antecedentes
                        </h4>
                        <ol class="list-decimal pl-5 space-y-2">
                            <li>
                                <strong>Propiedad:</strong> <em>"El Residente"</em> cuenta con la propiedad del inmueble ubicado en
                                <strong>{{ houseAddress }}</strong> del fraccionamiento <em>"Marsella"</em>, en esta ciudad.
                            </li>
                            <li>
                                <strong>Uso bajo responsabilidad propia:</strong> El uso del <strong>Salón</strong> es por cuenta y riesgo
                                de los residentes y visitantes, por lo que la administración no se hace responsable por accidentes, robo o
                                cualquier otro acontecimiento que ocasione daños o perjuicios.
                            </li>
                        </ol>
                    </div>

                    <div class="space-y-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-[#2A4B6D]">
                            Declaraciones
                        </h4>
                        <p class="font-semibold text-gray-800">I. Declara "El Residente" por su propio derecho:</p>
                        <ul class="list-disc pl-5 space-y-1.5">
                            <li>Ser residente del fraccionamiento, acreditándolo con identificación oficial vigente y comprobante de domicilio.</li>
                            <li>Ostentar actualmente la propiedad del inmueble ubicado en <strong>{{ houseAddress }}</strong> del fraccionamiento <em>"Marsella"</em>.</li>
                            <li>Obligarse a cumplir íntegramente los términos del presente instrumento para la realización de su evento.</li>
                        </ul>

                        <p class="font-semibold text-gray-800 pt-1">II. Declara "El Comité de Vecinos" a través de su representante:</p>
                        <ul class="list-disc pl-5 space-y-1.5">
                            <li>Contar con la administración del <strong>Salón</strong> ubicado en el fraccionamiento <em>"Versalles Privada Marsella"</em>.</li>
                            <li>Estar de acuerdo en que <em>"El Residente"</em> realice su evento, siempre y cuando respete los lineamientos señalados en el presente documento y sus anexos.</li>
                        </ul>
                    </div>

                    <div class="space-y-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-[#2A4B6D]">
                            Cláusulas
                        </h4>
                        <ol class="list-decimal pl-5 space-y-2.5">
                            <li>
                                <strong>Objeto:</strong> <em>"El Comité de Vecinos"</em> otorga el uso temporal del <strong>Salón y baños</strong>
                                (en adelante <em>"El Inmueble"</em>), así como sus instalaciones, a <em>"El Residente"</em> para llevar a cabo su evento
                                el día <strong>{{ selectedDay }} de {{ selectedMonthName }} de {{ selectedYear }}</strong>,
                                en un horario a partir de las <strong>12:00 horas</strong>.
                            </li>
                            <li>
                                <strong>Pago:</strong> <em>"El Residente"</em> deberá aportar una cuota al <em>"Comité de Vecinos"</em> por la
                                reservación del Salón por un monto de <strong>{{ paymentFee }}</strong>, la cual deberá cubrirse dentro de los
                                <strong>{{ daysToPay }} días naturales posteriores a la fecha de solicitud</strong>. Dicha aportación se destinará al mantenimiento
                                directo del Salón y a cubrir gastos de servicios como agua y luz.
                            </li>
                            <li>
                                <strong>Uso del inmueble y ruido:</strong> El Salón y su inventario se reciben en perfecto estado y deberán cumplirse
                                las normas establecidas en cuanto a comportamiento, aforo, estacionamiento y ruido. La <strong>música a volumen alto</strong>
                                está permitida <strong>únicamente hasta las 2:00 a.m.</strong>; después de ese horario podrá continuarse
                                <em>únicamente con volumen bajo que permita descansar a los vecinos</em>.
                                <strong>De no respetarse, se sancionará con 1 año sin poder reservar el Salón</strong>, conforme al reglamento.
                            </li>
                            <li>
                                <strong>Limpieza:</strong> <em>"El Residente"</em> se compromete a realizar la limpieza completa del Salón, enviar evidencia
                                a un miembro del comité <em>(preferentemente presidente o secretario)</em> y llevarse a su domicilio los desechos originados
                                durante el evento, incluyendo contenedores cercanos al Salón.
                                <strong>El límite de tiempo para realizar la limpieza son las 12:00 p.m. (mediodía) del día siguiente.</strong>
                                En caso de incumplimiento o de no entregar el inmueble en perfecto estado, se aplicará una
                                <strong>sanción de $500 pesos (M/N)</strong> reflejada en la cuota de mantenimiento, además de
                                <strong>1 año sin poder reservar el Salón</strong>.
                            </li>
                            <li>
                                <strong>Reglamento:</strong> <em>"El Residente"</em> acepta acatar todas las disposiciones del
                                <em>"Reglamento de Uso y Disfrute de Instalaciones del Salón del Fraccionamiento Privada Marsella"</em>
                                publicado por el Comité de Vecinos.
                            </li>
                            <li>
                                <strong>Inventario y daños:</strong> Al término del evento, el Comité de Vecinos verificará el inventario señalando
                                cualquier daño o faltante y su valor total, el cual deberá ser cubierto por <em>"El Residente"</em> bajo la misma
                                modalidad de la cláusula de pago.
                            </li>
                            <li>
                                <strong>Relación con terceros:</strong> Este contrato no confiere mandato ni representación alguna por parte del
                                Comité de Vecinos hacia <em>"El Residente"</em>; cualquier obligación contraída con terceros correrá exclusivamente
                                por cuenta de este último.
                            </li>
                            <li>
                                <strong>Responsabilidad legal:</strong> <em>"El Residente"</em> se responsabiliza expresamente de cualquier contingencia
                                civil, laboral, mercantil, penal o de cualquier índole derivada de su evento, dejando exento al Comité de Vecinos.
                            </li>
                            <li>
                                <strong>Jurisdicción:</strong> Para la interpretación y cumplimiento de este contrato, <em>"Las Partes"</em> se someten
                                a los tribunales competentes de <strong>Ciudad Juárez, Chihuahua</strong>.
                            </li>
                        </ol>
                    </div>

                    <div class="pt-2 border-t border-gray-100 text-xs text-gray-500 space-y-1">
                        <p>
                            Leído el presente documento y enteradas las partes de su alcance y fuerza legal, se acepta de conformidad en
                            <strong>Ciudad Juárez, Chihuahua</strong>, el <strong>{{ day }} de {{ monthName }} de {{ year }}</strong>.
                        </p>
                        <p class="font-semibold text-gray-700 pt-1">
                            Comité de Vecinos Marsella
                        </p>
                    </div>
                </div>
            </details>
        </div>

        <!-- Sticky Footer -->
        <div class="px-4 sm:px-6 py-4 border-t border-gray-200 bg-gray-50 space-y-3">
            <label
                for="accept"
                class="flex items-start gap-3 cursor-pointer select-none text-sm text-gray-800"
            >
                <input
                    type="checkbox"
                    id="accept"
                    v-model="accept"
                    class="mt-0.5 h-5 w-5 rounded border-gray-300 text-[#2A4B6D] focus:ring-[#2A4B6D]"
                />
                <span>He leído y acepto los términos y condiciones de uso del Salón.</span>
            </label>

            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
                <button
                    type="button"
                    class="w-full sm:w-auto px-4 py-2.5 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-100 transition"
                    @click="emit('close')"
                >
                    Cancelar
                </button>
                <button
                    type="button"
                    class="w-full sm:w-auto px-4 py-2.5 text-sm font-semibold text-white rounded-lg transition"
                    :class="accept && !submitting ? 'bg-[#2A4B6D] hover:bg-[#1f3954]' : 'bg-gray-300 text-gray-500 cursor-not-allowed'"
                    :disabled="!accept || submitting"
                    @click="handleConfirm"
                >
                    {{ submitting ? 'Reservando...' : 'Confirmar reserva' }}
                </button>
            </div>
        </div>
    </VueFinalModal>
</template>

<style scoped>
details > summary::-webkit-details-marker {
    display: none;
}
</style>
