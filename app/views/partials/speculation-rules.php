<?php
/**
 * Navegación especulativa.
 *
 * Solo se aplica a enlaces marcados con data-prefetch (menú, dock, acciones
 * del FAB y accesos del encabezado). Chrome/Edge/Android prerenderizan al
 * pasar el mouse o al tocar; el resto ignora el bloque. Las peticiones
 * especulativas se detectan en PHP con Sec-Purpose para no duplicar analítica
 * ni trabajos de fondo.
 */
$rules = [
    'prerender' => [[
        'where' => ['selector_matches' => 'a[data-prefetch]'],
        'eagerness' => 'moderate',
    ]],
    'prefetch' => [[
        'where' => ['selector_matches' => 'a[data-prefetch]'],
        'eagerness' => 'moderate',
    ]],
];
?>
<script type="speculationrules">
<?= json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
</script>
