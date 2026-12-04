<template>
    <div class="mx-auto w-full max-w-[480px] pt-6 pb-12 sm:pt-16">
        <Head title="Create Account" />
        <h1
            class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl"
        >
            Create an account
        </h1>
        <p class="mt-2 text-foreground">
            Join Car Market to buy and sell vehicles.
        </p>
        <form class="mt-8 space-y-5" novalidate @submit.prevent="register">
            <p v-if="requestFailure" role="alert" class="input-error">
                {{ requestFailure }}
            </p>
            <div>
                <label for="name" class="label font-semibold"
                    >Name <span>(required)</span></label
                >
                <input
                    id="name"
                    ref="nameInput"
                    v-model="form.name"
                    name="name"
                    type="text"
                    autocomplete="name"
                    required
                    class="input min-h-12"
                    :aria-invalid="form.errors.name ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.name ? 'name-error' : undefined
                    "
                />
                <p
                    v-if="form.errors.name"
                    id="name-error"
                    class="input-error mt-1"
                >
                    {{ form.errors.name }}
                </p>
            </div>
            <div>
                <label for="email" class="label font-semibold"
                    >Email <span>(required)</span></label
                >
                <input
                    id="email"
                    ref="emailInput"
                    v-model="form.email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    required
                    class="input min-h-12"
                    :aria-invalid="form.errors.email ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.email ? 'email-error' : undefined
                    "
                />
                <p
                    v-if="form.errors.email"
                    id="email-error"
                    class="input-error mt-1"
                >
                    {{ form.errors.email }}
                </p>
            </div>
            <div>
                <label for="password" class="label font-semibold"
                    >Password <span>(required)</span></label
                >
                <PasswordInput
                    id="password"
                    ref="passwordInput"
                    v-model="form.password"
                    label="password"
                    autocomplete="new-password"
                    :invalid="!!form.errors.password"
                    :described-by="
                        form.errors.password
                            ? 'password-help password-error'
                            : 'password-help'
                    "
                />
                <p id="password-help" class="mt-1 text-sm text-foreground">
                    At least 8 characters.
                </p>
                <p
                    v-if="form.errors.password"
                    id="password-error"
                    class="input-error mt-1"
                >
                    {{ form.errors.password }}
                </p>
            </div>
            <div>
                <label for="password_confirmation" class="label font-semibold"
                    >Confirm password <span>(required)</span></label
                >
                <PasswordInput
                    id="password_confirmation"
                    ref="confirmationInput"
                    v-model="form.password_confirmation"
                    label="password confirmation"
                    autocomplete="new-password"
                    :invalid="!!form.errors.password_confirmation"
                    :described-by="
                        form.errors.password_confirmation
                            ? 'confirmation-error'
                            : ''
                    "
                />
                <p
                    v-if="form.errors.password_confirmation"
                    id="confirmation-error"
                    class="input-error mt-1"
                >
                    {{ form.errors.password_confirmation }}
                </p>
            </div>
            <div>
                <button
                    ref="submitButton"
                    class="btn-primary min-h-12 w-full"
                    type="submit"
                    :disabled="form.processing"
                >
                    {{
                        form.processing ? 'Creating account…' : 'Create account'
                    }}
                </button>
                <p role="status" class="sr-only">
                    {{
                        form.processing ? 'Creating account. Please wait.' : ''
                    }}
                </p>
                <p class="mt-4 text-center">
                    Already have an account?
                    <Link
                        :href="route('login')"
                        class="rounded-sm text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                        >Sign in</Link
                    >
                </p>
            </div>
        </form>
    </div>
</template>

<script setup>
import PasswordInput from '@/components/Auth/PasswordInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { route } from 'ziggy-js';

const nameInput = ref(null);
const emailInput = ref(null);
const passwordInput = ref(null);
const confirmationInput = ref(null);
const submitButton = ref(null);
const requestFailure = ref('');
const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});
const register = () => {
    if (form.processing) return;
    requestFailure.value = '';
    const button = submitButton.value;
    const restore = document.activeElement === button;
    let interrupted = false;
    let throttled = false;
    const markInteraction = () => (interrupted = true);
    document.addEventListener('pointerdown', markInteraction, true);
    document.addEventListener('keydown', markInteraction, true);
    document.addEventListener('focusin', markInteraction, true);
    form.post(route('user-account.store'), {
        onHttpException: (response) => {
            if (response.status !== 429) return;
            throttled = true;
            form.clearErrors();
            requestFailure.value =
                'Too many registration attempts. Please wait and try again.';
            return false;
        },
        onError: async (errors) => {
            await nextTick();
            if (errors.name) nameInput.value?.focus();
            else if (errors.email) emailInput.value?.focus();
            else if (errors.password) passwordInput.value?.focus();
            else if (errors.password_confirmation)
                confirmationInput.value?.focus();
        },
        onFinish: async () => {
            await nextTick();
            document.removeEventListener('pointerdown', markInteraction, true);
            document.removeEventListener('keydown', markInteraction, true);
            document.removeEventListener('focusin', markInteraction, true);
            if (
                throttled &&
                restore &&
                !interrupted &&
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
</script>
