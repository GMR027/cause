-- ============================================================================
-- Cauce · Diseño del plástico de tarjetas de crédito
--
-- El color del plástico es opcional. Si es NULL se usa el degradado verde
-- original; la imagen opcional reutiliza `deudas.portada_path` y se sirve por
-- /portadas/ver?tipo=tarjeta.
--
-- No es idempotente; init-db.sh la aplica una sola vez.
--
-- Uso:
--   mysql -u root -p cauce < sql/migrations/20261128_tarjetas_plastico.sql
-- ============================================================================

USE `cauce`;

SET NAMES utf8mb4;

ALTER TABLE `deudas`
    ADD COLUMN `color_plastico` CHAR(7) NULL AFTER `notas`;
