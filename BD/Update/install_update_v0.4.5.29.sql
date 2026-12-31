-- Ajuste de peso y valor de cada receta: qué parte del coste se reparte por kilos al aplicarla, entre 0
-- y 2. La parte por valor de mercado es lo que falta hasta 2, y no se guarda.
-- Repetible: se puede aplicar más de una vez y no toca el ajuste que ya tenga cada receta. Las que ya
-- existen quedan en 1, el reparto de siempre.
-- Va junto con su código: con uno solo de los dos, el módulo de relaciones avisa y no opera.

ALTER TABLE `relaciones`
  ADD COLUMN IF NOT EXISTS `ajustePeso` decimal(3,2) NOT NULL DEFAULT 1.00 AFTER `diasViabilidad`;

ALTER TABLE `relacionesTemporales`
  ADD COLUMN IF NOT EXISTS `ajustePeso` decimal(3,2) NOT NULL DEFAULT 1.00 AFTER `diasViabilidad`;
