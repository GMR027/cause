<?php

$categories = $categories ?? [];
$assigned = (int) ($assigned_centavos ?? 0);
$spent = (int) ($spent_centavos ?? 0);
$available = (int) ($available_centavos ?? 0);
$over = (int) ($over_centavos ?? 0);
$progress = (int) ($progress ?? 0);
$period = $period ?? [];
$currency = (string) ($currency ?? ($currentUser['moneda_activa'] ?? 'MXN'));
?>
<div class="page-heading">
    <div>
        <span class="badge phase-badge mb-2"><?= e(__('mejora.badge')) ?></span>
        <h1 class="h3 mb-1"><?= e(__('mejora.title')) ?></h1>
        <p class="text-secondary mb-0"><?= e(__('mejora.subtitle')) ?></p>
        <p class="small text-secondary mb-0 mt-1">
            <?= e(__('mejora.period', [
                ':start' => format_date($period['inicio'] ?? null),
                ':end' => format_date($period['fin'] ?? null),
            ])) ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/ajustes/ingreso" class="btn btn-outline-secondary">
            <i class="bi bi-sliders me-1" aria-hidden="true"></i><?= e(__('mejora.edit_method')) ?>
        </a>
        <?php if ($categories !== []): ?>
            <a href="/gastos/nuevo?parte=<?= rawurlencode((string) $categories[0]['nombre']) ?>" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= e(__('mejora.new_expense')) ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($categories === []): ?>
    <div class="surface-card text-center py-5">
        <i class="bi bi-stars fs-2 text-secondary" aria-hidden="true"></i>
        <p class="mt-2 mb-1 fw-semibold"><?= e(__('mejora.empty.title')) ?></p>
        <p class="small text-secondary mb-3"><?= e(__('mejora.empty.body')) ?></p>
        <a href="/ajustes/ingreso" class="btn btn-primary"><?= e(__('mejora.empty.action')) ?></a>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="finance-card">
                <span class="finance-card-label"><?= e(__('mejora.summary.assigned')) ?></span>
                <span class="finance-card-value"><?= money_html($assigned, $currency) ?></span>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="finance-card">
                <span class="finance-card-label"><?= e(__('mejora.summary.spent')) ?></span>
                <span class="finance-card-value"><?= money_html($spent, $currency) ?></span>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="finance-card <?= $over > 0 ? 'finance-card-danger' : 'finance-card-accent' ?>">
                <span class="finance-card-label"><?= e($over > 0 ? __('mejora.summary.over') : __('mejora.summary.available')) ?></span>
                <span class="finance-card-value"><?= money_html($over > 0 ? $over : $available, $currency) ?></span>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="finance-card">
                <span class="finance-card-label"><?= e(__('mejora.summary.categories')) ?></span>
                <span class="finance-card-value"><?= count($categories) ?></span>
                <span class="small text-secondary"><?= e(__('mejora.summary.progress', [':percent' => (string) $progress])) ?></span>
            </div>
        </div>
    </div>

    <?php if ($assigned <= 0): ?>
        <div class="alert alert-info small" role="status">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= e(__('mejora.no_income')) ?>
        </div>
    <?php endif; ?>

    <div class="surface-card mb-4">
        <h2 class="h5 mb-1"><?= e(__('mejora.categories.title')) ?></h2>
        <p class="small text-secondary mb-3"><?= e(__('mejora.categories.hint')) ?></p>

        <div class="mejora-grid">
            <?php foreach ($categories as $category): ?>
                <?php
                $name = (string) $category['nombre'];
                $categoryAssigned = (int) $category['asignado_centavos'];
                $categorySpent = (int) $category['gastado_centavos'];
                $categoryAvailable = (int) $category['disponible_centavos'];
                $categoryOver = (int) $category['excedido_centavos'];
                ?>
                <div class="mejora-category">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <span class="mejora-category-name">
                            <i class="bi bi-stars me-1" aria-hidden="true"></i><?= e($name) ?>
                        </span>
                        <span class="badge text-bg-light border"><?= e(rtrim(rtrim(number_format((float) $category['porcentaje'], 2, '.', ''), '0'), '.')) ?>%</span>
                    </div>

                    <dl class="mejora-category-amounts mb-0">
                        <div>
                            <dt><?= e(__('mejora.category.assigned')) ?></dt>
                            <dd><?= money_html($categoryAssigned, $currency) ?></dd>
                        </div>
                        <div>
                            <dt><?= e(__('mejora.category.spent')) ?></dt>
                            <dd><?= money_html($categorySpent, $currency) ?></dd>
                        </div>
                        <div>
                            <dt><?= e($categoryOver > 0 ? __('mejora.category.over') : __('mejora.category.available')) ?></dt>
                            <dd class="<?= $categoryOver > 0 ? 'text-danger' : '' ?>">
                                <?= money_html($categoryOver > 0 ? $categoryOver : $categoryAvailable, $currency) ?>
                            </dd>
                        </div>
                    </dl>

                    <div class="finance-progress mt-2" aria-hidden="true">
                        <span class="<?= $categoryOver > 0 ? 'is-over' : '' ?>" style="width: <?= (int) $category['progreso'] ?>%"></span>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="/movimientos?parte=<?= rawurlencode($name) ?>" class="btn btn-sm btn-outline-secondary">
                            <?= e(__('mejora.category.movements')) ?>
                        </a>
                        <a href="/gastos/nuevo?parte=<?= rawurlencode($name) ?>" class="btn btn-sm btn-outline-primary">
                            <?= e(__('mejora.category.new_expense')) ?>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
