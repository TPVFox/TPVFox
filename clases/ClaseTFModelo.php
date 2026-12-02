<?php

/*
 *  DDL, DML y DCL  https://todopostgresql.com/diferencias-entre-ddl-dml-y-dcl/
 */

require_once __DIR__ . '/DB.php';
require_once $RutaServidor . $HostNombre . '/modulos/claseModeloP.php';
include_once $URLCom . '/clases/traits/DesglosaDatosPorNombreTrait.php';
/**
 * Description of claseModelo
 *
 * @author alagoro
 */
class TFModelo extends ModeloP
{
    protected $tabla; // La tabla tenemos asignarla con setTabla
    protected $fallo = ['descripcion' => 0, 'consulta' => '', 'time_error' => '']; // error = 0 que no hubo.

    use DesglosaDatosPorNombreTrait;

    public function consulta($sql, $params = [])
    {
        // Realizamos la consulta.
        $smt = parent::consulta($sql, $params);
        $respuesta = [];
        $respuesta['consulta'] = $this->getSQLConsulta();
        if ($smt) {
            $respuesta['datos'] = $smt;
        } else {
            $respuesta['datos'] = null; ////  ¡¡¡OJO!!! esto se hace en 07/2024 y puede estropear cosas anteriores ;-)
            if ($this->getErrorConsulta() != '0') {
                $respuesta['error'] = $this->getErrorConsulta();
            }
        }
        return $respuesta;
    }

    protected function consultaDML($sql, $params = [])
    {
        // @ Objetivo:
        // Hacer consultas SQL de tipo DML son las que permiten visualizar y modificar los datos de las tablas (INSERT, UPDATE, DELETE)
        // sin incluir los select
        // @ Parametro:
        // $sql = La consulta.
        // @ Devolvemos:
        // $ respuesta  = false si hubo error, que podemos recuperar con $this->getFallo.
        //               array() con affected_rows y insert_id
        $db = parent::getDbo();
        try {
            $afectados = (new DB($db))->execute($sql, $params);
            $respuesta = array();
            $respuesta['affected_rows'] = $afectados; // devolvemos cuantos fueron afectados
            $respuesta['insert_id'] = $db->insert_id; // misma conexion: insert_id sigue disponible
        } catch (\Throwable $e) {
            // hubo un error, lo añadimos a errores.
            $this->setFallo($sql, $e->getMessage());
            $respuesta = false; // Devolvemos falso.
        }
        return $respuesta;
    }

    public function insertOrUpdate($datosKey, $datos, $soloSQL = false)
    {

        $sql = ' SELECT count(id) as contador FROM ' . $this->tabla . ' WHERE ' . $this->arrayToStringCondicion($datosKey);
        $resultado = $this->consulta($sql);

        if ($resultado['datos'][0]['contador'] > 0) {
            $sql2 = $this->update($datos, $datosKey, false, true, true);
        } else {
            $sql2 = $this->insert($datosKey + $datos);
        }

        // El resultado de la escritura: false si falló
        return $sql2;
    }

    protected function insert($datos, $soloSQL = false)
    {
        $respuesta = false;
        // No queremos SETs de valores nulos
        $insertString = $this->stringSet($datos, true);

        $sql = 'INSERT ' . $this->tabla
            . ' SET ' . $insertString;
        if ($soloSQL) {
            $respuesta = $sql;
        } else {
            $r = self::consultaDML($sql);
            if ($r !== false) {
                $respuesta = $r['insert_id'];
            }
        }
        return $respuesta;
    }

    protected function update($datos, $condicion, $soloSQL = false, $deleteNull = false, $desglosaCondicion = false)
    {
        // @Objetivo

        // @ Parametros.

        // @ Respuesta

        // @ Nota:
        // La tabla es la que tenemos asignada en propiedad tabla.
        $respuesta = false;
        $updateString = $this->stringSet($datos, $deleteNull);
        $updateWhere = $desglosaCondicion ? $this->arrayToStringCondicion($condicion) : $this->stringCondicion($condicion);
        $sql = 'UPDATE ' . $this->tabla
            . ' SET ' . $updateString
            . ' WHERE ' . $updateWhere;
        if ($soloSQL) {
            $respuesta = $sql;
        } else {
            $r = self::consultaDML($sql);
            if ($r !== false) {
                $respuesta = $r['affected_rows'];
            }
        }
        return $respuesta;
    }

    protected function setTabla($tabla)
    {
        $this->tabla = $tabla;
    }

    protected function setFallo($sql, $code)
    {
        $this->fallo['consulta'] = $sql;
        $this->fallo['descripcion'] = $code;
        $this->fallo['time_error'] = time();
    }

    public function getFallo()
    {
        return $this->fallo;
    }

    protected function stringSet($datos, $deleteNull = false)
    {
        // @ Objetivo:
        // Devolver un string con campo = valor,... con todos los campos que mandemos en datos
        // @ Parametros:
        // Puede ser un array o un string. Ejemplo array (nombre_campo1 =valor;nombre_campo2 => valor2)
        // @ Devuelve:
        // String con campo = valor,... con todos los campos que mandemos en datos, separados por comas
        //          si no fuera array o string con datos devuelve un string vacio.
        $Set = [];
        if (is_array($datos)) {
            foreach ($datos as $key => $value) {
                if (!$deleteNull || ($deleteNull && !is_null($value))) {
                    $value = str_replace("'", "\'", $value);
                    $Set[] = $key . ' = \'' . $value . '\'';
                }
            }
        } else {
            $Set[] = $datos;
        }

        $stringSet = implode(', ', $Set);
        return $stringSet;
    }

    protected function stringCondicion($condiciones, $operador = 'AND')
    {
        // @ Objetivo:
        //   De un array devolver un string con los valores, separados por AND
        // @ Parametros:
        //   $condiciones = Array o  string : Array tiene solo se obtiene el valor, donde ya tiene que estas condicion creada
        //   y si es string es una condicion unica.
        //   $operador = 'AND' por defecto si no viene, o 'OR'
        // @ Devuelve:
        //   String con las condiciones separadas AND y si no fuera array y tampoco string con datos devuelve string vacio
        if (!is_array($condiciones)) {
            $stringCondicion = $condiciones;
        } else {
            $stringCondicion = implode(' ' . $operador . ' ', $condiciones);
        }
        return $stringCondicion;
    }

    protected function arrayToStringCondicion($condiciones, $operador = 'AND')
    {
        // @ Objetivo:
        //   De un array devolver un string con los valores, separados por AND para condicion update de mysql
        //  $a = ['coche'=>'seat','moto'=>'BMW','avion'=>'spitfire']
        // "coche = 'seat' AND moto='BMW' AND avion='spitfire'"
        // @ Parametros:
        //   $condiciones = Array: columnas sql y valores.
        //   $operador = 'AND' por defecto si no viene, o 'OR'
        // @ Devuelve:
        //   String con las condiciones separadas AND

        $stringCondicion = '';
        if (is_array($condiciones)) {
            $stringCondicion = [];
            foreach ($condiciones as $indice => $valor) {
                $stringCondicion[] = $indice . ' = ' . entrecomillas($valor);
            }
            $stringCondicion = implode(' ' . $operador . ' ', $stringCondicion);
        }
        return $stringCondicion;
    }

    public function InfoTabla($tabla, $tipo_campo = 'si')
    {
        // Funcion que nos proporciona informacion de la tabla que le indicamos
        /* Nos proporciona informacion como nombre tabla, filas, cuando fue creada, ultima actualizacion .. y mas campos interesantes:
         * Ejemplo de print_r de virtuemart_products
         *         [Name] => virtuemart_products  // Normal ya que el prefijo ....
         *        [Rows] => Numero registros  // ESTE ES IMPORTANTE, el que analizamos inicialmente.
         *        [Create_time] => 2016-10-31 18:23:52 // Normal ya que nunca coincidira... se crearía fechas distintas.
         *        [Update_time] => 2016-10-31 20:46:35 // Lo recomendable que la hora Update ser superior en nuestra BD , pero no siempre será
         */
        $Bd = parent::getDbo();
        $fila = array();
        $consulta = 'SHOW TABLE STATUS WHERE `name`=?';
        // Nota: $tabla se liga por ? (es un valor); num_rows sustituye a affected_rows
        // porque la capa DB usa sentencias preparadas y la conexion ya no expone el conteo de filas del SELECT.
        $Queryinfo = (new DB($Bd))->pquery($consulta, array($tabla));
        // Hay que tener en cuenta que no produce ningún error...
        $Ntablas = $Queryinfo ? $Queryinfo->num_rows : 0;
        if ($Ntablas == 0) {
            $fila['error'] = 'Error tabla no encontrada - ' . $tabla;
        } else {
            $fila['info'] = $Queryinfo->fetch_assoc();
        }
        if (!isset($fila['error'])) {
            $campos = array();
            // Nota: $tabla es un IDENTIFICADOR (no ligable por ?); se valida con DB::ident().
            $sqlShow = 'SHOW COLUMNS FROM ' . DB::ident($tabla);
            $fila['consulta_campos'] = $sqlShow;
            if ($res = (new DB($Bd))->pquery($sqlShow)) {
                while ($dato_campo = $res->fetch_row()) {
                    if ($tipo_campo === 'si') {
                        // Obtenemos nombre campo y tipo de campo.
                        $campos[] = $dato_campo[0] . ' ' . $dato_campo[1];
                    } else {
                        $campos[] = $dato_campo[0];
                    }
                }
                $fila['campos'] = $campos;
            } else {
                // Si NO existe o no sale mal enviamos un error.
                $fila['error'] = $Bd->error;
            }
        }
        $fila['consulta_info'] = $consulta;

        return $fila;
    }

    public function conexionBDTPV()
    {
        // Devolvemos la conexion para versiones anteriores de modelos.
        return parent::getDbo();
    }

    public function existe(int $id = 0)
    {
        $sql = 'SELECT count(id) AS contador FROM ' . $this->tabla . ' WHERE id= ' . $id;
        $resultado = $this->consulta($sql)['datos'] ? $this->consulta($sql)['datos'][0] : ['contador' => null];

        return $resultado['contador'];
    }

    public function eliminar($id = 0)
    {
        $sql = 'DELETE FROM  ' . $this->tabla . ' WHERE id=' . $id;
        return $this->consultaDML($sql);
    }
}
