<?php
// La copia de seguridad de la base de datos, entera, en un fichero SQL que se carga en una base vacía.
// No hereda TFModelo: necesita una conexión solo para ella, que lee todas las tablas en el mismo momento.

class ClaseCopiaBase
{
    // Lo que ocupa como mucho cada INSERT, salvo que una sola fila ocupe más
    const TAMANO_INSERT = 1048576;

    private $db;
    private $fichero;
    private $huella;

    public function __construct($conexion)
    {
        // @ Parametros:
        // $conexion -> (mysqli) Solo para la copia. Se cierra al terminar.
        $this->db = $conexion;
    }

    public function hacer($ficha)
    {
        // @ Objetivo:
        // Hacer la copia en un fichero temporal, que el sistema borra al cerrarlo.
        // @ Parametros:
        // $ficha -> (array) Lo que devuelve prepararFichaCopia().
        // @ Devolvemos:
        // Array con ok. Si es true, con fichero (abierto), bytes y nombre para la descarga. Si es false, con motivo.
        $respuesta = array('ok' => false, 'motivo' => 'No se ha podido hacer la copia.');
        try {
            $this->fijarMomento();
            $tablas = $this->leerTablas();
            $motivo = $this->comprobar($tablas);
            if ($motivo !== '') {
                $respuesta['motivo'] = $motivo;
            } else {
                $ficha = $this->completarFicha($ficha, $tablas);
                $this->fichero = tmpfile();
                $this->huella = hash_init('sha256');
                $this->escribir('-- TPVFox copia: ' . json_encode($ficha, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
                $this->escribir("SET NAMES utf8mb4;\nSET time_zone = '+00:00';\n"
                    . "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';\nSET FOREIGN_KEY_CHECKS = 0;\n");
                foreach ($tablas as $tabla) {
                    $this->escribir("\n" . $this->leerCreacion('TABLE', $tabla['TABLE_NAME']) . ";\n");
                    $this->escribirFilas($tabla['TABLE_NAME']);
                }
                $this->escribirVistas();
                $this->escribir("\nSET FOREIGN_KEY_CHECKS = 1;\n");
                $this->escribir('-- TPVFox fin: ' . hash_final(hash_copy($this->huella)) . "\n");
                $respuesta = array(
                    'ok' => true,
                    'fichero' => $this->fichero,
                    'bytes' => ftell($this->fichero),
                    'nombre' => 'tpvfox-' . (int) $ficha['ejercicio'] . '-' . date('Ymd-Hi') . '.sql',
                );
            }
        } catch (Throwable $error) {
            error_log('Copia de seguridad: ' . $error->getMessage());
            if (is_resource($this->fichero)) {
                fclose($this->fichero);
            }
        }
        $this->db->close();

        return $respuesta;
    }

    private function fijarMomento()
    {
        // @ Objetivo:
        // Que todas las lecturas vean la base como está ahora, sin bloquear a quien guarda.
        $this->db->set_charset('utf8mb4');
        $this->db->query("SET SESSION sql_mode = '', time_zone = '+00:00', group_concat_max_len = 16777216");
        $this->db->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    }

    private function leerTablas()
    {
        // @ Devolvemos:
        // (array) Las tablas, con TABLE_NAME, ENGINE y DATA_LENGTH.
        return $this->db->query('SELECT TABLE_NAME, ENGINE, DATA_LENGTH FROM information_schema.TABLES'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")->fetch_all(MYSQLI_ASSOC);
    }

    private function comprobar($tablas)
    {
        // @ Devolvemos:
        // (string) Por qué no se puede hacer la copia, o vacío.
        $respuesta = '';
        $ocupan = 0;
        foreach ($tablas as $tabla) {
            $ocupan += $tabla['DATA_LENGTH'];
            if ($tabla['ENGINE'] !== 'InnoDB') {
                $respuesta = 'No se ha podido hacer la copia: la tabla ' . $tabla['TABLE_NAME'] . ' no es InnoDB.';
            }
        }
        // El doble, porque los binarios se escriben con dos letras por byte
        $libre = disk_free_space(sys_get_temp_dir());
        if ($respuesta === '' && $libre !== false && $libre < $ocupan * 2) {
            $respuesta = 'No se ha podido hacer la copia: no hay sitio en el servidor.';
        }

        return $respuesta;
    }

    private function completarFicha($ficha, $tablas)
    {
        // @ Objetivo:
        // Añadir a la ficha lo que se lee de la base. Lo que no se conoce va a null.
        $respuesta = array('formato' => 1, 'fecha' => date('c'), 'ejercicio' => null) + $ficha;
        $respuesta['estado'] = null;
        $respuesta['filas'] = array();
        foreach ($tablas as $tabla) {
            $nombre = $tabla['TABLE_NAME'];
            $respuesta['filas'][$nombre] = (int) $this->leerValor('SELECT COUNT(*) FROM `' . $nombre . '`');
        }
        if (isset($respuesta['filas']['tiendas'])) {
            $respuesta['ejercicio'] = $this->leerValor("SELECT ano FROM tiendas WHERE tipoTienda = 'principal' LIMIT 1");
        }
        if ($this->leerValor("SHOW TABLES LIKE 'vw_estado_tablas'") !== null) {
            $respuesta['estado'] = $this->leerValor('SELECT MD5(estructura) FROM vw_estado_tablas');
        }

        return $respuesta;
    }

    private function leerValor($sql)
    {
        // @ Devolvemos:
        // La primera columna de la primera fila, o null si no hay ninguna.
        $respuesta = null;
        $fila = $this->db->query($sql)->fetch_row();
        if ($fila) {
            $respuesta = $fila[0];
        }

        return $respuesta;
    }

    private function leerCreacion($tipo, $nombre)
    {
        // @ Parametros:
        // $tipo -> (string) TABLE o VIEW.
        // @ Devolvemos:
        // (string) La orden que la crea.
        $fila = $this->db->query('SHOW CREATE ' . $tipo . ' `' . $nombre . '`')->fetch_row();

        return $fila[1];
    }

    protected function escribirFilas($tabla)
    {
        // @ Objetivo:
        // Escribir los INSERT de una tabla. Las filas se leen una a una, sin cargar la tabla en memoria.
        $binarios = array('binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit');
        $numeros = array('tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double');
        $columnas = array();
        $tipos = array();
        foreach ($this->db->query('SHOW COLUMNS FROM `' . $tabla . '`')->fetch_all(MYSQLI_ASSOC) as $columna) {
            $nombre = '`' . $columna['Field'] . '`';
            preg_match('/^[a-z]+/', $columna['Type'], $tipo);
            if (in_array($tipo[0], $binarios, true)) {
                $columnas[] = 'HEX(' . $nombre . ')';
                $tipos[] = 'binario';
            } elseif ($tipo[0] === 'float') {
                // Un float se lee con seis cifras: 12345,67 saldría 12345,7
                $columnas[] = 'CAST(' . $nombre . ' AS DOUBLE)';
                $tipos[] = 'numero';
            } elseif (in_array($tipo[0], $numeros, true)) {
                $columnas[] = $nombre;
                $tipos[] = 'numero';
            } else {
                $columnas[] = $nombre;
                $tipos[] = 'texto';
            }
        }

        $insert = '';
        $filas = $this->db->query('SELECT ' . implode(', ', $columnas) . ' FROM `' . $tabla . '`', MYSQLI_USE_RESULT);
        while ($fila = $filas->fetch_row()) {
            $valores = $this->prepararValores($fila, $tipos);
            if ($insert !== '' && strlen($insert) + strlen($valores) > self::TAMANO_INSERT) {
                $this->escribir($insert . ";\n");
                $insert = '';
            }
            if ($insert === '') {
                $insert = 'INSERT INTO `' . $tabla . '` VALUES ' . $valores;
            } else {
                $insert .= ',' . $valores;
            }
        }
        $filas->free();
        if ($insert !== '') {
            $this->escribir($insert . ";\n");
        }
    }

    private function prepararValores($fila, $tipos)
    {
        // @ Devolvemos:
        // (string) Los valores de una fila como van en el INSERT, entre paréntesis.
        $valores = array();
        foreach ($fila as $i => $valor) {
            if ($valor === null) {
                $valores[] = 'NULL';
            } elseif ($tipos[$i] === 'numero') {
                $valores[] = $valor;
            } elseif ($tipos[$i] === 'binario' && $valor !== '') {
                $valores[] = '0x' . $valor;
            } else {
                $valores[] = "'" . $this->db->real_escape_string($valor) . "'";
            }
        }

        return '(' . implode(',', $valores) . ')';
    }

    private function escribirVistas()
    {
        // @ Objetivo:
        // Escribir las vistas, sin el usuario que las creó. Una que usa otra va detrás de ella.
        $pendientes = array();
        foreach ($this->db->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetch_all() as $vista) {
            $creacion = $this->leerCreacion('VIEW', $vista[0]);
            $pendientes[$vista[0]] = preg_replace('/ DEFINER=`[^`]*`@`[^`]*`/', '', $creacion, 1);
        }
        while (count($pendientes) > 0) {
            $escritas = 0;
            foreach ($pendientes as $nombre => $creacion) {
                $espera = false;
                foreach ($pendientes as $otra => $creacionOtra) {
                    if ($otra !== $nombre && strpos($creacion, '`' . $otra . '`') !== false) {
                        $espera = true;
                    }
                }
                if (!$espera) {
                    $this->escribir("\n" . $creacion . ";\n");
                    unset($pendientes[$nombre]);
                    $escritas++;
                }
            }
            if ($escritas === 0) {
                throw new Exception('No se sabe en qué orden van las vistas ' . implode(', ', array_keys($pendientes)));
            }
        }
    }

    private function escribir($texto)
    {
        // Si no cabe entero, la copia no vale
        if (fwrite($this->fichero, $texto) !== strlen($texto)) {
            throw new Exception('No se ha podido escribir en el fichero temporal');
        }
        hash_update($this->huella, $texto);
    }
}
