const labels = {
    outstanding: 'Outstanding',
    suspended: 'Suspended',
    invalidated: 'Invalidated',
    accepted: 'Accepted',
    rejected: 'Rejected',
};

export const offerStatusLabel = (status) => labels[status] ?? 'Unavailable';
export const canAcceptOffer = (status, needsRefresh) =>
    !needsRefresh && status === 'outstanding';
