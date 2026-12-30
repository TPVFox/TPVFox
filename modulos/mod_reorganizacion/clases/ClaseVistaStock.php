<?php
// La vista de stock: una fila por cada movimiento. La crea su parche con el año en curso; aquí se le añaden los dos
// anteriores, cada uno en su base.

include_once $URLCom . '/clases/ClaseTFModelo.php';
include_once $URLCom . '/clases/traits/MontarAdvertenciaTrait.php';

class ClaseVistaStock extends TFModelo
{
    use MontarAdvertenciaTrait;

    const NOMBRE = 'vw_movimientos_stock';

    public function proponerBases()
    {
        // @ Objetivo:
        // Proponer las bases de los dos años anteriores, cambiando el año en el nombre de la actual.
        // @ Devolvemos:
        // (array) ano, anterior y antes. Sin el año en el nombre, anterior y antes van vacías.
        $ano = $this->leerTienda('')['ano'];
        $base = $this->leerBaseActual();
        $respuesta = array('ano' => $ano, 'anterior' => '', 'antes' => '');
        if (preg_match('/^\d{4}$/', $ano) && strpos($base, $ano) !== false) {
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
        // (array) 'ok' y 'texto'; si una base no vale, 'ok' a false y 'motivo'; si falla la base de datos, 'error' y 'consulta'.
        $sql = '';
        try {
            $tienda = $this->leerTienda('');
            $bases = array((int) $tienda['ano'] - 1 => $anterior, (int) $tienda['ano'] - 2 => $antes);
            $motivo = $this->comprobar($tienda, $bases);
            if ($motivo !== '') {
                $respuesta = array('ok' => false, 'motivo' => $motivo);
            } else {
                $sql = $this->componerCreacion(array_filter($bases));
                if ($this->consultaDML($sql) === false) {
                    throw new Exception($this->getFallo()['descripcion']);
                }
                $respuesta = array('ok' => true, 'texto' => $this->componerTexto($tienda['ano'], $bases));
            }
        } catch (\Throwable $e) {
            error_log('Vista de stock: ' . $e->getMessage());
            $respuesta = array(
                'ok' => false,
                'error' => $this->montarAdvertencia('danger', 'No se ha podido actualizar la vista de stock: avisa al administrador.', 'OK'),
                'consulta' => $sql,
            );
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
        $todas[$this->leerTienda('')['ano']] = $this->leerBaseActual();
        $bases = array();
        foreach (array((int) $ano - 1, (int) $ano - 2) as $anoBase) {
            if (isset($todas[$anoBase])) {
                $bases[$anoBase] = $todas[$anoBase];
            }
        }
        $respuesta = $this->componerCreacion(array());
        if (count($bases) > 0) {
            $conAnteriores = parent::getDbo()->real_escape_string($this->componerCreacion($bases));
            $estanTodas = "(SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('" . implode("', '", $bases) . "')) = " . count($bases);
            $respuesta .= ";\nSET @vista = IF(" . $estanTodas . ", '" . $conAnteriores . "', 'DO 0')"
                . ";\nPREPARE crearVista FROM @vista"
                . ";\nEXECUTE crearVista"
                . ";\nDEALLOCATE PREPARE crearVista";
        }

        return $respuesta;
    }

    public function baseDelAno($ano)
    {
        // @ Objetivo:
        // Decir qué base lleva la vista de un año anterior.
        // @ Devolvemos:
        // (string) Su nombre. Vacío, sin la vista o sin ese año.
        $bases = $this->leerBases();

        return isset($bases[$ano]) ? $bases[$ano] : '';
    }

    private function comprobar($tienda, $bases)
    {
        // @ Objetivo:
        // Comprobar que se puede actualizar la vista con esas bases.
        // @ Parametros:
        // $tienda -> (array) La principal, con su nif y su ano.
        // $bases -> (array) De cada año anterior, su base, o vacía.
        // @ Devolvemos:
        // (string) Por qué no se puede, o vacío.
        $motivo = '';
        $vista = $this->consulta('SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', array(self::NOMBRE));
        if (empty($vista['datos'])) {
            $motivo = 'Falta la vista de stock: hay que aplicar la actualización de la base.';
        } elseif (!preg_match('/^\d{4}$/', $tienda['ano'])) {
            $motivo = 'La tienda no tiene año.';
        }
        foreach ($bases as $ano => $base) {
            if ($motivo === '' && $base !== '') {
                $motivo = $this->comprobarBase($base, $ano, $tienda['nif']);
            }
        }

        return $motivo;
    }

    private function comprobarBase($base, $ano, $nif)
    {
        // @ Objetivo:
        // Comprobar que una base es de ese año y de la misma tienda. El año es el de su último ticket.
        // @ Parametros:
        // $base -> (string) Su nombre, como se escribió en la pantalla.
        // $ano -> (int) El año que tiene que ser.
        // $nif -> (string) El de la tienda principal de la base actual.
        // @ Devolvemos:
        // (string) Por qué no vale, o vacío.
        $motivo = '';
        // Solo salen las bases que el usuario del programa puede leer
        $tickets = $this->consulta("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'ticketst'", array($base));
        if (empty($tickets['datos']) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $base)) {
            $motivo = 'No se puede leer la base ' . $base . '.';
        } else {
            $de = DB::ident($base) . '.';
            $ultimo = $this->consulta('SELECT YEAR(MAX(Fecha)) AS ano FROM ' . $de . 'ticketst')['datos'][0]['ano'];
            if ($ultimo === null) {
                $motivo = 'La base ' . $base . ' no tiene tickets: no se sabe de qué año es.';
            } elseif ($ultimo != $ano) {
                $motivo = 'La base ' . $base . ' es de ' . $ultimo . ', no de ' . $ano . '.';
            } elseif ($this->leerTienda($de)['nif'] !== $nif) {
                $motivo = 'La base ' . $base . ' es de otra tienda.';
            }
        }

        return $motivo;
    }

    private function componerTexto($ano, $bases)
    {
        // @ Objetivo:
        // Decir con qué años quedó la vista y cuáles faltan.
        // @ Parametros:
        // $ano -> El año en curso.
        // $bases -> (array) De cada año anterior, su base, o vacía.
        // @ Devolvemos:
        // (string) La frase.
        $lleva = array($ano);
        $faltan = array();
        foreach ($bases as $anoBase => $base) {
            if ($base === '') {
                $faltan[] = $anoBase;
            } else {
                $lleva[] = $anoBase;
            }
        }
        $texto = 'Vista de stock actualizada con ' . $this->juntar($lleva) . '.';
        if (count($faltan) === 1) {
            $texto .= ' Falta ' . $faltan[0] . '.';
        } elseif (count($faltan) > 1) {
            $texto .= ' Faltan ' . $this->juntar($faltan) . '.';
        }

        return $texto;
    }

    private function juntar($anos)
    {
        // @ Objetivo:
        // Poner unos años en una frase: 2026, 2025 y 2024.
        // @ Devolvemos:
        // (string) Los años.
        $respuesta = (string) array_pop($anos);
        if (count($anos) > 0) {
            $respuesta = implode(', ', $anos) . ' y ' . $respuesta;
        }

        return $respuesta;
    }

    private function componerCreacion($bases)
    {
        // @ Objetivo:
        // Componer la sentencia que crea la vista.
        // @ Parametros:
        // $bases -> (array) De cada año anterior, su base. El año en curso va siempre, con sus tablas sin nombre de base.
        // @ Devolvemos:
        // (string) La sentencia.
        // El año en curso no va escrito: es el de la tienda, como en el parche
        $enCurso = "(SELECT CAST(ano AS SIGNED) FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1)";
        $consultas = $this->componerEjercicio($enCurso, '', $this->leerBaseActual());
        foreach ($bases as $anoBase => $base) {
            $consultas = array_merge($consultas, $this->componerEjercicio($anoBase, DB::ident($base) . '.', $base));
        }

        return 'CREATE OR REPLACE SQL SECURITY INVOKER VIEW ' . self::NOMBRE . ' AS ' . implode(' UNION ALL ', $consultas);
    }

    private function componerEjercicio($ejercicio, $de, $base)
    {
        // @ Objetivo:
        // Componer las consultas de los movimientos de un año, una por tipo.
        // @ Parametros:
        // $ejercicio -> El año, o la consulta que lo lee.
        // $de -> (string) La base, como va delante de cada tabla. Vacío, la actual.
        // $base -> (string) El nombre de esa base.
        // @ Devolvemos:
        // (array) Las consultas.
        $respuesta = array(
            $this->sqlCompras($ejercicio, $de),
            $this->sqlTickets($ejercicio, $de),
            $this->sqlAlbaranesCliente($ejercicio, $de),
            $this->sqlPedidos($ejercicio, $de),
        );
        if ($this->tieneHojasDeConteo($base)) {
            $respuesta[] = $this->sqlConteos($ejercicio, $de);
        } else {
            $respuesta[] = $this->sqlRegularizaciones($ejercicio, $de);
        }

        return $respuesta;
    }

    // Una consulta por tipo de movimiento, con las mismas columnas y en el mismo orden. Los parámetros, los de
    // componerEjercicio(). Los nombres de las columnas los pone la primera.

    private function sqlCompras($ejercicio, $de)
    {
        // @ Objetivo:
        // Los albaranes de proveedor: entradas.
        return "SELECT l.idArticulo, " . $ejercicio . " AS ejercicio, d.idTienda, d.Fecha AS fecha, 'Compra' AS tipo, d.id AS idDocumento,"
            . " d.idProveedor, NULL AS idCliente, p.estado = 'Especial' AS especial,"
            . " l.nunidades AS entradas, 0 AS salidas, 0 AS conteos, 0 AS pedidas"
            . " FROM " . $de . "albprolinea l"
            . " JOIN " . $de . "albprot d ON d.id = l.idalbpro"
            . " JOIN " . $de . "proveedores p ON p.idProveedor = d.idProveedor"
            . " WHERE l.estadoLinea = 'Activo'";
    }

    private function sqlTickets($ejercicio, $de)
    {
        // @ Objetivo:
        // Los tickets: salidas.
        return "SELECT l.idArticulo, " . $ejercicio . ", d.idTienda, d.Fecha, 'Ticket', d.id,"
            . " NULL, d.idCliente, c.estado = 'Especial',"
            . " 0, l.nunidades, 0, 0"
            . " FROM " . $de . "ticketslinea l"
            . " JOIN " . $de . "ticketst d ON d.id = l.idticketst"
            . " JOIN " . $de . "clientes c ON c.idClientes = d.idCliente"
            . " WHERE l.estadoLinea = 'Activo'";
    }

    private function sqlAlbaranesCliente($ejercicio, $de)
    {
        // @ Objetivo:
        // Los albaranes de cliente: salidas.
        return "SELECT l.idArticulo, " . $ejercicio . ", d.idTienda, d.Fecha, 'Albarán de cliente', d.id,"
            . " NULL, d.idCliente, c.estado = 'Especial',"
            . " 0, l.nunidades, 0, 0"
            . " FROM " . $de . "albclilinea l"
            . " JOIN " . $de . "albclit d ON d.id = l.idalbcli"
            . " JOIN " . $de . "clientes c ON c.idClientes = d.idCliente"
            . " WHERE l.estadoLinea = 'Activo'";
    }

    private function sqlPedidos($ejercicio, $de)
    {
        // @ Objetivo:
        // Los pedidos a proveedor: lo pedido, que no mueve el stock.
        return "SELECT l.idArticulo, " . $ejercicio . ", d.idTienda, d.Fecha, 'Pedido', d.id,"
            . " d.idProveedor, NULL, p.estado = 'Especial',"
            . " 0, 0, 0, l.nunidades"
            . " FROM " . $de . "pedprolinea l"
            . " JOIN " . $de . "pedprot d ON d.id = l.idpedpro"
            . " JOIN " . $de . "proveedores p ON p.idProveedor = d.idProveedor"
            . " WHERE l.estadoLinea = 'Activo'";
    }

    private function sqlConteos($ejercicio, $de)
    {
        // @ Objetivo:
        // Los aplicados abiertos, con lo que queda de ellos y en la fecha de su conteo.
        return "SELECT r.idArticulo, " . $ejercicio . ", r.idTienda, COALESCE(c.fechaConteo, h.fechaInicio, r.fechaRegularizacion), 'Conteo', r.id,"
            . " NULL, NULL, 0,"
            . " 0, 0, r.stockModif - r.anulado, 0"
            . " FROM " . $de . "stocksRegularizacion r"
            . " LEFT JOIN " . $de . "stocksRegularizacion c ON c.id = r.idConteo"
            . " LEFT JOIN " . $de . "stocksRegularizaciont h ON h.id = c.idstocksRegularizaciont"
            . " WHERE r.idstocksRegularizaciont IS NULL AND r.estado = 'Activo'";
    }

    private function sqlRegularizaciones($ejercicio, $de)
    {
        // @ Objetivo:
        // Las regularizaciones activas de una base sin hojas de conteo, en su fecha.
        return "SELECT r.idArticulo, " . $ejercicio . ", r.idTienda, r.fechaRegularizacion, 'Conteo', r.id,"
            . " NULL, NULL, 0,"
            . " 0, 0, r.stockModif, 0"
            . " FROM " . $de . "stocksRegularizacion r"
            . " WHERE CAST(r.estado AS CHAR) IN ('Activo', '1')";
    }

    private function tieneHojasDeConteo($base)
    {
        // @ Objetivo:
        // Saber si una base ya tiene las columnas de las hojas de conteo.
        // @ Devolvemos:
        // (bool)
        $columnas = $this->consulta(
            "SELECT COUNT(*) AS hay FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stocksRegularizacion'"
            . " AND COLUMN_NAME IN ('idstocksRegularizaciont', 'idConteo', 'anulado', 'fechaConteo')",
            array($base)
        );

        return $columnas['datos'][0]['hay'] == 4;
    }

    private function leerBases()
    {
        // @ Objetivo:
        // Leer de la vista qué años anteriores lleva.
        // @ Devolvemos:
        // (array) De cada año, su base.
        $vista = $this->consulta('SELECT VIEW_DEFINITION AS definicion FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', array(self::NOMBRE));
        $definicion = empty($vista['datos']) ? '' : $vista['datos'][0]['definicion'];
        preg_match_all('/,(\d{4}) AS `ejercicio`.*? from .*?`([^`]+)`\.`albprolinea`/s', $definicion, $partes);

        return array_combine($partes[1], $partes[2]);
    }

    private function leerBaseActual()
    {
        // @ Objetivo:
        // Leer el nombre de la base en uso.
        // @ Devolvemos:
        // (string) El nombre.
        return $this->consulta('SELECT DATABASE() AS base')['datos'][0]['base'];
    }

    private function leerTienda($de)
    {
        // @ Objetivo:
        // Leer el NIF y el año de la tienda principal.
        // @ Parametros:
        // $de -> (string) La base, como va delante de la tabla. Vacío, la actual.
        // @ Devolvemos:
        // (array) nif y ano. Sin tienda principal, vacíos.
        $respuesta = array('nif' => '', 'ano' => '');
        $tienda = $this->consulta('SELECT nif, ano FROM ' . $de . 'tiendas WHERE tipoTienda = ? LIMIT 1', array('principal'));
        if (!empty($tienda['datos'])) {
            $respuesta['nif'] = (string) $tienda['datos'][0]['nif'];
            $respuesta['ano'] = (string) $tienda['datos'][0]['ano'];
        }

        return $respuesta;
    }
}
