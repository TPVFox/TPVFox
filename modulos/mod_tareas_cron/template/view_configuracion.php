<!DOCTYPE html>
<html>

<head>
    <?php include_once $URLCom . '/head.php'; ?>
</head>

<body>
    <?php include_once $URLCom . '/modulos/mod_menu/menu.php'; ?>

    <div class="container">
        <?php echo implode('', $avisos); ?>
        <div class="col-md-12 text-center">
            <h2>Configuración de las tareas</h2>
        </div>
        <form action="ConfiguracionTareas.php" method="POST" name="formConfiguracionTareas">
            <input type="hidden" name="accion" value="guardar" />
            <input type="hidden" name="testigo" value="<?php echo escapar($testigoConfiguracion); ?>" />
            <div class="col-md-12">
                <a class="text-right" href="./ListaTareasCron.php">Volver Atrás</a>
                <input type="submit" value="Guardar">
            </div>
            <div class="col-md-12">
                <div class="col-md-6 form-group">
                    <label>
                        <input type="checkbox" name="disparo_sesion" id="disparo_sesion" value="Si" <?php echo $configuracion['disparo_sesion'] === 'Si' ? 'checked' : ''; ?> />
                        Lanzar las tareas al iniciar sesión
                    </label>
                </div>
                <div class="col-md-6 form-group">
                    <label>
                        <input type="checkbox" name="disparo_direccion" id="disparo_direccion" value="Si" <?php echo $configuracion['disparo_direccion'] === 'Si' ? 'checked' : ''; ?> />
                        Lanzar las tareas desde una dirección con clave (cron externo)
                    </label>
                </div>
                <div class="col-md-6 form-group">
                    <label for="clave">Clave de la dirección:</label>
                    <input type="text" class="form-control" name="clave" id="clave" readonly value="<?php echo escapar($configuracion['clave']); ?>" />
                    <button type="button" name="nuevaClave" onclick="metodoClick('nueva-clave', this)"
                        data-clave="<?php echo escapar($claveNueva); ?>">Nueva clave</button>
                </div>
                <div class="col-md-6 form-group">
                    <label for="responsable">Responsable de las tareas:</label>
                    <select class="form-control" name="responsable" id="responsable">
                        <option value="0" <?php echo $configuracion['responsable'] === '0' ? 'selected' : ''; ?>>Sin asignar: la ven todos</option>
                        <?php foreach ($usuarios as $usuario) { ?>
                            <option value="<?php echo (int) $usuario['id']; ?>" <?php echo (string) $usuario['id'] === $configuracion['responsable'] ? 'selected' : ''; ?>><?php echo escapar($usuario['nombre']); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="col-md-6 form-group">
                    <label for="interprete">Intérprete de PHP de las tareas:</label>
                    <input type="text" class="form-control" name="interprete" id="interprete" value="<?php echo escapar($configuracion['interprete']); ?>" />
                    <small>Vacío, el de la instalación: <?php echo escapar($interpreteDefecto); ?></small>
                </div>
            </div>
        </form>
    </div>
    <script src="funciones.js?v=<?php echo filemtime(__DIR__ . '/../funciones.js'); ?>"></script>
</body>

</html>
