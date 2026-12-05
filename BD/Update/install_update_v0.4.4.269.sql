-- Permisos: un índice por usuario, módulo, vista y acción, las columnas por las que se busca la
-- tabla en cada petición. Sin él, cada búsqueda recorre la tabla entera.
-- Repetible: se puede aplicar más de una vez. No cambia ninguna fila: solo hace más rápidas las
-- mismas búsquedas.

CREATE INDEX IF NOT EXISTS `permisos_usuario_modulo_vista_accion` ON `permisos` (`idUsuario`, `modulo`, `vista`, `accion`);
