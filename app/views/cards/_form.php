<?php

$currency = (string) ($currentUser['moneda_activa'] ?? 'MXN');
$palette = ['#157f6b', '#1e5aa8', '#1f2937', '#6d28d9', '#be185d', '#b91c1c', '#c2410c', '#a16207', '#e5e7eb'];
?>
<div class="offcanvas offcanvas-bottom finance-sheet" tabindex="-1" id="cardForm" aria-labelledby="cardFormTitle">
    <div class="offcanvas-header">
        <div>
            <span class="small text-secondary d-block" data-card-form-kicker><?= e(__('cards.create')) ?></span>
            <h2 class="offcanvas-title h5 mb-0" id="cardFormTitle"><?= e(__('cards.create')) ?></h2>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= e(__('common.actions.close')) ?>"></button>
    </div>
    <div class="offcanvas-body">
        <form method="post" action="/tarjetas" class="row g-3" enctype="multipart/form-data" data-card-form>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="">

            <div class="col-12">
                <label class="form-label" for="card-name"><?= e(__('cards.fields.name')) ?></label>
                <input type="text" class="form-control" id="card-name" name="nombre" maxlength="120" required
                       data-card-field="nombre" placeholder="<?= e(__('cards.fields.name_placeholder')) ?>">
            </div>

            <div class="col-6">
                <label class="form-label" for="card-bank"><?= e(__('cards.fields.bank')) ?></label>
                <input type="text" class="form-control" id="card-bank" name="banco" maxlength="80"
                       data-card-field="banco" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>
            <div class="col-6">
                <label class="form-label" for="card-brand"><?= e(__('cards.fields.brand')) ?></label>
                <input type="text" class="form-control" id="card-brand" name="marca" maxlength="40"
                       data-card-field="marca" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>

            <div class="col-6">
                <label class="form-label" for="card-last4"><?= e(__('cards.fields.last4')) ?></label>
                <input type="text" class="form-control" id="card-last4" name="ultimos4" maxlength="4"
                       inputmode="numeric" pattern="[0-9]{4}" data-card-field="ultimos4"
                       placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>
            <div class="col-6">
                <label class="form-label" for="card-holder"><?= e(__('cards.fields.holder')) ?></label>
                <input type="text" class="form-control" id="card-holder" name="titular" maxlength="120"
                       data-card-field="titular" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>

            <div class="col-6">
                <label class="form-label" for="card-limit"><?= e(__('cards.fields.limit')) ?></label>
                <input type="text" inputmode="decimal" class="form-control" id="card-limit" name="limite_credito"
                       data-card-field="limite_credito" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>
            <div class="col-6">
                <label class="form-label" for="card-balance"><?= e(__('cards.fields.balance')) ?></label>
                <input type="text" inputmode="decimal" class="form-control" id="card-balance" name="saldo_actual"
                       data-card-field="saldo_actual" placeholder="<?= e(__('cards.fields.balance_hint')) ?>">
                <div class="form-text"><?= e(__('cards.fields.balance_edit_hint')) ?></div>
            </div>

            <div class="col-6">
                <label class="form-label" for="card-rate"><?= e(__('cards.fields.rate')) ?></label>
                <input type="text" inputmode="decimal" class="form-control" id="card-rate" name="tasa_interes"
                       data-card-field="tasa_interes" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>
            <div class="col-6">
                <label class="form-label" for="card-gat"><?= e(__('cards.fields.gat')) ?></label>
                <input type="text" inputmode="decimal" class="form-control" id="card-gat" name="gat"
                       data-card-field="gat" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>

            <div class="col-6">
                <label class="form-label" for="card-minimum"><?= e(__('cards.fields.minimum')) ?></label>
                <input type="text" inputmode="decimal" class="form-control" id="card-minimum" name="pago_minimo"
                       data-card-field="pago_minimo" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>
            <div class="col-6">
                <?= partial('partials/currency-select', [
                    'name' => 'moneda',
                    'selected' => $currency,
                ]) ?>
            </div>

            <div class="col-6">
                <label class="form-label" for="card-cutoff"><?= e(__('cards.fields.cutoff')) ?></label>
                <input type="number" class="form-control" id="card-cutoff" name="dia_corte" min="1" max="31"
                       data-card-field="dia_corte" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>
            <div class="col-6">
                <label class="form-label" for="card-payment"><?= e(__('cards.fields.payment_day')) ?></label>
                <input type="number" class="form-control" id="card-payment" name="dia_pago" min="1" max="31"
                       data-card-field="dia_pago" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>

            <div class="col-12">
                <label class="form-label" for="card-notes"><?= e(__('cards.fields.notes')) ?></label>
                <input type="text" class="form-control" id="card-notes" name="notas" maxlength="255"
                       data-card-field="notas" placeholder="<?= e(__('cards.fields.optional')) ?>">
            </div>

            <div class="col-12">
                <span class="form-label d-block"><?= e(__('cards.fields.color')) ?></span>
                <div class="card-color-grid" role="group" aria-label="<?= e(__('cards.fields.color')) ?>">
                    <button type="button" class="card-color-swatch is-default is-selected"
                            data-card-color-option data-card-color="" aria-pressed="true"
                            title="<?= e(__('cards.fields.color_default')) ?>">
                        <span class="visually-hidden"><?= e(__('cards.fields.color_default')) ?></span>
                    </button>
                    <?php foreach ($palette as $hex): ?>
                        <button type="button" class="card-color-swatch"
                                data-card-color-option data-card-color="<?= e($hex) ?>"
                                style="--swatch-color: <?= e($hex) ?>" aria-pressed="false"
                                title="<?= e(__('cards.fields.color_option', [':color' => $hex])) ?>">
                            <span class="visually-hidden"><?= e(__('cards.fields.color_option', [':color' => $hex])) ?></span>
                        </button>
                    <?php endforeach; ?>
                    <label class="card-color-custom" data-card-color-custom title="<?= e(__('cards.fields.color_custom')) ?>">
                        <input type="color" class="form-control form-control-color" value="#157f6b"
                               data-card-color-picker aria-label="<?= e(__('cards.fields.color_custom')) ?>">
                    </label>
                </div>
                <input type="hidden" name="color_plastico" data-card-field="color_plastico" value="">
                <p class="form-text mb-0"><?= e(__('cards.fields.color_hint')) ?></p>
            </div>

            <div class="col-12">
                <span class="form-label d-block"><?= e(__('cards.fields.image')) ?></span>
                <div class="card-image-field" data-card-cover-current hidden>
                    <img alt="" class="card-image-preview" data-card-cover-preview>
                    <label class="form-check m-0">
                        <input class="form-check-input" type="checkbox" name="quitar_portada" value="1" data-card-cover-remove>
                        <span class="form-check-label"><?= e(__('cards.fields.image_remove')) ?></span>
                    </label>
                </div>
                <input type="file" class="form-control" name="portada" accept="image/jpeg,image/png,image/webp,image/gif"
                       data-card-cover-input>
                <p class="form-text mb-0"><?= e(__('cards.fields.image_hint')) ?></p>
            </div>

            <p class="col-12 small text-secondary mb-0" data-card-edit-only hidden>
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= e(__('cards.form.edit_hint')) ?>
            </p>

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1" data-card-submit><?= e(__('cards.create')) ?></button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">
                    <?= e(__('common.actions.cancel')) ?>
                </button>
            </div>
        </form>
    </div>
</div>
