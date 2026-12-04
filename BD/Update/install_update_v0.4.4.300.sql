-- Hojas de conteo: la tabla de la hoja y, en la de regularizaciones, la hoja a la que pertenece
-- cada fila y por qué se cuenta el producto. El estado de las regularizaciones pasa de número a
-- texto, como el resto de estados del programa.
-- Repetible: se puede aplicar más de una vez. No inserta datos. De los que hay, solo convierte el
-- estado: las regularizaciones de 1 pasan a «Activo» y las de 2 a «Borrado».
-- Se instala junto con el programa que lee el estado en texto.

-- La hoja de conteo: una fila por hoja. Sus productos van en `stocksRegularizacion`.
CREATE TABLE IF NOT EXISTS `stocksRegularizaciont` (
  `id`                int(11)     NOT NULL AUTO_INCREMENT,
  `Fecha`             datetime    NOT NULL,
  `idTienda`          int(11)     NOT NULL,
  `idUsuario`         int(11)     NOT NULL,
  `tipoConteo`        varchar(20) NOT NULL,
  `idpedpro`          int(11)     DEFAULT NULL,
  `fechaTurno`        date        DEFAULT NULL,
  `turno`             varchar(12) DEFAULT NULL,
  `motivo`            varchar(120) DEFAULT NULL,
  `fechaInicio`       datetime    DEFAULT NULL,
  `fechaFinal`        datetime    DEFAULT NULL,
  `estado`            varchar(12) NOT NULL DEFAULT 'En creación',
  `fechaModificacion` datetime    DEFAULT NULL,
  `modify_by`         int(11)     DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `stocksregularizaciont_idtienda_foreign` (`idTienda`),
  KEY `stocksregularizaciont_idusuario_foreign` (`idUsuario`),
  KEY `stocksregularizaciont_idpedpro_foreign` (`idpedpro`),
  CONSTRAINT `stocksregularizaciont_idtienda_foreign` FOREIGN KEY (`idTienda`) REFERENCES `tiendas` (`idTienda`),
  CONSTRAINT `stocksregularizaciont_idusuario_foreign` FOREIGN KEY (`idUsuario`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `stocksregularizaciont_idpedpro_foreign` FOREIGN KEY (`idpedpro`) REFERENCES `pedprot` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- Si la tabla ya existía de una aplicación anterior de este fichero, las columnas del conteo.
ALTER TABLE `stocksRegularizaciont`
  ADD COLUMN IF NOT EXISTS `fechaInicio` datetime DEFAULT NULL AFTER `turno`,
  ADD COLUMN IF NOT EXISTS `fechaFinal`  datetime DEFAULT NULL AFTER `fechaInicio`,
  ADD COLUMN IF NOT EXISTS `motivo`      varchar(120) DEFAULT NULL AFTER `turno`,
  MODIFY `estado` varchar(12) NOT NULL DEFAULT 'En creación';

-- Los productos de la hoja: la hoja y el porqué, vacíos en las regularizaciones hechas desde la ficha.
ALTER TABLE `stocksRegularizacion`
  ADD COLUMN IF NOT EXISTS `idstocksRegularizaciont` int(11) DEFAULT NULL AFTER `id`,
  ADD COLUMN IF NOT EXISTS `porQue` varchar(60) DEFAULT NULL AFTER `idUsuario`;

-- El aplicado: una regularización activa sin hoja que corrige el stock con un conteo. Su motivo —Directo,
-- Validación o Investigación; vacío en los ajustes de antes— y el producto de la hoja del que sale.
ALTER TABLE `stocksRegularizacion`
  ADD COLUMN IF NOT EXISTS `origen`   varchar(15) DEFAULT NULL AFTER `porQue`,
  ADD COLUMN IF NOT EXISTS `idConteo` int(11)     DEFAULT NULL AFTER `origen`;

ALTER TABLE `stocksRegularizacion`
  ADD INDEX IF NOT EXISTS `stocksregularizacion_idconteo` (`idConteo`);

ALTER TABLE `stocksRegularizacion`
  ADD INDEX IF NOT EXISTS `stocksregularizacion_idstocksregularizaciont_foreign` (`idstocksRegularizaciont`);

ALTER TABLE `stocksRegularizacion`
  ADD CONSTRAINT `stocksregularizacion_idstocksregularizaciont_foreign`
  FOREIGN KEY IF NOT EXISTS (`idstocksRegularizaciont`) REFERENCES `stocksRegularizaciont` (`id`);

-- Un producto de una hoja, sin contar todavía, no tiene cantidades, ni fecha, ni quién lo contó.
ALTER TABLE `stocksRegularizacion`
  MODIFY `fechaRegularizacion` datetime      NULL DEFAULT current_timestamp(),
  MODIFY `stockActual`         decimal(17,6) DEFAULT NULL,
  MODIFY `stockModif`          decimal(17,6) DEFAULT NULL,
  MODIFY `stockFinal`          decimal(17,6) DEFAULT NULL,
  MODIFY `idUsuario`           int(11)       DEFAULT NULL;

-- El estado, en texto. Al cambiar el tipo, los números quedan como «1» y «2»; las dos sentencias
-- siguientes los convierten. En una segunda aplicación no encuentran nada que convertir.
ALTER TABLE `stocksRegularizacion`
  MODIFY `estado` varchar(12) NOT NULL DEFAULT 'Activo';

UPDATE `stocksRegularizacion` SET `estado` = 'Activo' WHERE `estado` = '1';

UPDATE `stocksRegularizacion` SET `estado` = 'Borrado' WHERE `estado` = '2';

-- Las incidencias del stock: la de la hoja (contar) y la de cada aplicado (la diferencia). Sin clave ajena:
-- la incidencia es de otro módulo y se enlaza por su número.
ALTER TABLE `stocksRegularizaciont`
  ADD COLUMN IF NOT EXISTS `idIncidencia` int(11) DEFAULT NULL AFTER `modify_by`;

ALTER TABLE `stocksRegularizacion`
  ADD COLUMN IF NOT EXISTS `idIncidencia` int(11) DEFAULT NULL AFTER `idConteo`;

-- Anular un aplicado: lo anulado en parte, lo escrito al resolverlo y el estado «Anulado». Los ajustes antiguos que se
-- dejaron «Borrado» no deshicieron su efecto; quedan como anulados.
ALTER TABLE `stocksRegularizacion`
  ADD COLUMN IF NOT EXISTS `anulado` decimal(17,6) NOT NULL DEFAULT 0 AFTER `idIncidencia`,
  ADD COLUMN IF NOT EXISTS `resolucion` text DEFAULT NULL AFTER `anulado`;

UPDATE `stocksRegularizacion` SET `estado` = 'Anulado' WHERE `estado` = 'Borrado' AND `idstocksRegularizaciont` IS NULL;

-- Documentar un aplicado: el albarán temporal donde está, sin clave ajena porque el temporal se borra al guardar el albarán.
ALTER TABLE `stocksRegularizacion`
  ADD COLUMN IF NOT EXISTS `idTemporal` int(11) DEFAULT NULL AFTER `resolucion`,
  ADD COLUMN IF NOT EXISTS `tipoTemporal` char(1) DEFAULT NULL AFTER `idTemporal`;

-- Contar desde un pedido de compras en preparación: el temporal del pedido al que aún no hay pedido guardado que enlazar
-- por la incidencia; al guardar el pedido se vacía, sin clave ajena porque el temporal se borra al guardar.
ALTER TABLE `stocksRegularizaciont`
  ADD COLUMN IF NOT EXISTS `idPedidoTemporal` int(11) DEFAULT NULL;

-- Contar desde el móvil, producto a producto: la hora de cada conteo, quién cuenta ahora cada producto y desde cuándo,
-- y el conteo anterior de un producto que se vuelve a contar.
ALTER TABLE `stocksRegularizacion`
  ADD COLUMN IF NOT EXISTS `fechaConteo` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `idUsuarioCuenta` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `cuentaDesde` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `conteoAnterior` text DEFAULT NULL;
