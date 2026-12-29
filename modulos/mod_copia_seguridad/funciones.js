// Funciones de las copias de seguridad.

function modalAplicarParches() {
  // @ Objetivo :
  // Abrir la ventana de confirmar. Al cerrarla se vuelve a leer cómo está la base.
  var idVentana = abrirModalConTitulo("Aplicar los parches", $("#plantillaModalParches").html());
  $("#" + idVentana).on("hidden.bs.modal", function () {
    location.reload();
  });
}

function aplicarParches() {
  // @ Objetivo :
  // Pedir que se apliquen los parches y poner en la ventana lo que responde el servidor.
  var parametros = {
    pulsado: "aplicarParches",
    copia: $("#copiaDeHoy").is(":checked") ? 1 : 0,
  };
  $("#btnAplicarParches").prop("disabled", true);
  $.ajax({
    data: parametros,
    url: "./tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      $("#resultadoAplicarParches").html(resultado.ok ? resultado.html : resultado.error);
      $("#btnAplicarParches").prop("disabled", false);
    },
    error: function (request, textStatus, error) {
      console.log(textStatus);
      $("#btnAplicarParches").prop("disabled", false);
    },
  });
}
