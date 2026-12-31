-- La vista de stock: una fila por cada movimiento del año en curso, que es el de la tienda principal. No toca datos.
-- Va detrás de install_update_v0.4.4.300.sql, que trae los conteos.
-- Repetible. Los años anteriores se añaden desde Reorganización: si se repite, hay que volver a añadirlos.
SET NAMES utf8mb4;

CREATE OR REPLACE SQL SECURITY INVOKER VIEW `vw_movimientos_stock` AS
SELECT l.idArticulo, (SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1) AS ejercicio, d.idTienda,
  d.Fecha AS fecha, 'Compra' AS tipo, d.id AS idDocumento, d.idProveedor, NULL AS idCliente, p.estado = 'Especial' AS especial,
  l.nunidades AS entradas, 0 AS salidas, 0 AS conteos, 0 AS pedidas
FROM albprolinea l JOIN albprot d ON d.id = l.idalbpro JOIN proveedores p ON p.idProveedor = d.idProveedor
WHERE l.estadoLinea = 'Activo'
UNION ALL
SELECT l.idArticulo, (SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1), d.idTienda,
  d.Fecha, 'Ticket', d.id, NULL, d.idCliente, c.estado = 'Especial', 0, l.nunidades, 0, 0
FROM ticketslinea l JOIN ticketst d ON d.id = l.idticketst JOIN clientes c ON c.idClientes = d.idCliente
WHERE l.estadoLinea = 'Activo'
UNION ALL
SELECT l.idArticulo, (SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1), d.idTienda,
  d.Fecha, 'Albarán de cliente', d.id, NULL, d.idCliente, c.estado = 'Especial', 0, l.nunidades, 0, 0
FROM albclilinea l JOIN albclit d ON d.id = l.idalbcli JOIN clientes c ON c.idClientes = d.idCliente
WHERE l.estadoLinea = 'Activo'
UNION ALL
SELECT l.idArticulo, (SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1), d.idTienda,
  d.Fecha, 'Pedido', d.id, d.idProveedor, NULL, p.estado = 'Especial', 0, 0, 0, l.nunidades
FROM pedprolinea l JOIN pedprot d ON d.id = l.idpedpro JOIN proveedores p ON p.idProveedor = d.idProveedor
WHERE l.estadoLinea = 'Activo'
UNION ALL
-- Los aplicados abiertos, en la fecha de su conteo
SELECT r.idArticulo, (SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1), r.idTienda,
  COALESCE(c.fechaConteo, h.fechaInicio, r.fechaRegularizacion), 'Conteo', r.id, NULL, NULL, 0, 0, 0, r.stockModif - r.anulado, 0
FROM stocksRegularizacion r LEFT JOIN stocksRegularizacion c ON c.id = r.idConteo
  LEFT JOIN stocksRegularizaciont h ON h.id = c.idstocksRegularizaciont
WHERE r.idstocksRegularizaciont IS NULL AND r.estado = 'Activo';
