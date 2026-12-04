<?php

require_once __DIR__ . '/../clases/DB.php';

/*
 * @Copyright 2018, Alagoro Software.
 * @licencia   GNU General Public License version 2 or later; see LICENSE.txt
 * @Autor Alberto Lago Rodríguez. Alagoro. alberto arroba alagoro punto com
 * @Descripción
 */

include_once $RutaServidor . $HostNombre . '/clases/ClaseConexion.php';

define('ARTICULOS_MAXLINPAG', 12);

define('K_TARIFACLIENTE_ESTADO_ACTIVO', '1');
define('K_TARIFACLIENTE_ESTADO_BORRADO', '2');

define('K_STOCKARTICULO_REGULARIZA', 0);
define('K_STOCKARTICULO_SUMA', 1);
define('K_STOCKARTICULO_RESTA', -1);

// El estado de una regularización, en texto como el resto de estados. «Activo»: se aplicó al stock.
// «Sin contar» y «Contado» son de los productos de una hoja de conteo, que no cambian el stock.
define('K_STOCKREGULARIZACION_ESTADO_ACTIVO', 'Activo');
define('K_STOCKREGULARIZACION_ESTADO_BORRADO', 'Borrado');
// Un aplicado anulado: se deshizo su diferencia en el stock
define('K_STOCKREGULARIZACION_ESTADO_ANULADO', 'Anulado');
// Un aplicado documentado: un albarán Especial pone ya su diferencia
define('K_STOCKREGULARIZACION_ESTADO_DOCUMENTADO', 'Documentado');
define('K_STOCKREGULARIZACION_ESTADO_SIN_CONTAR', 'Sin contar');
define('K_STOCKREGULARIZACION_ESTADO_CONTADO', 'Contado');

/**
 * Description of claseModelo
 *
 * @author alagoro
 */
class ModeloP
{

    //    protected static $instance = null;
    protected static $db = null;
    //    protected static $tabla;
    protected static $resultado = ['error' => 0, 'consulta' => ''];

    /*
     * Método getDbo()
     * Devuelve la propiedad $db si contiene un valor distinto de nulo.
     * Si es la primera ejecución, $db será nulo, entonces obtiene la conexión
     * a la base de datos de la clase conexión y la guarda en la propiedad $db
     */
    public static function getDbo()
    {
        if (is_null(self::$db)) {
            $objConexion = new ClaseConexion();
            if (!$objConexion) {
                self::setResult('', $objConexion->getErrorConexion());
            }
            self::$db = $objConexion->getConexion();
        }
        return self::$db;
    }

    /*
     * Método usarConexion()
     * Fija la conexión que devolverá getDbo() a partir de ahora y devuelve la que tenía.
     * Sirve para que una escritura salga por la conexión de quien la pide —y entre en su
     * transacción, si la tiene abierta—; quien la llama devuelve después la anterior.
     */
    public static function usarConexion(?mysqli $db): ?mysqli
    {
        $anterior = self::$db;
        self::$db = $db;
        return $anterior;
    }

    protected static function setResult($sql, $code)
    {
        ModeloP::$resultado['consulta'] = $sql;
        ModeloP::$resultado['error'] = $code;
    }

    protected static function _consulta($sql, $params = [])
    {
        $db = self::getDbo();

        // Realizamos la consulta.
        $error = 0;
        $respuesta = false;
        $smt = (new DB($db))->pquery($sql, $params);
        if ($smt) {
            $respuesta = $smt->fetch_all(MYSQLI_ASSOC);
            // (!$datos)||count($datos)==1?$datos[0]:$datos;
        } else {
            $error = $db->error;
        }
        ModeloP::setResult($sql, $error);
        return $respuesta;
    }

    protected function consulta($sql, $params = [])
    {
        //Para compatibilidad con desarrollo anterior
        return ModeloP::_consulta($sql, $params);
    }

    //devuelve 0 se es correcto y un código de error si hubo error
    // el mensaje y la consulta se obtienen con funciones: getSQLConsulta y getErrorConsulta.
    protected static function _consultaDML($sql, $params = [])
    {
        $db = self::getDbo();

        // pquery() devuelve true en una escritura correcta, como query(); execute() devolvería las filas.
        $respuesta = (new DB($db))->pquery($sql, $params);

        ModeloP::setResult($sql, ($respuesta ? 0 : $db->error));

        return $respuesta;
    }

    protected function consultaDML($sql, $params = [])
    {
        return ModeloP::_consultaDML($sql, $params);
    }

    protected static function _insert($tabla, $datos, $soloSQL = false)
    {
        $respuesta = false;
        $updateStr = [];
        if (is_array($datos)) {
            $db = self::getDbo();
            foreach ($datos as $key => $value) {
                // Escapar el valor: una comilla en $value no debe poder cerrar
                // el literal e inyectar SQL (SQLi).
                $updateStr[] = $key . ' = \'' . $db->real_escape_string((string) $value) . '\'';
            }
        } else {
            $updateStr[] = $datos;
        }
        $updateString = implode(', ', $updateStr);

        $sql = 'INSERT ' . $tabla
            . ' SET ' . $updateString;

        ModeloP::setResult($sql, 0);

        if ($soloSQL) {
            $respuesta = ($sql !== '');
        } else {
            if (ModeloP::_consultaDML($sql)) {
                $respuesta = self::$db->insert_id;
            }
        }

        return $respuesta;
    }

    protected static function _delete($tabla, $condicion, $soloSQL = false)
    {
        $respuesta = false;
        $updateStr = [];
        if (!is_array($condicion)) {
            $updateWhere = $condicion;
        } else {
            $updateWhere = implode(' AND ', $condicion);
        }

        $sql = 'DELETE FROM ' . $tabla
            . ' WHERE ' . $updateWhere;

        ModeloP::setResult($sql, 0);

        if ($soloSQL) {
            $respuesta = ($sql !== '');
        } else {
            $respuesta = ModeloP::_consultaDML($sql);
        }

        return $respuesta;
    }


    protected static function _update($tabla, $datos, $condicion, $soloSQL = false)
    {
        $respuesta = false;
        $updateSet = [];
        if (is_array($datos)) {
            $db = self::getDbo();
            foreach ($datos as $key => $value) {
                // Escapar el valor para evitar SQLi (ver _insert).
                $updateSet[] = $key . ' = \'' . $db->real_escape_string((string) $value) . '\'';
            }
        } else {
            $updateSet[] = $datos;
        }

        $updateString = implode(', ', $updateSet);

        if (!is_array($condicion)) {
            $updateWhere = $condicion;
        } else {
            $updateWhere = implode(' AND ', $condicion);
        }

        $sql = 'UPDATE ' . $tabla
            . ' SET ' . $updateString
            . ' WHERE ' . $updateWhere;

        ModeloP::setResult($sql, 0);

        if ($soloSQL) {
            $respuesta = true;
        } else
            $respuesta = ModeloP::_consultaDML($sql);

        return $respuesta;
    }


    public static function hayErrorConsulta()
    {
        return ModeloP::$resultado['error'] !== 0;
    }

    public static function getErrorConsulta()
    {
        return ModeloP::$resultado['error'];
    }

    public static function getSQLConsulta()
    {
        return ModeloP::$resultado['consulta'];
    }

    protected static function _leer($tabla, $condiciones = '', $columnas = [], $joins = [], $limit = 0, $offset = 0, $soloSQL = false)
    {

        $columnasSql = count($columnas) > 0 ? implode(',', $columnas) : '*';

        if (!is_array($condiciones)) {
            $updateWhere = $condiciones;
        } else {
            $updateWhere = implode(' AND ', $condiciones);
        }

        $sql = 'SELECT ' . $columnasSql
            . ' FROM ' . $tabla;
        if ($joins) {
            if (!is_array($joins)) {
                $selectjoin = $joins;
            } else {
                $selectjoin = implode(', ', $joins);
            }
            $sql .= ' JOIN ' . $selectjoin;
        }

        if ($updateWhere) {
            $sql .= ' WHERE  ' . $updateWhere;
        }

        if ($limit != 0) {
            $sql .= ' LIMIT ' . $limit;
        }
        if ($offset != 0) {
            $sql .= ' OFFSET ' . $offset;
        }

        ModeloP::setResult($sql, 0);


        if ($soloSQL) {
            $resultado = true;
        } else {
            $resultado = self::_consulta($sql);
        }
        return $resultado;
    }
}
