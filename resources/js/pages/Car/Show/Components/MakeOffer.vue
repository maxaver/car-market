<template>
    <h3 class="text-xl font-semibold">Make an offer</h3>
    <form class="mt-4" novalidate @submit.prevent="makeOffer">
        <p v-if="requestFailure" role="alert" class="input-error">
            {{ requestFailure }}
        </p>
        <label for="offer-amount" class="label font-medium"
            >Offer amount (CAD)</label
        >
        <input
            id="offer-amount"
            ref="offerAmount"
            :value="form.amount"
            type="number"
            inputmode="numeric"
            step="1"
            class="input min-h-11"
            :aria-invalid="Boolean(form.errors.amount)"
            :aria-describedby="
                form.errors.amount ? 'offer-help offer-error' : 'offer-help'
            "
            @input="form.amount = $event.target.value"
        />
        <p id="offer-help" class="mt-2 text-sm">
            Enter a whole-dollar amount from CA$1 to CA$20,000,000.
        </p>
        <p
            v-if="form.errors.amount"
            id="offer-error"
            role="alert"
            class="input-error mt-2"
        >
            {{ form.errors.amount }}
        </p>
        <button
            ref="submitButton"
            type="submit"
            class="btn-primary mt-4 min-h-11 w-full"
            :disabled="form.processing"
        >
            {{ form.processing ? 'Submitting offer…' : 'Submit offer' }}
        </button>
        <p role="status" class="sr-only">
            {{ form.processing ? 'Submitting offer…' : '' }}
        </p>
    </form>
</template>
<script setup>
import { useForm } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';
import { route } from 'ziggy-js';
const props = defineProps({ carId: Number, price: Number });
const emit = defineEmits(['offerUpdated']);
const offerAmount = ref(null);
const submitButton = ref(null);
const requestFailure = ref('');
const form = useForm({ amount: String(props.price) });
watch(
    () => form.amount,
    (value) => emit('offerUpdated', value),
    { immediate: true },
);
const makeOffer = () => {
    if (!form.processing) {
        requestFailure.value = '';
        const button = submitButton.value;
        const restore = document.activeElement === button;
        let interrupted = false;
        let throttled = false;
        const markInteraction = () => (interrupted = true);
        document.addEventListener('pointerdown', markInteraction, true);
        document.addEventListener('keydown', markInteraction, true);
        document.addEventListener('focusin', markInteraction, true);
        form.post(route('car.offer.store', { car: props.carId }), {
            preserveScroll: true,
            preserveState: true,
            onHttpException: (response) => {
                if (response.status !== 429) return;
                throttled = true;
                form.clearErrors();
                requestFailure.value =
                    'Too many offers submitted. Please wait and try again.';
                return false;
            },
            onError: async (errors) => {
                if (errors.amount) {
                    await nextTick();
                    if (offerAmount.value?.isConnected)
                        offerAmount.value.focus();
                }
            },
            onFinish: async () => {
                await nextTick();
                document.removeEventListener(
                    'pointerdown',
                    markInteraction,
                    true,
                );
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
    }
};
</script>
