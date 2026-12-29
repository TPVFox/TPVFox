<?php
// No creo que debe ser así.. de momento lo dejamos..
//Cargamos los permisos;
$Permisos = $thisTpv->permisos->permisos;
// El aviso de incidencias: cuántas tiene sin resolver quien ha entrado, las suyas y las sin asignar, como enseña
// «Mis incidencias»
include_once $URLCom . '/modulos/mod_incidencias/clases/ClaseIncidencia.php';
// Solo a quien puede abrir el listado: si no, el aviso llevaría a una pantalla que no ve
$puedeVerIncidencias = $ClasePermisos->comprobarPermisos($Permisos, 'mod_incidencias', 'ListadoIncidencias.php')['permiso'] == 'Ok';
$avisoIncidencias = 0;
if ($puedeVerIncidencias && isset($BDTpv, $Usuario['id']) && (int) $Usuario['id'] > 0) {
    $CIncidenciasMenu = new ClaseIncidencia($BDTpv);
    $avisoIncidencias = $CIncidenciasMenu->cuantasSinResolverDe($Usuario['id']) + $CIncidenciasMenu->cuantasSinAsignar();
}
$htmlAvisoIncidencias = $avisoIncidencias > 0 ? ' <span class="badge">' . $avisoIncidencias . '</span>' : '';
include_once $URLCom . '/modulos/mod_menu/clases/ClaseMenu.php';
$Cmenu = new ClaseMenu;
$xml = $Cmenu->items;
?>
<header>
    <nav class="navbar navbar-default">
        <div class="container-fluid">
            <div class="navbar-header">
                <button type="button" class="navbar-toggle" data-toggle="collapse" data-target=".navbar-ex1-collapse">
                    <span class="sr-only">Desplegar navegación</span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                </button>
                <a class="navbar-brand" href="<?php echo $HostNombre; ?>"><img src="<?php echo $HostNombre; ?>/css/img/LogotipoTpvFox.png" alt="TPVFox"></a>
            </div>
            <div class="collapse navbar-collapse navbar-ex1-collapse">
                <ul class="nav navbar-nav navbar-left ">
                    <?php
                    foreach ($xml->item_nivel_1 as $nivel1) {
                        $items_nivel2 = count($nivel1); // Contamos si tiene hijos (nivel2)
                        $tipo = (isset($nivel1['vista'])) ? 'vista' : 'separador';
                        if ($tipo == 'vista') {
                            // Ahora tendría comprobar si tiene permiso.
                            $comprobar = $ClasePermisos->comprobarPermisos($Permisos, $nivel1['modulo'], $nivel1['vista']);
                            if ($comprobar['permiso'] == 'Ok') {
                                echo '<li><a href="' . $HostNombre . $comprobar['link'] . '">' . $nivel1['descripcion'] . '</a>';
                            }
                        } else {
                            // Si es modulo, debemos comprobar si tiene permisos,tb
                            // Si dentro están las incidencias, el aviso también en el título, que se ve con el menú cerrado
                            $conIncidencias = false;
                            foreach ($nivel1->item_nivel_2 as $nivel2) {
                                $conIncidencias = $conIncidencias || (string) $nivel2['modulo'] === 'mod_incidencias';
                            }
                            echo '<li class="dropdown">
                                <a class="dropdown-toggle" data-toggle="dropdown" href="#">' . $nivel1['descripcion'] . ($conIncidencias ? $htmlAvisoIncidencias : '') . '
                                <span class="caret"></span></a>
                                <ul class="dropdown-menu">';
                        }
                        if ($items_nivel2 > 0) {
                            // Entonces recorremos items de nivel 2
                            foreach ($nivel1->item_nivel_2 as $nivel2) {

                                // Ahora tendría comprobar si tiene permiso.
                                $comprobar = $ClasePermisos->comprobarPermisos($Permisos, $nivel2['modulo'], $nivel2['vista']);
                                //~ error_log($comprobar['permiso']);
                                if ($comprobar['permiso'] == 'Ok') {

                                    if ((string) $nivel2['modulo'] === 'mod_incidencias' && $avisoIncidencias > 0) {
                                        // Con incidencias sin resolver, lleva a las mías
                                        echo '<li><a href="' . $HostNombre . $comprobar['link'] . '?vista=mias">' . $nivel2['descripcion'] . $htmlAvisoIncidencias . '</a></li>';
                                    } else {
                                        echo '<li><a href="' . $HostNombre . $comprobar['link'] . '">' . $nivel2['descripcion'] . '</a></li>';
                                    }
                                }
                            }
                            echo '</ul>';
                        }
                        // Cierro li nivel 1
                        if ($comprobar['permiso'] == 'Ok') {
                            //Solo cierro li de nivel 1 , si se creo..
                            echo '</li>';
                        }
                    }
                    ?>
                </ul>

                <div class="nav navbar-nav navbar-right">
                    <?php
                    // La ficha solo la abre quien puede cambiar usuarios
                    if ($ClasePermisos->getAccion('permiso', array('modulo' => 'mod_usuario', 'vista' => 'usuario.php')) == 1) {
                    ?>
                    <a href="<?php echo $HostNombre; ?>/modulos/mod_usuario/usuario.php?id=<?php echo $Usuario['id'] ?>&inicio=1" style="color:black;"><span class="glyphicon glyphicon-user"></span><?php echo $Usuario['login']; ?></a>
                    <?php
                    } else {
                    ?>
                    <span class="glyphicon glyphicon-user"></span><?php echo $Usuario['login']; ?>
                    <?php
                    }
                    if ($_SESSION['estadoTpv'] == "Correcto") {
                        echo '<a href="' . $HostNombre . '/plugins/controlUser/modalUsuario.php?tipo=cerrar' . '">Cerrar</a>';
                    }
                    ?>
                </div>
                <div class="nav navbar-nav navbar-right" style="margin-right:50px">
                    <div id="tienda"><?php echo $Tienda['razonsocial']; ?></div>

                </div>
            </div>
        </div>
    </nav>
    <!-- Fin de menu -->
</header>
