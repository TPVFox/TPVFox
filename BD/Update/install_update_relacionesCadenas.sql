-- Cadena de despiece guardada: con qué proveedor, qué recetas y qué proporción de peso y valor se
-- aplica una relación. Una fila por relación. La usa la pantalla «Aplicar relación».
-- Repetible: se puede aplicar más de una vez y no toca las filas que ya tenga. No inserta datos.
-- Sin esta tabla la pantalla funciona igual, sin poder guardar la cadena.

CREATE TABLE IF NOT EXISTS `relacionesCadenas` (
  `numRelacion`       int(11)      NOT NULL,
  `idProveedor`       int(11)      NOT NULL,
  `version`           varchar(10)  NOT NULL,
  `porEntradas`       tinyint(1)   NOT NULL DEFAULT 0,
  `ajustePeso`        decimal(3,2) NOT NULL DEFAULT 1.00,
  `recetas`           text         NOT NULL,
  `idUsuario`         int(11)      NOT NULL,
  `fechaModificacion` datetime     NOT NULL,
  PRIMARY KEY (`numRelacion`),
  KEY `relacionescadenas_idusuario_foreign` (`idUsuario`),
  CONSTRAINT `relacionescadenas_idusuario_foreign` FOREIGN KEY (`idUsuario`) REFERENCES `usuarios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
