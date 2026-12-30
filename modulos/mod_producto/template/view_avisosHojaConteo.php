<?php
// @ Objetivo
// Los avisos, las preguntas y las ventanas de las hojas de conteo, compuestos aquí y guardados en <template>: el JavaScript
// los copia a la pantalla o a la ventana, y pone con .text() lo que cambia en cada caso (las clases de los <span>).
// La incluyen la lista de hojas, la hoja y la hoja con tarjetas, con $CHojas ya creada.
?>
<!-- Los avisos -->
<template id="avisoRespuestaNoValida"><?php echo $CHojas->montarAdvertencia('danger', 'Respuesta no válida del servidor.', 'OK'); ?></template>
<template id="avisoSinComunicacion"><?php echo $CHojas->montarAdvertencia('danger', 'No se pudo comunicar con el servidor.', 'OK'); ?></template>
<template id="avisoRespuestaNoValidaMovil"><?php echo $CHojas->montarAdvertencia('danger', 'Respuesta no válida del servidor. Lo ya guardado se conserva.', 'OK'); ?></template>
<template id="avisoSinComunicacionMovil"><?php echo $CHojas->montarAdvertencia('danger', 'No se pudo comunicar con el servidor. Lo ya guardado se conserva.', 'OK'); ?></template>
<template id="avisoConTexto"><?php echo $CHojas->montarAdvertencia('danger', '<span class="textoAviso"></span>', 'OK'); ?></template>
<template id="avisoMarcaAplicado"><?php echo $CHojas->montarAdvertencia('warning', 'Marca algún aplicado.', 'OK'); ?></template>
<template id="avisoUnaHoja"><?php echo $CHojas->montarAdvertencia('warning', 'Marca una sola hoja para verla o modificarla.', 'OK'); ?></template>
<template id="avisoMarcaHojas"><?php echo $CHojas->montarAdvertencia('warning', 'Marca las hojas que quieres anular.', 'OK'); ?></template>
<template id="avisoEscribeQuePaso"><?php echo $CHojas->montarAdvertencia('warning', 'Escribe qué pasó.', 'OK'); ?></template>
<template id="avisoCuantoHabia"><?php echo $CHojas->montarAdvertencia('warning', 'Escribe cuánto había: un número, cero o más.', 'OK'); ?></template>
<template id="avisoEscribeRazon"><?php echo $CHojas->montarAdvertencia('warning', 'Escribe la razón para deshacer la anulación.', 'OK'); ?></template>
<template id="avisoAnotaContado"><?php echo $CHojas->montarAdvertencia('warning', 'Anota lo contado. Si no queda nada, pulsa «No queda».', 'OK'); ?></template>
<template id="avisoProductoBaja"><?php echo $CHojas->montarAdvertencia('warning', 'Este producto no se puede añadir: está de baja.', 'OK'); ?></template>
<template id="avisoNoQuedanMovil"><?php echo $CHojas->montarAdvertencia('success', 'No quedan productos por contar. Termina la hoja desde el ordenador.', 'OK'); ?></template>

<!-- Las preguntas: «Volver» cierra la ventana sin hacer nada -->
<template id="preguntaAplicarProducto">
    <p>¿Aplicar al stock la diferencia de este producto (<span class="origenPregunta"></span>)?</p>
    <button type="button" class="btn btn-primary" onclick="aplicarConteoHojaConfirmado()">Aplicar</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaAplicarHoja">
    <p>¿Aplicar al stock las diferencias de toda la hoja (<span class="origenPregunta"></span>)?</p>
    <button type="button" class="btn btn-primary" onclick="aplicarHojaConteoConfirmado()">Aplicar</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaCorregirApertura">
    <p class="productosApertura"></p>
    <button type="button" class="btn btn-primary" onclick="corregirAperturaConfirmado()">Corregir</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaAnularHoja">
    <p>¿Anular esta hoja de conteo? Sus conteos dejan de salir en el mayor.</p>
    <button type="button" class="btn btn-warning" onclick="anularHojaConteoConfirmada()">Anular</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaAnularMarcadas">
    <p>¿Anular las <span class="numeroPregunta"></span> hojas marcadas? Sus conteos dejan de salir en el mayor.</p>
    <button type="button" class="btn btn-warning" onclick="anularHojasConteoMarcadasConfirmada()">Anular</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaIniciarConteo">
    <p>Después no se pueden añadir ni quitar productos. ¿Iniciar el conteo?</p>
    <button type="button" class="btn btn-primary" onclick="iniciarConteoHojaConteoConfirmado()">Iniciar el conteo</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaImprimirEnCreacion">
    <p>Solo imprime si vas a contar ahora: después no se pueden añadir ni quitar productos.</p>
    <button type="button" class="btn btn-primary" onclick="imprimirHojaConteoConfirmado()">Imprimir y contar</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaTerminarHoja">
    <p>¿Terminar el conteo? Después no se puede cambiar.</p>
    <button type="button" class="btn btn-success" onclick="darPorTerminadaHojaConteoConfirmada()">Terminar el conteo</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaDeshacerAnulacion">
    <div class="form-group">
        <label for="razonDeshacer">¿Por qué se deshace la anulación?</label>
        <textarea class="form-control" id="razonDeshacer" rows="2"></textarea>
    </div>
    <div id="avisoVentanaHojaConteo"></div>
    <button type="button" class="btn btn-warning" onclick="deshacerAnulacionHojaConteoConfirmada()">Deshacer la anulación</button>
    <button type="button" class="btn btn-default" onclick="cerrarPopUp()">Volver</button>
</template>
<template id="preguntaYaConstaba">
    <p>Ese producto ya lo contó <span class="quienYaConstaba"></span> el <span class="cuandoYaConstaba"></span>: <span class="cantidadYaConstaba"></span>.</p>
    <p>¿Guardas el tuyo y conservas el anterior?</p>
    <button type="button" class="btn btn-primary btn-lg btn-block" onclick="cerrarPopUp(); guardarConteoMovil(true)">Guardar el mío</button>
    <button type="button" class="btn btn-default btn-lg btn-block" onclick="cerrarPopUp()">Volver</button>
</template>

<!-- Lo que dice el servidor al terminar una orden, y volver a la hoja con lo nuevo -->
<template id="resultadoHojaConteo">
    <div class="avisoResultado"></div>
    <button type="button" class="btn btn-primary" onclick="location.reload()">Ver la hoja</button>
</template>

<!-- Las ventanas con formulario -->
<template id="avisoDiferenciaCambiada">
    <p class="diferenciaCambiada"></p>
    <button type="button" class="btn btn-primary" onclick="location.reload()">Ver la lista al día</button>
</template>
<template id="formEditarAplicado">
    <p>Contado: <span class="contadoEditar"></span>, el <span class="horaEditar"></span>.</p>
    <div class="form-group">
        <label for="cantidadEditar">¿Cuánto había entonces?</label>
        <input type="text" class="form-control" id="cantidadEditar" value="">
    </div>
    <div id="avisoVentanaHojaConteo"></div>
    <button type="button" class="btn btn-primary" onclick="confirmarEditarAplicado()">Guardar</button>
</template>
<template id="formAnularAplicado">
    <p>El stock queda como si no se hubiera aplicado este conteo.</p>
    <div class="form-group">
        <label for="textoAnular">¿Qué pasó?</label>
        <input type="text" class="form-control" id="textoAnular" oninput="$('#botonAnularAplicado').prop('disabled', this.value.trim() === '')">
    </div>
    <div id="avisoVentanaHojaConteo"></div>
    <button type="button" class="btn btn-warning" id="botonAnularAplicado" disabled onclick="confirmarAnularAplicado()">Eliminar</button>
</template>
<template id="formReconteoDiferencias">
    <p>Diferencias de los últimos <input type="number" id="diasReconteo" class="form-control numeroEnLinea" min="1" max="90" value=""> días,
        hasta <input type="number" id="productosReconteo" class="form-control numeroEnLinea" min="1" max="200" value=""> productos.</p>
    <p>Entran primero los menos contados. Lo contado hoy no entra: para recontarlo, marca su hoja.</p>
    <button type="button" class="btn btn-primary" onclick="enviarReconteoHojasConteo()">Crear la hoja de reconteo</button>
</template>
<template id="formReconteoHojas">
    <p>Recontar las hojas marcadas:</p>
    <div class="radio"><label><input type="radio" name="modoReconteo" value="diferencias" checked> Solo las diferencias de las hojas marcadas</label></div>
    <div class="radio"><label><input type="radio" name="modoReconteo" value="completo"> Las hojas enteras</label></div>
    <p>Se crea una hoja de conteo nueva con esos productos.</p>
    <button type="button" class="btn btn-primary" onclick="enviarReconteoHojasConteo()">Crear la hoja de reconteo</button>
</template>

<!-- La tarjeta del móvil y la espera de sus imágenes -->
<template id="tarjetaConteoMovil">
    <div id="imagenMovilCaja" class="imagenMovilCaja"><img id="imagenMovil" class="imagenMovil" alt=""></div>
    <h3 id="nombreMovil"></h3>
    <p id="eanMovil" class="text-muted"></p>
    <input type="number" inputmode="decimal" min="0" step="any" id="cantidadMovil" class="form-control input-lg" placeholder="Cantidad contada">
    <button type="button" class="btn btn-default btn-lg btn-block" onclick="noQuedaConteoMovil()">No queda</button>
    <button type="button" class="btn btn-primary btn-lg btn-block" onclick="guardarConteoMovil(false)">Guardar y siguiente</button>
    <button type="button" class="btn btn-link" onclick="saltarConteoMovil()">Saltar</button>
    <button type="button" class="btn btn-link" onclick="volverConteoMovil()">Volver</button>
</template>
<template id="esperaConteoMovil"><?php echo $CHojas->montarAdvertencia('info', '<p>Preparando las imágenes…</p><p id="avanceCargaMovil"></p>'
    . '<button type="button" class="btn btn-default btn-lg btn-block" onclick="empezarSinEsperarConteoMovil()">Empezar sin esperar</button>', 'OK'); ?></template>
