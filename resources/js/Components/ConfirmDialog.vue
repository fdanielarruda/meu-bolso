<script setup>
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { confirmState, settleConfirm } from '@/confirm';
</script>

<template>
    <Modal :show="confirmState.show" max-width="md" @close="settleConfirm(false)">
        <div class="p-6">
            <h2 class="text-lg font-medium text-gray-900">{{ confirmState.title }}</h2>
            <p class="mt-2 text-sm text-gray-600">{{ confirmState.message }}</p>

            <div class="mt-6 flex justify-end gap-3">
                <SecondaryButton @click="settleConfirm(false)">Cancelar</SecondaryButton>
                <button
                    type="button"
                    class="rounded-md border border-transparent px-4 py-2 text-sm font-semibold text-white focus:outline-none focus:ring-2 focus:ring-offset-2"
                    :class="
                        confirmState.danger
                            ? 'bg-red-600 hover:bg-red-700 focus:ring-red-500'
                            : 'bg-indigo-600 hover:bg-indigo-700 focus:ring-indigo-500'
                    "
                    @click="settleConfirm(true)"
                >
                    {{ confirmState.confirmLabel }}
                </button>
            </div>
        </div>
    </Modal>
</template>
