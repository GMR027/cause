<?php

$cards = $cards ?? [];
$archivedCards = $archived_cards ?? [];
$totalConsumo = (int) ($total_consumo_centavos ?? 0);
$totalLimite = $total_limite_centavos ?? null;
$totalDisponible = $total_disponible_centavos ?? null;
$activeCount = (int) ($active_count ?? 0);
$archivedCount = (int) ($archived_count ?? 0);
$currency = (string) ($currency ?? ($currentUser['moneda_activa'] ?? 'MXN'));
$rawMoney = static fn (int $cents): string => number_format($cents / 100, 2, '.', '');
$dateLabel = static function (?string $value): string {
    if ($value === null || trim($value) === '') {
        return '—';
    }

    return strlen($value) > 10 ? format_datetime($value) : format_date($value . ' 12:00:00');
};
?>
<div class="page-heading">
    <div>
        <span class="badge phase-badge mb-2"><?= e(__('cards.badge')) ?></span>
        <h1 class="h3 mb-1"><?= e(__('cards.title')) ?></h1>
        <p class="text-secondary mb-0"><?= e(__('cards.subtitle')) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?= partial('partials/lesson', ['lesson' => lesson_for('deudas')]) ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="offcanvas" data-bs-target="#cardForm"
                data-card-reset>
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(__('cards.create')) ?>
        </button>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="finance-card">
            <span class="finance-card-label"><?= e(__('cards.summary.balance')) ?></span>
            <span class="finance-card-value"><?= money_html($totalConsumo, $currency) ?></span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="finance-card">
            <span class="finance-card-label"><?= e(__('cards.summary.limit')) ?></span>
            <span class="finance-card-value">
                <?= $totalLimite !== null ? money_html((int) $totalLimite, $currency) : '—' ?>
            </span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="finance-card">
            <span class="finance-card-label"><?= e(__('cards.summary.available')) ?></span>
            <span class="finance-card-value">
                <?= $totalDisponible !== null ? money_html((int) $totalDisponible, $currency) : '—' ?>
            </span>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="finance-card finance-card-accent">
            <span class="finance-card-label"><?= e(__('cards.summary.active')) ?></span>
            <span class="finance-card-value"><?= $activeCount ?></span>
            <span class="small text-secondary">
                <?= e(__('cards.summary.archived', [':count' => (string) $archivedCount])) ?>
            </span>
        </div>
    </div>
</div>

<?php if ($cards === [] && $archivedCards === []): ?>
    <div class="surface-card text-center py-5">
        <i class="bi bi-credit-card-2-front fs-2 text-secondary" aria-hidden="true"></i>
        <p class="mt-2 mb-1 fw-semibold"><?= e(__('cards.empty')) ?></p>
        <p class="small text-secondary mb-3"><?= e(__('cards.empty_hint')) ?></p>
        <button type="button" class="btn btn-primary" data-bs-toggle="offcanvas" data-bs-target="#cardForm"
                data-card-reset>
            <?= e(__('cards.create')) ?>
        </button>
    </div>
<?php else: ?>
    <?php if ($cards !== []): ?>
        <div class="cards-grid mb-4">
            <?php foreach ($cards as $card): ?>
                <?php
                $cardId = (int) $card['id'];
                $cardCurrency = (string) $card['moneda'];
                $limit = $card['limite_centavos'] ?? null;
                $available = $card['disponible_centavos'] ?? null;
                $uso = $card['uso'];
                $archived = !empty($card['archivada']);
                ?>
                <article class="debt-card credit-card-tile">
                    <div class="credit-card-brand">
                        <?php if (!empty($card['banco'])): ?>
                            <span class="credit-card-bank"><?= e((string) $card['banco']) ?></span>
                        <?php endif; ?>
                        <span class="credit-card-name"><?= e((string) $card['nombre']) ?></span>
                    </div>

                    <div class="credit-card-number">
                        <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                        <span>•••• <?= e((string) ($card['ultimos4'] ?? '••••')) ?></span>
                    </div>

                    <div class="credit-card-meta">
                        <span><?= e((string) ($card['marca'] ?? '—')) ?></span>
                        <span><?= e($cardCurrency) ?></span>
                    </div>

                    <div class="mt-3">
                        <span class="small text-secondary d-block"><?= e(__('cards.fields.balance')) ?></span>
                        <span class="fw-semibold fs-5"><?= money_html((int) $card['saldo_centavos'], $cardCurrency) ?></span>
                    </div>

                    <?php if ($limit !== null): ?>
                        <div class="finance-progress mt-2" aria-hidden="true">
                            <span style="width: <?= (int) ($uso ?? 0) ?>%"></span>
                        </div>
                        <div class="d-flex justify-content-between small text-secondary mt-1">
                            <span><?= e(__('cards.card.used', [':percent' => (string) ($uso ?? 0)])) ?></span>
                            <span><?= e(__('cards.card.available', [':amount' => format_money((int) $available, $cardCurrency)])) ?></span>
                        </div>
                    <?php else: ?>
                        <p class="small text-secondary mt-2 mb-0"><?= e(__('cards.card.no_limit')) ?></p>
                    <?php endif; ?>

                    <dl class="row small mb-2 mt-3">
                        <dt class="col-6 text-secondary fw-normal"><?= e(__('cards.fields.next_payment')) ?></dt>
                        <dd class="col-6 text-end mb-1"><?= e($dateLabel($card['proximo_pago'] ?? null)) ?></dd>

                        <dt class="col-6 text-secondary fw-normal"><?= e(__('cards.fields.top_category')) ?></dt>
                        <dd class="col-6 text-end mb-1">
                            <?= e((string) ($card['top_categoria'] ?? '—')) ?>
                            <?php if (!empty($card['top_categoria_centavos'])): ?>
                                · <?= e(format_money((int) $card['top_categoria_centavos'], $cardCurrency)) ?>
                            <?php endif; ?>
                        </dd>

                        <dt class="col-6 text-secondary fw-normal"><?= e(__('cards.fields.recurring')) ?></dt>
                        <dd class="col-6 text-end mb-0"><?= (int) ($card['recurrentes_activos'] ?? 0) ?></dd>
                    </dl>

                    <div class="d-flex flex-wrap gap-2 mt-auto">
                        <a href="/tarjetas/ver?id=<?= $cardId ?>" class="btn btn-sm btn-primary">
                            <?= e(__('cards.show.open')) ?>
                        </a>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-card-edit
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
                            <?= e(__('common.actions.edit')) ?>
                        </button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($archivedCards !== []): ?>
        <div class="surface-card mb-4">
            <h2 class="h5 mb-3"><?= e(__('cards.archived.title')) ?></h2>
            <div class="settings-list">
                <?php foreach ($archivedCards as $card): ?>
                    <div class="settings-row">
                        <div class="flex-grow-1">
                            <span class="fw-semibold d-block"><?= e((string) $card['nombre']) ?></span>
                            <span class="small text-secondary">
                                <?= e((string) ($card['banco'] ?? '—')) ?>
                                <?php if (!empty($card['ultimos4'])): ?>
                                    · •••• <?= e((string) $card['ultimos4']) ?>
                                <?php endif; ?>
                                · <?= e(__('cards.archived.badge')) ?>
                            </span>
                        </div>
                        <span class="fw-semibold text-nowrap">
                            <?= money_html((int) $card['saldo_centavos'], (string) $card['moneda']) ?>
                        </span>
                        <a href="/tarjetas/ver?id=<?= (int) $card['id'] ?>" class="btn btn-sm btn-outline-secondary">
                            <?= e(__('cards.show.open')) ?>
                        </a>
                        <form method="post" action="/tarjetas/reactivar" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('cards.archived.reactivate')) ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?= partial('cards/_form') ?>
