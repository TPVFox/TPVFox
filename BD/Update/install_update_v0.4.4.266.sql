-- Las tareas programadas: las acciones Crear, Modificar, Eliminar y Ejecutar de su lista, para los usuarios que
-- ya tienen la vista. Al iniciar sesión no se dan de alta las acciones nuevas de una vista que el usuario ya
-- tiene: el administrador (grupo 9) las recibe concedidas y los demás, denegadas, como en su acces.xml.
-- Repetible: solo las que faltan.

INSERT INTO `permisos` (`idUsuario`, `modulo`, `vista`, `accion`, `permiso`)
SELECT v.`idUsuario`, 'mod_tareas_cron', 'ListaTareasCron.php', a.`accion`, IF(u.`group_id` = 9, 1, 0)
FROM `permisos` v
LEFT JOIN `usuarios` u ON u.`id` = v.`idUsuario`
JOIN (SELECT 'Crear' AS `accion` UNION ALL SELECT 'Modificar' UNION ALL SELECT 'Eliminar' UNION ALL SELECT 'Ejecutar') a
WHERE v.`modulo` = 'mod_tareas_cron' AND v.`vista` = 'ListaTareasCron.php' AND v.`accion` IS NULL
  AND NOT EXISTS (
    SELECT 1 FROM `permisos` p
    WHERE p.`idUsuario` = v.`idUsuario` AND p.`modulo` = 'mod_tareas_cron' AND p.`vista` = 'ListaTareasCron.php'
      AND p.`accion` = a.`accion`
  );
