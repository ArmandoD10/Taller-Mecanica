let clientesCache = [];
let vehiculosClienteCache = [];
let vehiculosColaCache = [];
let catalogoTrabajos = [];
let trabajosAgregados = [];
let asesoresCache = [];
let empleadoSesion = null;
let estadoColaActual = null;
let intervaloCronometroInsp = null;
let modalLlegadaColaInstancia = null;

const API_INSPECCION = "/Taller/Taller-Mecanica/modules/Taller/Archivo_Inspeccion.php";

document.addEventListener("DOMContentLoaded", () => {
    const modalEl = document.getElementById("modalRegistrarLlegadaCola");
    if (modalEl && typeof bootstrap !== "undefined") {
        modalLlegadaColaInstancia = new bootstrap.Modal(modalEl);
    }

    inicializarBuscadoresClientes();
    cargarDatosBase();
    revisarContextoOrden();
    cargarCatalogoTrabajos();

    const selVehiculo = document.getElementById("id_vehiculo");
    if (selVehiculo) {
        selVehiculo.addEventListener("change", function () {
            const veh = vehiculosClienteCache.find(v => String(v.id_vehiculo) === String(this.value));
            const inputKm = document.getElementById("kilometraje_recepcion");
            if (veh && inputKm && (!inputKm.value || Number(inputKm.value) === 0)) {
                inputKm.value = veh.kilometraje_actual || 0;
            }
        });
    }

    const selAsesorHoja = document.getElementById("id_empleado");
    if (selAsesorHoja) {
        selAsesorHoja.addEventListener("change", function () {
            validarSeleccionAsesorUI(this.value);
        });
    }

    document.addEventListener("click", (e) => {
        if (!e.target.closest("#buscar_trabajo") && !e.target.closest("#resultados_trabajos")) {
            const resDiv = document.getElementById("resultados_trabajos");
            if (resDiv) resDiv.classList.add("d-none");
        }

        const txtBuscar = document.getElementById("txt_buscar_cliente");
        const listaResultados = document.getElementById("lista_clientes_busqueda");
        if (txtBuscar && listaResultados && !txtBuscar.contains(e.target) && !listaResultados.contains(e.target)) {
            listaResultados.classList.add("d-none");
        }

        const txtBuscarCola = document.getElementById("txt_buscar_cliente_cola");
        const listaCola = document.getElementById("lista_clientes_cola");
        if (txtBuscarCola && listaCola && !txtBuscarCola.contains(e.target) && !listaCola.contains(e.target)) {
            listaCola.classList.add("d-none");
        }
    });
});

function escaparHtml(valor) {
    if (valor === null || valor === undefined) return "";
    return String(valor)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function parsearFechaSql(fechaStr) {
    if (!fechaStr) return null;
    const normalizada = String(fechaStr).trim().replace(" ", "T");
    const dt = new Date(normalizada);
    return isNaN(dt.getTime()) ? null : dt;
}

function formatearFechaHoraCorta(fechaStr) {
    const dt = parsearFechaSql(fechaStr);
    if (!dt) return "--";
    return dt.toLocaleString("es-DO", {
        day: "2-digit",
        month: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        hour12: true
    });
}

function cargarDatosBase() {
    fetch(`${API_INSPECCION}?action=cargar_datos_iniciales`)
        .then(res => res.json())
        .then(resp => {
            if (!resp.success || !resp.data) return;

            clientesCache = Array.isArray(resp.data.clientes) ? resp.data.clientes : [];
            empleadoSesion = resp.data.empleado_sesion || null;

            const listaEmpleados = Array.isArray(resp.data.empleados) ? resp.data.empleados : [];
            asesoresCache = listaEmpleados.filter(e => e.puesto === "Asesor Técnico");

            renderizarSelectoresAsesor();

            if (resp.data.cola_inspeccion) {
                estadoColaActual = resp.data.cola_inspeccion;
                if (Array.isArray(resp.data.cola_inspeccion.asesores)) {
                    asesoresCache = resp.data.cola_inspeccion.asesores.filter(e => e.puesto === "Asesor Técnico");
                    renderizarSelectoresAsesor();
                }
                renderizarColaInspeccion(resp.data.cola_inspeccion);
                verificarAutoCargaInspeccionSesion(resp.data.cola_inspeccion);
            } else {
                cargarColaInspeccion();
            }

            actualizarAlertasRestriccionAsesor();
        })
        .catch(() => {
            mostrarAlertaAsesor(
                "danger",
                "No fue posible cargar la configuración inicial de recepción e inspección."
            );
        });
}

function cargarColaInspeccion() {
    fetch(`${API_INSPECCION}?action=listar_cola_inspeccion`)
        .then(res => res.json())
        .then(resp => {
            if (!resp.success || !resp.data) return;
            estadoColaActual = resp.data;
            if (Array.isArray(resp.data.asesores)) {
                asesoresCache = resp.data.asesores.filter(e => e.puesto === "Asesor Técnico");
                renderizarSelectoresAsesor();
            }
            renderizarColaInspeccion(resp.data);
            actualizarAlertasRestriccionAsesor();
        });
}

function renderizarSelectoresAsesor() {
    const selHoja = document.getElementById("id_empleado");
    const selCola = document.getElementById("sel_asesor_cola");
    const valorPrevioHoja = selHoja ? selHoja.value : "";
    const valorPrevioCola = selCola ? selCola.value : "";

    if (selHoja) {
        if (asesoresCache.length === 0) {
            selHoja.innerHTML = '<option value="">Sin Asesor Técnico disponible</option>';
        } else {
            selHoja.innerHTML = '<option value="">Seleccione Asesor Técnico...</option>';
            asesoresCache.forEach(a => {
                const estadoTxt = a.disponible ? "" : ` (En Inspección #${a.id_inspeccion_en_curso})`;
                selHoja.innerHTML += `<option value="${a.id_empleado}">${escaparHtml(a.nombre_empleado)}${escaparHtml(estadoTxt)}</option>`;
            });
        }
    }

    if (selCola) {
        if (asesoresCache.length === 0) {
            selCola.innerHTML = '<option value="">No hay Asesores Técnicos activos en sucursal</option>';
        } else {
            selCola.innerHTML = '<option value="">Seleccione Asesor Técnico disponible...</option>';
            asesoresCache.forEach(a => {
                const etiqueta = a.disponible
                    ? `${a.nombre_empleado} — Disponible`
                    : `${a.nombre_empleado} — Ocupado (Insp. #${a.id_inspeccion_en_curso})`;
                selCola.innerHTML += `<option value="${a.id_empleado}" ${!a.disponible ? "disabled" : ""}>${escaparHtml(etiqueta)}</option>`;
            });
        }
    }

    const idSesionAsesor = (empleadoSesion && empleadoSesion.es_asesor_tecnico)
        ? String(empleadoSesion.id_empleado)
        : "";

    if (selHoja) {
        if (valorPrevioHoja && asesoresCache.some(a => String(a.id_empleado) === String(valorPrevioHoja))) {
            selHoja.value = valorPrevioHoja;
        } else if (idSesionAsesor && asesoresCache.some(a => String(a.id_empleado) === idSesionAsesor)) {
            selHoja.value = idSesionAsesor;
        }
    }

    if (selCola) {
        const asesorSesionLibre = asesoresCache.find(a => String(a.id_empleado) === idSesionAsesor && a.disponible);
        const previoLibre = asesoresCache.find(a => String(a.id_empleado) === String(valorPrevioCola) && a.disponible);
        const primerLibre = asesoresCache.find(a => a.disponible);

        if (previoLibre) {
            selCola.value = String(previoLibre.id_empleado);
        } else if (asesorSesionLibre) {
            selCola.value = String(asesorSesionLibre.id_empleado);
        } else if (primerLibre) {
            selCola.value = String(primerLibre.id_empleado);
        }
    }
}

function mostrarAlertaAsesor(tipo, htmlMensaje) {
    const contenedor = document.getElementById("alerta_restriccion_asesor");
    if (!contenedor) return;
    if (!htmlMensaje) {
        contenedor.className = "d-none mb-3";
        contenedor.innerHTML = "";
        return;
    }
    contenedor.className = `alert alert-${tipo} py-2 px-3 mb-3 small shadow-sm`;
    contenedor.innerHTML = htmlMensaje;
}

function actualizarAlertasRestriccionAsesor() {
    const mensajes = [];
    let nivel = "info";

    if (asesoresCache.length === 0) {
        nivel = "danger";
        mensajes.push(
            `<i class="fas fa-exclamation-triangle me-2"></i><strong>Sin Asesor Técnico activo:</strong> No existen empleados activos con puesto <code>Asesor Técnico</code> en esta sucursal. Por regla operativa, ningún otro puesto puede ejecutar inspecciones.`
        );
    } else {
        const libres = asesoresCache.filter(a => a.disponible).length;
        if (libres === 0) {
            nivel = "warning";
            mensajes.push(
                `<i class="fas fa-user-clock me-2"></i><strong>Asesores Técnicos ocupados:</strong> Todos los Asesores Técnicos de la sucursal mantienen actualmente una inspección <em>En Curso</em>. Los nuevos vehículos permanecerán en cola FIFO hasta finalizar la inspección activa.`
            );
        }
    }

    if (empleadoSesion && !empleadoSesion.es_asesor_tecnico && empleadoSesion.puesto) {
        if (nivel === "info") nivel = "warning";
        mensajes.push(
            `<i class="fas fa-shield-alt me-2"></i><strong>Restricción de puesto activa:</strong> Su usuario está vinculado al puesto <strong>${escaparHtml(empleadoSesion.puesto)}</strong>. Las inspecciones solo pueden asignarse a personal con puesto <strong>Asesor Técnico</strong>.`
        );
    }

    mostrarAlertaAsesor(nivel, mensajes.join("<br>"));
}

function validarSeleccionAsesorUI(idEmpleadoSeleccionado) {
    if (!idEmpleadoSeleccionado) return true;
    const valido = asesoresCache.some(a => String(a.id_empleado) === String(idEmpleadoSeleccionado) && a.puesto === "Asesor Técnico");
    if (!valido) {
        Swal.fire({
            title: "Puesto No Autorizado",
            text: "Solo empleados activos con puesto 'Asesor Técnico' pueden ser asignados como inspectores.",
            icon: "error",
            confirmButtonColor: "#dc3545"
        });
        const selHoja = document.getElementById("id_empleado");
        if (selHoja) selHoja.value = "";
        return false;
    }
    return true;
}

function renderizarColaInspeccion(dataCola) {
    const cola = Array.isArray(dataCola.cola) ? dataCola.cola : [];
    const totalEspera = Number(dataCola.total_en_espera || 0);
    const totalEnCurso = Number(dataCola.total_en_inspeccion || 0);
    const asesoresLibres = Number(dataCola.asesores_disponibles || 0);
    const estConfigMin = Number(dataCola.tiempo_estimado_config_min || 45);

    const bEspera = document.getElementById("badge_cola_espera");
    const bCurso = document.getElementById("badge_cola_en_curso");
    const bLibres = document.getElementById("badge_asesores_libres");
    const bTiempo = document.getElementById("badge_tiempo_est_insp");
    const lblModalMin = document.getElementById("lbl_modal_est_min");
    const btnTomar = document.getElementById("btnTomarSiguienteCola");

    if (bEspera) bEspera.textContent = `En Espera: ${totalEspera}`;
    if (bCurso) bCurso.textContent = `En Inspección: ${totalEnCurso}`;
    if (bLibres) {
        bLibres.textContent = `Asesores Disponibles: ${asesoresLibres}`;
        bLibres.className = asesoresLibres > 0 ? "badge bg-success" : "badge bg-danger";
    }
    if (bTiempo) bTiempo.textContent = `Est. ${estConfigMin} min laborables`;
    if (lblModalMin) lblModalMin.textContent = String(estConfigMin);
    if (btnTomar) {
        btnTomar.disabled = (totalEspera === 0 || asesoresLibres === 0);
    }

    const tbody = document.getElementById("tbody_cola_inspeccion");
    if (!tbody) return;

    if (cola.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-muted py-3">
                    <i class="fas fa-check-circle text-success me-1"></i>No hay vehículos pendientes ni en atención en la cola de inspección.
                </td>
            </tr>`;
        return;
    }

    const urlParams = new URLSearchParams(window.location.search);
    const idColaResaltada = urlParams.get("id_cola_inspeccion");
    const idInspCargada = document.getElementById("id_inspeccion") ? document.getElementById("id_inspeccion").value : "";

    let html = "";
    cola.forEach(item => {
        const enInspeccion = item.estado_cola === "En Inspeccion";
        const resaltar = (idColaResaltada && String(item.id_cola_inspeccion) === String(idColaResaltada))
            || (idInspCargada && item.id_inspeccion && String(item.id_inspeccion) === String(idInspCargada));

        const colPosicion = enInspeccion
            ? `<span class="badge bg-primary"><i class="fas fa-tools me-1"></i>ACTIVA</span>`
            : `<span class="badge ${item.posicion === 1 ? "bg-dark" : "bg-secondary"} fs-6">#${item.posicion}</span>`;

        const colOrigen = item.id_cotizacion
            ? `<span class="badge bg-info text-dark"><i class="fas fa-file-invoice-dollar me-1"></i>Cotización #${item.id_cotizacion}</span>`
            : `<span class="badge bg-light text-dark border"><i class="fas fa-car me-1"></i>Llegada Directa</span>`;

        const horaLlegadaFmt = formatearFechaHoraCorta(item.fecha_llegada);
        const finRef = enInspeccion ? item.fecha_fin_estimada : (item.fecha_fin_proyectada || item.fecha_fin_estimada);
        const finFmt = finRef ? formatearFechaHoraCorta(finRef) : "--";

        const detalleEspera = enInspeccion
            ? `<div class="fw-bold text-primary small">${escaparHtml(finFmt)}</div>
               <small class="text-muted">Restante est.: ${Number(item.tiempo_espera_acumulado_min || 0)} min</small>`
            : `<div class="fw-bold text-dark small">${escaparHtml(finFmt)}</div>
               <small class="text-muted">Inicia en ~${Number(item.tiempo_espera_min || 0)} min (Total ${Number(item.tiempo_espera_acumulado_min || 0)}m)</small>`;

        const colEstado = enInspeccion
            ? `<span class="badge bg-primary">En Inspeccion</span>
               <small class="d-block text-dark fw-semibold mt-1">${escaparHtml(item.asesor_activo || "Asesor Técnico")}</small>`
            : `<span class="badge bg-warning text-dark">En Espera</span>`;

        let colAccion = '<span class="text-muted small">En turno FIFO</span>';
        if (enInspeccion && item.id_inspeccion) {
            const esActivaEnHoja = String(idInspCargada) === String(item.id_inspeccion);
            colAccion = esActivaEnHoja
                ? `<span class="badge bg-success"><i class="fas fa-edit me-1"></i>En Hoja</span>`
                : `<button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="cargarInspeccionActivaEnHoja(${item.id_inspeccion})">
                       <i class="fas fa-folder-open me-1"></i>Cargar Hoja
                   </button>`;
        } else if (!enInspeccion && item.posicion === 1) {
            colAccion = `<span class="badge bg-warning bg-opacity-25 text-dark border border-warning">Siguiente FIFO</span>`;
        }

        html += `
            <tr class="${resaltar ? "fila-cola-resaltada" : ""}">
                <td class="text-center">${colPosicion}</td>
                <td>
                    <div class="fw-bold text-dark">${escaparHtml(item.vehiculo_desc)}</div>
                    <small class="text-muted"><i class="fas fa-user me-1"></i>${escaparHtml(item.cliente_nombre)}</small>
                </td>
                <td class="text-center">${colOrigen}</td>
                <td class="text-center small">${escaparHtml(horaLlegadaFmt)}</td>
                <td class="text-center"><span class="badge bg-light text-dark border">${Number(item.tiempo_estimado_min || 45)} min</span></td>
                <td class="text-center">${detalleEspera}</td>
                <td class="text-center">${colEstado}</td>
                <td class="text-center">${colAccion}</td>
            </tr>`;
    });

    tbody.innerHTML = html;
}

function verificarAutoCargaInspeccionSesion(dataCola) {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get("id_orden")) return;

    const cola = Array.isArray(dataCola.cola) ? dataCola.cola : [];
    const idColaParam = urlParams.get("id_cola_inspeccion");

    if (idColaParam) {
        const itemParam = cola.find(c => String(c.id_cola_inspeccion) === String(idColaParam) && c.id_inspeccion);
        if (itemParam) {
            cargarInspeccionActivaEnHoja(itemParam.id_inspeccion);
            return;
        }
    }

    if (empleadoSesion && empleadoSesion.es_asesor_tecnico) {
        const inspPropia = cola.find(
            c => c.estado_cola === "En Inspeccion"
                && String(c.id_empleado_asesor) === String(empleadoSesion.id_empleado)
                && c.id_inspeccion
        );
        if (inspPropia) {
            cargarInspeccionActivaEnHoja(inspPropia.id_inspeccion);
        }
    }
}

function abrirModalLlegadaCola() {
    const txtCli = document.getElementById("txt_buscar_cliente_cola");
    const idCli = document.getElementById("id_cliente_cola");
    const selVeh = document.getElementById("id_vehiculo_cola");
    const txtCot = document.getElementById("id_cotizacion_cola");
    const listaCli = document.getElementById("lista_clientes_cola");
    const badgesCola = document.getElementById("badges_vehiculos_activos_cola");

    if (txtCli) txtCli.value = "";
    if (idCli) idCli.value = "";
    if (txtCot) txtCot.value = "";
    if (listaCli) listaCli.classList.add("d-none");
    if (selVeh) selVeh.innerHTML = '<option value="">Seleccione un cliente primero...</option>';
    if (badgesCola) badgesCola.innerHTML = "";
    vehiculosColaCache = [];

    if (modalLlegadaColaInstancia) {
        modalLlegadaColaInstancia.show();
    }
}

function confirmarLlegadaCola() {
    const selVeh = document.getElementById("id_vehiculo_cola");
    const txtCot = document.getElementById("id_cotizacion_cola");
    const idVehiculo = selVeh ? selVeh.value : "";
    const idCotizacion = txtCot && txtCot.value.trim() !== "" ? txtCot.value.trim() : "";

    if (!idVehiculo) {
        Swal.fire("Vehículo Requerido", "Seleccione primero el cliente y un vehículo disponible que acaba de llegar al taller.", "warning");
        return;
    }

    const vehSel = vehiculosColaCache.find(v => String(v.id_vehiculo) === String(idVehiculo));
    if (vehSel && Number(vehSel.id_orden_activa || 0) > 0) {
        const placaTxt = vehSel.placa || `#${vehSel.id_vehiculo}`;
        Swal.fire("Orden Activa", `El vehículo [${placaTxt}] ya tiene la orden activa ORD-${vehSel.id_orden_activa} en proceso.`, "warning");
        return;
    }

    const fd = new FormData();
    fd.append("id_vehiculo", idVehiculo);
    if (idCotizacion) {
        fd.append("id_cotizacion", idCotizacion);
    }

    const btn = document.getElementById("btnConfirmarLlegadaCola");
    if (btn) btn.disabled = true;

    fetch(`${API_INSPECCION}?action=registrar_llegada_cola`, {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(resp => {
            if (btn) btn.disabled = false;
            if (resp.success) {
                if (modalLlegadaColaInstancia) modalLlegadaColaInstancia.hide();
                cargarColaInspeccion();
                Swal.fire({
                    title: "Llegada Registrada",
                    text: resp.message,
                    icon: "success",
                    confirmButtonColor: "#0d6efd"
                });
            } else {
                Swal.fire("Aviso", resp.message || "No se pudo registrar el vehículo en la cola.", "warning");
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            Swal.fire("Error", "Error de comunicación al registrar llegada en cola.", "error");
        });
}

function tomarSiguienteInspeccionFIFO() {
    const selCola = document.getElementById("sel_asesor_cola");
    let idAsesor = selCola ? selCola.value : "";

    if (!idAsesor && empleadoSesion && empleadoSesion.es_asesor_tecnico) {
        idAsesor = String(empleadoSesion.id_empleado);
    }

    if (!idAsesor) {
        if (empleadoSesion && !empleadoSesion.es_asesor_tecnico && empleadoSesion.puesto) {
            Swal.fire({
                title: "Restricción de Asesor Técnico",
                text: `Su puesto actual (${empleadoSesion.puesto}) no está autorizado para inspeccionar. Seleccione un Asesor Técnico disponible.`,
                icon: "warning",
                confirmButtonColor: "#0d6efd"
            });
        } else {
            Swal.fire({
                title: "Seleccione Asesor Técnico",
                text: "Debe seleccionar un Asesor Técnico disponible para tomar el siguiente vehículo de la cola FIFO.",
                icon: "warning",
                confirmButtonColor: "#0d6efd"
            });
        }
        return;
    }

    if (!validarSeleccionAsesorUI(idAsesor)) {
        return;
    }

    const fd = new FormData();
    fd.append("id_empleado", idAsesor);

    const btn = document.getElementById("btnTomarSiguienteCola");
    if (btn) btn.disabled = true;

    fetch(`${API_INSPECCION}?action=tomar_siguiente_inspeccion`, {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(resp => {
            if (btn) btn.disabled = false;
            if (!resp.success) {
                Swal.fire("No Disponible", resp.message || "No fue posible tomar la siguiente inspección.", "warning");
                cargarColaInspeccion();
                return;
            }

            aplicarDatosInspeccionActivaEnFormulario(resp.data);
            cargarColaInspeccion();

            Swal.fire({
                title: "Inspección Iniciada (FIFO)",
                text: resp.message,
                icon: "success",
                timer: 2200,
                showConfirmButton: false
            });

            const panelActiva = document.getElementById("panel_inspeccion_activa");
            if (panelActiva) {
                panelActiva.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            Swal.fire("Error", "Error de red al intentar tomar el turno FIFO.", "error");
        });
}

function cargarInspeccionActivaEnHoja(idInspeccion) {
    if (!idInspeccion) return;
    fetch(`${API_INSPECCION}?action=obtener_inspeccion_activa&id_inspeccion=${encodeURIComponent(idInspeccion)}`)
        .then(res => res.json())
        .then(resp => {
            if (resp.success && resp.data) {
                aplicarDatosInspeccionActivaEnFormulario(resp.data);
                if (estadoColaActual) {
                    renderizarColaInspeccion(estadoColaActual);
                }
            } else {
                Swal.fire("Aviso", resp.message || "No se pudo cargar la inspección seleccionada.", "warning");
            }
        });
}

function aplicarDatosInspeccionActivaEnFormulario(d) {
    const inputInsp = document.getElementById("id_inspeccion");
    const inputHoraIni = document.getElementById("hora_inicio_inspeccion");
    const txtCliente = document.getElementById("txt_buscar_cliente");
    const inputIdCliente = document.getElementById("id_cliente");
    const selVehiculo = document.getElementById("id_vehiculo");
    const selAsesor = document.getElementById("id_empleado");
    const inputKm = document.getElementById("kilometraje_recepcion");
    const selComb = document.getElementById("nivel_combustible");
    const txtMotivo = document.getElementById("motivo_visita");

    if (inputInsp) inputInsp.value = d.id_inspeccion || "";
    if (inputHoraIni) inputHoraIni.value = d.hora_inicio_inspeccion || "";

    if (txtCliente) {
        txtCliente.value = d.cliente_nombre || "";
        txtCliente.disabled = true;
    }
    if (inputIdCliente) {
        inputIdCliente.value = d.id_cliente || "";
    }
    if (selVehiculo) {
        selVehiculo.innerHTML = `<option value="${d.id_vehiculo}" selected>${escaparHtml(d.vehiculo_desc || "Vehículo #" + d.id_vehiculo)}</option>`;
        selVehiculo.disabled = true;
    }
    if (selAsesor && d.id_empleado) {
        if (!Array.from(selAsesor.options).some(o => String(o.value) === String(d.id_empleado))) {
            selAsesor.innerHTML += `<option value="${d.id_empleado}">${escaparHtml(d.asesor_nombre || "Asesor #" + d.id_empleado)}</option>`;
        }
        selAsesor.value = String(d.id_empleado);
    }
    if (inputKm && d.kilometraje_inicial !== undefined && d.kilometraje_inicial !== null) {
        inputKm.value = d.kilometraje_inicial;
    }
    if (selComb && d.nivel_combustible) {
        selComb.value = d.nivel_combustible;
    }
    if (txtMotivo && d.observacion) {
        txtMotivo.value = d.observacion;
    }

    const origenTxt = d.id_cotizacion ? ` (Origen: Cotización #${d.id_cotizacion})` : " (Llegada Directa)";
    const msgCtx = document.getElementById("msg_contexto");
    if (msgCtx) {
        msgCtx.innerHTML = `
            <div class="alert alert-success py-2 mb-3 fw-bold border-success" style="font-size: 13px;">
                <i class="fas fa-stopwatch me-2"></i>Inspección #${d.id_inspeccion} en curso${escaparHtml(origenTxt)} — Complete la hoja y presione "Finalizar Inspección".
            </div>`;
    }

    activarBarraInspeccionEnCurso(d);
}

function activarBarraInspeccionEnCurso(d) {
    const panel = document.getElementById("panel_inspeccion_activa");
    if (!panel) return;

    if (!d || d.estado_inspeccion !== "En Curso") {
        panel.classList.add("d-none");
        if (intervaloCronometroInsp) {
            clearInterval(intervaloCronometroInsp);
            intervaloCronometroInsp = null;
        }
        return;
    }

    panel.classList.remove("d-none");
    document.getElementById("lbl_id_insp_activa").textContent = `INSPECCIÓN #${d.id_inspeccion}`;
    document.getElementById("lbl_vehiculo_insp_activa").textContent = `${d.vehiculo_desc || ""} — ${d.cliente_nombre || ""}`;
    document.getElementById("lbl_asesor_insp_activa").textContent = d.asesor_nombre || "Asesor Técnico";
    document.getElementById("lbl_hora_inicio_insp").textContent = formatearFechaHoraCorta(d.hora_inicio_inspeccion);
    document.getElementById("lbl_hora_fin_est_insp").textContent =
        `${formatearFechaHoraCorta(d.hora_fin_estimada)} (+${Number(d.tiempo_estimado_min || 45)}m)`;

    iniciarCronometroInspeccion(d.hora_inicio_inspeccion, d.hora_fin_estimada);
}

function iniciarCronometroInspeccion(horaInicioStr, horaFinEstStr) {
    if (intervaloCronometroInsp) {
        clearInterval(intervaloCronometroInsp);
        intervaloCronometroInsp = null;
    }

    const inicioDt = parsearFechaSql(horaInicioStr);
    const finEstDt = parsearFechaSql(horaFinEstStr);
    const lblCrono = document.getElementById("lbl_tiempo_transcurrido_insp");
    if (!inicioDt || !lblCrono) return;

    const actualizar = () => {
        const ahora = new Date();
        const segs = Math.max(0, Math.floor((ahora.getTime() - inicioDt.getTime()) / 1000));
        const h = Math.floor(segs / 3600);
        const m = Math.floor((segs % 3600) / 60);
        const s = segs % 60;

        const texto = h > 0
            ? `${String(h).padStart(2, "0")}:${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`
            : `${String(m).padStart(2, "0")}m ${String(s).padStart(2, "0")}s`;

        lblCrono.textContent = texto;
        if (finEstDt && ahora > finEstDt) {
            lblCrono.className = "badge bg-danger font-monospace fs-6";
            lblCrono.title = "Tiempo estimado de inspección excedido";
        } else {
            lblCrono.className = "badge bg-dark font-monospace fs-6";
            lblCrono.title = "Tiempo transcurrido desde inicio de inspección";
        }
    };

    actualizar();
    intervaloCronometroInsp = setInterval(actualizar, 1000);
}

function ejecutarFinalizarInspeccion() {
    const form = document.getElementById("formulario_inspeccion");
    const idInsp = document.getElementById("id_inspeccion") ? document.getElementById("id_inspeccion").value : "";
    const idAsesor = document.getElementById("id_empleado") ? document.getElementById("id_empleado").value : "";
    const inputKm = document.getElementById("kilometraje_recepcion");

    if (!idInsp) {
        Swal.fire("Aviso", "No hay una inspección activa en curso cargada en el formulario.", "warning");
        return;
    }
    if (!idAsesor || !validarSeleccionAsesorUI(idAsesor)) {
        Swal.fire("Asesor Requerido", "Debe mantener asignado un empleado con puesto 'Asesor Técnico'.", "warning");
        return;
    }
    if (!inputKm || inputKm.value === "" || Number(inputKm.value) < 0) {
        Swal.fire("Kilometraje Requerido", "Ingrese el kilometraje de recepción del vehículo antes de finalizar la inspección.", "warning");
        inputKm && inputKm.focus();
        return;
    }

    Swal.fire({
        title: `¿Finalizar Inspección #${idInsp}?`,
        text: "Se cerrará el cronómetro en horario laborable, se guardará el checklist completo y se actualizará la cola FIFO.",
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: "#198754",
        cancelButtonColor: "#6c757d",
        confirmButtonText: "Sí, finalizar inspección",
        cancelButtonText: "Revisar hoja"
    }).then(result => {
        if (!result.isConfirmed) return;

        Swal.fire({
            title: "Finalizando...",
            text: "Calculando duración efectiva laborable y guardando hallazgos",
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        const formData = new FormData(form);
        formData.set("id_inspeccion", idInsp);
        formData.set("id_empleado", idAsesor);
        const selVeh = document.getElementById("id_vehiculo");
        if (selVeh && selVeh.disabled) {
            formData.set("id_vehiculo", selVeh.value);
        }

        fetch(`${API_INSPECCION}?action=finalizar_inspeccion`, {
            method: "POST",
            body: formData
        })
            .then(res => res.json())
            .then(resp => {
                Swal.close();
                if (resp.success) {
                    const durMin = resp.data && resp.data.duracion_inspeccion_min !== undefined
                        ? resp.data.duracion_inspeccion_min
                        : 0;
                    Swal.fire({
                        title: "¡Inspección Finalizada!",
                        html: `<p class="mb-1">${escaparHtml(resp.message)}</p>
                               <span class="badge bg-primary fs-6 mt-1">Duración laborable registrada: ${durMin} min</span>`,
                        icon: "success",
                        confirmButtonColor: "#0d6efd"
                    }).then(() => {
                        window.location.href = "MInspeccion.php";
                    });
                } else {
                    Swal.fire("Error", resp.message || "No se pudo finalizar la inspección.", "error");
                }
            })
            .catch(() => {
                Swal.close();
                Swal.fire("Error Crítico", "Fallo de conexión al finalizar la inspección.", "error");
            });
    });
}

function revisarContextoOrden() {
    const urlParams = new URLSearchParams(window.location.search);
    const idOrden = urlParams.get("id_orden");
    if (!idOrden) return;

    fetch(`${API_INSPECCION}?action=cargar_datos_orden&id_orden=${encodeURIComponent(idOrden)}`)
        .then(res => res.json())
        .then(res => {
            if (!res.success || !res.data) return;
            const d = res.data;
            document.getElementById("id_orden").value = d.id_orden;
            if (d.id_inspeccion) {
                document.getElementById("id_inspeccion").value = d.id_inspeccion;
            }
            document.getElementById("txt_buscar_cliente").value = d.nombre_cliente || "";
            document.getElementById("txt_buscar_cliente").disabled = true;
            document.getElementById("id_cliente").value = d.id_cliente || "";

            const selVehiculo = document.getElementById("id_vehiculo");
            selVehiculo.innerHTML = `<option value="${d.id_vehiculo}" selected>${escaparHtml(d.vehiculo_desc)}</option>`;
            selVehiculo.disabled = true;

            if (d.kilometraje_recepcion !== undefined && d.kilometraje_recepcion !== null) {
                document.getElementById("kilometraje_recepcion").value = d.kilometraje_recepcion;
            }
            if (d.nivel_combustible) {
                document.getElementById("nivel_combustible").value = d.nivel_combustible;
            }

            document.getElementById("msg_contexto").innerHTML =
                `<div class="alert alert-info py-2 mb-3 fw-bold border-info" style="font-size: 13px;">
                    <i class="fas fa-info-circle me-2"></i>Completando inspección requerida para la Orden ORD-${d.id_orden}
                </div>`;

            if (d.estado_inspeccion === "En Curso") {
                activarBarraInspeccionEnCurso({
                    id_inspeccion: d.id_inspeccion,
                    vehiculo_desc: d.vehiculo_desc,
                    cliente_nombre: d.nombre_cliente,
                    asesor_nombre: "Asesor Técnico",
                    hora_inicio_inspeccion: d.hora_inicio_inspeccion,
                    hora_fin_estimada: d.hora_fin_estimada,
                    tiempo_estimado_min: d.tiempo_estimado_min,
                    estado_inspeccion: d.estado_inspeccion
                });
            }
        });
}

function inicializarBuscadoresClientes() {
    configurarAutocompleteCliente(
        "txt_buscar_cliente",
        "lista_clientes_busqueda",
        "id_cliente",
        (idCliente) => cargarVehiculosCliente(idCliente, "id_vehiculo", true)
    );

    configurarAutocompleteCliente(
        "txt_buscar_cliente_cola",
        "lista_clientes_cola",
        "id_cliente_cola",
        (idCliente) => cargarVehiculosCliente(idCliente, "id_vehiculo_cola", false)
    );
}

function configurarAutocompleteCliente(idInputTexto, idListaUl, idInputHidden, callbackSeleccion) {
    const txtBuscar = document.getElementById(idInputTexto);
    const listaResultados = document.getElementById(idListaUl);
    const inputIdCliente = document.getElementById(idInputHidden);
    if (!txtBuscar || !listaResultados || !inputIdCliente) return;

    txtBuscar.addEventListener("input", function () {
        const busqueda = this.value.toLowerCase().trim();
        listaResultados.innerHTML = "";
        inputIdCliente.value = "";

        if (busqueda.length < 1) {
            listaResultados.classList.add("d-none");
            return;
        }

        const filtrados = clientesCache.filter(c =>
            (c.nombre_cliente && c.nombre_cliente.toLowerCase().includes(busqueda))
            || (c.cedula && String(c.cedula).toLowerCase().includes(busqueda))
        );

        if (filtrados.length > 0) {
            listaResultados.classList.remove("d-none");
            filtrados.slice(0, 25).forEach(c => {
                const li = document.createElement("li");
                li.className = "list-group-item list-group-item-action py-1";
                li.style.fontSize = "12px";
                li.style.cursor = "pointer";
                li.textContent = `${c.nombre_cliente} - ${c.cedula || "Sin Doc."}`;
                li.onclick = () => {
                    txtBuscar.value = c.nombre_cliente;
                    inputIdCliente.value = c.id_cliente;
                    listaResultados.classList.add("d-none");
                    if (typeof callbackSeleccion === "function") {
                        callbackSeleccion(c.id_cliente);
                    }
                };
                listaResultados.appendChild(li);
            });
        } else {
            listaResultados.classList.add("d-none");
        }
    });
}

function cargarVehiculosCliente(idCliente, idSelectDestino = "id_vehiculo", guardarEnCacheHoja = true) {
    const selVehiculo = document.getElementById(idSelectDestino);
    const idContenedorBadges = guardarEnCacheHoja ? "badges_vehiculos_activos_hoja" : "badges_vehiculos_activos_cola";
    const contBadges = document.getElementById(idContenedorBadges);
    if (!selVehiculo) return;
    selVehiculo.innerHTML = '<option value="">Cargando vehículos...</option>';
    if (contBadges) contBadges.innerHTML = "";

    fetch(`${API_INSPECCION}?action=cargar_vehiculos_cliente&id_cliente=${encodeURIComponent(idCliente)}`)
        .then(res => res.json())
        .then(data => {
            selVehiculo.innerHTML = "";
            if (contBadges) contBadges.innerHTML = "";

            if (data.success && Array.isArray(data.data) && data.data.length > 0) {
                if (guardarEnCacheHoja) {
                    vehiculosClienteCache = data.data;
                } else {
                    vehiculosColaCache = data.data;
                }

                const disponibles = data.data.filter(v => !(Number(v.id_orden_activa || 0) > 0));
                selVehiculo.innerHTML = disponibles.length > 0
                    ? '<option value="">Seleccione un vehículo...</option>'
                    : '<option value="">Sin vehículos disponibles (poseen orden activa)...</option>';

                let htmlBadges = "";
                data.data.forEach(v => {
                    const placa = v.placa ? v.placa : "Sin Placa";
                    const idOrdAct = Number(v.id_orden_activa || 0);
                    if (idOrdAct > 0) {
                        selVehiculo.innerHTML += `<option value="${v.id_vehiculo}" disabled>${escaparHtml(placa)} - ${escaparHtml(v.marca || "")} ${escaparHtml(v.modelo || "")} — [Orden activa ORD-${idOrdAct}]</option>`;
                        htmlBadges += `<span class="badge bg-warning text-dark border border-warning"><i class="fas fa-lock me-1"></i>${escaparHtml(placa)}: Orden activa ORD-${idOrdAct}</span>`;
                    } else {
                        selVehiculo.innerHTML += `<option value="${v.id_vehiculo}">${escaparHtml(placa)} - ${escaparHtml(v.marca || "")} ${escaparHtml(v.modelo || "")}</option>`;
                    }
                });

                if (contBadges && htmlBadges) {
                    contBadges.innerHTML = htmlBadges;
                }
            } else {
                if (guardarEnCacheHoja) {
                    vehiculosClienteCache = [];
                } else {
                    vehiculosColaCache = [];
                }
                selVehiculo.innerHTML = '<option value="">El cliente no tiene vehículos activos...</option>';
            }
        })
        .catch(() => {
            selVehiculo.innerHTML = '<option value="">Error al cargar vehículos</option>';
        });
}

function cargarCatalogoTrabajos() {
    fetch("../../modules/Taller/Archivo_TrabajoSolicitado.php?action=listar_activos")
        .then(res => res.json())
        .then(data => {
            if (data.success && Array.isArray(data.data)) {
                catalogoTrabajos = data.data;
            }
        });
}

function buscarTrabajos(term) {
    const resDiv = document.getElementById("resultados_trabajos");
    if (!resDiv) return;
    if (term.trim().length < 2) {
        resDiv.classList.add("d-none");
        return;
    }

    const filtrados = catalogoTrabajos.filter(t =>
        t.descripcion && t.descripcion.toLowerCase().includes(term.toLowerCase())
    );

    resDiv.innerHTML = "";
    if (filtrados.length > 0) {
        filtrados.forEach(t => {
            const btn = document.createElement("button");
            btn.type = "button";
            btn.className = "list-group-item list-group-item-action text-dark py-2 fw-bold border-bottom";
            btn.style.fontSize = "12px";
            btn.innerHTML = `<i class="fas fa-plus text-primary me-2"></i>${escaparHtml(t.descripcion)}`;
            btn.onclick = () => agregarTrabajo(t);
            resDiv.appendChild(btn);
        });
        resDiv.classList.remove("d-none");
    } else {
        resDiv.innerHTML = '<div class="list-group-item text-muted py-2 bg-light" style="font-size: 12px;">No se encontraron coincidencias.</div>';
        resDiv.classList.remove("d-none");
    }
}

function agregarTrabajo(trabajo) {
    if (trabajosAgregados.find(t => Number(t.id_trabajo) === Number(trabajo.id_trabajo))) {
        Swal.fire("Aviso", "Este trabajo ya fue añadido a la lista.", "info");
        return;
    }

    trabajosAgregados.push(trabajo);
    renderizarTrabajos();

    const inputBusq = document.getElementById("buscar_trabajo");
    const resDiv = document.getElementById("resultados_trabajos");
    if (inputBusq) {
        inputBusq.value = "";
        inputBusq.focus();
    }
    if (resDiv) resDiv.classList.add("d-none");
}

function eliminarTrabajo(id) {
    trabajosAgregados = trabajosAgregados.filter(t => parseInt(t.id_trabajo, 10) !== parseInt(id, 10));
    renderizarTrabajos();
}

function renderizarTrabajos() {
    const contenedor = document.getElementById("lista_trabajos_agregados");
    if (!contenedor) return;
    contenedor.innerHTML = "";

    if (trabajosAgregados.length === 0) {
        contenedor.innerHTML = '<span class="text-muted w-100 text-center pt-1" style="font-style: italic;">No se han añadido trabajos específicos.</span>';
        return;
    }

    trabajosAgregados.forEach(t => {
        const badge = document.createElement("span");
        badge.className = "badge bg-primary d-flex align-items-center py-1 px-2 fw-normal rounded me-1 mb-1";
        badge.style.fontSize = "11px";
        badge.innerHTML = `
            ${escaparHtml(t.descripcion)}
            <button type="button" class="btn-close btn-close-white ms-2" style="font-size: 8px;" aria-label="Eliminar"></button>
            <input type="hidden" name="trabajos[]" value="${t.id_trabajo}">
        `;
        badge.querySelector(".btn-close").addEventListener("click", () => {
            eliminarTrabajo(t.id_trabajo);
        });
        contenedor.appendChild(badge);
    });
}

document.getElementById("formulario_inspeccion").addEventListener("submit", function (e) {
    e.preventDefault();

    const idVehiculo = document.getElementById("id_vehiculo").value;
    const idAsesor = document.getElementById("id_empleado").value;
    const idOrdenPrevia = document.getElementById("id_orden") ? document.getElementById("id_orden").value : "";
    const idInspCurso = document.getElementById("id_inspeccion") ? document.getElementById("id_inspeccion").value : "";

    if (!idVehiculo || !idAsesor) {
        Swal.fire({
            title: "Datos Incompletos",
            text: "Debe seleccionar el vehículo y un Asesor Técnico responsable de la inspección.",
            icon: "warning",
            confirmButtonColor: "#1a73e8"
        });
        return;
    }

    if (!idOrdenPrevia && !idInspCurso) {
        const vehHoja = vehiculosClienteCache.find(v => String(v.id_vehiculo) === String(idVehiculo));
        if (vehHoja && Number(vehHoja.id_orden_activa || 0) > 0) {
            const placaTxt = vehHoja.placa || `#${vehHoja.id_vehiculo}`;
            Swal.fire("Orden Activa", `El vehículo [${placaTxt}] ya tiene la orden activa ORD-${vehHoja.id_orden_activa} en proceso.`, "warning");
            return;
        }
    }

    if (!validarSeleccionAsesorUI(idAsesor)) {
        return;
    }

    Swal.fire({
        title: "¿Guardar Inspección?",
        text: "Se registrarán los hallazgos, tiempos laborables y trabajos solicitados para este vehículo.",
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: "#28a745",
        cancelButtonColor: "#d33",
        confirmButtonText: "Sí, guardar",
        cancelButtonText: "Revisar"
    }).then((result) => {
        if (!result.isConfirmed) return;

        Swal.fire({
            title: "Procesando...",
            text: "Guardando reporte técnico y hallazgos",
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading(); }
        });

        const formData = new FormData(this);
        if (document.getElementById("id_vehiculo").disabled) {
            formData.set("id_vehiculo", document.getElementById("id_vehiculo").value);
        }

        fetch(`${API_INSPECCION}?action=guardar`, {
            method: "POST",
            body: formData
        })
            .then(res => res.json())
            .then(data => {
                Swal.close();
                if (data.success) {
                    Swal.fire({
                        title: "¡Inspección Guardada!",
                        text: data.message,
                        icon: "success",
                        confirmButtonColor: "#1a73e8"
                    }).then(() => {
                        window.location.href = "MInspeccion.php";
                    });
                } else {
                    Swal.fire("Error", data.message, "error");
                }
            })
            .catch(() => {
                Swal.close();
                Swal.fire("Error Crítico", "Fallo de conexión al servidor.", "error");
            });
    });
});
