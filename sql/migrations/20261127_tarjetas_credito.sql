-- ============================================================================
-- Cauce · Tarjetas de crédito
--
-- Una tarjeta es una deuda con `origen = 'tarjeta'`. Los datos propios de la
-- tarjeta son opcionales y viven en la misma fila de `deudas`:
-- banco, marca, últimos 4 dígitos, titular, límite, GAT, días de corte/pago.
--
-- · deudas.monto_total_centavos / saldo_actual_centavos: consumo de la tarjeta.
-- · deudas.archivada_at: oculta la tarjeta sin borrar su historial.
-- · gastos.tarjeta_id: gasto pagado con la tarjeta.
-- · gastos.tarjeta_monto_centavos: monto exacto que se cargó a la tarjeta,
--   en la moneda de la tarjeta.
-- · gastos.tarjeta_monto_principal_centavos: equivalente en la moneda
--   principal del usuario, para revertir el cargo sin depender del tipo de
--   cambio del momento.
-- · gastos_recurrentes.tarjeta_id: recurrente que se cobra en esa tarjeta.
--
-- No es idempotente; init-db.sh la aplica una sola vez.
--
-- Uso:
--   mysql -u root -p cauce < sql/migrations/20261127_tarjetas_credito.sql
-- ============================================================================

USE `cauce`;

SET NAMES utf8mb4;

ALTER TABLE `deudas`
    ADD COLUMN `banco` VARCHAR(80) NULL AFTER `retiro_ahorro_id`,
    ADD COLUMN `marca` VARCHAR(40) NULL AFTER `banco`,
    ADD COLUMN `ultimos4` CHAR(4) NULL AFTER `marca`,
    ADD COLUMN `titular` VARCHAR(120) NULL AFTER `ultimos4`,
    ADD COLUMN `limite_credito_centavos` BIGINT NULL AFTER `titular`,
    ADD COLUMN `gat` DECIMAL(6,2) NULL AFTER `limite_credito_centavos`,
    ADD COLUMN `dia_corte` TINYINT UNSIGNED NULL AFTER `gat`,
    ADD COLUMN `dia_pago` TINYINT UNSIGNED NULL AFTER `dia_corte`,
    ADD COLUMN `notas` VARCHAR(255) NULL AFTER `dia_pago`,
    ADD COLUMN `archivada_at` DATETIME NULL AFTER `activa`,
    ADD KEY `idx_deudas_user_tarjeta` (`user_id`, `origen`, `archivada_at`);

ALTER TABLE `gastos`
    ADD COLUMN `tarjeta_id` BIGINT UNSIGNED NULL AFTER `gasto_recurrente_id`,
    ADD COLUMN `tarjeta_monto_centavos` BIGINT NULL AFTER `tarjeta_id`,
    ADD COLUMN `tarjeta_monto_principal_centavos` BIGINT NULL AFTER `tarjeta_monto_centavos`,
    ADD KEY `idx_gastos_tarjeta_id` (`tarjeta_id`);

ALTER TABLE `gastos_recurrentes`
    ADD COLUMN `tarjeta_id` BIGINT UNSIGNED NULL AFTER `deuda_id`,
    ADD KEY `idx_gastos_recurrentes_tarjeta_id` (`tarjeta_id`);

ALTER TABLE `gastos`
    ADD CONSTRAINT `fk_gastos_tarjeta`
        FOREIGN KEY (`tarjeta_id`) REFERENCES `deudas` (`id`) ON DELETE SET NULL;

ALTER TABLE `gastos_recurrentes`
    ADD CONSTRAINT `fk_gastos_recurrentes_tarjeta`
        FOREIGN KEY (`tarjeta_id`) REFERENCES `deudas` (`id`) ON DELETE SET NULL;
