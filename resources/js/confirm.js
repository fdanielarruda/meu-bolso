import { reactive } from 'vue';

export const confirmState = reactive({
    show: false,
    title: '',
    message: '',
    confirmLabel: 'Confirmar',
    danger: false,
    resolve: null,
});

/**
 * Abre o diálogo de confirmação do sistema. Retorna uma Promise<boolean>.
 */
export function confirmDialog({ title = 'Confirmar', message = '', confirmLabel = 'Confirmar', danger = false } = {}) {
    return new Promise((resolve) => {
        confirmState.resolve?.(false);
        Object.assign(confirmState, { show: true, title, message, confirmLabel, danger, resolve });
    });
}

export function settleConfirm(result) {
    const resolve = confirmState.resolve;
    confirmState.show = false;
    confirmState.resolve = null;
    resolve?.(result);
}
