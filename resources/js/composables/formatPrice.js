const formatter = new Intl.NumberFormat('en-CA', {
    style: 'currency',
    currency: 'CAD',
    maximumFractionDigits: 0,
});
export const formatPrice = (value) =>
    formatter
        .formatToParts(Number(value))
        .map((part) => (part.type === 'currency' ? 'CA$' : part.value))
        .join('');
