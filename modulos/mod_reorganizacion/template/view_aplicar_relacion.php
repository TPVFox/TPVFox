<?php
// @ Objetivo
// El HTML de la pantalla de aplicar una relación, en dos zonas. Arriba, los datos: el proveedor, la relación y
// el mes; un panel cerrado con las demás opciones —un lote, la versión, un albarán por entrada y dónde se
// prepara—; el proveedor de traspaso, que solo se ve con un periodo de diciembre o de enero; el reparto entre
// las recetas y las que se pueden añadir; y un panel cerrado por receta con sus datos de la operación, su
// ajuste y sus precios. El de la elegida está aquí; los demás los pinta aplicarRelacion.js. Abajo, el
// resultado, que no se edita: los avisos, una tabla con lo que salió, lo que hizo falta y lo que queda de cada
// pieza, y el botón de preparar.
// @ Parametros (de AplicarRelacion.php)
//      $avisos, $especiales, $relacionesAplicables, $proveedores, $puedePreparar y $puedeConfigurar.
?>
<div class="container">
    <div class="row">
        <div class="col-md-12 text-center">
            <h2>Aplicar relación</h2>
        </div>
        <div class="col-md-12">
            <p>Elige el despiece y el mes, y calcula: se ve lo que sale, lo que hizo falta y lo que queda. El albarán se revisa y se guarda en compras.</p>

            <div id="avisosPantallaAplicacion">
                <?php foreach ($avisos as $aviso) { ?>
                    <div class="alert alert-<?php echo htmlspecialchars($aviso['tipo'], ENT_QUOTES); ?>"><?php echo htmlspecialchars($aviso['mensaje'], ENT_QUOTES); ?></div>
                <?php } ?>
            </div>

            <div id="zonaDatosAplicacion">
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="idProveedorAplicacion">Proveedor especial</label>
                        <select id="idProveedorAplicacion" class="form-control" onchange="cambiarDatoAplicacion('el proveedor')">
                            <option value="">Elige un proveedor</option>
                            <?php foreach ($especiales as $proveedor) { ?>
                                <option value="<?php echo (int) $proveedor['idProveedor']; ?>"<?php if (count($especiales) === 1) { echo ' selected'; } ?>><?php echo htmlspecialchars($proveedor['nombrecomercial'], ENT_QUOTES); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="numRelacionAplicacion">Relación</label>
                        <select id="numRelacionAplicacion" class="form-control" onchange="cambiarRelacionAplicacion()">
                            <option value="">Elige una relación</option>
                            <?php foreach ($relacionesAplicables as $relacion) {
                                $nombre = $relacion['entrada'];
                                if ($relacion['nombre'] !== null && $relacion['nombre'] !== '') {
                                    $nombre = $relacion['nombre'];
                                } ?>
                                <option value="<?php echo (int) $relacion['numRelacion']; ?>"><?php echo htmlspecialchars($nombre . ' (' . $relacion['tipo'] . ')', ENT_QUOTES); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="periodoAplicacion">Mes o día</label>
                        <select id="periodoAplicacion" class="form-control" onchange="cambiarPeriodoAplicacion()" disabled>
                            <option value="">Elige primero el despiece</option>
                        </select>
                    </div>
                </div>

                <div id="panelOpcionesAplicacion" class="panel panel-default">
                    <div class="panel-heading">
                        <h2 class="panel-title"><a data-toggle="collapse" href="#opcionesAplicacion">Más opciones</a> <span class="opcionesCambiadas" style="display: none;">(cambiadas)</span></h2>
                    </div>
                    <div id="opcionesAplicacion" class="panel-collapse collapse">
                        <div class="panel-body">
                            <div class="row">
                                <div class="col-md-2 form-group">
                                    <label for="tipoPeriodoAplicacion">Periodo</label>
                                    <select id="tipoPeriodoAplicacion" class="form-control" onchange="cambiarTipoPeriodoAplicacion()">
                                        <option value="mes">Un mes</option>
                                        <option value="lote">Un lote (un día)</option>
                                    </select>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label for="versionAplicacion">Versión del despiece</label>
                                    <select id="versionAplicacion" class="form-control" onchange="cambiarDatoAplicacion('la versión')">
                                        <option value="periodo">La que regía en el periodo</option>
                                        <option value="vigente">La vigente hoy</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <p class="help-block" style="margin-top: 25px;">Con la primera se usan las proporciones del despiece en la fecha del albarán. Elige la vigente para aplicar un despiece nuevo a datos anteriores a su alta.</p>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12 form-group">
                                    <label>
                                        <input type="checkbox" id="porEntradasAplicacion" onchange="cambiarDatoAplicacion('un albarán por cada albarán de entrada')">
                                        Un albarán por cada albarán de entrada
                                    </label>
                                    <p class="help-block">Solo al aplicar un mes: lo que se aplica se reparte entre los albaranes de entrada del producto del mes, según lo que queda por despiezar de cada uno, y se prepara un albarán por entrada, con su fecha. Una entrada ya aplicada así no se reparte de nuevo.</p>
                                </div>
                                <div id="entradasAplicacion" class="col-md-12"></div>
                                <div id="zonaDestinoAplicacion" class="form-group col-md-12"></div>
                                <?php if ($puedeConfigurar) { ?>
                                    <div class="col-md-12">
                                        <button id="btnConfigurarAplicacion" type="button" class="btn btn-default btn-sm pull-right" onclick="abrirConfiguracionAplicacion()">
                                            <span class="glyphicon glyphicon-cog"></span> Configuración
                                        </button>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div id="bloqueTraspasoAplicacion" class="col-md-12 form-group" style="display: none;">
                        <label for="idProveedorTraspasoAplicacion">Proveedor del cierre y la apertura del ejercicio</label>
                        <select id="idProveedorTraspasoAplicacion" class="form-control" onchange="cambiarDatoAplicacion('el proveedor de traspaso')">
                            <option value="">Ninguno</option>
                            <?php foreach ($proveedores as $proveedor) { ?>
                                <option value="<?php echo (int) $proveedor['idProveedor']; ?>"><?php echo htmlspecialchars($proveedor['nombrecomercial'], ENT_QUOTES); ?></option>
                            <?php } ?>
                        </select>
                        <p class="help-block">El periodo incluye el 31 de diciembre o el 1 de enero. Si el cierre o la apertura del ejercicio se hicieron con un proveedor, elígelo: sus albaranes de esos días no cuentan como movimientos del producto. Si no, déjalo en «Ninguno».</p>
                    </div>
                </div>

                <div id="arbolAplicacion"></div>
                <div id="hermanasAplicacion"></div>
                <div id="escandalloPrincipalAplicacion">
                    <p id="avisoDelAjusteAplicacion" class="text-danger"></p>
                    <div id="panelAjustesAplicacion" class="panel panel-default" style="display: none;">
                        <div class="panel-heading">
                            <h2 class="panel-title"><a data-toggle="collapse" href="#ajustesAdicionalesAplicacion">Ajustes adicionales</a> <span id="tituloEscandalloAplicacion"></span> <span class="ajustesCambiados" style="display: none;">(cambiados)</span></h2>
                        </div>
                        <div id="ajustesAdicionalesAplicacion" class="panel-collapse collapse">
                            <div class="panel-body">
                                <div id="datosAplicacion"></div>
                                <div id="ajusteAplicacion" class="form-group" style="display: none;">
                                    <h5>Reparto del coste</h5>
                                    <div style="max-width: 500px;">
                                        <div class="puntosDelAjuste row">
                                            <div class="col-xs-4">Por valor de mercado</div>
                                            <div class="col-xs-4 text-center">Precio y escasez</div>
                                            <div class="col-xs-4 text-right">Por kilos</div>
                                        </div>
                                        <input type="range" id="ajustePesoAplicacion" min="0" max="2" step="0.05" value="1" list="marcasAjusteAplicacion" oninput="cambiarAjusteAplicacion()">
                                    </div>
                                    <datalist id="marcasAjusteAplicacion">
                                        <option value="0"></option>
                                        <option value="1"></option>
                                        <option value="2"></option>
                                    </datalist>
                                    <p class="help-block">
                                        <strong id="ajustePesoTexto" class="textoDelAjuste">Precio y escasez</strong>.
                                        En el centro, lo normal: cada pieza según su precio, y algo más la que sale en poca cantidad. Por valor de mercado, solo según su precio; por kilos, todas al mismo coste. Cámbialo y pulsa «Calcular».
                                    </p>
                                </div>
                                <table id="escandalloAplicacion" class="table table-bordered table-hover" style="display: none;">
                                    <thead>
                                        <tr>
                                            <th>Pieza</th>
                                            <th>Cantidad</th>
                                            <th>Unidad</th>
                                            <th>Precio de mercado</th>
                                            <th>De dónde sale el precio</th>
                                            <th>Coste por unidad</th>
                                            <th>Coste</th>
                                            <th>Margen por unidad</th>
                                            <th>PVP sin IVA</th>
                                            <th>Precio del</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                <div id="escandallosDeLasRecetas"></div>

                <div class="form-group">
                    <button id="btnCalcularAplicacion" type="button" class="btn btn-default" onclick="calcularAplicacion()">
                        <span class="glyphicon glyphicon-refresh"></span> Calcular
                    </button>
                </div>
            </div>

            <div id="zonaResultadoAplicacion">
                <div id="avisosAplicacion"></div>
                <table id="tablaResultadoAplicacion" class="table table-bordered table-hover" style="display: none;">
                    <thead>
                        <tr>
                            <th>Pieza</th>
                            <th>Salió</th>
                            <th>Hizo falta</th>
                            <th>Queda</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
                <div id="panelEntradasAplicacion" class="panel panel-default" style="display: none;">
                    <div class="panel-heading">
                        <h2 class="panel-title"><a data-toggle="collapse" href="#entradasDelDespieceAplicacion">Por albarán de entrada</a></h2>
                    </div>
                    <div id="entradasDelDespieceAplicacion" class="panel-collapse collapse">
                        <table class="table table-bordered table-hover">
                            <thead>
                                <tr>
                                    <th>Entrada</th>
                                    <th>Fecha</th>
                                    <th>Trajo</th>
                                    <th>Vendido entero</th>
                                    <th>Le toca</th>
                                    <th>Despiezado</th>
                                    <th>Diferencia</th>
                                    <th>Su despiece</th>
                                    <th>Estado</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                            <tfoot></tfoot>
                        </table>
                    </div>
                </div>
                <?php if ($puedePreparar) { ?>
                    <button id="btnPrepararAplicacion" type="button" class="btn btn-primary" onclick="prepararAlbaranAplicacion()" disabled>
                        <span class="glyphicon glyphicon-save"></span> <span class="texto">Preparar albarán</span>
                    </button>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
