<template>
    <dialog
        ref="dialog"
        :aria-labelledby="`${id}-title`"
        :aria-describedby="`${id}-description`"
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-xl border border-border bg-surface p-6 text-foreground shadow-xl backdrop:bg-slate-950/50"
        @cancel.prevent="cancel"
        @close="closed"
    >
        <h2 :id="`${id}-title`" class="text-xl font-semibold">
            <slot name="title" />
        </h2>
        <div :id="`${id}-description`" class="mt-3 text-foreground">
            <slot />
        </div>
        <p
            v-if="processing"
            ref="processingStatus"
            role="status"
            tabindex="-1"
            class="mt-4"
        >
            {{ processingText }}
        </p>
        <div class="mt-6 flex flex-wrap justify-end gap-3">
            <button
                ref="cancelButton"
                type="button"
                class="btn-outline min-h-11 px-4"
                :disabled="processing"
                @click="cancel"
            >
                Cancel
            </button>
            <button
                type="button"
                class="btn-primary min-h-11 px-4"
                :disabled="processing"
                @click="$emit('confirm')"
            >
                {{ confirmText }}
            </button>
        </div>
    </dialog>
</template>
<script setup>
import { nextTick, ref, watch } from 'vue';
const props = defineProps({
    id: String,
    processing: Boolean,
    processingText: String,
    confirmText: String,
});
const emit = defineEmits(['confirm', 'cancel']);
const dialog = ref(null);
const cancelButton = ref(null);
const processingStatus = ref(null);
watch(
    () => props.processing,
    (processing) => {
        if (processing) nextTick(() => processingStatus.value?.focus());
    },
);
let opener = null;
let cancelled = false;
function open() {
    opener = document.activeElement;
    cancelled = false;
    dialog.value.showModal();
    nextTick(() => cancelButton.value?.focus());
}
function close() {
    dialog.value?.close();
}
function cancel() {
    if (!dialog.value || dialog.value.querySelector('button:disabled')) return;
    cancelled = true;
    close();
}
function closed() {
    if (cancelled) {
        opener?.focus();
        emit('cancel');
    }
}
defineExpose({ open, close });
</script>
