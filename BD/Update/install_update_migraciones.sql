-- La tabla migraciones empieza a usarse: cada parche se apunta en ella al empezar y al terminar, y guarda cómo quedan
-- las tablas. Este trae la columna y la vista que hacen falta, y apunta los parches que la base ya tiene.
-- Repetible: se puede aplicar más de una vez y no cambia lo que ya está apuntado. No toca los datos de otras tablas.
-- Si después se aplica uno de los parches que faltaban, se repite este para apuntarlo.

INSERT INTO `migraciones` (`version`, `migration_name`, `start_time`)
VALUES (4005036, 'install_update_migraciones.sql', NOW())
ON DUPLICATE KEY UPDATE `migration_name` = VALUES(`migration_name`), `start_time` = NOW(), `end_time` = NULL;

ALTER TABLE `migraciones` ADD COLUMN IF NOT EXISTS `estructura` longtext DEFAULT NULL;
-- Quién aplicó el parche desde el programa
ALTER TABLE `migraciones` ADD COLUMN IF NOT EXISTS `idUsuario` int(11) DEFAULT NULL;

-- Cómo están las tablas de la base en uso, en una sola fila: una línea por tabla, columna, índice, clave y vista. De las
-- vistas se quita el nombre de la base y la codificación con que se cargaron, que cambian sin que la vista sea otra.
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `vw_estado_tablas` AS
SELECT GROUP_CONCAT(e.`linea` ORDER BY e.`linea` SEPARATOR '\n') AS `estructura`
FROM (
  SELECT CONCAT('tabla ', t.TABLE_NAME) AS `linea`
  FROM information_schema.TABLES t
  WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
  UNION ALL
  SELECT CONCAT('columna ', c.TABLE_NAME, '.', c.COLUMN_NAME, ' | ', c.COLUMN_TYPE, ' | ', c.IS_NULLABLE, ' | ',
    IFNULL(c.COLUMN_DEFAULT, ''), ' | ', c.EXTRA)
  FROM information_schema.COLUMNS c
  JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
  WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
  UNION ALL
  SELECT CONCAT('indice ', s.TABLE_NAME, '.', s.INDEX_NAME, ' | ', s.NON_UNIQUE, ' | ',
    GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX))
  FROM information_schema.STATISTICS s
  WHERE s.TABLE_SCHEMA = DATABASE()
  GROUP BY s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE
  UNION ALL
  SELECT CONCAT('clave ', k.TABLE_NAME, '.', k.CONSTRAINT_NAME, ' | ',
    GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION), ' | ', k.REFERENCED_TABLE_NAME, ' | ',
    GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION), ' | ', r.DELETE_RULE, ' | ', r.UPDATE_RULE)
  FROM information_schema.KEY_COLUMN_USAGE k
  JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
    AND r.TABLE_NAME = k.TABLE_NAME AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
  WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL
  GROUP BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.REFERENCED_TABLE_NAME, r.DELETE_RULE, r.UPDATE_RULE
  UNION ALL
  SELECT CONCAT('vista ', v.TABLE_NAME, ' | ', v.SECURITY_TYPE, ' | ',
    REGEXP_REPLACE(REPLACE(v.VIEW_DEFINITION, CONCAT('`', DATABASE(), '`.'), ''),
      ' charset [a-z0-9]+|_(utf8mb4|utf8mb3|latin1)(?='')', ''))
  FROM information_schema.VIEWS v
  WHERE v.TABLE_SCHEMA = DATABASE()
) e;

-- Los parches que la base ya tiene, cada uno por lo que deja en ella. Sin hora de inicio: no se sabe cuándo se aplicaron.
INSERT INTO `migraciones` (`version`, `migration_name`, `end_time`)
SELECT p.`version`, p.`migration_name`, NOW()
FROM (
  SELECT 4004054 AS `version`, 'install_update_v0.4.4.54.sql' AS `migration_name`,
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('relaciones', 'relacionesLineas', 'relacionesTipos')) = 3 AS `esta`
  UNION ALL
  SELECT 4004055, 'install_update_v0.4.4.55.sql',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'relacionesTemporales') = 1
  UNION ALL
  SELECT 4004178, 'install_update_v0.4.4.178.sql',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'modulo_incidenciat') = 1
  UNION ALL
  SELECT 4004264, 'install_update_v0.4.4.264.sql',
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tareas_cron' AND COLUMN_NAME = 'tiempo_maximo') = 1
  UNION ALL
  SELECT 4004265, 'install_update_v0.4.4.265.sql',
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tareas_cron' AND COLUMN_NAME = 'parametros') = 1
  UNION ALL
  -- Solo cambia datos: está si no queda nadie con la lista de tareas y sin alguna de sus cuatro acciones
  SELECT 4004266, 'install_update_v0.4.4.266.sql',
    (SELECT COUNT(*) FROM `permisos` v
      JOIN (SELECT 'Crear' AS `accion` UNION ALL SELECT 'Modificar' UNION ALL SELECT 'Eliminar' UNION ALL SELECT 'Ejecutar') a
      LEFT JOIN `permisos` c ON c.`idUsuario` = v.`idUsuario` AND c.`modulo` = v.`modulo` AND c.`vista` = v.`vista`
        AND c.`accion` = a.`accion`
      WHERE v.`modulo` = 'mod_tareas_cron' AND v.`vista` = 'ListaTareasCron.php' AND v.`accion` IS NULL
        AND c.`idUsuario` IS NULL) = 0
  UNION ALL
  SELECT 4004300, 'install_update_v0.4.4.300.sql',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'stocksRegularizaciont') = 1
    AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'stocksRegularizacion' AND COLUMN_NAME = 'conteoAnterior') = 1
  UNION ALL
  SELECT 4004407, 'install_update_v0.4.4.407.sql',
    (SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'permisos' AND INDEX_NAME = 'permisos_usuario_modulo_vista_accion') = 1
  UNION ALL
  SELECT 4005029, 'install_update_relacionesAjuste.sql',
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('relaciones', 'relacionesTemporales') AND COLUMN_NAME = 'ajustePeso') = 2
) p
WHERE p.`esta` = 1 AND NOT EXISTS (SELECT 1 FROM `migraciones` m WHERE m.`version` = p.`version`);

SET SESSION group_concat_max_len = 16777216;
UPDATE `migraciones`
SET `end_time` = NOW(), `estructura` = (SELECT `estructura` FROM `vw_estado_tablas`)
WHERE `version` = 4005036;
