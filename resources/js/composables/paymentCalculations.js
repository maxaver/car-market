export const validOfferAmount = (value) => {
    if (typeof value !== 'string' && typeof value !== 'number') return false;
    const text = String(value).trim();
    if (!/^[+]?(?:0|[1-9]\d*)$/.test(text)) return false;
    const amount = Number(text);
    return Number.isSafeInteger(amount) && amount >= 1 && amount <= 20000000;
};

export const paymentBasis = (askingPrice, draft, eligible) => {
    const isDraft = Boolean(eligible && validOfferAmount(draft));
    const value = isDraft ? draft : askingPrice;
    return {
        principal:
            value === null || value === undefined || String(value).trim() === ''
                ? NaN
                : Number(value),
        isDraft,
    };
};

export const calculatePayment = (principal, rate, months) => {
    if (
        !Number.isFinite(principal) ||
        principal < 0 ||
        !Number.isFinite(rate) ||
        rate < 0 ||
        !Number.isInteger(months) ||
        months <= 0
    )
        return null;
    const monthlyRate = rate / 100 / 12;
    const factor = Math.pow(1 + monthlyRate, months);
    const monthly =
        rate === 0
            ? principal / months
            : (principal * monthlyRate * factor) / (factor - 1);
    const total = monthly * months;
    if (!Number.isFinite(monthly) || !Number.isFinite(total)) return null;
    return { monthly, total, interest: total - principal };
};
