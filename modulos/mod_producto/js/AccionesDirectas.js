/* Motivo:
 *  El fichero funciones.js se estaba haciendo eterno, por ello creo este fichero aparte.
 *
 * Objetivo:
 *  - La function de controladorAcciones suele ser muy grande.
 *  - Poner las funciones que son AccionesDirectas
 *  Las acciones que venimos de controlador eventos (teclados.js) sin ir al controladorAcciones
 *
 * Nota:
 *  Lo ideal seria que estuvieran clasificados los js por funciones que para cada vista, aunque ahora tal
 *  como esta organizado funciones.js , no puedo hacerlo.
 * */

function borrar() {
  document.getElementById("id_producto").value = "";
}

function visibleButton() {
  if (
    document.getElementById("fecha_inicial").value != fechaInicio ||
    document.getElementById("fecha_final").value != fechaFin
  ) {
    document.getElementById("buscar").style.display = "block";
    if (
      document.getElementById("fecha_inicial").value >
      document.getElementById("fecha_final").value
    ) {
      document.getElementById("buscar").setAttribute("disabled", "true");
    } else {
      document.getElementById("buscar").removeAttribute("disabled");
    }
  } else {
    document.getElementById("buscar").style.display = "none";
  }
}

function AccionExisteIdProductoDetalleMayor(tecla) {
  if (document.getElementById("id_producto").value.length <= 0) {
    document.getElementById("id_producto").value = id;
  } else {
    let parametro = {
      pulsado: "idExiste",
      id: document.getElementById("id_producto").value,
    };
    $.ajax({
      data: parametro,
      url: "tareas.php",
      type: "post",
      beforeSend: function () {
        console.log(
          "*********  Envio datos para Buscar Producto  ****************"
        );
      },
      success: function (response) {
        let resultado = $.parseJSON(response);

        if (resultado) {
          if (tecla["tecla"] == "13") {
            rehacerMayor();
          }
        } else {
          console.log("Entra al fallo");
          let div = document.getElementById("error");
          div.setAttribute("class", "alert alert-danger");
          if (document.getElementById("id_producto").value == id) {
            div.innerHTML =
              "No se encontró un producto con este id: " + reserva;
            document.getElementById("id_producto").value = id;
          } else {
            div.innerHTML =
              "No se encontró un producto con este id: " +
              document.getElementById("id_producto").value;
            reserva = document.getElementById("id_producto").value;
            document.getElementById("id_producto").value = id;
          }
        }
      },
    });
  }
}
function clikMayor(tecla) {
  tecla["tecla"] = "13";
  AccionExisteIdProductoDetalleMayor(tecla);
}
function rehacerMayor() {
  let rutaAbsoluta = String(window.location);

  let rutaSinId = rutaAbsoluta.split("idArticulo=");
  let idnuevo = document.getElementById("id_producto").value;
  let fechaInicialN = document.getElementById("fecha_inicial").value;
  let fechaFinalN = document.getElementById("fecha_final").value;

  if (id != idnuevo) {
    id = idnuevo;
  }
  if (fechaInicio != fechaInicialN) {
    fechaInicio = fechaInicialN;
  }
  if (fechaFin != fechaInicialN) {
    fechaFin = fechaFinalN;
  }

  // La casilla «Ver conteos», desmarcada, se conserva al buscar.
  let casillaConteos = document.getElementById("verConteos");
  let sinConteos = casillaConteos && !casillaConteos.checked ? "&verConteos=0" : "";

  location.replace(
    rutaSinId[0] +
      "idArticulo=" +
      id +
      "&fecha_inicial=" +
      fechaInicio +
      "&fecha_final=" +
      fechaFin +
      sinConteos
  );
}

function controladorAcciones(caja, accion, tecla) {
  switch (accion) {
    case "revisar_contenido":
      validarEntradaNombre(caja);
      break;

    case "controlReferencia":
      comprobarReferencia();
      break;

    case "salto":
      console.log("Estoy en buscar controladorAcciones-> salto + caja:");
      console.log(caja);
      break;

    case "salto_recalcular":
      var re = comprobarNumero(caja.darValor());
      if (re === true) {
        recalcularPrecioSegunCosteBeneficio(caja);
      }
      break;

    case "recalcularPvp":
      var re = comprobarNumero(caja.darValor());
      if (re === true) {
        recalcularPvp(caja.id_input);
      }
      break;

    case "controlCosteProv":
      caja.id_input = caja.name_cja;
      console.log(caja.darValor());
      var re = comprobarNumero(caja.darValor());
      console.log(re);
      if (re === false) {
        alert("Error en el coste, fijate bien");
      } else {
        // Volvemos a ponerla solo lectura.
        bloquearCajaProveedor(caja);
      }
      break;

    case "controlCodBarras":
      caja.id_input = caja.name_cja;
      var codb = caja.darValor();
      if (codb.length > 0) {
        // No ejecuto si no hay codigo introducido.
        controlCodBarras(caja);
      }
      break;

    case "buscarProveedor":
      // Solo venimos a esta accion cuando pulsamos intro cajaBusquedaproveedor
      // entonce enviamos dedonde=popup, el buscar=Valor cja... que puede ser vacio..
      // Desde la hoja de conteo mandamos hojaConteo, para que el proveedor elegido añada sus productos.
      var buscar = caja.darValor();
      var dedonde = "popup";
      if (typeof caja.darParametro === "function" && caja.darParametro("dedonde") === "hojaConteo") {
        dedonde = "hojaConteo";
      }
      BuscarProveedor(dedonde, buscar);
      break;

    case "buscarProveedorHojaConteo":
      // Hoja de conteo: con el ID del proveedor añadimos sus productos; con el nombre, lo buscamos.
      var idProveedor = $("#id_proveedor").val();
      if (idProveedor !== "") {
        anadirProveedorHojaConteo(idProveedor);
      } else {
        BuscarProveedor("hojaConteo", $("#Proveedor").val());
      }
      break;

    case "anadirIdsHojaConteo":
      anadirProductosHojaConteo("ids");
      break;

    case "Saltar_Siguiente":
      // Fila de entrada de la hoja de conteo: a la caja de la derecha.
      $("#" + caja.id_input).closest(".form-group").next().find("input").focus();
      break;

    case "Saltar_Anterior":
      $("#" + caja.id_input).closest(".form-group").prev().find("input").focus();
      break;

    case "mover_down":
      // Controlamos si numero fila es correcto.
      console.log(caja);
      var nueva_fila = 0;
      if (isNaN(caja.fila) === false) {
        nueva_fila = parseInt(caja.fila) + 1;
      }
      console.log("mover_down:" + nueva_fila);
      mover_down(nueva_fila, caja.darParametro("prefijo"));
      break;

    case "mover_up":
      console.log("Accion subir 1 desde fila" + caja.fila);
      var nueva_fila = 0;

      if (isNaN(caja.fila) === false) {
        nueva_fila = parseInt(caja.fila) - 1;
      }
      mover_up(nueva_fila, caja.darParametro("prefijo"));

      break;

    default:
      console.log(" No hubo accion a realizar,accion pedida " + accion);
      break;
  }
}

// ---------------------------------  Funciones control de teclado ----------------------------------------------- //

function after_constructor(padre_caja, event) {
  // @ Objetivo:
  // Ejecuta procesos antes construir el obj. caja. ( SI ANTES) Se fue pinza.. :-)
  // Traemos
  //		(objeto) padre_caja -> Que es objeto el padre del objeto que vamos a crear
  //		(objeto) event -> Es la accion que hizo, que trae todos los datos input,button , check.
  console.log("entre aqui");
  if (padre_caja.id_input.indexOf("pvpRecomendado") > -1) {
    padre_caja.id_input = event.target.id;
  }
  if (padre_caja.parametros && padre_caja.parametros.prefijo) {
    // Es una fila de un listado del modal (N_0, N_1...): tomamos su id.
    padre_caja.id_input = event.target.id;
  }
  return padre_caja;
}

function before_constructor(caja) {
  // @ Objetivo :
  //  Ejecutar procesos para obtener datos despues del construtor de caja. ( SI DESPUES ) :-)
  //  Estos procesos los indicamos en parametro before_constructor, si hay
  console.log("Entro en before");
  if (caja.id_input.indexOf("pvpRecomendado_") > -1) {
    caja.fila = caja.id_input.slice(15);
  }
  if (caja.parametros && caja.parametros.prefijo) {
    // La fila del listado del modal, para subir y bajar con las flechas.
    caja.fila = caja.id_input.slice(caja.parametros.prefijo.length);
  }
  return caja;
}

// ---------------------------------  Hoja de conteo: la fila de entrada de productos ------------------------------ //

function AccionBuscarProductos(caja, tecla) {
  // @ Objetivo:
  //  Buscar un producto desde las cajas de la fila de entrada de la hoja de conteo, como en albaranes,
  //  facturas y pedidos de compras: con un resultado se añade a la hoja, y con varios se abre el modal
  //  «Listado productos encontrados» para elegirlo.
  var idcaja = caja.id_input;
  var busqueda = caja.darValor();
  if (busqueda === "" && idcaja !== "Descripcion" && idcaja !== "cajaBusqueda") {
    // Sin nada que buscar, pasamos a la caja siguiente.
    $("#" + idcaja).closest(".form-group").next().find("input").focus();
    return;
  }
  var parametros = {
    pulsado: "buscarProductosHojaConteo",
    id: idHojaConteo,
    id_input: caja.name_cja,
    valorCampo: busqueda,
    campo: caja.darParametro("campo"),
    idcaja: idcaja,
    dedonde: caja.darParametro("dedonde"),
  };
  $.ajax({
    data: parametros,
    url: "tareas.php",
    type: "post",
    beforeSend: function () {
      console.log("*********  Envio datos para Buscar Producto en la hoja de conteo  ****************");
    },
    success: function (response) {
      console.log("******** Respuesta de buscarProductosHojaConteo *********");
      var resultado = $.parseJSON(response);
      if (resultado.ok === false) {
        $("#avisoHojaConteo").html('<div class="alert alert-danger"></div>');
        $("#avisoHojaConteo .alert").text(resultado.motivo);
        return;
      }
      if (resultado.Nitems === 1 && idcaja !== "cajaBusqueda") {
        if (resultado["datos"][0]["estadoTabla"] == "Baja") {
          alert("Este producto no se puede añadir ya que el estado del producto es BAJA");
        } else {
          anadirUnProductoHojaConteo(resultado["datos"][0]["idArticulo"]);
        }
      } else if (typeof resultado.html !== "undefined") {
        abrirModal("Listado productos encontrados ", resultado.html);
        if (idcaja === "cajaBusqueda" && resultado.Nitems > 0) {
          $("#N_0").focus();
        } else {
          focusAlLanzarModal("cajaBusqueda");
        }
      }
    },
  });
}
