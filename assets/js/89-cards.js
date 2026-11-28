'use strict';

/**
 * Cauce · tarjetas de crédito: alta, edición y pago.
 */
(() => {
    const form = document.querySelector('[data-card-form]');

    if (form) {
        const idInput = form.querySelector('[name="id"]');
        const title = document.getElementById('cardFormTitle');
        const kicker = form.closest('.offcanvas')?.querySelector('[data-card-form-kicker]');
        const submit = form.querySelector('[data-card-submit]');
        const currency = document.getElementById('currency-moneda');
        const createOnly = form.querySelectorAll('[data-card-create-only]');
        const editOnly = form.querySelectorAll('[data-card-edit-only]');

        const setValue = (field, value) => {
            if (field) {
                field.value = value || '';
            }
        };

        const field = (name) => form.querySelector(`[data-card-field="${name}"]`);

        const setMode = (editing) => {
            form.setAttribute('action', editing ? '/tarjetas/actualizar' : '/tarjetas');

            if (title) {
                title.textContent = editing ? t('common.actions.edit') : t('cards.create');
            }

            if (kicker) {
                kicker.textContent = editing ? t('common.actions.edit') : t('cards.create');
            }

            if (submit) {
                submit.textContent = editing ? t('common.actions.save') : t('cards.create');
            }

            createOnly.forEach((block) => {
                block.hidden = editing;
                block.querySelectorAll('input, select').forEach((input) => {
                    input.disabled = editing;
                });
            });

            editOnly.forEach((block) => {
                block.hidden = !editing;
            });
        };

        const reset = () => {
            form.reset();
            setValue(idInput, '');
            setMode(false);
        };

        document.querySelectorAll('[data-card-reset]').forEach((button) => {
            button.addEventListener('click', reset);
        });

        document.querySelectorAll('[data-card-edit]').forEach((button) => {
            button.addEventListener('click', () => {
                setValue(idInput, button.dataset.id);
                setValue(field('nombre'), button.dataset.name);
                setValue(field('banco'), button.dataset.bank);
                setValue(field('marca'), button.dataset.brand);
                setValue(field('ultimos4'), button.dataset.last4);
                setValue(field('titular'), button.dataset.holder);
                setValue(field('limite_credito'), button.dataset.limit);
                setValue(field('tasa_interes'), button.dataset.rate);
                setValue(field('gat'), button.dataset.gat);
                setValue(field('pago_minimo'), button.dataset.minimum);
                setValue(field('dia_corte'), button.dataset.cutoff);
                setValue(field('dia_pago'), button.dataset.payment);
                setValue(field('notas'), button.dataset.notes);
                setValue(currency, button.dataset.currency);
                setMode(true);
            });
        });

        setMode(false);
    }

    // Pago de tarjeta: muestra el bloque que pide cada origen.
    const payOrigins = document.querySelectorAll('[data-card-pay-origin]');
    const payPanels = document.querySelectorAll('[data-card-pay-panel]');

    if (payOrigins.length > 0) {
        const syncOrigin = () => {
            const current = Array.from(payOrigins).find((radio) => radio.checked);
            const value = current ? current.value : 'ingreso';

            payPanels.forEach((panel) => {
                const visible = panel.getAttribute('data-card-pay-panel') === value;
                panel.hidden = !visible;
                panel.querySelectorAll('select, input').forEach((input) => {
                    input.disabled = !visible;
                });
            });
        };

        payOrigins.forEach((radio) => radio.addEventListener('change', syncOrigin));
        syncOrigin();
    }
})();
