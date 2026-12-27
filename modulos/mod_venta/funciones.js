function AgregarFilaAdjunto(datos, dedonde) {
  //@Objetivo:
  //Agregar html con el albaran seleccionado
  //@Parametros:
  //datos: datos del albaran adjunto
  //dedonde: de donde viene
  console.log("Estoy en agregar fila albaran");
  var parametros = {
    pulsado: "htmlAgregarFilaAdjunto",
    datos: datos,
    dedonde: dedonde,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "******** estoy en escribir html fila pedidos JS****************",
      );
    },
    success: function (response) {
      var resultado = $.parseJSON(response);
      var nuevafila = resultado["html"];
      $("#tablaAdjunto").prepend(nuevafila);
      $("#numAdjunto").focus();
      $("#numAdjunto").val("");
    },
  });
}

function AgregarFilaProductosAl(productosAl, dedonde = "") {
  // @ Objetivo:
  // Agregar la fila de productos al principio de la tabla
  console.log("Estoy en agregar fila productos para " + dedonde);
  if (productosAl.length > 1) {
    productosAl = productosAl.reverse();
  }
  var parametros = {
    pulsado: "htmlAgregarFilasProductos",
    productos: productosAl,
    dedonde: dedonde,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "******** estoy en escribir html fila productos JS****************",
      );
    },
    success: function (response) {
      console.log("Llegue devuelta respuesta de html fila Productos");
      var resultado = $.parseJSON(response);
      var nuevafila = resultado["html"];
      $("#tabla").prepend(nuevafila);
    },
  });
}

function abrirIncidenciasAdjuntas(id, modulo, dedonde) {
  var parametros = {
    pulsado: "abrirIncidenciasAdjuntas",
    id: id,
    modulo: modulo,
    dedonde: dedonde,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "*********  Entre en cancelar archivos temporales  ****************",
      );
    },
    success: function (response) {
      console.log("REspuesta de cancelar temporales");
      var resultado = $.parseJSON(response);
      console.log(resultado);
      if (resultado.error) {
        alert(resultado.consulta);
      } else {
        var titulo = "Listado de incidencias ";
        abrirModal(titulo, resultado.html);
      }
    },
  });
}

// Los cambios se graban de uno en uno (addTemporal): si se está grabando uno, desde dónde se pidió el que espera, los
// cambios de estado sin terminar y la espera de Guardar
var grabandoTemporal = false;
var temporalEnEspera = null;
var estadosSinTerminar = 0;
var esperaGuardar = null;

function addTemporal(dedonde) {
  //@Objetivo;
  //Añadir un registro temporal o modificarlo
  //De uno en uno, para que el último cambio sea el que queda: cada uno lleva todas las líneas, así que de los que
  //llegan mientras se graba otro basta con mandar uno al terminar.
  //@Parametros:
  //dedonde: de donde viene (factura, albaran, pedidos)
  console.log("FUNCION Añadir temporal JS-AJAX");
  if (grabandoTemporal) {
    temporalEnEspera = dedonde;
    return;
  }
  var parametros = {
    pulsado: "anhadirTemporal",
    idTemporal: cabecera.idTemporal,
    idUsuario: cabecera.idUsuario,
    idTienda: cabecera.idTienda,
    estado: cabecera.estado,
    idReal: cabecera.idReal,
    fecha: cabecera.fecha,
    productos: JSON.stringify(productos),
    idCliente: cabecera.idCliente,
    adjuntos: adjuntos,
    dedonde: dedonde,
  };
  grabandoTemporal = true;
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function (peticion) {
      console.log("******** estoy en añadir temporal JS****************");
      // Después de atender la respuesta, y también si falla
      peticion.always(function () { setTimeout(temporalGrabado, 0); });
    },
    success: function (response) {
      console.log("Llegue devuelta respuesta de añadir temporal" + dedonde);
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        alert("Error de SQL: " + resultado.consulta);
      } else {
        cabecera.idTemporal = resultado.id;
        if (resultado.existe == 0) {
          history.pushState(null, "", "?tActual=" + resultado.id);
        }
        resetearTotales();

        total = parseFloat(resultado["totales"]["total"]);
        $(".totalImporte").html(total.toFixed(2));
        $("#tabla-pie  > tbody ").html(resultado["htmlTabla"]);
        var estado = "Sin guardar";
        if (cabecera.idReal > 0) {
          var estado = "Sin guardar";
          modificarEstado(dedonde, estado, cabecera.idReal);
        }
        $("#Cancelar").show();
        $("#Guardar").show();
      }
    },
  });
}

function temporalGrabado() {
  // @ Objetivo: terminada la grabación de un cambio, grabar el que esperaba
  grabandoTemporal = false;
  if (temporalEnEspera !== null) {
    var dedonde = temporalEnEspera;
    temporalEnEspera = null;
    addTemporal(dedonde);
  }
}

function esperarTemporal(boton) {
  // @ Objetivo: que Guardar espere a que se graben el último cambio y el estado; mientras, vuelve a pulsarse solo
  // @ Parametros: boton, el de Guardar
  // @ Devolvemos: true si ya se puede guardar
  var listo = !grabandoTemporal && estadosSinTerminar === 0;
  if (!listo) {
    clearTimeout(esperaGuardar);
    esperaGuardar = setTimeout(function () { boton.click(); }, 100);
  }
  return listo;
}

function buscarAdjunto(dedonde, valor = "") {
  //@ Objetivos:
  //  Buscar los pedidos de un cliente que tenga el estado guardado
  //@ Parametros
  //  loque => indicamos que vamos buscar (albaran o pedido)
  //  valor => Un numero de adjunto a buscar.
  console.log("FUNCION buscar adjunto JS-AJAX");
  // Controlamos
  return new Promise((resolve, reject) => {
    var parametros = {
      pulsado: "buscarAdjunto",
      busqueda: valor,
      idCliente: cabecera.idCliente,
      dedonde: dedonde,
    };
    $.ajax({
      data: parametros,
      url: "tareas.php",
      type: "post",
      beforeSend: function () {
        console.log("******** estoy en buscar Adjunto JS****************");
      },
      success: function (response) {
        console.log("Llegue devuelta respuesta de buscar adjunto");
        var resultado = $.parseJSON(response);
        console.log(resultado);
        var encontrados = resultado.encontrados;
        var titulo = "Listado";
        if (resultado.error) {
          alert(
            "Error:" + resultado.error + "/n de sql: " + resultado.consulta,
          );
        } else {
          var tipo_documento_adjunto = ""; // indicamos si es pedido o albaran el adjunto.

          if (dedonde == "factura") {
            titulo = titulo + " Albaranes";
            tipo_documento_adjunto = "albaran";
          }

          if (dedonde == "albaran") {
            titulo = titulo + " Pedidos";
            tipo_documento_adjunto = "pedido";
          }

          if (resultado.Nitems == 1 && resultado.html == undefined) {
            // Comprobamos que el adjunto que trajo no este ya metido.
            var repetido = "NO";
            for (i = 0; i < adjuntos.length; i++) {
              var numeroAdjunto = adjuntos[i].NumAdjunto;
              var numeroNuevo = resultado["cabecera_adjunto"].NumAdjunto;
              if (numeroAdjunto == numeroNuevo) {
                repetido = "SI";
                break;
              }
            }

            if (repetido == "NO") {
              // -- Añadimos fila adjunto y cambiamos estado.  --//
              resultado["cabecera_adjunto"].nfila =
                parseInt(adjuntos.length) + 1;
              adjuntos.push(resultado["cabecera_adjunto"]);
              modificarEstado(
                tipo_documento_adjunto,
                "Procesado",
                resultado["cabecera_adjunto"].NumAdjunto,
              );
              AgregarFilaAdjunto(resultado["cabecera_adjunto"], dedonde);
              // -- Añadimos productos y lineas de productos de ese adjunto. --//
              productosAdd = resultado.productos;
              var numFila = productos.length + 1;
              for (i = 0; i < productosAdd.length; i++) {
                //en el array de arrays de productos metemos los productos de ese pedido
                resultado.productos[i]["nfila"] = numFila;
                resultado.productos[i]["importe"] =
                  resultado.productos[i]["nunidades"] *
                  resultado.productos[i]["pvpSiva"];
                productos.push(resultado.productos[i]);
                numFila++;
              }
              AgregarFilaProductosAl(resultado.productos, dedonde);
              addTemporal(dedonde);
              cerrarPopUp();
            } else {
              alert(
                "HUBO UN ERROR!! ,Este adjunto ya sido introducido en este " +
                  dedonde,
              );
            }
          } else {
            abrirModal(titulo, resultado.html);
          }
        }
        resolve(resultado);
      },
      error: function (err) {
        reject(err);
      },
    });
  });
}

function buscarClientes(dedonde, idcaja, valor = "") {
  // @ Objetivo:
  // 	Abrir modal con lista clientes, que permitar buscar en caja modal.
  // 	Ejecutamos Ajax para obtener el html que vamos mostrar.
  // @ parametros :
  //	valor -> Sería el valor caja del propio modal
  console.log("FUNCION buscarClientes JS-AJAX");
  var parametros = {
    pulsado: "buscarClientes",
    busqueda: valor,
    dedonde: dedonde,
    idcaja: idcaja,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("******** estoy en buscar clientes JS****************");
    },
    success: function (response) {
      console.log("Llegue devuelta respuesta de buscar clientes");
      var resultado = $.parseJSON(response);
      // Si el archivo de donde viene la consulta es  albaran con lo que devuelve la consulta
      //de buscarCliente se registra en los input y se bloquean posteriormente
      if (resultado.error) {
        alert("ERROR DE SQL: " + resultado.consulta);
      } else {
        if (resultado.Nitems == 1 && resultado.html == null) {
          cabecera.idCliente = resultado.id;
          $("#Cliente").val(resultado.nombre);
          $("#id_cliente").val(resultado.id);
          $("#Cliente").prop("disabled", true);
          $("#id_cliente").prop("disabled", true);
          $("#buscar").css("display", "none");
          mostrarFila();
          comprobarAdjuntosExis(dedonde);
          cerrarPopUp();
        } else {
          console.log(resultado.html);
          var titulo = "Listado clientes ";
          var HtmlClientes = resultado.html.html;
          abrirModal(titulo, HtmlClientes);
          focusAlLanzarModal("cajaBusquedacliente");
          if (resultado.html.encontrados > 0) {
            ponerFocus("N_0");
          }
        }
      }
    },
  });
}

function buscarProductos(id_input, campo, idcaja, busqueda, dedonde) {
  // @ Objetivo:
  //  Buscar productos donde el dato exista en el campo que se busca...
  // @ Parametros:
  // 		nombreinput = id caja de donde viene
  //		campo =  campo a buscar
  // 		busqueda = valor del input que corresponde.
  //
  // @ Respuesta:
  //  1.- Un producto unico.
  //  2.- Un listado de productos.
  //  3.- O nada un error.
  console.log("FUNCION buscarProductos JS- Para buscar con el campo");
  if (busqueda !== "" || idcaja === "Descripcion") {
    var parametros = {
      pulsado: "buscarProductos",
      cajaInput: id_input,
      valorCampo: busqueda,
      campo: campo,
      idcaja: idcaja,
      dedonde: dedonde,
      idCliente: cabecera.idCliente,
    };
    $.ajax({
      data: parametros,
      url: "tareas.php",
      type: "post",
      beforeSend: function () {
        console.log(
          "*********  Envio datos para Buscar Producto  ****************",
        );
      },
      success: function (response) {
        console.log("Repuesta de FUNCION -> buscarProducto");
        var resultado = $.parseJSON(response);
        if (resultado["Nitems"] === 1) {
          cerrarPopUp();
          var datos = new Object();
          datos.NumalbCli = 0;
          datos.Numpedcli = 0;
          datos.ccodbar = resultado["datos"][0]["codBarras"];
          datos.cdetalle = resultado["datos"][0]["articulo_name"];
          datos.cref = resultado["datos"][0]["crefTienda"];
          datos.estadoLinea = "Activo";
          datos.idArticulo = resultado["datos"][0]["idArticulo"];
          datos.idpedcli = 0;
          datos.iva = resultado["datos"][0]["iva"];
          datos.ncant = 1;
          datos.nfila = productos.length + 1;
          datos.nunidades = 1;
          var pvpCiva = parseFloat(resultado["datos"][0]["pvpCiva"]);
          if (resultado["datos"][0]["pvpCivaCLI"] != null) {
            // Precio Tarifa
            pvpCiva = parseFloat(resultado["datos"][0]["pvpCivaCLI"]);
          }
          datos.precioCiva = pvpCiva.toFixed(2);
          var pvpSiva = parseFloat(resultado["datos"][0]["pvpSiva"]);
          if (resultado["datos"][0]["pvpCivaCLI"] != null) {
            // Precio Tarifa
            pvpSiva = parseFloat(resultado["datos"][0]["pvpSivaCLI"]);
          }
          datos.pvpSiva = pvpSiva.toFixed(2);
          // El importe, con el precio de la línea: el de la tarifa del cliente, si la tiene
          var importe = pvpSiva * 1;
          datos.importe = importe.toFixed(2);
          productos.push(datos);
          AgregarFilaProductosAl(datos, dedonde);
          addTemporal(dedonde);
          // idcaja, es siempre idArticulo, pero realmente no sabemos cual es el campo real de busqueda inicial,
          // lo que hacemos es resetCampo de los cuatro (idArticulo, Referencia, Codbarras,Descripcion.
          resetCampo(idcaja);
          resetCampo("Referencia");
          resetCampo("Codbarras");
          resetCampo("Descripcion");
          ponerFocus(idcaja);
        } else {
          console.log(
            "=== Entro en Estado Listado de funcion buscarProducto =====",
          );

          var busqueda = resultado.listado;
          var HtmlProductos = busqueda.html;
          var titulo = "Listado productos encontrados ";
          abrirModal(titulo, HtmlProductos);
          focusAlLanzarModal("cajaBusqueda");
          if (resultado.listado["encontrados"] > 0) {
            // Quiere decir que hay resultados por eso apuntamos al primero
            // focus a primer producto.
            var d_focus = "N_0";
            ponerFocus(d_focus);
          }
        }
      },
    });
  } else {
    console.log("Saltamos a " + ObtenerCajaSiguiente(idcaja));
    ponerFocus(ObtenerCajaSiguiente(idcaja));
  }
}

function cambiarEstadoProductosAdjunto(dedonde, estado, numRegistro) {
  // @ Objetivo:
  // Cambiar el estado de los productos de un adjunto
  // @ Parametros:
  // dedonde -> Si estoy en albaranes o facturas
  // estado -> Que queremos poner a los productos de ese adjunto. (Activo o Eliminado)
  // numRegistro -> Numero de del adjunto.
  console.log("Entro en cambiarEstadoProductosAdjuntos:" + numRegistro);
  console.log("dedonde:" + dedonde);
  for (i = 0; i < productos.length; i++) {
    if (dedonde == "albaran") {
      var numAdjunto_Producto = productos[i].Numpedcli;
    } else {
      var numAdjunto_Producto = productos[i].NumalbCli;
    }
    if (numRegistro == numAdjunto_Producto) {
      productos[i].estadoLinea = estado;
      cambioEstadoFila(productos[i], dedonde);
    }
  }
}

var idsCambioEstado = []; // Los documentos marcados al pulsar «Cambiar estado»

function cambioEstadoSeleccionDocumentos(dedonde, ObjIds = []) {
  // @ Objetivo
  // Abrir un modal con un selected para seleccione que estado quiere poner y
  // cambie los documentos seleccionados de estado.
  idsCambioEstado = [];
  ObjIds.forEach(function (id) {
    // Ahora recorremos todos objecto para obtener el valor del id
    idsCambioEstado.push(id.value);
  });
  console.log(idsCambioEstado);
  var parametros = {
    pulsado: "modalCambioEstado",
    dedonde: dedonde,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        abrirModal("Cambiar estado", resultado.error);
      } else {
        abrirModal("Cambiar estado", resultado.html);
      }
    },
  });
}

// El estado elegido en la ventana de «Cambiar estado», para cuando se confirma la pregunta de los temporales
var estadoCambioElegido = "";

function cambiarEstadoDocumentos(dedonde, confirmado = 0) {
  // @ Objetivo
  // Cambiar el estado de los documentos marcados en el listado al elegido en la ventana.
  // Si alguno tiene un temporal abierto, se pregunta antes de cambiarlo.
  // El estado, del selector de la ventana; confirmada la pregunta de los temporales, el que se eligió antes
  var estado = $("select[id=Nuevo_estado_documentos]").val();
  if (confirmado == 1 && !estado) {
    estado = estadoCambioElegido;
  }
  if (!estado) {
    $("#avisoCambioEstado").removeAttr("hidden");
    return;
  }
  estadoCambioElegido = estado;
  var parametros = {
    pulsado: "cambiarEstadoDocumentos",
    dedonde: dedonde,
    ids: idsCambioEstado,
    estado: estado,
    confirmado: confirmado,
  };
  console.log(parametros);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.temporales) {
        // La pregunta, con su botón para cambiarlo igualmente, la monta tareas.php
        console.log("Documentos con temporal abierto: " + resultado.temporales.join(", "));
        abrirModal("Cambiar estado", resultado.pregunta);
      } else if (resultado.error) {
        abrirModal("Cambiar estado", resultado.error);
      } else {
        cerrarPopUp();
        location.reload(); // recargo pagina.
      }
    },
  });
}

function cambioEstadoFila(producto, dedonde = "") {
  // @Objetivo
  // Cambiamos el estado fila a eliminado (tachado) o no una fila.
  // @Parametros
  //    producto -> objeto del producto queremos cambiar ( YA viene cambiado el estado solo pintamos. )
  //    dedonde  -> indicando si es pedido, albaran o factura.
  console.log("Entro en cambiar Estado Fila");
  console.log(producto);
  line = "#Row" + producto.nfila;
  if (producto.estadoLinea === "Eliminado") {
    $(line).addClass("tachado");
    $(line + "> .eliminar").html(
      '<a onclick="retornarFila(' +
        producto.nfila +
        ", " +
        "'" +
        dedonde +
        "'" +
        ');"><span class="glyphicon glyphicon-export"></span></a>',
    );
    $("#N" + producto.nfila + "_Unidad").prop("disabled", true);
  } else {
    $(line).removeClass("tachado");
    $(line + "> .eliminar").html(
      '<a onclick="eliminarFila(' +
        producto.nfila +
        " , " +
        "'" +
        dedonde +
        "'" +
        ');"><span class="glyphicon glyphicon-trash"></span></a>',
    );
    $("#Unidad_Fila_" + producto.nfila).prop("disabled", false);
    $("#N" + producto.nfila + "_Unidad").prop("disabled", false);
    $("#N" + producto.nfila + "_Unidad").val(producto.nunidades);
  }
}

function campoPredeterminado(campo) {
  console.log(campo);
  // Pendiente controlar para hacer el salto por defecto.
  // Pendiente guardar esta configuracion , asi si pulsa f5 o refresca pagina no se borra.
}

function cancelarTemporal(idTemporal, dedonde) {
  var mensaje = confirm(
    "Estas  seguro que quieres eliminar el temporal " + idTemporal + "?",
  );
  if (mensaje) {
    if (idTemporal == "0") {
      alert("No puedes cancelar si está guardado");
    } else {
      var parametros = {
        pulsado: "cancelarTemporal",
        dedonde: dedonde,
        idTemporal: idTemporal,
      };
      $.ajax({
        data: parametros,
        url: "tareas.php",
        type: "post",
        beforeSend: function () {
          console.log(
            "*********  Entre en cancelar archivos temporales  ****************",
          );
        },
        success: function (response) {
          console.log("REspuesta de cancelar temporales");
          var resultado = $.parseJSON(response);
          console.log(resultado);
          if (resultado.mensaje) {
            alert(resultado.mensaje + ": " + resultado.dato);
          } else {
            switch (dedonde) {
              case "pedido":
                location.href = "pedidosListado.php";
                break;
              case "albaran":
                location.href = "albaranesListado.php";
                break;
              case "factura":
                location.href = "facturasListado.php";
                break;
            }
          }
        },
      });
    }
  }
}

function comprobarAdjuntosExis(dedonde) {
  //@Objetivo:
  //Buscar los albaranes de el cliente seleccionado
  //Si la respuesta es positiva muestra la tabla oculta
  console.log("FUNCION comprobar adjunto existentes  JS-AJAX");
  var parametros = {
    pulsado: "comprobarAlbaran",
    idCliente: cabecera.idCliente,
    dedonde: dedonde,
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log(
        "******** estoy en comprobar pedidos existentes JS****************",
      );
    },
    success: function (response) {
      console.log("Llegue devuelta respuesta de comprobar pedidos");
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        alert("Error de SQL: " + resultado.consulta);
      } else {
        if (resultado.NItems > 0) {
          $("#tablaAl").show();
        }
      }
    },
  });
}

function eliminarAdjunto(numRegistro, dedonde, nfila) {
  //@Objetivo:
  //Eliminar tanto un pedido o albaran adjunto en una factura o albaran , elimina por lo tanto los productos
  //de ese adjunto y le modifica el estado a guardado
  console.log("entre en eliminar Adjunto");
  var line;
  num = nfila - 1;
  line = "#lineaP" + nfila;
  adjuntos[num].estado = "Eliminado";
  $(line).addClass("tachado");
  $(line + "> .eliminar").html(
    '<a onclick="retornarAdjunto(' +
      numRegistro +
      ", " +
      "'" +
      dedonde +
      "'," +
      nfila +
      ');"><span class="glyphicon glyphicon-export"></span></a>',
  );
  // Ahora cambiamos estado poniendo 'Eliminando' de todos los productos de ese adjunto.
  cambiarEstadoProductosAdjunto(dedonde, "Eliminado", numRegistro);
  // Ahora cambiamos estado de adjunto a Guardado, ya que debería tener como facturado.
  if (dedonde == "albaran") {
    modificarEstado("pedido", "Guardado", adjuntos[num].NumAdjunto);
  }
  if (dedonde == "factura") {
    modificarEstado("albaran", "Guardado", adjuntos[num].NumAdjunto);
  }
  // Creamos temporal para quede guardado
  alert("Fijate que cambiado todas las lineas antes de continuar");
  addTemporal(dedonde);
}

function eliminarFila(num_item, dedonde = "") {
  //@Objetivo
  //Función para cambiar el estado del producto
  console.log("entre en eliminar Fila");
  var line;
  num = num_item - 1;
  line = "#Row" + productos[num].nfila;
  productos[num].estadoLinea = "Eliminado";
  $(line).addClass("tachado");
  $(line + "> .eliminar").html(
    '<a onclick="retornarFila(' +
      num_item +
      ", " +
      "'" +
      dedonde +
      "'" +
      ');"><span class="glyphicon glyphicon-export"></span></a>',
  );
  $("#N" + productos[num].nfila + "_Unidad").prop("disabled", true);
  addTemporal(dedonde);
}

function imprimir(id, dedonde, tienda) {
  //@Objetivo:
  //imprimir en pdf tanto una factura, albaran o pedido de una tienda determinada
  var parametros = {
    pulsado: "datosImprimir",
    dedonde: dedonde,
    id: id,
    tienda: tienda,
  };
  console.log(parametros);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("******** estoy en datos Imprimir JS****************");
    },
    success: function (response) {
      var resultado = $.parseJSON(response);
      window.open(resultado);
    },
  });
}

function metodoClick(pulsado, dedonde) {
  console.log("Inicimos switch de control pulsar");
  console.log("Adonde:" + dedonde);
  switch (pulsado) {
    case "editar":
      console.log("Entro en Ver pedido");
      // Cargamos variable de global.js que array objetos
      var checkID = leerChecked("Check");
      if (checkID.length > 1 || checkID.length === 0) {
        alert(
          "Que ver items tienes seleccionados? \n Solo puedes tener uno seleccionado",
        );
        return;
      } else {
        window.location.href = "./" + dedonde + ".php?id=" + checkID[0].value;
      }
      break;

    case "Ver":
    case "Modificar":
      // Abren el documento marcado como los iconos de su fila
      var checkID = leerChecked("Check");
      if (checkID.length > 1 || checkID.length === 0) {
        abrirModal("Elegir uno", "Que items tienes seleccionados? Solo puedes tener uno seleccionado");
        return;
      }
      var accion = "&accion=editar";
      if (pulsado == "Ver") {
        accion = "&estado=ver";
        if (dedonde == "factura") {
          accion = "&accion=ver";
        }
      }
      window.location.href =
        "./" + dedonde + ".php?id=" + checkID[0].value + accion;
      break;

    case "AgregarPedido":
      console.log("entro en agregar producto");
      window.location.href = "./pedido.php";

      break;

    case "AgregarAlbaran":
      console.log("entro en agregar producto");
      window.location.href = "./albaran.php";
      break;

    case "AgregarFactura":
      console.log("entro en agregar producto");
      window.location.href = "./factura.php";
      break;

    case "Repetir":
      // Un pedido nuevo como el marcado: se crea su temporal y se abre para revisarlo y guardarlo
      var checkID = leerChecked("Check");
      if (checkID.length > 1 || checkID.length === 0) {
        abrirModal("Elegir uno", "Que items tienes seleccionados? Solo puedes tener uno seleccionado");
        return;
      }
      repetirPedido(checkID[0].value);
      break;

    case "cambiarEstado":
      console.log("entro en agregar producto");
      var checkID = leerChecked("Check");
      if (checkID.length >= 1) {
        cambioEstadoSeleccionDocumentos(dedonde, checkID);
      } else {
        alert("Debes selecciona uno por lo menos.");
      }
      break;

    case "imprimirTicket":
      // El albarán por la impresora de tickets: solo de uno marcado
      var checkID = leerChecked("Check");
      if (checkID.length > 1 || checkID.length === 0) {
        abrirModal("Elegir uno", "Que items tienes seleccionados? Solo puedes tener uno seleccionado");
        return;
      }
      abrirImprimirTicket(checkID[0].value);
      break;
  }
}

function repetirPedido(idPedido) {
  //@Objetivo:
  //Crear un temporal con el cliente y los productos y las unidades del pedido, al precio vigente, y abrirlo.
  //Si hay productos de baja, se avisa: entran desactivados.
  var parametros = {
    pulsado: "repetirPedido",
    id: idPedido,
  };
  console.log("Repetimos el pedido " + idPedido);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        abrirModal("Repetir pedido", resultado.error);
      } else if (resultado.avisoBajas) {
        // Con productos de baja, el aviso y su botón para abrir el pedido
        abrirModal("Repetir pedido", resultado.avisoBajas);
      } else {
        window.location.href = "./pedido.php?tActual=" + resultado.id;
      }
    },
  });
}

function abrirImprimirTicket(idAlbaran) {
  //@Objetivo:
  //Abrir la ventana para elegir cómo se imprime el albarán por la impresora de tickets
  var parametros = {
    pulsado: "abrirImprimirTicket",
    id: idAlbaran,
  };
  console.log("Abrimos la ventana de imprimir ticket del albarán " + idAlbaran);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        abrirModal("Imprimir ticket", resultado.error);
      } else {
        abrirModal("Imprimir ticket", resultado.html);
      }
    },
  });
}

function imprimirTicketAlbaran(idAlbaran, modelo) {
  //@Objetivo:
  //Imprimir el albarán por la impresora de tickets
  //Parametros:
  //modelo: 'ticket', con precios y total, o 'entrega', solo productos y cantidades
  var parametros = {
    pulsado: "imprimirTicketAlbaran",
    id: idAlbaran,
    modelo: modelo,
  };
  console.log("Imprimimos el albarán " + idAlbaran + " como " + modelo);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      cerrarPopUp();
      if (resultado.error) {
        abrirModal("Imprimir ticket", resultado.error);
      }
    },
  });
}

function modificarEstado(dedonde, estado, idModificar) {
  //@Objetivo:
  //Modificar el estado de un documento dependiendo de donde venga
  //Paramtros:
  //Dedonde: de donde llamamos a la función
  //Estado: estado que vamos a asignarle al registro
  //IdModificar: id del registro que se va a modificar
  var parametros = {
    pulsado: "modificarEstadoDocumento",
    idModificar: idModificar,
    estado: estado,
    dedonde: dedonde,
  };
  console.log(parametros);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function (peticion) {
      console.log(
        "******** estoy en Modificar estado documento js****************",
      );
      estadosSinTerminar++;
      peticion.always(function () { estadosSinTerminar--; });
    },
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        alert("Error de SQL: " + resultado.consulta);
      }
    },
  });
}
function mostrarFila() {
  //@Objetivo;
  //Mostrar la fila de inputs para añadir nuevos productos
  console.log("mostrar fila");
  $("#Row0").removeAttr("style");
  ponerFocus(ObtenerFocusDefectoEntradaLinea());
}

function redondearImporte(importe) {
  // @ Objetivo: el importe a céntimos, para pintarlo, con el medio céntimo hacia arriba como en el servidor
  // @ Devolvemos: (string) con dos decimales
  return (Math.sign(importe) * Math.round((Math.abs(importe) * 100).toFixed(6)) / 100).toFixed(2);
}

function recalculoImporte(cantidad, num_item, dedonde = "") {
  // @ Objetivo:
  // Recalcular el importe de la fila, si la cantidad cambia.
  // @ Parametros:
  //	cantidad -> Valor ( numerico) de input unidades.
  //	num_item -> El numero que indica el producto que modificamos.
  console.log("Estoy en recalculoImporte");
  if (productos[num_item].ncant == 0 && cantidad != 0) {
    retornarFila(num_item + 1, dedonde);
  } else if (cantidad == 0) {
    eliminarFila(num_item + 1, dedonde);
  }
  productos[num_item].nunidades = cantidad;
  productos[num_item].ncant = cantidad;
  var importe = cantidad * productos[num_item].pvpSiva;
  var id = "#N" + productos[num_item].nfila + "_Importe";
  // Se graba sin redondear: lo redondea el servidor
  productos[num_item].importe = importe;
  $(id).html(redondearImporte(importe));
  addTemporal(dedonde);
}

function resetCampo(campo) {
  //@Objetivo: borrar los campos input
  console.log("Entro en resetCampo " + campo);
  document.getElementById(campo).value = "";
  return;
}

function resetearTotales() {
  // Funcion para resetear totales.
  $("#tipo4").html("");
  $("#tipo10").html("");
  $("#tipo21").html("");
  $("#base4").html("");
  $("#base10").html("");
  $("#base21").html("");
  $("#iva4").html("");
  $("#iva10").html("");
  $("#iva21").html("");
  $(".totalImporte").html("");
}

function retornarAdjunto(numRegistro, dedonde, nfila) {
  //@Objetivo:
  //retornar un adjunto eliminado , modifica el estado del adjunto a facturado y añade los productos de ese adjunto
  console.log("entre en retornar fila adjunto");
  var estado = "Guardado";
  // Recuerda que el nfila empieza 1 y num de array 0
  var num = nfila - 1;
  var line = "#lineaP" + adjuntos[num].nfila;
  adjuntos[num].estado = "Activo";
  $(line).removeClass("tachado");
  $(line + "> .eliminar").html(
    '<a onclick="eliminarAdjunto(' +
      numRegistro +
      " , " +
      "'" +
      dedonde +
      "', " +
      nfila +
      ');"><span class="glyphicon glyphicon-trash"></span></a>',
  );
  // Ahora cambiamos el estado de todos los productos del adjunto
  cambiarEstadoProductosAdjunto(dedonde, "Activo", numRegistro);
  if (dedonde == "albaran") {
    modificarEstado("pedido", "Procesado", adjuntos[num].NumAdjunto);
  }
  if (dedonde == "factura") {
    modificarEstado("albaran", "Procesado", adjuntos[num].NumAdjunto);
  }
  addTemporal(dedonde);
}

function retornarFila(num_item, valor = "") {
  // @Objetivo :
  // Es pasar un producto eliminado a activo.
  console.log("entre en retornar fila");
  var line;
  num = num_item - 1;
  line = "#Row" + productos[num].nfila;
  productos[num].estadoLinea = "Activo";
  $(line).removeClass("tachado");
  $(line + "> .eliminar").html(
    '<a onclick="eliminarFila(' +
      num_item +
      " , " +
      "'" +
      valor +
      "'" +
      ');"><span class="glyphicon glyphicon-trash"></span></a>',
  );
  if (productos[num].nunidades == 0) {
    productos[num].nunidades = 1;
  }
  $("#Unidad_Fila_" + productos[num].nfila).prop("disabled", false);
  $("#N" + productos[num].nfila + "_Unidad").prop("disabled", false);
  $("#N" + productos[num].nfila + "_Unidad").val(productos[num].nunidades);
  addTemporal(valor);
}

async function agregarAlbaranesSecuencial(albaranes) {
  for (let i = 0; i < albaranes.length; i++) {
    await buscarAdjunto("factura", albaranes[i]);
    // Opcional: esperar 0.5s entre cada uno
    await new Promise((res) => setTimeout(res, 500));
  }
}

function formularioEnvioEmail(id, dedonde) {
  //@Objetivo:
  //Abrir la ventana para enviar por correo al cliente su pedido, albarán o factura
  var parametros = {
    pulsado: "obtenerFormularioEmail",
    dedonde: dedonde,
    id: id,
  };
  console.log("Abrimos la ventana de enviar por correo el " + dedonde + " " + id);
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    success: function (response) {
      var resultado = $.parseJSON(response);
      if (resultado.error) {
        abrirModal("Enviar por email el " + dedonde, resultado.error);
      } else {
        abrirModal("Enviar por email el " + dedonde, resultado.html);
      }
    },
  });
}

function enviarCorreo() {
  //@Objetivo:
  //Enviar el formulario de la ventana y decir si se envió
  var datos = $("#FormEmail").serialize();
  cerrarPopUp();
  $.post("tareas.php", datos, function (res) {
    var resultado = $.parseJSON(res);
    var contenido = "";
    console.log(resultado);
    // El aviso de error llega montado de tareas.php; el resultado del envío, como texto
    if (resultado.error) {
      contenido = resultado.error;
    } else if (resultado.envio_destinatario === "OK" && resultado.subido_enviados == "OK") {
      contenido = "Fue enviado correctamente y subido como enviado a nuestro email";
    } else {
      contenido =
        "Hubo un error al enviarlo. Envío destino: " + resultado.envio_destinatario +
        ". Subida a nuestro email: " + resultado.subido_enviados;
    }
    abrirModal("Envio de email", contenido);
  });
}
