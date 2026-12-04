-- Las incidencias: la cabecera de cada una —su número, su estado, su responsable, quién la abrió y cuándo, su origen
-- y su última actividad— y, en cada anotación, el documento que lleva y el responsable que fija, que hasta ahora iban
-- solo dentro del texto de los datos. La tabla de anotaciones pasa al juego de caracteres de cuatro bytes, para los
-- emojis, y el mensaje admite 2.000 caracteres. Los estados pasan a llamarse Abierta, En espera y Resuelta.
-- Repetible: cada paso, solo si falta. Conserva el número de las incidencias de hoy y sus datos tal como están.

CREATE TABLE IF NOT EXISTS `modulo_incidenciat` (
  `id`              int(11)     NOT NULL AUTO_INCREMENT,
  `estado`          varchar(12) NOT NULL,
  `id_responsable`  int(11)     DEFAULT NULL,
  `id_usuario`      int(11)     NOT NULL,
  `fecha_creacion`  datetime    NOT NULL,
  `origen`          varchar(15) NOT NULL,
  `fecha_actividad` datetime    NOT NULL,
  PRIMARY KEY (`id`),
  KEY `incidenciat_responsable` (`id_responsable`, `estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `modulo_incidencia` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

ALTER TABLE `modulo_incidencia` MODIFY `mensaje` varchar(2000) NOT NULL;

ALTER TABLE `modulo_incidencia`
  ADD COLUMN IF NOT EXISTS `id_asignado`  int(11)     DEFAULT NULL AFTER `estado`,
  ADD COLUMN IF NOT EXISTS `vista`        varchar(30) DEFAULT NULL AFTER `id_asignado`,
  ADD COLUMN IF NOT EXISTS `id_documento` int(11)     DEFAULT NULL AFTER `vista`;

ALTER TABLE `modulo_incidencia`
  ADD INDEX IF NOT EXISTS `incidencia_numero` (`num_incidencia`),
  ADD INDEX IF NOT EXISTS `incidencia_documento` (`dedonde`, `vista`, `id_documento`);

-- El documento de cada anotación, desde sus datos: solo si el identificador es un número mayor que cero, en número o en
-- texto. Lo que no lo es queda en los datos.
UPDATE `modulo_incidencia`
  SET `vista` = JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.vista')),
      `id_documento` = CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.idReal')) AS UNSIGNED)
  WHERE `id_documento` IS NULL
    AND JSON_VALID(CONVERT(`datos` USING utf8mb4))
    AND JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.idReal')) REGEXP '^[0-9]+$'
    AND CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.idReal')) AS UNSIGNED) > 0
    AND JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.vista')) IS NOT NULL;

-- El responsable que fija cada anotación: el usuario elegido en la ventana, si es un número mayor que cero.
UPDATE `modulo_incidencia`
  SET `id_asignado` = CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.usuarioSelec')) AS UNSIGNED)
  WHERE `id_asignado` IS NULL
    AND JSON_VALID(CONVERT(`datos` USING utf8mb4))
    AND JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.usuarioSelec')) REGEXP '^[0-9]+$'
    AND CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(`datos` USING utf8mb4), '$.usuarioSelec')) AS UNSIGNED) > 0;

-- La cabecera de cada número que no la tenga: el estado y la fecha de su última anotación, el responsable del último
-- que lo fijó, y el autor, la fecha y el origen de la primera.
INSERT INTO `modulo_incidenciat` (`id`, `estado`, `id_responsable`, `id_usuario`, `fecha_creacion`, `origen`, `fecha_actividad`)
  SELECT n.num, u.estado,
         (SELECT a.id_asignado FROM `modulo_incidencia` a WHERE a.num_incidencia = n.num AND a.id_asignado IS NOT NULL ORDER BY a.id DESC LIMIT 1),
         p.id_usuario, p.fecha_creacion, p.dedonde, u.fecha_creacion
  FROM (SELECT num_incidencia AS num, MIN(id) AS primera, MAX(id) AS ultima FROM `modulo_incidencia` WHERE num_incidencia > 0 GROUP BY num_incidencia) n
  JOIN `modulo_incidencia` p ON p.id = n.primera
  JOIN `modulo_incidencia` u ON u.id = n.ultima
  WHERE NOT EXISTS (SELECT 1 FROM `modulo_incidenciat` c WHERE c.id = n.num);

-- Los estados, con sus nombres nuevos: «No resuelto» es Abierta, «Pendiente» es En espera y «Resuelto» es Resuelta.
UPDATE `modulo_incidencia`
  SET `estado` = CASE `estado` WHEN 'No resuelto' THEN 'Abierta' WHEN 'Pendiente' THEN 'En espera' WHEN 'Resuelto' THEN 'Resuelta' END
  WHERE `estado` IN ('No resuelto', 'Pendiente', 'Resuelto');

UPDATE `modulo_incidenciat`
  SET `estado` = CASE `estado` WHEN 'No resuelto' THEN 'Abierta' WHEN 'Pendiente' THEN 'En espera' WHEN 'Resuelto' THEN 'Resuelta' END
  WHERE `estado` IN ('No resuelto', 'Pendiente', 'Resuelto');
