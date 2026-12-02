<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>

    <div class="container">
        <?php
        foreach ($errores as $error) {
            echo $CTareasCron->montarAdvertencia($error['tipo'], escapar($error['mensaje']), 'OK');
        }
        $estadoActual = (int) $tarea['estado'];
        $textoEstado = $CTareasCron->tareasCron->textoEstado($estadoActual);
        $descripcion = isset($disponibles[$tarea['nombre_clase']]) ? $disponibles[$tarea['nombre_clase']]['descripcion'] : '';
        ?>
        <div class="col-md-12 text-center">
            <h2><?php echo escapar($mensaje_cabecera); ?></h2>
        </div>

        <?php if ($soloVer) { ?>
            <!-- «Ver»: la tarea como texto, sin formulario -->
            <div class="col-md-12">
                <a href="./ListaTareasCron.php">Volver Atrás</a>
                <a class="btn btn-default" href="./TareaCron.php?accion=modificar&tarea=<?php echo (int) $tarea['id']; ?>">Modificar</a>
            </div>
            <div class="col-md-12" id="verTarea">
                <div class="col-md-6"><strong>Nombre:</strong> <?php echo escapar($tarea['nombre']); ?></div>
                <div class="col-md-6"><strong>Período:</strong> <?php echo escapar($tarea['cantidad_periodo']); ?> <?php echo escapar($CTareasCron->tareasCron->textoPeriodo($tarea['tipo_periodo'])); ?></div>
                <div class="col-md-6"><strong>Inicio:</strong> <?php echo $inicio ? escapar($inicio->format('d-m-Y H:i')) : ''; ?></div>
                <div class="col-md-6"><strong>Tiempo máximo:</strong> <?php echo escapar($tarea['tiempo_maximo']); ?> minutos</div>
                <div class="col-md-6"><strong>Estado:</strong> <?php echo escapar($textoEstado); ?></div>
                <div class="col-md-6"><strong>Próxima:</strong> <?php echo escapar($proxima); ?></div>
                <div class="col-md-12"><strong>Tarea:</strong> <?php echo escapar(nombreDeLaTarea($tarea['nombre_clase'])); ?>. <?php echo escapar($descripcion !== '' ? $descripcion : 'Esta tarea ya no está en el programa.'); ?></div>
                <?php
                if (isset($disponibles[$tarea['nombre_clase']])) {
                    foreach ($disponibles[$tarea['nombre_clase']]['campos'] as $campo) {
                        $valor = array_key_exists($campo['nombre'], $valoresGuardados) ? $valoresGuardados[$campo['nombre']] : '';
                        echo '<div class="col-md-6"><strong>' . escapar($campo['etiqueta']) . ':</strong> ' . escapar(textoValorCampo($campo, $valor, $usuarios)) . '</div>';
                    }
                }
                ?>
                <div class="col-md-12"><strong>Activada por:</strong> <?php echo escapar($activadaPor); ?>
                    <?php echo !empty($tarea['fecha_activacion']) ? 'el ' . escapar(date_format(date_create($tarea['fecha_activacion']), 'd-m-Y H:i')) : ''; ?></div>
            </div>
        <?php } else { ?>
            <!-- La ficha, con el formato de usuarios -->
            <form action="TareaCron.php?accion=guardar" method="POST" name="formTareaCron">
                <div class="col-md-12">
                    <a class="text-right" href="./ListaTareasCron.php">Volver Atrás</a>
                    <input type="submit" value="Guardar">
                </div>
                <input type="hidden" name="id" id="tareaid" value="<?php echo escapar($tarea['id']); ?>" />
                <input type="hidden" name="testigo" value="<?php echo escapar($testigoFicha); ?>" />
                <!-- A la izquierda, la configuración general; a la derecha, el tipo de tarea y sus campos -->
                <div class="col-md-7" id="configuracionGeneral">
                    <h4>Configuración general de la tarea</h4>
                    <div class="form-group">
                        <label for="nombre">Nombre:</label>
                        <input type="text" class="form-control" name="nombre" id="nombre" value="<?php echo escapar($tarea['nombre']); ?>" />
                        <p class="help-block">Cómo se llama la tarea en la lista.</p>
                    </div>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label for="periodo">Período:</label>
                            <input type="text" class="form-control" name="cantidad_periodo" id="periodo" value="<?php echo escapar($tarea['cantidad_periodo']); ?>" />
                        </div>
                        <div class="col-md-6 form-group">
                            <label for="select_tipo_periodo">Tipo de período:</label>
                            <select class="form-control" name="tipo_periodo" id="select_tipo_periodo">
                                <?php foreach ($CTareasCron->tareasCron->getTipoPeriodos() as $indice => $tipo_periodo) { ?>
                                    <option value="<?php echo (int) $indice; ?>" <?php echo ((int) $indice === (int) $tarea['tipo_periodo']) ? 'selected' : ''; ?>><?php echo escapar($tipo_periodo); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <p class="help-block col-md-12">Cada cuánto le toca, contado desde el inicio: por ejemplo, 30 Minutos o 1 Días.</p>
                    </div>
                    <div class="form-group">
                        <label for="fecha_inicio">Inicio:</label>
                        <input type="datetime-local" class="form-control" name="inicio_ejecucion" id="fecha_inicio" value="<?php echo escapar($valorInicio); ?>" />
                        <p class="help-block">La primera vez que le toca; después, cada período desde esa hora. Antes de esta fecha no corre nunca.</p>
                    </div>
                    <div class="form-group">
                        <label for="tiempo_maximo">Tiempo máximo (min):</label>
                        <input type="text" class="form-control" name="tiempo_maximo" id="tiempo_maximo" value="<?php echo escapar($tarea['tiempo_maximo']); ?>" />
                        <p class="help-block">Lo que puede tardar como mucho. Si sigue en proceso pasado ese tiempo, se da por colgada: pasa a error y avisa al responsable de las tareas.</p>
                    </div>
                    <div class="form-group">
                        <label for="estado">Estado:</label>
                        <select class="form-control" name="estado" id="estado">
                            <?php if (!empty($tarea['id']) && $estadoActual !== MTareasCron::ESTADO_ACTIVO && $estadoActual !== MTareasCron::ESTADO_BAJA) { ?>
                                <!-- Un estado que no es Activa ni Baja se conserva si no se elige otro -->
                                <option value="" selected>Sin cambiar (<?php echo escapar($textoEstado); ?>)</option>
                            <?php } ?>
                            <option value="<?php echo MTareasCron::ESTADO_ACTIVO; ?>" <?php echo $estadoActual === MTareasCron::ESTADO_ACTIVO ? 'selected' : ''; ?>>Activa</option>
                            <option value="<?php echo MTareasCron::ESTADO_BAJA; ?>" <?php echo $estadoActual === MTareasCron::ESTADO_BAJA ? 'selected' : ''; ?>>Baja</option>
                        </select>
                        <p class="help-block">Activa: corre cuando le toca. Baja: no corre. En proceso, Error y Fichero no encontrado los pone el programa.</p>
                    </div>
                </div>
                <div class="col-md-5 form-group" id="tipoDeTarea">
                    <h4>Tipo de tarea y su configuración</h4>
                    <?php echo htmlTareaDeLaFicha($disponibles, (string) $tarea['nombre_clase'], $valoresGuardados, $usuarios); ?>
                </div>
                <?php if ($activadaPor !== '') { ?>
                    <div class="col-md-12">
                        Activada por <strong><?php echo escapar($activadaPor); ?></strong>
                        el <?php echo escapar(date_format(date_create($tarea['fecha_activacion']), 'd-m-Y H:i')); ?>
                    </div>
                <?php } ?>
            </form>
        <?php } ?>
    </div>
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/../funciones.js'); ?>"></script>
</body>

</html>
