<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import SelectInput from '@/Components/SelectInput.vue';
import TextInput from '@/Components/TextInput.vue';
import { formatDate, formatMoney } from '@/finance';
import { Head, Link, router } from '@inertiajs/vue3';
import { toBlob } from 'html-to-image';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    accounts: Array,
    cards: Array,
    people: Array,
    filters: Object,
});

const filters = reactive({
    person_id: props.filters.person_id ?? '',
    month: props.filters.month ?? '',
});

function applyFilters() {
    router.get(route('finance.owed.index'), filters, { preserveState: true, replace: true });
}

function bankLabel(entity) {
    return entity.institution?.name ?? 'Dinheiro';
}

function monthLabel(monthString) {
    const [year, month] = monthString.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, 1))
        .toLocaleDateString('pt-BR', { month: 'short', year: '2-digit', timeZone: 'UTC' })
        .replace('.', '')
        .replace(/^\w/, (c) => c.toUpperCase());
}

const accountsTotal = computed(() =>
    props.accounts.reduce((sum, a) => sum + Number(a.balance), 0)
);

const cardsTotal = computed(() =>
    props.cards.reduce((sum, c) => sum + Number(c.total), 0)
);

const showReceiptModal = ref(false);
const receiptItems = ref([]);
const receiptTotal = ref('0.00');
const receiptInvoicesTotal = ref('0.00');
const receiptAlreadyPaid = ref(null);
const receiptLoading = ref(false);
const receiptContent = ref(null);
const copyState = ref('idle');

function openReceipt() {
    receiptItems.value = [];
    receiptTotal.value = '0.00';
    receiptInvoicesTotal.value = '0.00';
    receiptAlreadyPaid.value = null;
    receiptLoading.value = true;
    showReceiptModal.value = true;

    window.axios
        .get(route('finance.owed.receipt'), { params: { person_id: filters.person_id || null, month: filters.month || null } })
        .then((response) => {
            receiptItems.value = response.data.items;
            receiptTotal.value = response.data.total;
            receiptInvoicesTotal.value = response.data.invoices_total;
            receiptAlreadyPaid.value = response.data.already_paid;
        })
        .finally(() => (receiptLoading.value = false));
}

async function copyAsImage() {
    if (!receiptContent.value) return;

    copyState.value = 'copying';

    try {
        const blob = await toBlob(receiptContent.value, { backgroundColor: '#ffffff', pixelRatio: 2 });

        await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
        copyState.value = 'copied';
    } catch (error) {
        console.error(error);
        copyState.value = 'error';
    } finally {
        setTimeout(() => (copyState.value = 'idle'), 2000);
    }
}
</script>

<template>
    <Head title="Quanto me devem" />

    <AuthenticatedLayout>
        <div class="py-12">
            <div class="mx-auto max-w-4xl space-y-6 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 gap-4 rounded-2xl bg-white p-5 border border-gray-200 sm:grid-cols-[1fr_1fr_auto]">
                    <div>
                        <SelectInput v-model="filters.person_id" class="block w-full" @change="applyFilters">
                            <option value="">Todas as pessoas</option>
                            <option v-for="p in people" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </SelectInput>
                    </div>

                    <div>
                        <TextInput v-model="filters.month" type="month" class="block w-full" @change="applyFilters" />
                    </div>

                    <SecondaryButton @click="openReceipt">Resumo</SecondaryButton>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="rounded-2xl bg-white p-5 border border-gray-200">
                        <p class="text-sm text-gray-500">Total nas faturas do mês</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900">{{ formatMoney(cardsTotal) }}</p>
                    </div>
                    <div class="rounded-2xl bg-white p-5 border border-gray-200">
                        <p class="text-sm text-gray-500">Saldo atual nas contas</p>
                        <p
                            class="mt-1 text-2xl font-semibold"
                            :class="accountsTotal < 0 ? 'text-red-600' : 'text-gray-900'"
                        >
                            {{ formatMoney(accountsTotal) }}
                        </p>
                    </div>
                </div>

                <div class="overflow-hidden bg-white border border-gray-200 sm:rounded-2xl">
                    <h3 class="border-b px-4 py-3 font-medium text-gray-900 sm:px-6">Cartões (fatura do mês)</h3>
                    <ul class="divide-y divide-gray-200">
                        <li
                            v-for="card in cards"
                            :key="card.id"
                            class="flex items-center justify-between px-4 py-3 sm:px-6"
                        >
                            <div>
                                <Link
                                    v-if="card.invoice_id"
                                    :href="route('finance.invoices.show', card.invoice_id)"
                                    class="font-medium text-gray-900 hover:text-indigo-600"
                                >
                                    {{ bankLabel(card) }} / {{ card.name }}
                                </Link>
                                <p v-else class="font-medium text-gray-900">{{ bankLabel(card) }} / {{ card.name }}</p>
                                <p v-if="card.due_date" class="text-xs text-gray-500">
                                    Vencimento {{ formatDate(card.due_date) }}
                                </p>
                            </div>
                            <span class="font-semibold" :class="Number(card.total) < 0 ? 'text-green-600' : 'text-gray-900'">
                                {{ formatMoney(card.total) }}
                            </span>
                        </li>
                        <li v-if="cards.length === 0" class="px-4 py-6 text-sm text-gray-500">
                            Nenhum cartão cadastrado.
                        </li>
                    </ul>
                </div>

                <div class="overflow-hidden bg-white border border-gray-200 sm:rounded-2xl">
                    <h3 class="border-b px-4 py-3 font-medium text-gray-900 sm:px-6">Contas (saldo atual)</h3>
                    <ul class="divide-y divide-gray-200">
                        <li
                            v-for="account in accounts"
                            :key="account.id"
                            class="flex items-center justify-between px-4 py-3 sm:px-6"
                        >
                            <div>
                                <Link
                                    :href="route('finance.accounts.show', account.id)"
                                    class="font-medium text-gray-900 hover:text-indigo-600"
                                >
                                    {{ bankLabel(account) }} / {{ account.name }}
                                </Link>
                                <p class="text-xs text-gray-500">{{ account.person.name }}</p>
                            </div>
                            <span class="font-semibold" :class="Number(account.balance) < 0 ? 'text-red-600' : 'text-gray-900'">
                                {{ formatMoney(account.balance) }}
                            </span>
                        </li>
                        <li v-if="accounts.length === 0" class="px-4 py-6 text-sm text-gray-500">
                            Nenhuma conta encontrada.
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <Modal :show="showReceiptModal" max-width="lg" @close="showReceiptModal = false">
            <div ref="receiptContent" class="p-6">
                <div class="bg-white p-2">
                    <h2 class="text-lg font-medium text-gray-900">Resumo · {{ monthLabel(filters.month) }}</h2>

                    <p v-if="receiptLoading" class="mt-4 text-sm text-gray-500">Carregando...</p>

                    <div v-else class="mt-4 space-y-4">
                        <ul class="divide-y divide-gray-100">
                            <li
                                v-for="(item, index) in receiptItems"
                                :key="index"
                                class="flex items-center justify-between py-1.5 text-sm"
                            >
                                <span class="flex items-center gap-1.5 text-gray-700">
                                    <span>{{ item.description }}</span>
                                    <span
                                        v-if="item.installment_total"
                                        class="h-5 whitespace-nowrap rounded-full bg-sky-50 px-2 text-xs font-medium leading-5 tabular-nums text-sky-700"
                                    >
                                        {{ item.installment_number }}/{{ item.installment_total }}
                                    </span>
                                    <span
                                        v-if="item.split_total"
                                        class="h-5 whitespace-nowrap rounded-full bg-amber-50 px-2 text-xs font-medium leading-5 tabular-nums text-amber-700"
                                    >
                                        {{ formatMoney(item.split_total) }}
                                    </span>
                                </span>
                                <span class="flex items-center gap-2">
                                    <span
                                        class="text-right font-medium tabular-nums"
                                        :class="Number(item.amount) < 0 ? 'text-red-600' : 'text-gray-900'"
                                    >
                                        {{ formatMoney(item.amount) }}
                                    </span>
                                </span>
                            </li>
                            <li v-if="receiptItems.length === 0" class="py-4 text-sm text-gray-500">
                                Nada a mostrar para este filtro.
                            </li>
                        </ul>

                        <div v-if="receiptAlreadyPaid" class="space-y-1.5 border-t pt-3 text-sm">
                            <div class="flex items-center justify-between text-gray-700">
                                <span>Faturas do mês</span>
                                <span class="font-medium tabular-nums text-gray-900">{{ formatMoney(receiptInvoicesTotal) }}</span>
                            </div>
                            <div class="flex items-center justify-between text-gray-700">
                                <span>Já pago por você, a receber</span>
                                <span class="font-medium tabular-nums text-gray-900">{{ formatMoney(receiptAlreadyPaid) }}</span>
                            </div>
                        </div>

                        <div class="flex items-center justify-between border-t pt-3">
                            <span class="text-sm font-semibold text-gray-900">Total geral</span>
                            <span
                                class="text-lg font-semibold"
                                :class="Number(receiptTotal) < 0 ? 'text-red-600' : 'text-gray-900'"
                            >
                                {{ formatMoney(receiptTotal) }}
                            </span>
                        </div>

                        <div class="flex items-center gap-4 whitespace-nowrap text-xs text-gray-500">
                            <p v-if="receiptItems.some((item) => item.installment_total)" class="flex items-center gap-2">
                                <span class="h-5 shrink-0 whitespace-nowrap rounded-full bg-sky-50 px-2 font-medium leading-5 text-sky-700">1/10</span>
                                Parcela
                            </p>
                            <p v-if="receiptItems.some((item) => item.split_total)" class="flex items-center gap-2">
                                <span class="h-5 shrink-0 whitespace-nowrap rounded-full bg-amber-50 px-2 font-medium leading-5 text-amber-700">R$ 0,00</span>
                                Total da compra dividida
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3 p-6 pt-0">
                <SecondaryButton @click="showReceiptModal = false">Fechar</SecondaryButton>
                <SecondaryButton :disabled="receiptLoading || copyState === 'copying'" @click="copyAsImage">
                    {{
                        copyState === 'copied'
                            ? 'Copiado!'
                            : copyState === 'error'
                              ? 'Erro ao copiar'
                              : 'Copiar como imagem'
                    }}
                </SecondaryButton>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
