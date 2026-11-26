<template>
    <section
        aria-labelledby="payment-estimator"
        class="rounded-xl border border-border bg-surface p-5 text-foreground"
    >
        <h2 id="payment-estimator" class="text-xl font-semibold">
            Payment estimator
        </h2>
        <template v-if="payment">
            <p class="mt-3 text-2xl font-semibold break-words">
                <Price :price="payment.monthly" />/mo
            </p>
            <p class="mt-1 text-sm">
                Based on
                {{ isDraft ? 'your draft offer' : 'the asking price' }} of
                <Price :price="principal" />.
            </p>
        </template>
        <p v-else class="mt-3" role="status">
            An estimate is unavailable. Check the interest rate and vehicle
            price.
        </p>
        <div
            class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2"
        >
            <div>
                <label for="interest-rate" class="label font-medium"
                    >Annual interest rate (%)</label
                >
                <input
                    id="interest-rate"
                    v-model="rate"
                    type="number"
                    min="0.1"
                    max="30"
                    step="0.1"
                    class="input min-h-11"
                    :aria-invalid="!validRate"
                    aria-describedby="rate-help"
                />
                <p id="rate-help" class="mt-1 text-sm">
                    From 0.1% to 30%, in 0.1% increments.
                </p>
            </div>
            <div>
                <label for="payment-term" class="label font-medium">Term</label>
                <select
                    id="payment-term"
                    v-model.number="months"
                    class="input min-h-11"
                >
                    <option v-for="term in terms" :key="term" :value="term">
                        {{ term }} months
                    </option>
                </select>
            </div>
        </div>
        <dl v-if="payment" class="mt-5 space-y-2 border-t border-border pt-4">
            <div class="flex flex-wrap justify-between gap-x-4">
                <dt>Principal</dt>
                <dd class="font-medium break-all">
                    <Price :price="principal" />
                </dd>
            </div>
            <div class="flex flex-wrap justify-between gap-x-4">
                <dt>Total interest</dt>
                <dd class="font-medium break-all">
                    <Price :price="payment.interest" />
                </dd>
            </div>
            <div class="flex flex-wrap justify-between gap-x-4 font-semibold">
                <dt>Total payments</dt>
                <dd class="break-all"><Price :price="payment.total" /></dd>
            </div>
        </dl>
        <p class="mt-4 text-sm">
            Illustrative estimate only; not a financing offer.
        </p>
    </section>
</template>
<script setup>
import { computed, ref } from 'vue';
import Price from '@/components/Price.vue';
import { calculatePayment } from '@/composables/paymentCalculations.js';
const props = defineProps({ principal: Number, isDraft: Boolean });
const rate = ref('2.5');
const months = ref(48);
const terms = [12, 24, 36, 48, 60, 72, 84];
const validRate = computed(() => {
    if (String(rate.value).trim() === '') return false;
    const value = Number(rate.value);
    return (
        Number.isFinite(value) &&
        value >= 0.1 &&
        value <= 30 &&
        Math.abs(value * 10 - Math.round(value * 10)) < 1e-8
    );
});
const payment = computed(() =>
    validRate.value
        ? calculatePayment(props.principal, Number(rate.value), months.value)
        : null,
);
</script>
