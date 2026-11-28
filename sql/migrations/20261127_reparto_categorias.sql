-- ============================================================================
-- Cauce · Categorías opcionales para el reparto
--
-- Agrega categorías con porcentaje NULL a los métodos del catálogo. No
-- cambian el reparto de nadie: solo aparecen en el editor con 0 % para que
-- cada persona les asigne un porcentaje si las quiere usar.
--
-- «Educación» se modela con tipo `mejora` (gasto planificado). No se crea un
-- tipo nuevo porque el comportamiento de gasto ya existe.
--
-- No es idempotente; init-db.sh la aplica una sola vez. Las condiciones
-- NOT EXISTS permiten volver a ejecutarla sin duplicar filas.
--
-- Uso:
--   mysql -u root -p cauce < sql/migrations/20261127_reparto_categorias.sql
-- ============================================================================

USE `cauce`;

SET NAMES utf8mb4;

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Educación', NULL, 'mejora', 5
FROM `metodos` m
WHERE m.`codigo` = '50_30_20' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Educación'
  );

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Salud', NULL, 'mejora', 6
FROM `metodos` m
WHERE m.`codigo` = '50_30_20' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Salud'
  );

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Educación', NULL, 'mejora', 5
FROM `metodos` m
WHERE m.`codigo` = '70_20_10' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Educación'
  );

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Salud', NULL, 'mejora', 6
FROM `metodos` m
WHERE m.`codigo` = '70_20_10' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Salud'
  );

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Educación', NULL, 'mejora', 5
FROM `metodos` m
WHERE m.`codigo` = 'kakebo' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Educación'
  );

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Educación', NULL, 'mejora', 6
FROM `metodos` m
WHERE m.`codigo` = 'cinco_frascos' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Educación'
  );

INSERT INTO `metodo_categorias` (`metodo_id`, `nombre`, `porcentaje`, `tipo`, `orden`)
SELECT m.`id`, 'Desarrollo personal', NULL, 'mejora', 7
FROM `metodos` m
WHERE m.`codigo` = 'seis_sobres' AND m.`user_id` IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM `metodo_categorias` c
      WHERE c.`metodo_id` = m.`id` AND c.`nombre` = 'Desarrollo personal'
  );
