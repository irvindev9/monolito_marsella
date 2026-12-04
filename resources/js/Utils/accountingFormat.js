const currencyFormatter = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

const MONTH_NAMES = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

const SHORT_MONTHS = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
];

export function formatCurrency(value) {
    return currencyFormatter.format(Number(value || 0));
}

export function formatPeriod(period) {
    if (!period || !period.includes('-')) return period || '';
    const [year, month] = period.split('-');
    const idx = parseInt(month, 10) - 1;
    return `${MONTH_NAMES[idx] || month} ${year}`;
}

export function formatShortDate(dateStr) {
    if (!dateStr) return '';
    const [, month, day] = dateStr.split('-');
    const idx = parseInt(month, 10) - 1;
    return `${day} ${SHORT_MONTHS[idx] || month}`;
}
