<script setup>
import { confirmDialog } from '@/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
    institutions: Array,
    creditCards: Array,
    inProgress: { type: Array, default: () => [] },
});

const form = useForm({
    kind: 'credit',
    institution_id: '',
    credit_card_id: '',
    period_month: '',
    file: null,
});

const cardsOfInstitution = computed(() =>
    props.creditCards.filter((card) => card.institution_id === form.institution_id),
);

watch(
    () => [form.institution_id, form.kind],
    () => {
        form.credit_card_id = cardsOfInstitution.value.length === 1 ? cardsOfInstitution.value[0].id : '';
    },
);

const periodOptions = computed(
    () => props.creditCards.find((card) => card.id === form.credit_card_id)?.invoices ?? [],
);

watch(() => form.credit_card_id, () => {
    form.period_month = '';
});

const canSubmit = computed(
    () => form.institution_id && form.file && (form.kind === 'debit' || (form.credit_card_id && form.period_month)),
);

async function discard(item) {
    if (await confirmDialog({ title: 'Descartar importação', message: `Descartar a importação de "${item.filename}"? O arquivo e o rascunho serão apagados.`, confirmLabel: 'Descartar', danger: true })) {
        router.delete(route('finance.statement-imports.destroy', item.id), { preserveScroll: true });
    }
}

function handleFile(event) {
    form.file = event.target.files[0] ?? null;
}

function submit() {
    form.post(route('finance.statement-imports.upload'), {
        forceFormData: true,
    });
}
</script>

<template>
    <Head title="Importar extrato" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Importar extrato (PDF ou CSV)</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-2xl space-y-6 sm:px-6 lg:px-8">
                <div v-if="inProgress.length" class="bg-white p-6 border border-gray-200 sm:rounded-2xl">
                    <h3 class="text-sm font-semibold text-gray-700">Importações em andamento</h3>
                    <ul class="mt-3 divide-y divide-gray-100">
                        <li v-for="item in inProgress" :key="item.id" class="flex items-center gap-1">
                            <Link :href="route('finance.statement-imports.show', item.id)" class="-mx-2 flex min-w-0 flex-1 items-center justify-between gap-3 rounded-lg px-2 py-3 hover:bg-gray-50">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-gray-900">
                                        {{ item.institution }}<span v-if="item.card"> · {{ item.card }}</span><span v-else-if="item.kind === 'debit'"> · Débito</span>
                                    </p>
                                    <p class="truncate text-xs text-gray-500">
                                        {{ item.filename }} · {{ new Date(item.created_at).toLocaleString('pt-BR') }}
                                        <template v-if="item.items_count"> · {{ item.items_count }} lançamentos</template>
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2 text-xs">
                                    <span v-if="item.has_draft" class="rounded-full bg-green-50 px-2 py-0.5 font-medium text-green-700">rascunho salvo</span>
                                    <span :class="item.status === 'failed' ? 'text-red-600' : 'text-amber-600'">{{ item.status_label }}</span>
                                    <span class="text-gray-400">›</span>
                                </div>
                            </Link>
                            <button type="button" title="Descartar importação" aria-label="Descartar importação" class="shrink-0 rounded p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" @click="discard(item)">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" /></svg>
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="bg-white p-6 border border-gray-200 sm:rounded-2xl">
                    <p class="text-sm text-gray-600">
                        Escolha o banco e envie o PDF ou CSV da fatura do cartão (crédito) ou do extrato da conta (débito).
                        A OpenAI vai ler o documento e extrair os lançamentos — em faturas, as parcelas futuras de
                        compras parceladas são criadas automaticamente. Antes de importar, você revisa tudo e
                        define o dono de cada lançamento (incluindo transeuntes).
                    </p>

                    <form class="mt-6 space-y-6" @submit.prevent="submit">
                        <div>
                            <InputLabel for="institution_id" value="Banco" />
                            <SelectInput id="institution_id" v-model="form.institution_id" class="mt-1 block w-full">
                                <option value="" disabled>Selecione o banco</option>
                                <option v-for="institution in institutions" :key="institution.id" :value="institution.id">
                                    {{ institution.name }}
                                </option>
                            </SelectInput>
                            <InputError class="mt-2" :message="form.errors.institution_id" />
                        </div>

                        <div>
                            <InputLabel value="Tipo de extrato" />
                            <div class="mt-2 flex gap-6 text-sm text-gray-700">
                                <label class="flex items-center gap-2">
                                    <input v-model="form.kind" type="radio" value="credit" class="text-indigo-600" />
                                    Fatura do cartão (crédito)
                                </label>
                                <label class="flex items-center gap-2">
                                    <input v-model="form.kind" type="radio" value="debit" class="text-indigo-600" />
                                    Extrato da conta (débito)
                                </label>
                            </div>
                            <InputError class="mt-2" :message="form.errors.kind" />
                        </div>

                        <div v-if="form.kind === 'credit'">
                            <InputLabel for="credit_card_id" value="Cartão de crédito" />
                            <SelectInput
                                id="credit_card_id"
                                v-model="form.credit_card_id"
                                class="mt-1 block w-full"
                                :disabled="!form.institution_id"
                            >
                                <option value="" disabled>Selecione o cartão</option>
                                <option v-for="card in cardsOfInstitution" :key="card.id" :value="card.id">
                                    {{ card.name }}
                                </option>
                            </SelectInput>
                            <InputError class="mt-2" :message="form.errors.credit_card_id" />
                            <p v-if="form.institution_id && cardsOfInstitution.length === 0" class="mt-2 text-sm text-amber-600">
                                Nenhum cartão de crédito cadastrado para este banco.
                            </p>
                        </div>

                        <div v-if="form.kind === 'credit'">
                            <InputLabel for="period_month" value="Fatura (mês)" />
                            <SelectInput id="period_month" v-model="form.period_month" class="mt-1 block w-full" :disabled="!form.credit_card_id">
                                <option value="" disabled>Selecione a fatura</option>
                                <option v-for="option in periodOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </SelectInput>
                            <p class="mt-1 text-xs text-gray-500">O mês pelo qual você chama a fatura, ex.: a que vence em dezembro e fecha dia 1º é a de novembro.</p>
                            <InputError class="mt-2" :message="form.errors.period_month" />
                        </div>

                        <div>
                            <InputLabel for="file" value="Arquivo (PDF ou CSV)" />
                            <input
                                id="file"
                                type="file"
                                accept="application/pdf,.csv,text/csv,.txt"
                                class="mt-1 block w-full text-sm text-gray-600 file:mr-4 file:rounded-md file:border-0 file:bg-gray-800 file:px-4 file:py-2 file:text-xs file:font-semibold file:uppercase file:tracking-widest file:text-white hover:file:bg-gray-700"
                                @change="handleFile"
                            />
                            <InputError class="mt-2" :message="form.errors.file" />
                        </div>

                        <div v-if="form.processing" class="rounded-md bg-indigo-50 p-4 text-sm text-indigo-700">
                            <div v-if="form.progress && form.progress.percentage < 100">
                                Enviando arquivo... {{ form.progress.percentage }}%
                            </div>
                            <div v-else>
                                Lendo a fatura com a OpenAI, isso pode levar até um minuto...
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <PrimaryButton :disabled="form.processing || !canSubmit">
                                Enviar e analisar
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
