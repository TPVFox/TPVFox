-- Las tareas programadas: la hora de inicio, la reserva de la tarea que está corriendo, su tiempo máximo y quién la
-- activó; en el diario, el resultado de cada ejecución y entradas de hasta 500 caracteres.
-- Repetible: cada paso, solo si falta. Las tareas de hoy conservan su fecha de inicio, a las 00:00, y las activas quedan
-- activadas por el administrador (usuario 1); una de baja la firma quien la active.

ALTER TABLE `tareas_cron` MODIFY `inicio_ejecucion` datetime NOT NULL;

ALTER TABLE `tareas_cron`
  ADD COLUMN IF NOT EXISTS `inicio_proceso`    datetime DEFAULT NULL AFTER `ultima_ejecucion`,
  ADD COLUMN IF NOT EXISTS `tiempo_maximo`     int(11)  NOT NULL DEFAULT 10 AFTER `inicio_proceso`,
  ADD COLUMN IF NOT EXISTS `id_usuario_activa` int(11)  DEFAULT NULL AFTER `estado`,
  ADD COLUMN IF NOT EXISTS `fecha_activacion`  datetime DEFAULT NULL AFTER `id_usuario_activa`;

UPDATE `tareas_cron` SET `id_usuario_activa` = 1, `fecha_activacion` = NOW()
  WHERE `id_usuario_activa` IS NULL AND `fecha_activacion` IS NULL AND `estado` = 1;

ALTER TABLE `diario_cron` MODIFY `descripcion` varchar(500) NOT NULL;

ALTER TABLE `diario_cron` ADD COLUMN IF NOT EXISTS `resultado` varchar(10) DEFAULT NULL AFTER `tarea_id`;
