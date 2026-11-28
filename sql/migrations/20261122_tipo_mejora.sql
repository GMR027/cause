-- ============================================================================
-- Cauce · Tipo de categoría «mejora»
--
-- Agrega el tipo `mejora` para las categorías del método que representan
-- gasto planificado en aprendizaje, formación o desarrollo personal. Se
-- comporta como una categoría de gasto (recibe porcentaje, admite gastos y
-- subcategorías, tiene disponible y cumplimiento), pero se etiqueta aparte
-- de `controlada`.
--
-- El valor se agrega AL FINAL del ENUM para que MySQL conserve el índice
-- interno de los valores existentes. No reclasifica ninguna categoría: cada
-- persona puede cambiar el tipo desde Ajustes → Ingreso → Método.
--
-- No es idempotente; init-db.sh la aplica una sola vez.
--
-- Uso:
--   mysql -u root -p cauce < sql/migrations/20261122_tipo_mejora.sql
-- ============================================================================

USE `cauce`;

SET NAMES utf8mb4;

ALTER TABLE `metodo_categorias`
    MODIFY COLUMN `tipo` ENUM('controlada', 'ahorro', 'inversion', 'donacion', 'compartir', 'no_controlado', 'mejora') NOT NULL;
