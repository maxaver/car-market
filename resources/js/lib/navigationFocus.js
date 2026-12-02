export function isPageNavigation(visit, origin, destination) {
    if (
        visit.method !== 'get' ||
        visit.cancelled ||
        visit.interrupted ||
        visit.prefetch ||
        visit.async ||
        visit.preserveState !== false ||
        visit.preserveScroll !== false ||
        visit.only.length ||
        visit.except.length ||
        visit.reset.length
    ) {
        return false;
    }

    const originPath = new URL(origin.url, 'http://localhost').pathname;
    const destinationPath = new URL(destination.url, 'http://localhost')
        .pathname;

    return (
        origin.component !== destination.component ||
        originPath !== destinationPath
    );
}
