<?php
// La vista de stock: una fila por cada movimiento. La crea su parche con el año en curso; aquí se le añaden los dos
// anteriores, cada uno en su base.
// No hereda TFModelo: la copia de seguridad la usa con su propia conexión.

include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseVistaStock
{
    use MontarAdvertenciaTrait;

    const NOMBRE = 'vw_movimientos_stock';

    private $db;

    public function __construct($conexion)
    {
        // @ Parametros:
        // $conexion -> (mysqli) La de la base en la que está la vista.
        $this->db = $conexion;
    }

    public function proponerBases()
    {
        // @ Objetivo:
        // Proponer las bases de los dos años anteriores, cambiando el año en el nombre de la actual.
        // @ Devolvemos:
        // (array) ano, anterior y antes. Sin el año en el nombre, anterior y antes van vacías.
        $ano = $this->leerTienda('')['ano'];
        $base = $this->leerFila('SELECT DATABASE() AS base')['base'];
        $respuesta = array('ano' => $ano, 'anterior' => '', 'antes' => '');
        if (preg_match('/^\d{4}$/', (string) $ano) && strpos($base, $ano) !== false) {
            $respuesta['anterior'] = str_replace($ano, $ano - 1, $base);
            $respuesta['antes'] = str_replace($ano, $ano - 2, $base);
        }

        return $respuesta;
    }

    public function actualizar($anterior, $antes)
    {
        // @ Objetivo:
        // Dejar la vista con el año en curso y los anteriores que se indiquen. Si una base no vale, no se toca nada.
        // @ Parametros:
        // $anterior, $antes -> (string) Las bases de hace un año y de hace dos. Vacía, ese año no entra.
        // @ Devolvemos:
        // (array) ok y, si es true, texto. Si es false, motivo.
        $respuesta = array('ok' => false, 'motivo' => 'No se ha podido actualizar la vista de stock.');
        try {
            $vista = $this->leerFila('SELECT COUNT(*) AS hay FROM information_schema.VIEWS'
                . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . self::NOMBRE . "'");
            $tienda = $this->leerTienda('');
            $bases = array();
            $faltan = array();
            $motivo = '';
            if ($vista['hay'] == 0) {
                $motivo = 'Falta la vista de stock: hay que aplicar la actualización de la base.';
            } elseif (!preg_match('/^\d{4}$/', (string) $tienda['ano'])) {
                $motivo = 'La tienda no tiene año.';
            } else {
                foreach (array($tienda['ano'] - 1 => $anterior, $tienda['ano'] - 2 => $antes) as $ano => $base) {
                    if ($base === '') {
                        $faltan[] = $ano;
                    } elseif ($motivo === '') {
                        $bases[$ano] = $base;
                        $motivo = $this->comprobarBase($base, $ano, $tienda['nif']);
                    }
                }
            }
            if ($motivo !== '') {
                $respuesta['motivo'] = $motivo;
            } else {
                $sql = $this->componerCreacion($tienda['ano'], $bases);
                if ($this->db->query($sql) === false) {
                    throw new Exception($this->db->error);
                }
                $texto = 'Vista de stock actualizada con ' . $this->juntar(array_merge(array($tienda['ano']), array_keys($bases))) . '.';
                if (count($faltan) > 0) {
                    $texto .= (count($faltan) === 1 ? ' Falta ' : ' Faltan ') . $this->juntar($faltan) . '.';
                }
                $respuesta = array('ok' => true, 'texto' => $texto);
            }
        } catch (Throwable $error) {
            error_log('Vista de stock: ' . $error->getMessage());
        }

        return $respuesta;
    }

    public function componerParaCopia($ano)
    {
        // @ Objetivo:
        // Componer la vista para la base en la que se importe la copia: primero con el año en curso, que va siempre, y
        // después con los anteriores, si están sus bases.
        // @ Parametros:
        // $ano -> El ejercicio de la copia. En la de cambio de año, el que empieza.
        // @ Devolvemos:
        // (string) Las sentencias, sin el punto y coma final.
        $todas = $this->leerBases();
        $todas[$this->leerTienda('')['ano']] = $this->leerFila('SELECT DATABASE() AS base')['base'];
        $bases = array();
        foreach (array((int) $ano - 1, (int) $ano - 2) as $anoBase) {
            if (isset($todas[$anoBase])) {
                $bases[$anoBase] = $todas[$anoBase];
            }
        }
        $respuesta = $this->componerCreacion($ano, array());
        if (count($bases) > 0) {
            $respuesta .= ";\nSET @vista = IF((SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('"
                . implode("', '", $bases) . "')) = " . count($bases) . ", '"
                . $this->db->real_escape_string($this->componerCreacion($ano, $bases)) . "', 'DO 0');\n"
                . "PREPARE crearVista FROM @vista;\nEXECUTE crearVista;\nDEALLOCATE PREPARE crearVista";
        }

        return $respuesta;
    }

    private function comprobarBase($base, $ano, $nif)
    {
        // @ Devolvemos:
        // (string) Por qué no vale la base para ese año, o vacío.
        $respuesta = 'No se puede leer la base ' . $base . '.';
        if (preg_match('/^[A-Za-z0-9_]+$/', $base)) {
            try {
                $ultimo = $this->leerFila('SELECT YEAR(MAX(Fecha)) AS ano FROM `' . $base . '`.ticketst')['ano'];
                $tienda = $this->leerTienda('`' . $base . '`.');
                $respuesta = '';
                if ($ultimo === null) {
                    $respuesta = 'La base ' . $base . ' no tiene tickets: no se sabe de qué año es.';
                } elseif ($ultimo != $ano) {
                    $respuesta = 'La base ' . $base . ' es de ' . $ultimo . ', no de ' . $ano . '.';
                } elseif ($tienda['nif'] !== $nif) {
                    $respuesta = 'La base ' . $base . ' es de otra tienda.';
                }
            } catch (Throwable $error) {
                error_log('Vista de stock: ' . $error->getMessage());
            }
        }

        return $respuesta;
    }

    private function leerBases()
    {
        // @ Devolvemos:
        // (array) De cada año anterior que lleva la vista, su base.
        $vista = $this->leerFila('SELECT VIEW_DEFINITION AS definicion FROM information_schema.VIEWS'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . self::NOMBRE . "'");
        preg_match_all('/,(\d{4}) AS `ejercicio`.*? from .*?`([^`]+)`\.`albprolinea`/s', $vista['definicion'], $partes);

        return array_combine($partes[1], $partes[2]);
    }

    private function componerCreacion($ano, $bases)
    {
        // @ Parametros:
        // $ano -> El año en curso. Sus tablas van sin nombre de base.
        // $bases -> (array) De cada año anterior, su base.
        // @ Devolvemos:
        // (string) La sentencia que crea la vista.
        $consultas = array($this->componerEjercicio($ano, ''));
        foreach ($bases as $anoBase => $base) {
            $consultas[] = $this->componerEjercicio($anoBase, $base);
        }

        return 'CREATE OR REPLACE SQL SECURITY INVOKER VIEW ' . self::NOMBRE . ' AS ' . implode(' UNION ALL ', $consultas);
    }

    private function componerEjercicio($ano, $base)
    {
        // @ Objetivo:
        // Los movimientos de una base. Cada uno lleva su cantidad en su columna, y las demás a cero.
        // @ Parametros:
        // $base -> (string) Vacía, la que está en uso: la misma consulta que la del parche, con el año de la tienda.
        $ejercicio = (int) $ano;
        $de = '`' . $base . '`.';
        $esquema = "'" . $base . "'";
        if ($base === '') {
            $ejercicio = "(SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1)";
            $de = '';
            $esquema = 'DATABASE()';
        }
        // Una base de una versión sin hojas de conteo: sus regularizaciones activas, en su fecha
        $conteos = "SELECT r.idArticulo, $ejercicio, r.idTienda, r.fechaRegularizacion, 'Conteo', r.id, NULL, NULL, 0, 0, 0, r.stockModif, 0"
            . " FROM {$de}stocksRegularizacion r WHERE CAST(r.estado AS CHAR) IN ('Activo', '1')";
        $columnas = $this->leerFila("SELECT COUNT(*) AS hay FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = $esquema"
            . " AND TABLE_NAME = 'stocksRegularizacion' AND COLUMN_NAME IN ('idstocksRegularizaciont', 'idConteo', 'anulado', 'fechaConteo')");
        if ($columnas['hay'] == 4) {
            // Los aplicados abiertos, en la fecha de su conteo
            $conteos = "SELECT r.idArticulo, $ejercicio, r.idTienda, COALESCE(c.fechaConteo, h.fechaInicio, r.fechaRegularizacion), 'Conteo', r.id,"
                . " NULL, NULL, 0, 0, 0, r.stockModif - r.anulado, 0 FROM {$de}stocksRegularizacion r"
                . " LEFT JOIN {$de}stocksRegularizacion c ON c.id = r.idConteo"
                . " LEFT JOIN {$de}stocksRegularizaciont h ON h.id = c.idstocksRegularizaciont"
                . " WHERE r.idstocksRegularizaciont IS NULL AND r.estado = 'Activo'";
        }

        return "SELECT l.idArticulo, $ejercicio AS ejercicio, d.idTienda, d.Fecha AS fecha, 'Compra' AS tipo, d.id AS idDocumento, d.idProveedor,"
            . " NULL AS idCliente, p.estado = 'Especial' AS especial, l.nunidades AS entradas, 0 AS salidas, 0 AS conteos, 0 AS pedidas"
            . " FROM {$de}albprolinea l JOIN {$de}albprot d ON d.id = l.idalbpro JOIN {$de}proveedores p ON p.idProveedor = d.idProveedor"
            . " WHERE l.estadoLinea = 'Activo'"
            . " UNION ALL SELECT l.idArticulo, $ejercicio, d.idTienda, d.Fecha, 'Ticket', d.id, NULL, d.idCliente, c.estado = 'Especial', 0, l.nunidades, 0, 0"
            . " FROM {$de}ticketslinea l JOIN {$de}ticketst d ON d.id = l.idticketst JOIN {$de}clientes c ON c.idClientes = d.idCliente"
            . " WHERE l.estadoLinea = 'Activo'"
            . " UNION ALL SELECT l.idArticulo, $ejercicio, d.idTienda, d.Fecha, 'Albarán de cliente', d.id, NULL, d.idCliente, c.estado = 'Especial', 0, l.nunidades, 0, 0"
            . " FROM {$de}albclilinea l JOIN {$de}albclit d ON d.id = l.idalbcli JOIN {$de}clientes c ON c.idClientes = d.idCliente"
            . " WHERE l.estadoLinea = 'Activo'"
            . " UNION ALL SELECT l.idArticulo, $ejercicio, d.idTienda, d.Fecha, 'Pedido', d.id, d.idProveedor, NULL, p.estado = 'Especial', 0, 0, 0, l.nunidades"
            . " FROM {$de}pedprolinea l JOIN {$de}pedprot d ON d.id = l.idpedpro JOIN {$de}proveedores p ON p.idProveedor = d.idProveedor"
            . " WHERE l.estadoLinea = 'Activo'"
            . ' UNION ALL ' . $conteos;
    }

    private function leerTienda($de)
    {
        // @ Parametros:
        // $de -> (string) La base, como va delante de la tabla. Vacío, la actual.
        // @ Devolvemos:
        // (array) nif y ano de la tienda principal.
        return $this->leerFila("SELECT nif, ano FROM {$de}tiendas WHERE tipoTienda = 'principal' LIMIT 1");
    }

    private function leerFila($sql)
    {
        return $this->db->query($sql)->fetch_assoc();
    }

    private function juntar($anos)
    {
        // @ Devolvemos:
        // (string) Los años en una frase: 2026, 2025 y 2024.
        $ultimo = array_pop($anos);

        return count($anos) > 0 ? implode(', ', $anos) . ' y ' . $ultimo : (string) $ultimo;
    }
}
