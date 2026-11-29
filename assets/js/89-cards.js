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
        const editOnly = form.querySelectorAll('[data-card-edit-only]');
        const colorPicker = form.querySelector('[data-card-color-picker]');
        const colorCustom = form.querySelector('[data-card-color-custom]');
        const colorButtons = Array.from(form.querySelectorAll('[data-card-color-option]'));
        const coverCurrent = form.querySelector('[data-card-cover-current]');
        const coverPreview = form.querySelector('[data-card-cover-preview]');
        const coverRemove = form.querySelector('[data-card-cover-remove]');
        const coverInput = form.querySelector('[data-card-cover-input]');
        let coverObjectUrl = null;

        const setValue = (field, value) => {
            if (field) {
                field.value = value || '';
            }
        };

        const field = (name) => form.querySelector(`[data-card-field="${name}"]`);
        const colorField = field('color_plastico');

        const syncColor = (value) => {
            const color = /^#[0-9a-f]{6}$/i.test(value || '') ? value.toLowerCase() : '';

            if (colorField) {
                colorField.value = color;
            }

            colorButtons.forEach((button) => {
                const selected = (button.dataset.cardColor || '').toLowerCase() === color;
                button.classList.toggle('is-selected', selected);
                button.setAttribute('aria-pressed', selected ? 'true' : 'false');
            });

            if (colorPicker) {
                if (color !== '') {
                    colorPicker.value = color;
                }

                const isCustom = color !== '' && !colorButtons.some(
                    (button) => (button.dataset.cardColor || '').toLowerCase() === color
                );
                colorCustom?.classList.toggle('is-selected', isCustom);
            }
        };

        const setCover = (url) => {
            if (coverObjectUrl !== null) {
                URL.revokeObjectURL(coverObjectUrl);
                coverObjectUrl = null;
            }

            if (!coverCurrent || !coverPreview) {
                return;
            }

            const hasCover = typeof url === 'string' && url !== '';
            coverCurrent.hidden = !hasCover;

            if (hasCover) {
                coverPreview.src = url;
            } else {
                coverPreview.removeAttribute('src');
            }

            if (coverRemove) {
                coverRemove.checked = false;
            }
        };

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

            editOnly.forEach((block) => {
                block.hidden = !editing;
            });
        };

        const reset = () => {
            form.reset();
            setValue(idInput, '');
            syncColor('');
            setCover(null);

            if (coverInput) {
                coverInput.value = '';
            }

            setMode(false);
        };

        colorButtons.forEach((button) => {
            button.addEventListener('click', () => syncColor(button.dataset.cardColor || ''));
        });

        colorPicker?.addEventListener('input', () => syncColor(colorPicker.value));

        coverInput?.addEventListener('change', () => {
            const file = coverInput.files && coverInput.files[0];

            if (!file || !/^image\//.test(file.type) || !coverCurrent || !coverPreview) {
                return;
            }

            if (coverObjectUrl !== null) {
                URL.revokeObjectURL(coverObjectUrl);
            }

            coverObjectUrl = URL.createObjectURL(file);
            coverCurrent.hidden = false;
            coverPreview.src = coverObjectUrl;

            if (coverRemove) {
                coverRemove.checked = false;
            }
        });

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
                setValue(field('saldo_actual'), button.dataset.balance);
                syncColor(button.dataset.color || '');
                setCover(button.dataset.coverUrl || '');
                setMode(true);
            });
        });

        syncColor('');
        setCover(null);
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
