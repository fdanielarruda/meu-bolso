<script setup>
import Modal from '@/Components/Modal.vue';
import { formatMoney } from '@/finance';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    show: Boolean,
    row: { type: Object, default: null },
    takenIds: { type: Array, default: () => [] },
    relevant: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'select']);

const showAll = ref(false);

watch(() => props.show, () => (showAll.value = false));

/* The candidates that actually look like this line; the rest is noise. */
const sameNumber = computed(() => [...props.relevant].sort((a, b) => Math.abs(a.amount - props.row.amount) - Math.abs(b.amount - props.row.amount)));

const others = computed(() => (props.row?.installment_candidates ?? []).filter((c) => !sameNumber.value.includes(c)));
const listed = computed(() => (showAll.value ? [...sameNumber.value, ...others.value] : sameNumber.value));

const formatDate = (iso) => (iso ? iso.split('-').reverse().join('/') : '');
</script>

<template>
    <Modal :show="show" max-width="lg" @close="emit('close')">
        <div v-if="row" class="p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Vincular lançamento existente</h3>
                    <p class="mt-1 text-sm text-gray-500">
                        Da fatura: <span class="font-medium text-gray-800">{{ row.description }}</span>
                        <template v-if="row.installment_number && row.installment_total">· parcela {{ row.installment_number }}/{{ row.installment_total }}</template>
                        · <span class="font-medium text-gray-800">{{ formatMoney(row.amount) }}</span>
                    </p>
                </div>
                <button type="button" class="rounded-full p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600" @click="emit('close')">
                    <svg viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                    </svg>
                </button>
            </div>

            <div class="mt-4 max-h-[50vh] space-y-2 overflow-y-auto pr-1">
                <button
                    v-for="c in listed"
                    :key="c.id"
                    type="button"
                    :disabled="takenIds.includes(c.id)"
                    class="w-full rounded-xl border p-3 text-left transition disabled:cursor-not-allowed disabled:opacity-50"
                    :class="c.id === row.existing_transaction_id
                        ? 'border-green-600 bg-green-50 ring-1 ring-green-200'
                        : 'border-gray-200 hover:border-green-600 hover:bg-gray-50'"
                    @click="emit('select', c.id)"
                >
                    <div class="flex items-center justify-between gap-3">
                        <span class="truncate text-sm font-semibold text-gray-900">{{ c.description }}</span>
                        <span class="text-sm font-semibold" :class="Number(c.amount) === Number(row.amount) ? 'text-green-700' : 'text-amber-600'">
                            {{ formatMoney(c.amount) }}
                        </span>
                    </div>
                    <div class="mt-1 flex items-center gap-2 text-xs text-gray-500">
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-700">
                            {{ c.is_recurring ? 'Recorrente' : `Parcela ${c.installment_number}/${c.installment_total}` }}
                        </span>
                        <span>compra em {{ formatDate(c.date) }}</span>
                        <span v-for="name in c.accounts" :key="name" class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ name }}</span>
                        <span v-if="c.invoice_month">· fatura {{ c.invoice_month.split('-').reverse().join('/') }}</span>
                        <span v-if="Number(c.amount) === Number(row.amount)" class="rounded-full bg-green-100 px-2 py-0.5 text-green-700">mesmo valor</span>
                        <span v-else class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-700">valor difere</span>
                        <span v-if="takenIds.includes(c.id)" class="rounded-full bg-gray-100 px-2 py-0.5">já usada em outra linha</span>
                    </div>
                </button>

                <p v-if="!listed.length" class="py-6 text-center text-sm text-gray-400">
                    Nada parecido cadastrado na fatura escolhida
                </p>
                <button
                    v-if="others.length"
                    type="button"
                    class="w-full py-1 text-center text-xs text-gray-500 hover:text-gray-800"
                    @click="showAll = !showAll"
                >
                    {{ showAll ? 'Ocultar os outros' : `Mostrar todos os outros (${others.length})` }}
                </button>
            </div>

            <button
                type="button"
                class="mt-4 w-full rounded-xl border border-dashed px-3 py-2.5 text-sm transition"
                :class="!row.existing_transaction_id ? 'border-green-600 bg-green-50 font-semibold text-green-800' : 'border-gray-300 text-gray-600 hover:border-green-600'"
                @click="emit('select', null)"
            >
                Criar como nova compra
            </button>
        </div>
    </Modal>
</template>
