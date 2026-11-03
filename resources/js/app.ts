import { createInertiaApp } from '@inertiajs/vue3';
import MainLayout from '@/layouts/MainLayout.vue';
import { ZiggyVue } from 'ziggy-js';
const appName = 'CarMarket';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
        app.use(ZiggyVue);
    },
    layout: () => MainLayout,
    progress: {
        delay: 0,
        color: 'white',
        includeCSS: true,
        showSpinner: true,
    },
});
