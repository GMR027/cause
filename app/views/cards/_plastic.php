<?php
/**
 * Plástico de una tarjeta de crédito.
 *
 * @var array<string, mixed> $card
 * @var bool $compact  versión pequeña para el listado
 */
$card = $card ?? [];
$compact = !empty($compact);
$id = (int) ($card['id'] ?? 0);
$bank = (string) ($card['banco'] ?? '');
$name = (string) ($card['nombre'] ?? '');
$brand = (string) ($card['marca'] ?? '');
$last4 = (string) ($card['ultimos4'] ?? '');
$holder = (string) ($card['titular'] ?? '');
$currency = (string) ($card['moneda'] ?? '');
$color = $card['plastico_color'] ?? null;
$light = $card['plastico_color_claro'] ?? null;
$dark = $card['plastico_color_oscuro'] ?? null;
$ink = (string) ($card['plastico_texto'] ?? '#ffffff');
$image = $card['plastico_imagen_url'] ?? null;
$style = ['--plastic-ink: ' . $ink];

if (is_string($image) && $image !== '') {
    $style[] = '--plastic-bg: linear-gradient(160deg, rgba(0,0,0,.18), rgba(0,0,0,.72)), url("' . $image . '")';
} elseif (is_string($color) && is_string($light) && is_string($dark)) {
    $style[] = '--plastic-bg: radial-gradient(circle at 15% 15%, rgba(255,255,255,.22), transparent 34%), linear-gradient(135deg, ' . $light . ' 0%, ' . $color . ' 48%, ' . $dark . ' 100%)';
}

$class = $compact ? 'credit-card-mini' : 'credit-card-visual';
$class .= is_string($image) && $image !== '' ? ' has-image' : '';
$number = $last4 !== '' ? $last4 : '••••';
?>
<?php if ($compact): ?>
    <div class="<?= $class ?>" style="<?= e(implode('; ', $style)) ?>">
        <div class="credit-card-mini-top">
            <span class="credit-card-bank"><?= e($bank !== '' ? $bank : __('cards.fields.credit_card')) ?></span>
            <span class="credit-card-brand"><?= e($brand) ?></span>
        </div>
        <span class="credit-card-mini-name"><?= e($name) ?></span>
        <div class="credit-card-mini-bottom">
            <span class="credit-card-number">
                <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                <span>•••• <?= e($number) ?></span>
            </span>
            <span><?= e($currency) ?></span>
        </div>
    </div>
<?php else: ?>
    <div class="<?= $class ?>" style="<?= e(implode('; ', $style)) ?>">
        <div class="credit-card-visual-top">
            <span class="credit-card-bank"><?= e($bank !== '' ? $bank : __('cards.fields.credit_card')) ?></span>
            <span class="credit-card-brand"><?= e($brand) ?></span>
        </div>
        <div class="credit-card-visual-number">
            <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
            <span>•••• •••• •••• <?= e($number) ?></span>
        </div>
        <div class="credit-card-visual-bottom">
            <span><?= e($holder) ?></span>
            <span><?= e($currency) ?></span>
        </div>
    </div>
<?php endif; ?>
