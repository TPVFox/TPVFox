<?php


function modalImportarAlbaranes()
{
    $html = '<p>Seleccione el metodo para importar los albaranes de proveedor:</p>
            <div class="d-grid gap-2">
                <button class="btn btn-default" type="button" id="btnImportarXMLCambioAno" onclick="ampliarInformacionImportar(\'CambioAno\')">Cambio de Año</button>
                <button class="btn btn-default" type="button" id="btnImportarXMLProveedor" onclick="ampliarInformacionImportar(\'ImportarAlbaran\')">Importar Albaranes XML</button>
                <button class="btn btn-default" type="button" id="btnImportarCSVProveedor" onclick="ampliarInformacionImportar(\'ImportarCSV\')">Importar Albaranes CSV</button>
            </div>
            <hr>
            <div id="areaImportacionAlbaranes"></div>';
    return $html;
}

function modalCambioAno($avisoSinRespuesta = '')
{
    // @ Objetivo:
    // La ventana de importar el cierre del año anterior y los cambios de uno ya importado.
    // @ Parametros:
    // $avisoSinRespuesta -> (html) El aviso para cuando el servidor no responde.
    // @ Devolvemos:
    // (html) El contenido de la ventana.
    $html = '<p>Con este metodo importaras un albaran de cierre del año anterior al actual y se creara un albaran de apertura nuevo en este año.</p>

            <form id="formImportarAlbaranCierreAno" name="formImportarAlbaranCierreAno" enctype="multipart/form-data">
                <div class="mb-3">
                    <label for="inputAlbaranCierreAno" class="form-label">Albaran Cierre Año Anterior (XML)</label>
                    <input class="form-control" type="file" id="inputAlbaranCierreAno" name="inputAlbaranCierreAno" accept=".xml" required>
                </div>
                <button type="button" class="btn btn-primary" id="btnImportarAlbaranCierreAno" onclick="importarAlbaranCierreAno()">Importar Albaran Cierre Año Anterior</button>
            </form>
            <hr>
            <div id="areaAlbaranCierreSeleccionado"></div>
            <h4>Cambios de un cierre ya importado</h4>
            <p>Si el cierre se puso al día después de importarlo, elige aquí el fichero de los cambios.</p>
            <form id="formCambiosApertura" name="formCambiosApertura" enctype="multipart/form-data">
                <div class="mb-3">
                    <label for="inputCambiosApertura" class="form-label">Cambios del cierre (XML)</label>
                    <input class="form-control" type="file" id="inputCambiosApertura" name="inputCambiosApertura" accept=".xml">
                </div>
                <button type="button" class="btn btn-primary" id="btnVerCambiosApertura" onclick="verCambiosApertura()">Ver los cambios</button>
            </form>
            <hr>
            <div id="avisoCambiosApertura" style="display:none">' . $avisoSinRespuesta . '</div>
            <div id="areaCambiosApertura"></div>';
    return $html;
}
