<?php

$card = $card ?? [];
$charges = $charges ?? [];
$breakdown = $breakdown ?? [];
$recurring = $recurring ?? [];
$payments = $payments ?? [];
$categories = $categories ?? [];
$defaultCategory = (string) ($default_category ?? ($categories[0]['nombre'] ?? ''));
$savingsBags = $savings_bags ?? [];
$scope = (string) ($scope ?? 'periodo');
$period = $period ?? [];
$canArchive = (bool) ($can_archive ?? false);
$canDelete = (bool) ($can_delete ?? false);
$cardId = (int) ($card['id'] ?? 0);
$cardCurrency = (string) ($card['moneda'] ?? ($currentUser['moneda_activa'] ?? 'MXN'));
$archived = !empty($card['archivada']);
$dateLabel = static function (?string $value): string {
    if ($value === null || trim($value) === '') {
        return '—';
    }

    return strlen($value) > 10 ? format_datetime($value) : format_date($value . ' 12:00:00');
};
$rawMoney = static fn (int $cents): string => number_format($cents / 100, 2, '.', '');
$timezone = new DateTimeZone((string) ($currentUser['zona_horaria'] ?? config('app.timezone', 'UTC')));
$today = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
$origins = ['ingreso' => 'bi-wallet2', 'ahorro' => 'bi-piggy-bank', 'otro' => 'bi-three-dots'];
$defaultOrigin = $categories !== [] ? 'ingreso' : ($savingsBags !== [] ? 'ahorro' : 'otro');
?>
<div class="page-heading">
    <div>
        <a href="/tarjetas" class="small text-secondary text-decoration-none d-inline-flex align-items-center gap-1 mb-2">
            <i class="bi bi-arrow-left" aria-hidden="true"></i><?= e(__('cards.show.back')) ?>
        </a>
        <span class="badge phase-badge mb-2"><?= e(__('cards.badge')) ?></span>
        <h1 class="h3 mb-1"><?= e((string) ($card['nombre'] ?? '')) ?></h1>
        <p class="text-secondary mb-0">
            <?= e((string) ($card['banco'] ?? '')) ?>
            <?php if (!empty($card['marca'])): ?> · <?= e((string) $card['marca']) ?><?php endif; ?>
            <?php if (!empty($card['ultimos4'])): ?> · •••• <?= e((string) $card['ultimos4']) ?><?php endif; ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($archived): ?>
            <form method="post" action="/tarjetas/reactivar" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $cardId ?>">
                <button type="submit" class="btn btn-outline-primary"><?= e(__('cards.archived.reactivate')) ?></button>
            </form>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary" data-card-edit
                data-id="<?= $cardId ?>"
                data-name="<?= e((string) $card['nombre']) ?>"
                data-bank="<?= e((string) ($card['banco'] ?? '')) ?>"
                data-brand="<?= e((string) ($card['marca'] ?? '')) ?>"
                data-last4="<?= e((string) ($card['ultimos4'] ?? '')) ?>"
                data-holder="<?= e((string) ($card['titular'] ?? '')) ?>"
                data-limit="<?= $card['limite_credito_centavos'] !== null ? e($rawMoney((int) $card['limite_credito_centavos'])) : '' ?>"
                data-rate="<?= e((string) ($card['tasa_interes'] ?? '')) ?>"
                data-gat="<?= e((string) ($card['gat'] ?? '')) ?>"
                data-minimum="<?= $card['pago_minimo_centavos'] !== null ? e($rawMoney((int) $card['pago_minimo_centavos'])) : '' ?>"
                data-cutoff="<?= e((string) ($card['dia_corte'] ?? '')) ?>"
                data-payment="<?= e((string) ($card['dia_pago'] ?? '')) ?>"
                data-notes="<?= e((string) ($card['notas'] ?? '')) ?>"
                data-currency="<?= e($cardCurrency) ?>"
                data-bs-toggle="offcanvas" data-bs-target="#cardForm">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i><?= e(__('common.actions.edit')) ?>
        </button>
        <?php if (!$archived && (int) ($card['saldo_centavos'] ?? 0) > 0): ?>
            <button type="button" class="btn btn-primary" data-bs-toggle="offcanvas" data-bs-target="#cardPayment">
                <i class="bi bi-cash-coin me-1" aria-hidden="true"></i><?= e(__('cards.pay')) ?>
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-5">
        <div class="credit-card-visual">
            <div class="credit-card-visual-top">
                <span class="credit-card-bank"><?= e((string) (($card['banco'] ?? '') ?: __('cards.fields.credit_card'))) ?></span>
                <span class="credit-card-brand"><?= e((string) ($card['marca'] ?? '')) ?></span>
            </div>
            <div class="credit-card-visual-number">
                <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                <span>•••• •••• •••• <?= e((string) ($card['ultimos4'] ?? '••••')) ?></span>
            </div>
            <div class="credit-card-visual-bottom">
                <span><?= e((string) ($card['titular'] ?? '')) ?></span>
                <span><?= e($cardCurrency) ?></span>
            </div>
        </div>
    </div>
    <div class="col-12 col-xl-7">
        <div class="row g-3 h-100">
            <div class="col-6">
                <div class="finance-card h-100">
                    <span class="finance-card-label"><?= e(__('cards.fields.balance')) ?></span>
                    <span class="finance-card-value"><?= money_html((int) ($card['saldo_centavos'] ?? 0), $cardCurrency) ?></span>
                </div>
            </div>
            <div class="col-6">
                <div class="finance-card h-100">
                    <span class="finance-card-label"><?= e(__('cards.fields.limit')) ?></span>
                    <span class="finance-card-value">
                        <?= $card['limite_centavos'] !== null ? money_html((int) $card['limite_centavos'], $cardCurrency) : '—' ?>
                    </span>
                </div>
            </div>
            <div class="col-6">
                <div class="finance-card h-100">
                    <span class="finance-card-label"><?= e(__('cards.summary.available')) ?></span>
                    <span class="finance-card-value">
                        <?= $card['disponible_centavos'] !== null ? money_html((int) $card['disponible_centavos'], $cardCurrency) : '—' ?>
                    </span>
                </div>
            </div>
            <div class="col-6">
                <div class="finance-card h-100">
                    <span class="finance-card-label"><?= e(__('cards.fields.next_payment')) ?></span>
                    <span class="finance-card-value"><?= e($dateLabel($card['proximo_pago'] ?? null)) ?></span>
                    <?php if (($card['dias_para_pago'] ?? null) !== null): ?>
                        <span class="small text-secondary">
                            <?= e(__('cards.card.days', [':days' => (string) $card['dias_para_pago']])) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($card['limite_centavos'] !== null): ?>
                <div class="col-12">
                    <div class="finance-progress" aria-hidden="true">
                        <span style="width: <?= (int) ($card['uso'] ?? 0) ?>%"></span>
                    </div>
                    <span class="small text-secondary"><?= e(__('cards.card.used', [':percent' => (string) ($card['uso'] ?? 0)])) ?></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="surface-card mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h2 class="h5 mb-1"><?= e(__('cards.details.title')) ?></h2>
            <p class="small text-secondary mb-0"><?= e(__('cards.details.hint')) ?></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!$archived): ?>
                <a href="/gastos/nuevo?tarjeta_id=<?= $cardId ?>" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(__('cards.details.new_expense')) ?>
                </a>
                <a href="/ajustes/recurrentes?tarjeta_id=<?= $cardId ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= e(__('cards.details.new_recurring')) ?>
                </a>
            <?php else: ?>
                <span class="small text-secondary align-self-center"><?= e(__('cards.archived.badge')) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <dl class="row small mt-3 mb-0">
        <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.holder')) ?></dt>
        <dd class="col-7 col-md-9 mb-2"><?= e((string) ($card['titular'] ?? '—')) ?></dd>

        <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.cutoff')) ?></dt>
        <dd class="col-7 col-md-9 mb-2"><?= e($card['dia_corte'] !== null ? __('cards.fields.day_value', [':day' => (string) $card['dia_corte']]) : '—') ?></dd>

        <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.payment_day')) ?></dt>
        <dd class="col-7 col-md-9 mb-2"><?= e($card['dia_pago'] !== null ? __('cards.fields.day_value', [':day' => (string) $card['dia_pago']]) : '—') ?></dd>

        <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.rate')) ?></dt>
        <dd class="col-7 col-md-9 mb-2"><?= e($card['tasa_interes'] !== null ? $card['tasa_interes'] . '%' : '—') ?></dd>

        <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.gat')) ?></dt>
        <dd class="col-7 col-md-9 mb-2"><?= e($card['gat'] !== null ? $card['gat'] . '%' : '—') ?></dd>

        <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.minimum')) ?></dt>
        <dd class="col-7 col-md-9 mb-2">
            <?= $card['pago_minimo_centavos'] !== null ? money_html((int) $card['pago_minimo_centavos'], $cardCurrency) : '—' ?>
        </dd>

        <?php if (!empty($card['notas'])): ?>
            <dt class="col-5 col-md-3 text-secondary fw-normal"><?= e(__('cards.fields.notes')) ?></dt>
            <dd class="col-7 col-md-9 mb-0"><?= nl2br(e((string) $card['notas'])) ?></dd>
        <?php endif; ?>
    </dl>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-7">
        <div class="surface-card h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1"><?= e(__('cards.breakdown.title')) ?></h2>
                    <p class="small text-secondary mb-0">
                        <?= e($scope === 'periodo'
                            ? __('cards.breakdown.period', [':start' => format_date($period['inicio'] ?? null), ':end' => format_date($period['fin'] ?? null)])
                            : __('cards.breakdown.all')) ?>
                        · <?= e(__('cards.breakdown.note')) ?>
                    </p>
                </div>
                <div class="btn-group btn-group-sm" role="group">
                    <a href="/tarjetas/ver?id=<?= $cardId ?>&alcance=periodo"
                       class="btn <?= $scope === 'periodo' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                        <?= e(__('cards.breakdown.scope_period')) ?>
                    </a>
                    <a href="/tarjetas/ver?id=<?= $cardId ?>&alcance=todo"
                       class="btn <?= $scope === 'todo' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                        <?= e(__('cards.breakdown.scope_all')) ?>
                    </a>
                </div>
            </div>

            <?php if ($breakdown === []): ?>
                <p class="small text-secondary mb-0"><?= e(__('cards.breakdown.empty')) ?></p>
            <?php else: ?>
                <div class="card-breakdown-list">
                    <?php foreach ($breakdown as $row): ?>
                        <div class="card-breakdown-row">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="fw-semibold"><?= e((string) $row['subcategoria']) ?></span>
                                <span class="text-nowrap"><?= money_html((int) $row['total_centavos'], $cardCurrency) ?></span>
                            </div>
                            <div class="finance-progress mt-1" aria-hidden="true">
                                <span style="width: <?= (int) $row['porcentaje'] ?>%"></span>
                            </div>
                            <span class="small text-secondary">
                                <?= e((string) $row['parte_metodo']) ?> · <?= (int) $row['movimientos'] ?> <?= e(__('cards.breakdown.movements')) ?>
                                · <?= (int) $row['porcentaje'] ?>%
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-12 col-xl-5">
        <div class="surface-card h-100">
            <h2 class="h5 mb-1"><?= e(__('cards.recurring.title')) ?></h2>
            <p class="small text-secondary mb-3"><?= e(__('cards.recurring.hint')) ?></p>

            <?php if ($recurring === []): ?>
                <p class="small text-secondary mb-0"><?= e(__('cards.recurring.empty')) ?></p>
            <?php else: ?>
                <div class="settings-list">
                    <?php foreach ($recurring as $item): ?>
                        <div class="settings-row">
                            <div class="flex-grow-1">
                                <span class="fw-semibold d-block">
                                    <?= e((string) $item['nombre']) ?>
                                    <?php if ((int) ($item['activo'] ?? 0) !== 1): ?>
                                        <span class="badge text-bg-secondary ms-1"><?= e(__('expenses.recurring.inactive')) ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="small text-secondary">
                                    <?= e((string) $item['parte_metodo']) ?>
                                    · <?= e(__('onboarding.recurrencia.' . (string) $item['recurrencia'])) ?>
                                    · <?= e(__('expenses.recurring.next_short')) ?>: <?= e(format_date($item['proxima_ejecucion'] ?? null)) ?>
                                </span>
                            </div>
                            <span class="fw-semibold text-nowrap"><?= money_html((int) $item['monto_centavos'], (string) $item['moneda']) ?></span>
                            <a href="/ajustes/recurrentes?editar=<?= (int) $item['id'] ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="surface-card mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h2 class="h5 mb-1"><?= e(__('cards.charges.title')) ?></h2>
            <p class="small text-secondary mb-0"><?= e(__('cards.charges.hint')) ?></p>
        </div>
        <span class="small text-secondary"><?= e(__('cards.charges.count', [':count' => (string) count($charges)])) ?></span>
    </div>

    <?php if ($charges === []): ?>
        <p class="small text-secondary mb-0"><?= e(__('cards.charges.empty')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th><?= e(__('cards.charges.date')) ?></th>
                        <th><?= e(__('cards.charges.description')) ?></th>
                        <th><?= e(__('cards.charges.category')) ?></th>
                        <th class="text-end"><?= e(__('cards.charges.amount')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($charges as $charge): ?>
                        <tr>
                            <td class="small text-secondary"><?= e(format_date($charge['fecha'] ?? null)) ?></td>
                            <td>
                                <a href="/gastos/ver?id=<?= (int) $charge['id'] ?>" class="text-decoration-none">
                                    <?= e((string) (($charge['nota'] ?? '') !== '' ? $charge['nota'] : ($charge['subcategoria_nombre'] ?? $charge['parte_metodo']))) ?>
                                </a>
                                <?php if (!empty($charge['recurrente_nombre'])): ?>
                                    <span class="badge text-bg-light border ms-1"><?= e(__('cards.charges.recurring')) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?= e((string) $charge['parte_metodo']) ?>
                                <?php if (!empty($charge['subcategoria_nombre'])): ?>
                                    · <?= e((string) $charge['subcategoria_nombre']) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?= money_html(
                                    (int) ($charge['tarjeta_monto_centavos'] ?? $charge['monto_centavos']),
                                    (string) ($charge['tarjeta_monto_centavos'] !== null ? $cardCurrency : $charge['moneda'])
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="surface-card mb-4">
    <h2 class="h5 mb-3"><?= e(__('cards.payments.title')) ?></h2>

    <?php if ($payments === []): ?>
        <p class="small text-secondary mb-0"><?= e(__('cards.payments.empty')) ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th><?= e(__('cards.payments.date')) ?></th>
                        <th class="text-end"><?= e(__('cards.payments.amount')) ?></th>
                        <th><?= e(__('cards.payments.source')) ?></th>
                        <th><?= e(__('cards.payments.note')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment): ?>
                        <tr>
                            <td class="small text-secondary"><?= e(format_datetime($payment['fecha'] ?? null)) ?></td>
                            <td class="text-end"><?= money_html((int) $payment['monto_centavos'], (string) $payment['moneda']) ?></td>
                            <td class="small"><?= e(__('debts.payment.origins.' . (string) ($payment['origen'] ?? 'otro'))) ?></td>
                            <td class="small text-secondary"><?= e((string) ($payment['nota'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="surface-card mb-4">
    <h2 class="h5 mb-1"><?= e(__('cards.maintenance.title')) ?></h2>
    <p class="small text-secondary mb-3"><?= e(__('cards.maintenance.hint')) ?></p>
    <div class="d-flex flex-wrap gap-2">
        <?php if (!$archived): ?>
            <form method="post" action="/tarjetas/archivar" class="m-0"
                  data-confirm="<?= e(__('cards.confirm_archive')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $cardId ?>">
                <button type="submit" class="btn btn-outline-secondary" <?= $canArchive ? '' : 'disabled' ?>>
                    <?= e(__('cards.archive')) ?>
                </button>
            </form>
        <?php endif; ?>
        <form method="post" action="/tarjetas/eliminar" class="m-0"
              data-confirm="<?= e(__('cards.confirm_delete')) ?>" data-confirm-danger>
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $cardId ?>">
            <button type="submit" class="btn btn-outline-danger" <?= $canDelete ? '' : 'disabled' ?>>
                <?= e(__('common.actions.delete')) ?>
            </button>
        </form>
    </div>
    <?php if (!$canArchive): ?>
        <p class="small text-secondary mt-2 mb-0"><?= e(__('cards.maintenance.archive_hint')) ?></p>
    <?php endif; ?>
    <?php if (!$canDelete): ?>
        <p class="small text-secondary mt-1 mb-0"><?= e(__('cards.maintenance.delete_hint')) ?></p>
    <?php endif; ?>
</div>

<?= partial('cards/_form') ?>

<div class="offcanvas offcanvas-bottom finance-sheet" tabindex="-1" id="cardPayment" aria-labelledby="cardPaymentTitle">
    <div class="offcanvas-header">
        <div>
            <span class="small text-secondary d-block"><?= e(__('cards.pay')) ?></span>
            <h2 class="offcanvas-title h5 mb-0" id="cardPaymentTitle"><?= e(__('cards.payment.title')) ?></h2>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= e(__('common.actions.close')) ?>"></button>
    </div>
    <div class="offcanvas-body">
        <form method="post" action="/tarjetas/pagar" class="row g-3">
            <?= csrf_field() ?>
            <input type="hidden" name="deuda_id" value="<?= $cardId ?>">

            <div class="col-12">
                <p class="fw-semibold mb-0"><?= e((string) $card['nombre']) ?></p>
                <p class="small text-secondary mb-0">
                    <?= e(__('cards.fields.balance')) ?>: <?= format_money((int) ($card['saldo_centavos'] ?? 0), $cardCurrency) ?>
                </p>
            </div>

            <div class="col-6">
                <label class="form-label" for="card-payment-amount"><?= e(__('cards.payment.amount')) ?></label>
                <input type="text" inputmode="decimal" class="form-control" id="card-payment-amount" name="monto" required>
            </div>
            <div class="col-6">
                <label class="form-label" for="card-payment-date"><?= e(__('cards.payment.date')) ?></label>
                <input type="date" class="form-control" id="card-payment-date" name="fecha" value="<?= e($today) ?>" required>
            </div>

            <div class="col-12">
                <label class="form-label" for="card-payment-note"><?= e(__('cards.payment.note')) ?></label>
                <input type="text" class="form-control" id="card-payment-note" name="nota" maxlength="255">
            </div>

            <fieldset class="col-12">
                <legend class="form-label fs-6 mb-2"><?= e(__('cards.payment.origin')) ?></legend>
                <div class="debt-origin-options" role="radiogroup">
                    <?php foreach ($origins as $origin => $icon): ?>
                        <input type="radio" class="btn-check" name="origen" id="card-origin-<?= e($origin) ?>"
                               value="<?= e($origin) ?>" data-card-pay-origin <?= $origin === $defaultOrigin ? 'checked' : '' ?>>
                        <label class="btn btn-outline-secondary debt-origin-option" for="card-origin-<?= e($origin) ?>">
                            <i class="bi <?= e($icon) ?>" aria-hidden="true"></i>
                            <span><?= e(__('debts.payment.origins.' . $origin)) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div class="col-12" data-card-pay-panel="ingreso">
                <label class="form-label" for="card-payment-category"><?= e(__('cards.payment.category')) ?></label>
                <select class="form-select" id="card-payment-category" name="parte_metodo">
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e((string) $category['nombre']) ?>"
                                <?= (string) $category['nombre'] === $defaultCategory ? 'selected' : '' ?>>
                            <?= e((string) $category['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12" data-card-pay-panel="ahorro" hidden>
                <?php if ($savingsBags === []): ?>
                    <p class="small text-warning-emphasis mb-0">
                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i><?= e(__('debts.payment.no_bags')) ?>
                    </p>
                <?php else: ?>
                    <label class="form-label" for="card-payment-bag"><?= e(__('debts.payment.bag')) ?></label>
                    <select class="form-select" id="card-payment-bag" name="bolsa">
                        <?php foreach ($savingsBags as $bag): ?>
                            <option value="c:<?= (int) $bag['id'] ?>">
                                <?= e(__('debts.payment.bag_free', [
                                    ':name' => (string) $bag['nombre'],
                                    ':amount' => format_money((int) $bag['sin_asignar_centavos'], (string) $bag['moneda']),
                                ])) ?>
                            </option>
                            <?php foreach ($bag['metas'] as $meta): ?>
                                <option value="m:<?= (int) $meta['id'] ?>">
                                    <?= e(__('debts.payment.bag_meta', [':bag' => (string) $bag['nombre'], ':meta' => (string) $meta['nombre']])) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1"><?= e(__('cards.payment.submit')) ?></button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">
                    <?= e(__('common.actions.cancel')) ?>
                </button>
            </div>
        </form>
    </div>
</div>
