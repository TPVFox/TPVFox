-- El albarán de proveedor queda unido a su proveedor, su tienda y su usuario, como ya lo está la factura: no se puede guardar
-- con uno que no existe, ni borrar uno que tenga albaranes.
-- Repetible: se puede aplicar más de una vez. No cambia ninguna fila. Si hay un albarán sin su proveedor, su tienda o su
-- usuario, se para y la tabla queda como estaba: hay que corregir ese albarán y repetirlo.

ALTER TABLE `albprot`
  ADD CONSTRAINT `albprot_idproveedor_foreign` FOREIGN KEY IF NOT EXISTS `albprot_idproveedor_foreign` (`idProveedor`) REFERENCES `proveedores` (`idProveedor`),
  ADD CONSTRAINT `albprot_idtienda_foreign` FOREIGN KEY IF NOT EXISTS `albprot_idtienda_foreign` (`idTienda`) REFERENCES `tiendas` (`idTienda`),
  ADD CONSTRAINT `albprot_idusuario_foreign` FOREIGN KEY IF NOT EXISTS `albprot_idusuario_foreign` (`idUsuario`) REFERENCES `usuarios` (`id`);
