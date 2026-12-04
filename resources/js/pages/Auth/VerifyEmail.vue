<template>
    <div class="mx-auto w-full max-w-2xl pt-6 pb-12 sm:pt-16">
        <Head title="Verify Your Email" />
        <section
            class="sm:rounded-xl sm:border sm:border-border sm:bg-surface sm:px-10 sm:py-12 sm:text-center"
        >
            <h1
                class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl"
            >
                Verify your email
            </h1>
            <p class="mt-4 text-foreground">
                Verify your email address<span v-if="email"
                    >, <strong class="break-all">{{ email }}</strong></span
                >, to use your account.
            </p>
            <p class="mt-4 text-foreground">
                If you can't find it, check your spam or junk folder.
            </p>
            <p
                v-if="page.props.flash?.error"
                role="alert"
                class="mt-4 text-red-700"
            >
                {{ page.props.flash.error }}
            </p>
            <form class="mt-8" @submit.prevent="resend">
                <button
                    ref="submitButton"
                    type="submit"
                    class="btn-primary min-h-12 w-full px-5 sm:w-auto"
                    :disabled="processing"
                >
                    {{ processing ? 'Sending…' : 'Resend verification email' }}
                </button>
                <p role="status" class="sr-only">
                    {{
                        processing
                            ? 'Sending verification email. Please wait.'
                            : ''
                    }}
                </p>
                <p v-if="failure" role="alert" class="mt-4 text-red-700">
                    {{ failure }}
                </p>
            </form>
        </section>
    </div>
</template>

<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { route } from 'ziggy-js';

const page = usePage();
const email = computed(() => {
    const value = page.props.auth?.user?.email;
    return typeof value === 'string' ? value.trim() : '';
});
const form = useForm({});
const submitButton = ref(null);
const failure = ref('');
const starting = ref(false);
const processing = computed(() => starting.value || form.processing);
let disposed = false;
const send = (focus) => {
    form.post(route('verification.send'), {
        preserveScroll: true,
        onError: () => {
            failure.value =
                'Unable to send the verification email. Please try again.';
        },
        onHttpException: (response) => {
            if (response.status === 429) focus.throttled = true;
            failure.value =
                response.status === 429
                    ? 'Too many requests. Please wait a moment and try again.'
                    : 'Unable to send the verification email. Please try again.';
            return false;
        },
        onNetworkError: () => {
            failure.value =
                'Unable to connect. Please check your connection and try again.';
            return false;
        },
        onFinish: async () => {
            await nextTick();
            focus.cleanup();
            const button = focus.button;
            if (
                focus.throttled &&
                focus.restore &&
                !focus.interrupted &&
                button?.isConnected &&
                !button.disabled &&
                button.getClientRects().length &&
                document.hasFocus() &&
                document.activeElement === document.body
            )
                button.focus();
        },
    });
};
const resend = () => {
    if (processing.value) return;
    failure.value = '';
    const focus = {
        button: submitButton.value,
        restore: document.activeElement === submitButton.value,
        interrupted: false,
        throttled: false,
        cleanup: () => {},
    };
    const markInteraction = () => (focus.interrupted = true);
    document.addEventListener('pointerdown', markInteraction, true);
    document.addEventListener('keydown', markInteraction, true);
    document.addEventListener('focusin', markInteraction, true);
    focus.cleanup = () => {
        document.removeEventListener('pointerdown', markInteraction, true);
        document.removeEventListener('keydown', markInteraction, true);
        document.removeEventListener('focusin', markInteraction, true);
    };
    if (!page.props.flash?.success && !page.props.flash?.error) {
        send(focus);
        return;
    }

    starting.value = true;
    router.replace({
        preserveState: true,
        preserveScroll: true,
        flash: (current) => current,
        props: (current) => ({
            ...current,
            flash: {
                ...current.flash,
                success: null,
                error: null,
            },
        }),
        onFinish: () => {
            if (!disposed && page.component === 'Auth/VerifyEmail') send(focus);
            else focus.cleanup();
            starting.value = false;
        },
    });
};
onBeforeUnmount(() => {
    disposed = true;
});
</script>
