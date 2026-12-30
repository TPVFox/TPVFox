// Listado de los que no tienen movimientos en el año: marca y desmarca en la sesión, y aplica.
// El servidor decide qué se hace a cada uno y compone los avisos.

var marcasSinGuardar = 0; // Las enviadas que no han respondido, o que no se guardaron: con alguna no se aplica

function marcarSinMovimientos(casilla) {
  // @ Objetivo: marcar o desmarcar uno.
  guardarMarcasSinMovimientos([$(casilla).val()], $(casilla).prop("checked"));
}

function seleccionarTodo() {
  // @ Objetivo: marcar o desmarcar los de esta página.
  var marcar = $("#checkUsuTodos").prop("checked");
  var ids = [];
  $(".rowUsuario input").each(function () {
    $(this).prop("checked", marcar);
    ids.push($(this).val());
  });
  guardarMarcasSinMovimientos(ids, marcar);
}

function guardarMarcasSinMovimientos(ids, marcar) {
  // @ Objetivo:
  // Guardar en la sesión que unos quedan marcados o desmarcados. Hasta que responda no se puede aplicar.
  // @ Parametros:
  // ids -> (array) Sus números.
  // marcar -> (bool) Marcar o desmarcar.
  var parametros = {
    pulsado: "marcarSinMovimientos",
    busqueda: $("#busqueda").val(),
    ids: JSON.stringify(ids),
    marcar: marcar ? 1 : 0,
  };
  marcasSinGuardar++;
  $("#botonAplicarSinMovimientos").prop("disabled", true);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        $("#avisosSinMovimientos").html(resultado.error);
      } else {
        marcasSinGuardar--;
        $(".textoCantidad").html(resultado.Nitems);
        $("#botonAplicarSinMovimientos").prop("disabled", marcasSinGuardar > 0);
      }
    },
    error: function () {
      $("#avisoSinRespuesta").show();
    },
  });
}

function aplicarSinMovimientos() {
  // @ Objetivo:
  // Aplicar lo marcado de esta búsqueda y enseñar el resultado. La lista se quita: ya no vale.
  var parametros = {
    pulsado: "aplicarSinMovimientos",
    busqueda: $("#busqueda").val(),
  };
  $("#botonAplicarSinMovimientos").prop("disabled", true);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        $("#avisosSinMovimientos").html(resultado.error);
      } else {
        $("#avisosSinMovimientos").html(resultado.html);
        $("#listaSinMovimientos").hide();
      }
    },
    error: function () {
      $("#avisoSinRespuesta").show();
    },
  });
}
