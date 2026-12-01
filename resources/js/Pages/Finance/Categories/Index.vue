<script setup>
import { confirmDialog } from '@/confirm';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import SelectInput from '@/Components/SelectInput.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    categories: Array,
});

const sections = computed(() => [
    {
        type: 'expense',
        title: 'Despesas',
        tint: 'bg-rose-50 text-rose-600',
        items: props.categories.filter((c) => c.type === 'expense'),
    },
    {
        type: 'income',
        title: 'Receitas',
        tint: 'bg-emerald-50 text-emerald-600',
        items: props.categories.filter((c) => c.type === 'income'),
    },
]);

const showModal = ref(false);
const editing = ref(null);

const form = useForm({
    name: '',
    type: 'expense',
    color: '#64748b',
});

function openCreate(type) {
    editing.value = null;
    form.reset();
    form.type = type;
    form.clearErrors();
    showModal.value = true;
}

function openEdit(category) {
    editing.value = category;
    form.name = category.name;
    form.type = category.type;
    form.color = category.color;
    form.clearErrors();
    showModal.value = true;
}

function submit() {
    const options = { preserveScroll: true, onSuccess: () => (showModal.value = false) };

    if (editing.value) {
        form.put(route('finance.categories.update', editing.value.id), options);
    } else {
        form.post(route('finance.categories.store'), options);
    }
}

async function destroy(category) {
    if (await confirmDialog({ title: 'Remover categoria', message: `Remover "${category.name}"?`, confirmLabel: 'Remover', danger: true })) {
        useForm({}).delete(route('finance.categories.destroy', category.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Categorias" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Categorias</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-4xl space-y-6 sm:px-6 lg:px-8">
                <div
                    v-for="section in sections"
                    :key="section.type"
                    class="overflow-hidden border border-gray-200 bg-white sm:rounded-2xl"
                >
                    <div class="flex items-center justify-between border-b px-4 py-3 sm:px-6">
                        <div class="flex items-center gap-3">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full" :class="section.tint">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path v-if="section.type === 'expense'" fill-rule="evenodd" d="M10 3a1 1 0 011 1v9.6l3.3-3.3a1 1 0 111.4 1.4l-5 5a1 1 0 01-1.4 0l-5-5a1 1 0 111.4-1.4L9 13.6V4a1 1 0 011-1z" clip-rule="evenodd" />
                                    <path v-else fill-rule="evenodd" d="M10 17a1 1 0 01-1-1V6.4L5.7 9.7a1 1 0 01-1.4-1.4l5-5a1 1 0 011.4 0l5 5a1 1 0 11-1.4 1.4L11 6.4V16a1 1 0 01-1 1z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <h3 class="font-medium text-gray-900">{{ section.title }}</h3>
                            <span class="text-xs text-gray-400">{{ section.items.length }}</span>
                        </div>
                        <PrimaryButton @click="openCreate(section.type)">
                            <svg class="-ml-1 mr-1.5 h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M10 4a1 1 0 011 1v4h4a1 1 0 110 2h-4v4a1 1 0 11-2 0v-4H5a1 1 0 110-2h4V5a1 1 0 011-1z" />
                            </svg>
                            Nova categoria
                        </PrimaryButton>
                    </div>
                    <p v-if="section.items.length === 0" class="px-6 py-6 text-sm text-gray-500">Nenhuma categoria.</p>
                    <ul class="divide-y divide-gray-100">
                        <li v-for="category in section.items" :key="category.id" class="group flex items-center justify-between px-4 py-3 sm:px-6">
                            <div class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full"
                                    :style="{ backgroundColor: category.color + '26', color: category.color }"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M17.7 9.3l-6.9-6.9A1 1 0 0010.1 2H4a2 2 0 00-2 2v6.1a1 1 0 00.3.7l6.9 6.9a2 2 0 002.8 0l5.7-5.7a2 2 0 000-2.7zM6.5 7.5a1 1 0 110-2 1 1 0 010 2z" />
                                    </svg>
                                </span>
                                <span class="truncate text-gray-900">{{ category.name }}</span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="mr-2 text-xs text-gray-400">
                                    {{ category.transactions_count }} {{ category.transactions_count === 1 ? 'lançamento' : 'lançamentos' }}
                                </span>
                                <button
                                    class="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-700"
                                    title="Editar"
                                    @click="openEdit(category)"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                        <path d="M13.6 2.6a2 2 0 112.8 2.8l-9.2 9.2-3.7.9.9-3.7 9.2-9.2z" />
                                    </svg>
                                </button>
                                <button
                                    class="rounded-lg p-2 text-gray-400 hover:bg-red-50 hover:text-red-600"
                                    title="Remover"
                                    @click="destroy(category)"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M8.5 2a1 1 0 00-.9.6L7.4 3H4a1 1 0 000 2h.1l.8 11a2 2 0 002 1.9h6.2a2 2 0 002-1.9l.8-11H16a1 1 0 100-2h-3.4l-.2-.4a1 1 0 00-.9-.6h-3zM8 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm4-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <Modal :show="showModal" @close="showModal = false">
            <form class="p-6" @submit.prevent="submit">
                <h2 class="text-lg font-medium text-gray-900">
                    {{ editing ? 'Editar categoria' : 'Nova categoria' }}
                </h2>

                <div class="mt-6">
                    <InputLabel for="name" value="Nome" />
                    <TextInput id="name" v-model="form.name" class="mt-1 block w-full" required autofocus />
                    <InputError class="mt-2" :message="form.errors.name" />
                </div>

                <div class="mt-4">
                    <InputLabel for="type" value="Tipo" />
                    <SelectInput id="type" v-model="form.type" class="mt-1 block w-full" :disabled="!!editing">
                        <option value="expense">Despesa</option>
                        <option value="income">Receita</option>
                    </SelectInput>
                    <InputError class="mt-2" :message="form.errors.type" />
                </div>

                <div class="mt-4">
                    <InputLabel for="color" value="Cor" />
                    <input id="color" v-model="form.color" type="color" class="mt-1 block h-10 w-20 rounded-md border-gray-300" />
                    <InputError class="mt-2" :message="form.errors.color" />
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <SecondaryButton @click="showModal = false">Cancelar</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">Salvar</PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
