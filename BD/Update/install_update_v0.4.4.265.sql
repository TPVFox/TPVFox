-- Las tareas programadas: los valores de los campos propios de cada tarea, en JSON.
-- Repetible: solo si falta.

ALTER TABLE `tareas_cron` ADD COLUMN IF NOT EXISTS `parametros` text DEFAULT NULL AFTER `fecha_activacion`;
