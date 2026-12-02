let cacheOrdenes = [];
let cacheBahias = [];
let cacheBahiaEspecialidades = {};
let cacheOcupacionesBahia = {};
let cacheOcupacionesBahiaDetalle = {};
let cacheMecanicos = [];
let cacheMaquinaria = [];
let cacheRepuestos = [];
let cacheServicioEspecialidades = {};
let cacheTareasOperativas = [];
let cacheOrdenesOperativas = [];
let ordenesColapsadas = {};
let serviciosPendientesAuto = [];
let seleccionAutoActual = null;
let mecanicosSeleccionados = [];
let maquinariaSeleccionada = [];
let motivoAnulacionEdicion = "";
let idVehiculoOrdenManual = 0;
let idBahiaPreseleccionadaEdicion = null;

const API_TIEMPOS = "../../modules/Taller/Archivo_Tiempos.php";

document.addEventListener("DOMContentLoaded", () => {
    configurarNavegacionTabs();

    verificarTimeouts(false).finally(() => {
        refrescarTableros();
        cargarDependencias();
    });

    const selTipoServicio = document.getElementById("id_tipo_servicio");
    const lblPrecioSugerido = document.getElementById("lbl_precio_sugerido");
    if (selTipoServicio) {
        selTipoServicio.addEventListener("change", function () {
            const opt = this.options[this.selectedIndex];
            const precioSugerido = opt ? opt.getAttribute("data-precio") : null;
            if (lblPrecioSugerido) {
                lblPrecioSugerido.innerHTML = precioSugerido && parseFloat(precioSugerido) >= 0
                    ? `Sugerido por servicio: <span class="fw-bold text-success">RD$ ${parseFloat(precioSugerido).toFixed(2)}</span>`
                    : `Sugerido por servicio: <span class="fw-bold text-muted">N/A</span>`;
            }
            renderizarInfoEspecialidadServicio(this.value);
            actualizarSelectorBahiasManual(idBahiaPreseleccionadaEdicion);
            idBahiaPreseleccionadaEdicion = null;
            renderizarBadgesMecanicosSeleccionados();
            evaluarBloqueAnulacionEspecialidad();
        });
    }

    const selAuto = document.getElementById("sel_servicio_pendiente_auto");
    if (selAuto) {
        selAuto.addEventListener("change", function () {
            if (!this.value) {
                document.getElementById("panel_evaluacion_auto").classList.add("d-none");
                document.getElementById("btnConfirmarAuto").disabled = true;
                seleccionAutoActual = null;
                return;
            }
            const [idOrden, idTipoServicio, idTareaCola] = this.value.split("|").map(v => parseInt(v || "0", 10));
            previsualizarRankingAuto(idOrden, idTipoServicio, idTareaCola || 0);
        });
    }

    const selTipoPausa = document.getElementById("tipo_pausa");
    const selCausaProl = document.getElementById("causa_prolongada");
    if (selTipoPausa) {
        selTipoPausa.addEventListener("change", actualizarVisibilidadCamposPausa);
    }
    if (selCausaProl) {
        selCausaProl.addEventListener("change", actualizarVisibilidadCamposPausa);
    }

    const txtFiltroRep = document.getElementById("txt_filtrar_repuesto_pausa");
    if (txtFiltroRep) {
        txtFiltroRep.addEventListener("input", function () {
            renderizarSelectRepuestosPausa(this.value);
        });
    }

    const txtFiltroOrden = document.getElementById("txt_filtro_tareas_orden");
    if (txtFiltroOrden) {
        txtFiltroOrden.addEventListener("input", renderizarTablaTareasAgrupadas);
    }

    const selFiltroEstadoOrden = document.getElementById("sel_filtro_estado_orden");
    if (selFiltroEstadoOrden) {
        selFiltroEstadoOrden.addEventListener("change", renderizarTablaTareasAgrupadas);
    }

    configurarBuscadoresManuales();
    configurarFormularios();
});

function configurarNavegacionTabs() {
    const botones = document.querySelectorAll("#tabsTiemposTaller [data-bs-toggle='tab']");
    botones.forEach(btn => {
        btn.addEventListener("click", function () {
            botones.forEach(b => {
                b.classList.remove("active", "text-dark");
                b.classList.add("text-primary");
            });
            this.classList.add("active", "text-dark");
            this.classList.remove("text-primary");

            const targetSel = this.getAttribute("data-bs-target");
            document.querySelectorAll("#pane-tareas-piso, #pane-cola-trabajo").forEach(p => {
                p.classList.remove("show", "active");
            });
            const pane = document.querySelector(targetSel);
            if (pane) {
                pane.classList.add("show", "active");
            }
            if (targetSel === "#pane-cola-trabajo") {
                cargarColaTrabajo();
            }
        });
    });

    if (window.location.hash === "#cola") {
        const btnCola = document.getElementById("btn-tab-cola");
        if (btnCola) btnCola.click();
    }
}

function refrescarTableros() {
    listar();
    cargarColaTrabajo();
}

function configurarBuscadoresManuales() {
    const txtOrden = document.getElementById("txt_buscar_orden");
    const listaOrdenes = document.getElementById("lista_ordenes");
    const hiddenOrden = document.getElementById("id_orden");

    if (txtOrden) {
        txtOrden.addEventListener("input", function () {
            const busca = this.value.toLowerCase().trim();
            listaOrdenes.innerHTML = "";

            if (busca.length < 1) {
                listaOrdenes.classList.add("d-none");
                document.getElementById("info_orden_seleccionada").classList.add("d-none");
                hiddenOrden.value = "";
                idVehiculoOrdenManual = 0;
                cargarServiciosPorOrden("");
                return;
            }

            const filtrados = cacheOrdenes.filter(o =>
                `ord-${o.id_orden}`.includes(busca) ||
                (o.descripcion && o.descripcion.toLowerCase().includes(busca)) ||
                (o.cliente && o.cliente.toLowerCase().includes(busca)) ||
                (o.vehiculo && o.vehiculo.toLowerCase().includes(busca))
            );

            listaOrdenes.classList.remove("d-none");
            if (filtrados.length > 0) {
                filtrados.forEach(o => {
                    const li = document.createElement("li");
                    li.className = "list-group-item list-group-item-action py-2";
                    li.style.cursor = "pointer";
                    li.innerHTML = `
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-primary">ORD-${o.id_orden}</span>
                            <small class="text-muted">${o.descripcion || "Sin descripción"}</small>
                        </div>
                        <div class="small mt-1">
                            <i class="fas fa-user text-secondary"></i> ${o.cliente} |
                            <i class="fas fa-car text-secondary"></i> ${o.vehiculo}
                        </div>`;
                    li.onclick = () => {
                        txtOrden.value = `ORD-${o.id_orden} - ${o.descripcion || ""}`;
                        hiddenOrden.value = o.id_orden;
                        idVehiculoOrdenManual = Number(o.id_vehiculo || 0);
                        listaOrdenes.classList.add("d-none");
                        document.getElementById("info_orden_seleccionada").classList.remove("d-none");
                        document.getElementById("lbl_orden_cliente").innerText = o.cliente;
                        document.getElementById("lbl_orden_vehiculo").innerText = o.vehiculo;
                        cargarServiciosPorOrden(o.id_orden, null, 0);
                    };
                    listaOrdenes.appendChild(li);
                });
            } else {
                listaOrdenes.innerHTML = `<li class="list-group-item text-muted">No hay órdenes disponibles...</li>`;
                hiddenOrden.value = "";
                idVehiculoOrdenManual = 0;
                document.getElementById("info_orden_seleccionada").classList.add("d-none");
                cargarServiciosPorOrden("");
            }
        });
    }

    const txtMecanico = document.getElementById("txt_buscar_empleado");
    const listaMecanico = document.getElementById("lista_empleado");
    const hiddenMecanicoTemp = document.getElementById("id_empleado_temp");

    if (txtMecanico) {
        const mostrarOpcionesMecanicos = filtroTexto => {
            const busca = (filtroTexto || "").toLowerCase().trim();
            listaMecanico.innerHTML = "";

            const puestosPermitidos = new Set(["mecanico", "tec. mecanica"]);
            const filtrados = cacheMecanicos.filter(m => {
                const puestoNorm = String(m.puesto || "").toLowerCase().trim();
                if (puestoNorm && !puestosPermitidos.has(puestoNorm)) {
                    return false;
                }
                if (!busca) return true;
                const espNombres = (m.especialidades || []).map(e => e.nombre.toLowerCase()).join(" ");
                return m.nombre_completo.toLowerCase().includes(busca) || espNombres.includes(busca) || puestoNorm.includes(busca);
            });

            if (filtrados.length === 0) {
                listaMecanico.innerHTML = `<li class="list-group-item text-muted small py-2">No se encontraron mecánicos de piso disponibles...</li>`;
                listaMecanico.classList.remove("d-none");
                return;
            }

            const obligatorias = obtenerEspecialidadesObligatoriasServicioActual();
            listaMecanico.classList.remove("d-none");

            filtrados.forEach(m => {
                const espArr = m.especialidades || [];
                const textoEsp = espArr.length > 0 ? espArr.map(e => e.nombre).join(", ") : "Sin especialidad registrada";
                const faltantes = obtenerFaltantesMecanico(m, obligatorias);
                const incumple = obligatorias.length > 0 && faltantes.length > 0;

                let estadoEspHtml = "";
                if (obligatorias.length > 0) {
                    estadoEspHtml = incumple
                        ? `<span class="badge bg-warning text-dark border border-danger ms-2"><i class="fas fa-exclamation-triangle text-danger me-1"></i>Sin esp. obligatoria</span>`
                        : `<span class="badge bg-success-subtle text-success border border-success-subtle ms-2"><i class="fas fa-check me-1"></i>Cumple especialidad</span>`;
                }

                const puestoBadge = m.puesto
                    ? `<span class="badge bg-light text-dark border ms-1" style="font-size:0.68rem;">${escaparHtml(m.puesto)}</span>`
                    : "";

                const li = document.createElement("li");
                li.className = `list-group-item list-group-item-action py-2 ${incumple ? "list-group-item-warning" : ""}`;
                li.style.cursor = "pointer";
                li.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <span class="fw-semibold text-dark">${escaparHtml(m.nombre_completo)}</span>
                            ${puestoBadge}
                        </div>
                        ${estadoEspHtml}
                    </div>
                    <small class="text-muted d-block"><i class="fas fa-certificate me-1"></i>${escaparHtml(textoEsp)}</small>`;
                li.onclick = () => {
                    txtMecanico.value = m.nombre_completo;
                    hiddenMecanicoTemp.value = m.id_empleado;
                    listaMecanico.classList.add("d-none");
                };
                listaMecanico.appendChild(li);
            });
        };

        txtMecanico.addEventListener("focus", function () {
            mostrarOpcionesMecanicos(this.value);
        });
        txtMecanico.addEventListener("input", function () {
            hiddenMecanicoTemp.value = "";
            mostrarOpcionesMecanicos(this.value);
        });
    }

    const txtMaquinaria = document.getElementById("txt_buscar_maquinaria");
    const listaMaquinaria = document.getElementById("lista_maquinaria");
    const hiddenMaquinariaTemp = document.getElementById("id_maquinaria_temp");

    if (txtMaquinaria) {
        txtMaquinaria.addEventListener("input", function () {
            const busca = this.value.toLowerCase().trim();
            listaMaquinaria.innerHTML = "";
            if (busca.length < 1) {
                listaMaquinaria.classList.add("d-none");
                return;
            }
            const filtrados = cacheMaquinaria.filter(m => m.nombre.toLowerCase().includes(busca));
            if (filtrados.length > 0) {
                listaMaquinaria.classList.remove("d-none");
                filtrados.forEach(m => {
                    const bloqueada = Number(m.en_uso) === 1;
                    const li = document.createElement("li");
                    li.className = "list-group-item list-group-item-action py-1";
                    if (bloqueada) {
                        li.classList.add("text-muted");
                        li.style.cursor = "not-allowed";
                        li.innerHTML = `🔴 ${m.nombre} (En Uso)`;
                    } else {
                        li.style.cursor = "pointer";
                        li.innerHTML = `🟢 ${m.nombre}`;
                        li.onclick = () => {
                            txtMaquinaria.value = m.nombre;
                            hiddenMaquinariaTemp.value = m.id_maquinaria;
                            listaMaquinaria.classList.add("d-none");
                        };
                    }
                    listaMaquinaria.appendChild(li);
                });
            } else {
                listaMaquinaria.classList.add("d-none");
            }
        });
    }

    document.addEventListener("click", e => {
        if (txtOrden && !txtOrden.contains(e.target)) listaOrdenes.classList.add("d-none");
        if (txtMecanico && !txtMecanico.contains(e.target)) listaMecanico.classList.add("d-none");
        if (txtMaquinaria && !txtMaquinaria.contains(e.target)) listaMaquinaria.classList.add("d-none");
    });
}

function configurarFormularios() {
    const formAsig = document.getElementById("formAsignacion");
    if (formAsig) {
        formAsig.addEventListener("submit", function (e) {
            e.preventDefault();
            const modalAsigEl = document.getElementById("modalAsignacion");

            if (!document.getElementById("id_orden").value) {
                Swal.fire({ title: "Atención", text: "Seleccione una orden válida.", icon: "warning", target: modalAsigEl });
                return;
            }
            if (!document.getElementById("id_tipo_servicio").value) {
                Swal.fire({ title: "Atención", text: "Seleccione un servicio de la orden.", icon: "warning", target: modalAsigEl });
                return;
            }
            if (!document.getElementById("id_bahia").value) {
                Swal.fire({ title: "Atención", text: "Seleccione una bahía de Mecánica.", icon: "warning", target: modalAsigEl });
                return;
            }
            if (!document.getElementById("id_precio").value) {
                Swal.fire({ title: "Atención", text: "Seleccione una tarifa a aplicar.", icon: "warning", target: modalAsigEl });
                return;
            }
            if (mecanicosSeleccionados.length === 0) {
                Swal.fire({ title: "Atención", text: "Asigne al menos un mecánico de piso.", icon: "warning", target: modalAsigEl });
                return;
            }

            const incumplimientos = obtenerIncumplimientosSeleccionados();
            const chkForzar = document.getElementById("forzar_especialidad");
            const txtMotivoAnul = document.getElementById("motivo_anulacion");

            if (incumplimientos.length > 0) {
                evaluarBloqueAnulacionEspecialidad();
                if (!chkForzar || !chkForzar.checked) {
                    Swal.fire({
                        title: "Autorización Requerida",
                        text: "Debe marcar la casilla de Autorización de Jefe de Taller para forzar la asignación sin especialidad obligatoria.",
                        icon: "warning",
                        target: modalAsigEl
                    });
                    return;
                }
                const motivoLimpio = (txtMotivoAnul ? txtMotivoAnul.value : "").trim().replace(/\s+/g, " ");
                if (motivoLimpio.length < 10) {
                    Swal.fire({
                        title: "Motivo Insuficiente",
                        text: "Escriba un motivo de anulación válido de al menos 10 caracteres.",
                        icon: "warning",
                        target: modalAsigEl
                    });
                    return;
                }
            }

            const formData = new FormData(this);
            if (document.getElementById("id_tipo_servicio").disabled) {
                formData.append("id_tipo_servicio", document.getElementById("id_tipo_servicio").value);
            }
            formData.set("forzar_especialidad", incumplimientos.length > 0 && chkForzar && chkForzar.checked ? "1" : "0");
            formData.set("motivo_anulacion", incumplimientos.length > 0 && txtMotivoAnul ? txtMotivoAnul.value.trim() : "");
            formData.append("mecanicos", JSON.stringify(mecanicosSeleccionados));
            formData.append("maquinarias", JSON.stringify(maquinariaSeleccionada));

            fetch(`${API_TIEMPOS}?action=guardar_asignacion`, { method: "POST", body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        cerrarModalAsignacion();
                        refrescarTableros();
                        cargarDependencias();
                        Swal.fire("Éxito", data.message, "success");
                    } else {
                        if (data.requiere_anulacion) {
                            evaluarBloqueAnulacionEspecialidad();
                        }
                        Swal.fire({ title: "Atención", text: data.message, icon: "warning", target: modalAsigEl });
                    }
                });
        });
    }

    const formPausa = document.getElementById("formPausa");
    if (formPausa) {
        formPausa.addEventListener("submit", function (e) {
            e.preventDefault();
            const tipo = document.getElementById("tipo_pausa").value;
            const causa = document.getElementById("causa_prolongada").value;
            const motivo = document.getElementById("motivo_pausa").value.trim();
            const idArt = document.getElementById("id_articulo_espera").value;

            const modalPausaEl = document.getElementById("modalPausa");
            if (!motivo) {
                Swal.fire({
                    title: "Atención",
                    text: "Indique el motivo de la pausa.",
                    icon: "warning",
                    target: modalPausaEl
                });
                return;
            }

            const motivoNormalizado = motivo.normalize("NFD").replace(/[\u0300-\u036f]/g, "");
            if (/cotiz|presupuest/i.test(motivoNormalizado)) {
                Swal.fire({
                    title: "Operación Denegada",
                    text: "No se puede pausar un trabajo por cotización; las cotizaciones son previas a la orden de servicio.",
                    icon: "error",
                    target: modalPausaEl
                });
                return;
            }

            if (tipo === "Prolongada" && causa === "repuesto" && !idArt) {
                Swal.fire({
                    title: "Atención",
                    text: "Seleccione el repuesto esperado para vincular la recepción automática.",
                    icon: "warning",
                    target: modalPausaEl
                });
                return;
            }

            const fd = new FormData();
            fd.append("id_tarea", document.getElementById("id_tarea_pausa").value);
            fd.append("tipo_pausa", tipo);
            fd.append("motivo_pausa", motivo);
            if (tipo === "Prolongada" && causa === "repuesto" && idArt) {
                fd.append("id_articulo_espera", idArt);
            }

            fetch(`${API_TIEMPOS}?action=pausar_tiempo`, { method: "POST", body: fd })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        cerrarModalUI("modalPausa");
                        refrescarTableros();
                        cargarDependencias();
                        Swal.fire("Pausa Registrada", data.message, "success");
                    } else {
                        Swal.fire({
                            title: "Operación Denegada",
                            text: data.message,
                            icon: "error",
                            target: modalPausaEl
                        });
                    }
                });
        });
    }

    const formTiempos = document.getElementById("formTiempos");
    if (formTiempos) {
        formTiempos.addEventListener("submit", function (e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch(`${API_TIEMPOS}?action=finalizar_tiempo`, { method: "POST", body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        cerrarModalTiempos();
                        refrescarTableros();
                        cargarDependencias();
                        const tieneUrgentes = Array.isArray(data.reanudaciones_urgentes) && data.reanudaciones_urgentes.length > 0;
                        Swal.fire({
                            title: tieneUrgentes ? "Trabajo Finalizado — Atención Prioridad 1" : "Completado",
                            text: data.message,
                            icon: tieneUrgentes ? "info" : "success"
                        });
                    } else {
                        Swal.fire("Error", data.message, "error");
                    }
                });
        });
    }
}

function renderizarMecanicosConRoles(a) {
    if (!a.mecanicos_detalle) {
        if (a.mecanicos_nombres) {
            return `<span class="fw-semibold text-dark">${escaparHtml(a.mecanicos_nombres)}</span>`;
        }
        return `<span class="text-muted fst-italic">En espera de técnico</span>`;
    }

    const entradas = String(a.mecanicos_detalle)
        .split(";;")
        .map(raw => {
            const partes = raw.split("|");
            return {
                id: partes[0] || "",
                nombre: (partes[1] || "").trim(),
                rol: partes[2] || "Principal",
                participacion: partes[3] || "Asignado"
            };
        })
        .filter(item => item.nombre !== "");

    if (entradas.length === 0) {
        return `<span class="text-muted fst-italic">En espera de técnico</span>`;
    }

    const mostrarRoles = entradas.length > 1;
    return entradas.map(m => {
        if (!mostrarRoles) {
            return `<span class="fw-semibold text-dark">${escaparHtml(m.nombre)}</span>`;
        }
        const rolCls = m.rol === "Principal"
            ? "bg-primary-subtle text-primary border border-primary-subtle"
            : "bg-secondary-subtle text-secondary border border-secondary-subtle";
        return `
            <div class="mb-1">
                <span class="fw-semibold text-dark">${escaparHtml(m.nombre)}</span>
                <span class="badge ${rolCls} ms-1" style="font-size:0.68rem;">${escaparHtml(m.rol)}</span>
            </div>`;
    }).join("");
}

function formatearDuracionHorasMin(minutos) {
    const m = Math.max(0, parseInt(minutos || 0, 10));
    if (m < 60) {
        return `${m} min`;
    }
    const horas = Math.floor(m / 60);
    const mins = m % 60;
    return mins > 0
        ? `${horas}h ${mins}m (${m} min)`
        : `${horas}h (${m} min)`;
}

function construirGruposOrdenes(listaTareas, ordenesBackend) {
    if (Array.isArray(ordenesBackend) && ordenesBackend.length > 0) {
        return ordenesBackend.map(o => ({
            ...o,
            id_orden: parseInt(o.id_orden, 10),
            tareas: Array.isArray(o.tareas) ? o.tareas : []
        }));
    }

    const mapa = new Map();
    listaTareas.forEach(t => {
        const idOrd = parseInt(t.id_orden, 10);
        if (!mapa.has(idOrd)) {
            mapa.set(idOrd, {
                id_orden: idOrd,
                cliente: t.cliente || "",
                vehiculo: t.vehiculo || "",
                placa: t.placa || "",
                orden_desc: t.orden_desc || "",
                tiempo_estimado_total_min: parseInt(t.tiempo_estimado_total_min ?? 0, 10),
                tiempo_real_total_min: parseInt(t.tiempo_real_total_min ?? 0, 10),
                tiempo_real_efectivo_total_min: parseInt(t.tiempo_real_efectivo_total_min ?? t.tiempo_real_total_min ?? 0, 10),
                tareas_totales: parseInt(t.tareas_totales ?? 0, 10),
                tareas_completadas: parseInt(t.tareas_completadas ?? 0, 10),
                orden_completada: Boolean(t.orden_completada),
                fecha_fin_estimada_orden: t.fecha_fin_estimada_orden || null,
                fecha_fin_estimada_orden_fmt: t.fecha_fin_estimada_orden_fmt || "",
                fecha_fin_estimada_orden_larga_fmt: t.fecha_fin_estimada_orden_larga_fmt || "",
                es_fin_orden_proyectado: Boolean(t.es_fin_orden_proyectado),
                tareas: []
            });
        }
        mapa.get(idOrd).tareas.push(t);
    });

    const grupos = Array.from(mapa.values());
    grupos.forEach(g => {
        g.tareas.sort((a, b) => parseInt(a.id_tarea, 10) - parseInt(b.id_tarea, 10));
        if (!g.tareas_totales) {
            g.tareas_totales = g.tareas.length;
            g.tareas_completadas = g.tareas.filter(x => x.estado_tarea === "Completado").length;
            g.tiempo_estimado_total_min = g.tareas.reduce((acc, x) => acc + parseInt(x.tiempo_estimado_min || 0, 10), 0);
            g.tiempo_real_total_min = g.tareas.reduce((acc, x) => acc + parseInt(x.tiempo_real_min || 0, 10), 0);
            g.tiempo_real_efectivo_total_min = g.tareas.reduce((acc, x) => acc + parseInt(x.tiempo_real_efectivo_actual ?? x.tiempo_real_min ?? 0, 10), 0);
            g.orden_completada = g.tareas_totales > 0 && g.tareas_completadas >= g.tareas_totales;
        }
    });

    grupos.sort((a, b) => {
        const ga = a.orden_completada ? 1 : 0;
        const gb = b.orden_completada ? 1 : 0;
        if (ga !== gb) return ga - gb;
        return b.id_orden - a.id_orden;
    });

    return grupos;
}

function alternarColapsoOrden(idOrden) {
    const key = String(idOrden);
    ordenesColapsadas[key] = !ordenesColapsadas[key];
    renderizarTablaTareasAgrupadas();
}

function cambiarColapsoTodasOrdenes(colapsar) {
    cacheOrdenesOperativas.forEach(ord => {
        ordenesColapsadas[String(ord.id_orden)] = Boolean(colapsar);
    });
    renderizarTablaTareasAgrupadas();
}

function listar() {
    fetch(`${API_TIEMPOS}?action=listar`)
        .then(res => res.json())
        .then(data => {
            const lista = data.success && Array.isArray(data.data) ? data.data : [];
            const ordenes = data.success && Array.isArray(data.ordenes) ? data.ordenes : [];

            cacheTareasOperativas = lista;
            cacheOrdenesOperativas = construirGruposOrdenes(lista, ordenes);

            const hayActivas = cacheOrdenesOperativas.some(o => !o.orden_completada);
            cacheOrdenesOperativas.forEach(ord => {
                const key = String(ord.id_orden);
                if (ordenesColapsadas[key] === undefined) {
                    ordenesColapsadas[key] = ord.orden_completada && hayActivas;
                }
            });

            const badgeTotal = document.getElementById("badge_total_tareas");
            if (badgeTotal) {
                badgeTotal.textContent = String(lista.length);
            }

            renderizarTablaTareasAgrupadas();
        });
}

function renderizarTablaTareasAgrupadas() {
    const tbody = document.getElementById("cuerpoTablaAsignaciones");
    if (!tbody) return;
    tbody.innerHTML = "";

    if (cacheOrdenesOperativas.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">No hay tareas registradas en esta sucursal.</td></tr>`;
        return;
    }

    const txtInput = document.getElementById("txt_filtro_tareas_orden");
    const selEstado = document.getElementById("sel_filtro_estado_orden");
    const termino = txtInput ? txtInput.value.toLowerCase().trim() : "";
    const filtroEstado = selEstado ? selEstado.value : "todas";
    const hayFiltroActivo = termino !== "" || filtroEstado !== "todas";

    const gruposFiltrados = [];
    cacheOrdenesOperativas.forEach(ord => {
        if (filtroEstado === "ordenes_activas" && ord.orden_completada) {
            return;
        }
        if (filtroEstado === "ordenes_completadas" && !ord.orden_completada) {
            return;
        }

        const textoCabecera = `ord-${ord.id_orden} ${ord.id_orden} ${ord.cliente || ""} ${ord.vehiculo || ""} ${ord.placa || ""} ${ord.orden_desc || ""}`.toLowerCase();
        const coincideCabecera = !termino || textoCabecera.includes(termino);

        const tareasVisibles = (ord.tareas || []).filter(t => {
            if (
                filtroEstado !== "todas" &&
                filtroEstado !== "ordenes_activas" &&
                filtroEstado !== "ordenes_completadas" &&
                t.estado_tarea !== filtroEstado
            ) {
                return false;
            }

            if (!termino || coincideCabecera) {
                return true;
            }

            const textoTarea = `#${t.id_tarea} ${t.servicio || ""} ${t.bahia_nombre || ""} ${t.mecanicos_nombres || ""} ${t.estado_tarea || ""} ${t.prioridad || ""}`.toLowerCase();
            return textoTarea.includes(termino);
        });

        if (tareasVisibles.length > 0) {
            gruposFiltrados.push({
                orden: ord,
                tareas: tareasVisibles
            });
        }
    });

    if (gruposFiltrados.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-muted">Ninguna orden o tarea coincide con el filtro aplicado.</td></tr>`;
        return;
    }

    gruposFiltrados.forEach(({ orden, tareas }) => {
        const keyOrd = String(orden.id_orden);
        const estaColapsada = hayFiltroActivo ? false : Boolean(ordenesColapsadas[keyOrd]);
        const iconoChevron = estaColapsada ? "fa-chevron-right" : "fa-chevron-down";

        const placaBadge = orden.placa
            ? ` <span class="badge bg-dark font-monospace ms-1">[${escaparHtml(orden.placa)}]</span>`
            : "";
        const vehiculoTexto = orden.vehiculo ? escaparHtml(orden.vehiculo) : "Vehículo no especificado";
        const clienteTexto = orden.cliente ? escaparHtml(orden.cliente) : "Cliente no especificado";

        const totalT = parseInt(orden.tareas_totales || tareas.length, 10);
        const compT = parseInt(orden.tareas_completadas || 0, 10);
        const clsAvance = orden.orden_completada
            ? "bg-success"
            : (compT > 0 ? "bg-primary" : "bg-secondary");

        const estTotalFmt = formatearDuracionHorasMin(orden.tiempo_estimado_total_min);
        const realTotalMin = parseInt(orden.tiempo_real_efectivo_total_min ?? orden.tiempo_real_total_min ?? 0, 10);
        const realTotalFmt = formatearDuracionHorasMin(realTotalMin);
        const clsRealOrden = orden.tiempo_estimado_total_min > 0 && realTotalMin > orden.tiempo_estimado_total_min
            ? "text-danger fw-bold"
            : "text-success fw-bold";

        const finOrdEtiqueta = orden.fecha_fin_estimada_orden_fmt
            ? `${escaparHtml(orden.fecha_fin_estimada_orden_fmt)}${orden.es_fin_orden_proyectado ? " (Proy.)" : ""}`
            : "Pendiente";
        const finOrdTooltip = orden.fecha_fin_estimada_orden_larga_fmt
            ? `Horario laborable (08:00–18:00 Lun–Sáb): ${orden.fecha_fin_estimada_orden_larga_fmt}`
            : "Calculado sobre jornada laborable";

        const trHeader = document.createElement("tr");
        trHeader.className = `fila-cabecera-orden ${orden.orden_completada ? "orden-completada" : ""}`;
        trHeader.innerHTML = `
            <td colspan="8" class="py-2 px-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-white bg-white border py-0 px-2 shadow-sm" onclick="alternarColapsoOrden(${orden.id_orden})" title="${estaColapsada ? "Expandir tareas de la orden" : "Contraer tareas de la orden"}">
                            <i class="fas ${iconoChevron} text-secondary"></i>
                        </button>
                        <span class="badge ${orden.orden_completada ? "bg-success" : "bg-primary"} fs-6 px-2 py-1">ORD-${orden.id_orden}</span>
                        <span class="fw-bold text-dark"><i class="fas fa-user text-secondary me-1"></i>${clienteTexto}</span>
                        <span class="text-muted">|</span>
                        <span class="fw-semibold text-dark"><i class="fas fa-car text-primary me-1"></i>${vehiculoTexto}${placaBadge}</span>
                        <span class="badge ${clsAvance} ms-1">${compT}/${totalT} completadas</span>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3 small">
                        <div class="bg-white border rounded px-2 py-1 shadow-sm">
                            <span class="text-muted">Est. Total:</span>
                            <strong class="text-dark ms-1">${escaparHtml(estTotalFmt)}</strong>
                        </div>
                        <div class="bg-white border rounded px-2 py-1 shadow-sm">
                            <span class="text-muted">Real Total:</span>
                            <span class="${clsRealOrden} ms-1">${escaparHtml(realTotalFmt)}</span>
                        </div>
                        <div class="bg-white border rounded px-2 py-1 shadow-sm" data-bs-toggle="tooltip" title="${escaparHtml(finOrdTooltip)}">
                            <i class="far fa-calendar-check text-primary me-1"></i>
                            <span class="text-muted">Fin Est. Orden:</span>
                            <strong class="text-primary ms-1">${finOrdEtiqueta}</strong>
                        </div>
                    </div>
                </div>
            </td>
        `;
        tbody.appendChild(trHeader);

        if (estaColapsada) {
            return;
        }

        tareas.forEach(a => {
            const badgeEstado = renderizarBadgeEstado(a);
            const botones = renderizarBotonesControl(a);
            const mecanicosHtml = renderizarMecanicosConRoles(a);
            const modoBadge = a.modo_asignacion === "Automatica"
                ? `<span class="badge bg-success-subtle text-success border border-success-subtle ms-1" style="font-size:0.68rem;">Auto${a.puntaje_calculado ? ` (${parseFloat(a.puntaje_calculado).toFixed(1)})` : ""}</span>`
                : `<span class="badge bg-light text-secondary border ms-1" style="font-size:0.68rem;">Manual</span>`;
            const anulacionBadge = a.modo_asignacion === "Manual" && a.motivo_anulacion
                ? `<span class="badge bg-warning text-dark border border-danger ms-1" style="font-size:0.68rem;cursor:help;" data-bs-toggle="tooltip" data-bs-placement="top" title="Excepción Jefe de Taller: ${escaparHtml(a.motivo_anulacion)}"><i class="fas fa-shield-alt text-danger me-1"></i>Anulación Esp.</span>`
                : "";
            const prioBadge = a.prioridad === "Urgente"
                ? `<span class="badge bg-danger ms-1" style="font-size:0.68rem;">Urgente</span>`
                : (a.prioridad === "Alta" ? `<span class="badge bg-warning text-dark ms-1" style="font-size:0.68rem;">Alta</span>` : "");
            const tempBadge = Number(a.es_temporal_pausa) === 1
                ? `<div class="small text-primary fw-bold" style="font-size:0.72rem;"><i class="fas fa-bolt me-1"></i>Temporal en pausa prol.</div>`
                : "";

            const minEst = parseInt(a.tiempo_estimado_min || 0, 10);
            const minRealGuardado = parseInt(a.tiempo_real_min || 0, 10);
            const minRealEfectivo = parseInt(a.tiempo_real_efectivo_actual ?? minRealGuardado, 10);
            const finEstTexto = a.fecha_fin_estimada_fmt
                ? `<div class="small text-primary fw-semibold" title="Jornada laborable 08:00–18:00 (Lun–Sáb): ${escaparHtml(a.fecha_fin_estimada_larga_fmt || a.fecha_fin_estimada_fmt)}"><i class="far fa-calendar-check me-1"></i>Fin Est.: ${escaparHtml(a.fecha_fin_estimada_fmt)}</div>`
                : `<div class="small text-muted">Fin Est.: Pendiente</div>`;

            const inicioTramo = a.hora_inicio_tramo_fmt || a.hora_inicio_fmt || "--:--";
            const finTramo = a.estado_tarea === "Completado"
                ? (a.hora_fin_fmt || a.hora_fin_tramo_fmt || "--:--")
                : (a.hora_fin_tramo_fmt || (a.estado_tarea === "En Curso" ? '<span class="text-info fw-semibold">Activo</span>' : "--:--"));

            const excedido = minEst > 0 && minRealEfectivo > minEst;
            const realCls = excedido
                ? "bg-danger-subtle text-danger border border-danger-subtle"
                : "bg-success-subtle text-success border border-success-subtle";
            const etiquetaVivo = a.estado_tarea === "En Curso" && minRealEfectivo !== minRealGuardado
                ? `<div class="text-muted" style="font-size:0.68rem;">Cerrado: ${minRealGuardado} min</div>`
                : "";

            const tr = document.createElement("tr");
            const clasesFila = ["fila-tarea-orden"];
            if (orden.orden_completada) {
                clasesFila.push("tarea-orden-completada");
            }
            if (a.estado_tarea === "Listo_Reanudar") {
                clasesFila.push("table-danger");
            }
            tr.className = clasesFila.join(" ");
            tr.innerHTML = `
                <td class="ps-4">
                    <div class="fw-bold text-dark">Tarea #${a.id_tarea}${prioBadge}</div>
                    <small class="text-muted">ORD-${a.id_orden}</small>
                    ${tempBadge}
                </td>
                <td>
                    <div class="fw-semibold">${escaparHtml(a.servicio)}</div>
                    <small class="text-muted"><i class="fas fa-warehouse me-1"></i>${escaparHtml(a.bahia_nombre || "Sin bahía reservada")}</small>
                </td>
                <td>
                    <div>${mecanicosHtml}</div>
                    <div class="mt-1">${modoBadge}${anulacionBadge}</div>
                </td>
                <td>${badgeEstado}</td>
                <td>
                    <div class="fw-bold text-dark">${minEst} min</div>
                    ${finEstTexto}
                </td>
                <td class="small">
                    <div><span class="text-muted">Ini:</span> <strong>${inicioTramo}</strong></div>
                    <div><span class="text-muted">Fin:</span> <strong>${finTramo}</strong></div>
                </td>
                <td class="text-center">
                    <span class="badge ${realCls} px-2 py-1">${minRealEfectivo} min</span>
                    ${etiquetaVivo}
                </td>
                <td class="text-center text-nowrap">${botones}</td>
            `;
            tbody.appendChild(tr);
        });
    });

    if (window.bootstrap && bootstrap.Tooltip) {
        tbody.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => new bootstrap.Tooltip(el));
    }
}

function cargarColaTrabajo() {
    fetch(`${API_TIEMPOS}?action=listar_cola_trabajo`)
        .then(res => res.json())
        .then(data => {
            const tbody = document.getElementById("cuerpoColaTrabajo");
            const badge = document.getElementById("badge_total_cola_trabajo");
            const lista = data.success && Array.isArray(data.data) ? data.data : [];

            if (badge) {
                badge.textContent = String(lista.length);
            }
            if (!tbody) return;
            tbody.innerHTML = "";

            if (lista.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="fas fa-check-circle text-success fs-4 d-block mb-2"></i>
                            No existen tareas esperando en <code>cola_trabajo</code> en este momento.
                        </td>
                    </tr>`;
                return;
            }

            lista.forEach(c => {
                const prioCls = c.prioridad === "Urgente"
                    ? "bg-danger"
                    : (c.prioridad === "Alta"
                        ? "bg-warning text-dark"
                        : (c.prioridad === "Baja" ? "bg-secondary" : "bg-primary"));

                const esperaTxt = formatearMinutosEspera(c.minutos_espera);
                const tr = document.createElement("tr");
                tr.innerHTML = `
                    <td class="ps-3 fw-bold text-dark">#${c.posicion}</td>
                    <td>
                        <div class="fw-bold text-primary">ORD-${c.id_orden}</div>
                        <div class="small text-dark">${escaparHtml(c.vehiculo)}</div>
                        <small class="text-muted">${escaparHtml(c.cliente)}</small>
                    </td>
                    <td>
                        <div class="fw-semibold text-dark">${escaparHtml(c.servicio)}</div>
                        <small class="text-muted">Est.: ${c.tiempo_estimado_min} min</small>
                    </td>
                    <td class="text-center">
                        <span class="badge ${prioCls}">${escaparHtml(c.prioridad)}</span>
                    </td>
                    <td>
                        <span class="badge bg-warning-subtle text-dark border border-warning">${escaparHtml(c.motivo_espera)}</span>
                    </td>
                    <td>
                        <div class="small text-dark">${escaparHtml(c.fecha_ingreso_fmt)}</div>
                        <span class="badge bg-light text-danger border"><i class="far fa-clock me-1"></i>En espera: ${esperaTxt}</span>
                    </td>
                    <td class="text-center text-nowrap">
                        <button class="btn btn-sm btn-success me-1 shadow-sm" onclick="abrirModalAsignacionAuto(${c.id_orden}, ${c.id_tipo_servicio}, ${c.id_tarea})" title="Evaluar Ranking y Despachar">
                            <i class="fas fa-robot me-1"></i>Evaluar
                        </button>
                        <button class="btn btn-sm btn-warning text-dark shadow-sm" onclick="editarAsignacion(${c.id_tarea})" title="Asignar Manualmente">
                            <i class="fas fa-user-edit"></i>
                        </button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        });
}

function renderizarBadgeEstado(a) {
    let html = "";
    switch (a.estado_tarea) {
        case "En Cola":
            html = `<span class="badge bg-dark"><i class="fas fa-hourglass-half me-1"></i>En Cola</span>`;
            if (a.motivo_espera_cola) {
                html += `<div class="small text-muted" style="font-size:0.7rem;">${escaparHtml(a.motivo_espera_cola)}</div>`;
            }
            break;
        case "Pendiente": {
            html = `<span class="badge bg-secondary"><i class="fas fa-clock me-1"></i>Pendiente</span>`;
            if (a.fecha_limite_confirmacion !== null && a.min_restantes_confirmacion !== null) {
                const minRest = parseInt(a.min_restantes_confirmacion, 10);
                const cls = minRest <= 0 ? "text-danger fw-bold" : "text-muted";
                const txt = minRest <= 0 ? "Confirmación vencida" : `Confirma en: ${minRest} min`;
                html += `<div class="small ${cls}" style="font-size:0.72rem;">${txt}</div>`;
            }
            break;
        }
        case "En Curso":
            html = `<span class="badge bg-info text-dark"><i class="fas fa-cog fa-spin me-1"></i>En Curso</span>`;
            break;
        case "Pausado_Corta":
            html = `<span class="badge bg-warning text-dark"><i class="fas fa-pause-circle me-1"></i>Pausado Corta</span>`;
            if (a.ultimo_motivo_pausa) {
                html += `<div class="small text-muted text-wrap" style="max-width:210px;font-size:0.72rem;">${escaparHtml(a.ultimo_motivo_pausa)}</div>`;
            }
            break;
        case "Pausado_Prolongada": {
            html = `<span class="badge text-white" style="background-color:#fd7e14;"><i class="fas fa-tools me-1"></i>Pausado Prolongada</span>`;
            const detalleEspera = a.id_articulo_espera
                ? `Repuesto: ${escaparHtml(a.articulo_espera_nombre || "#" + a.id_articulo_espera)}`
                : "Servicio Externo";
            html += `<div class="small fw-semibold text-dark" style="font-size:0.72rem;">${detalleEspera}</div>`;
            if (a.ultimo_motivo_pausa) {
                html += `<div class="small text-muted text-wrap" style="max-width:210px;font-size:0.7rem;">${escaparHtml(a.ultimo_motivo_pausa)}</div>`;
            }
            break;
        }
        case "Listo_Reanudar":
            html = `<span class="badge bg-danger"><i class="fas fa-bell me-1"></i>Listo Reanudar (P1)</span>`;
            if (a.articulo_espera_nombre) {
                html += `<div class="small text-danger fw-semibold" style="font-size:0.72rem;">Recibido: ${escaparHtml(a.articulo_espera_nombre)}</div>`;
            }
            break;
        case "Completado":
            html = `<span class="badge bg-success"><i class="fas fa-check me-1"></i>Completado</span>`;
            break;
        default:
            html = `<span class="badge bg-light text-dark border">${escaparHtml(a.estado_tarea)}</span>`;
    }
    return html;
}

function renderizarBotonesControl(a) {
    switch (a.estado_tarea) {
        case "En Cola":
            return `
                <button class="btn btn-sm btn-success me-1 shadow-sm" onclick="abrirModalAsignacionAuto(${a.id_orden}, ${a.id_tipo_servicio}, ${a.id_tarea})" title="Evaluar Ranking y Asignar">
                    <i class="fas fa-robot"></i>
                </button>
                <button class="btn btn-sm btn-warning text-dark me-1 shadow-sm" onclick="editarAsignacion(${a.id_tarea})" title="Asignar Manualmente">
                    <i class="fas fa-user-edit"></i>
                </button>
                <button class="btn btn-sm btn-outline-danger shadow-sm" onclick="eliminarAsignacion(${a.id_tarea})" title="Cancelar">
                    <i class="fas fa-trash-alt"></i>
                </button>`;

        case "Pendiente":
            return `
                <button class="btn btn-sm btn-success me-1 shadow-sm" onclick="iniciarTrabajo(${a.id_tarea})" title="Confirmar e Iniciar Cronómetro">
                    <i class="fas fa-check me-1"></i>Confirmar
                </button>
                <button class="btn btn-sm btn-outline-danger me-1 shadow-sm" onclick="rechazarAsignacion(${a.id_tarea})" title="Rechazar y Reasignar al Siguiente">
                    <i class="fas fa-user-slash"></i>
                </button>
                <button class="btn btn-sm btn-warning text-dark me-1 shadow-sm" onclick="editarAsignacion(${a.id_tarea})" title="Editar Asignación">
                    <i class="fas fa-edit"></i>
                </button>
                <button class="btn btn-sm btn-danger shadow-sm" onclick="eliminarAsignacion(${a.id_tarea})" title="Cancelar Asignación">
                    <i class="fas fa-trash-alt"></i>
                </button>`;

        case "En Curso":
            return `
                <button class="btn btn-sm btn-warning text-dark me-1 shadow-sm" onclick="abrirModalPausa(${a.id_tarea})" title="Pausar Trabajo">
                    <i class="fas fa-pause me-1"></i>Pausar
                </button>
                <button class="btn btn-sm btn-danger shadow-sm" onclick="abrirModalTiempos(${a.id_tarea}, '${a.hora_inicio_tramo_fmt || a.hora_inicio_fmt || "--:--"}')" title="Finalizar Trabajo">
                    <i class="fas fa-stop me-1"></i>Finalizar
                </button>`;

        case "Pausado_Corta":
            return `
                <button class="btn btn-sm btn-success fw-bold shadow-sm" onclick="reanudarTrabajo(${a.id_tarea})" title="Reanudar Trabajo">
                    <i class="fas fa-play me-1"></i>Reanudar
                </button>`;

        case "Pausado_Prolongada":
            if (!a.id_articulo_espera) {
                return `
                    <button class="btn btn-sm btn-primary me-1 shadow-sm" onclick="marcarListoReanudar(${a.id_tarea})" title="Marcar Servicio Externo como Listo">
                        <i class="fas fa-check-double me-1"></i>Marcar Lista
                    </button>
                    <button class="btn btn-sm btn-success shadow-sm" onclick="reanudarTrabajo(${a.id_tarea})" title="Reanudar Directamente">
                        <i class="fas fa-play"></i>
                    </button>`;
            }
            return `
                <button class="btn btn-sm btn-outline-primary shadow-sm" onclick="marcarListoReanudar(${a.id_tarea})" title="Promover manualmente a Listo_Reanudar">
                    <i class="fas fa-check-double me-1"></i>Marcar Lista
                </button>`;

        case "Listo_Reanudar":
            return `
                <button class="btn btn-sm btn-danger fw-bold shadow-sm" onclick="reanudarTrabajo(${a.id_tarea})" title="Reanudar Orden Prioritaria">
                    <i class="fas fa-play-circle me-1"></i>Reanudar
                </button>`;

        default:
            return `<i class="fas fa-check-circle text-success fs-5"></i>`;
    }
}

function cargarDependencias() {
    return fetch(`${API_TIEMPOS}?action=cargar_dependencias`)
        .then(res => res.json())
        .then(data => {
            if (!data.success) return;

            cacheOrdenes = data.data.ordenes || [];
            cacheBahias = data.data.bahias || [];
            cacheBahiaEspecialidades = data.data.bahia_especialidades || {};
            cacheOcupacionesBahia = data.data.ocupaciones_bahia || {};
            cacheOcupacionesBahiaDetalle = data.data.ocupaciones_bahia_detalle || {};
            cacheMecanicos = data.data.mecanicos || [];
            cacheMaquinaria = data.data.maquinaria || [];
            cacheRepuestos = data.data.repuestos || [];
            cacheServicioEspecialidades = data.data.servicio_especialidades || {};

            const selBahia = document.getElementById("id_bahia");
            actualizarSelectorBahiasManual(selBahia ? selBahia.value : null);

            const selPrecio = document.getElementById("id_precio");
            if (selPrecio) {
                const precioActual = selPrecio.value;
                let htmlPrecio = '<option value="">Seleccione tarifa...</option>';
                (data.data.precios || []).forEach(p => {
                    htmlPrecio += `<option value="${p.id_precio}">Tarifa: RD$ ${p.monto}</option>`;
                });
                selPrecio.innerHTML = htmlPrecio;
                if (precioActual) selPrecio.value = precioActual;
            }

            renderizarSelectRepuestosPausa("");
        });
}

function abrirModalAsignacionAuto(idOrdenPre = 0, idTipoServicioPre = 0, idTareaColaPre = 0) {
    const sel = document.getElementById("sel_servicio_pendiente_auto");
    sel.innerHTML = '<option value="">Cargando servicios pendientes...</option>';
    document.getElementById("panel_evaluacion_auto").classList.add("d-none");
    document.getElementById("btnConfirmarAuto").disabled = true;
    seleccionAutoActual = null;

    abrirModalUI("modalAsignacionAuto");

    fetch(`${API_TIEMPOS}?action=listar_pendientes_auto`)
        .then(res => res.json())
        .then(res => {
            serviciosPendientesAuto = res.success ? (res.data || []) : [];
            if (serviciosPendientesAuto.length === 0) {
                sel.innerHTML = '<option value="">No hay servicios pendientes o en cola actualmente</option>';
                if (idOrdenPre > 0 && idTipoServicioPre > 0) {
                    previsualizarRankingAuto(idOrdenPre, idTipoServicioPre, idTareaColaPre);
                }
                return;
            }

            let html = '<option value="">Seleccione un servicio para evaluar candidatos...</option>';
            let valorPreseleccionado = "";

            serviciosPendientesAuto.forEach(s => {
                const val = `${s.id_orden}|${s.id_tipo_servicio}|${s.id_tarea_cola || 0}`;
                const etiquetaCola = s.id_tarea_cola ? `[En Cola${s.motivo_espera ? `: ${s.motivo_espera}` : ""}]` : "[Sin Asignar]";
                html += `<option value="${val}">ORD-${s.id_orden} | ${s.vehiculo} — ${s.nombre_servicio} (${s.minutos_estimados} min) ${etiquetaCola}</option>`;
                if (Number(s.id_orden) === Number(idOrdenPre) && Number(s.id_tipo_servicio) === Number(idTipoServicioPre)) {
                    valorPreseleccionado = val;
                }
            });

            sel.innerHTML = html;

            if (valorPreseleccionado) {
                sel.value = valorPreseleccionado;
                sel.dispatchEvent(new Event("change"));
            } else if (serviciosPendientesAuto.length === 1) {
                sel.selectedIndex = 1;
                sel.dispatchEvent(new Event("change"));
            }
        });
}

function actualizarTooltipsCabeceraRanking(regla) {
    const definiciones = [
        { id: "th_metrica_pe", nombre: "Especialidad Técnica", peso: regla.w_especialidad },
        { id: "th_metrica_pq", nombre: "Calidad / Cero Retrabajos 90d", peso: regla.w_calidad },
        { id: "th_metrica_pt", nombre: "Eficiencia en Tiempo Laborable 90d", peso: regla.w_eficiencia },
        { id: "th_metrica_pb", nombre: "Equidad de Carga Diaria Hoy", peso: regla.w_equidad },
        { id: "th_metrica_pr", nombre: "Experiencia en el Servicio Exacto 180d", peso: regla.w_exp_servicio },
        { id: "th_metrica_pm", nombre: "Experiencia en Marca y Vehículo", peso: regla.w_marca_veh },
        { id: "th_metrica_ps", nombre: "Satisfacción del Cliente CSAT 90d", peso: regla.w_csat },
        { id: "th_metrica_pc", nombre: "Confiabilidad Operativa 90d", peso: regla.w_confiabilidad },
        { id: "th_metrica_ph", nombre: "Ajuste a Jornada Laboral Proyectada", peso: regla.w_ajuste_jornada },
        { id: "th_metrica_pa", nombre: "Constancia Laboral y Antigüedad", peso: regla.w_constancia }
    ];

    definiciones.forEach(def => {
        const th = document.getElementById(def.id);
        if (!th) return;
        const pct = ((Number(def.peso) || 0) * 100).toFixed(0);
        const titulo = `${def.nombre} (${pct}%)`;
        th.setAttribute("title", titulo);
        th.setAttribute("data-bs-original-title", titulo);
        if (window.bootstrap && bootstrap.Tooltip) {
            const inst = bootstrap.Tooltip.getInstance(th);
            if (inst) inst.dispose();
            new bootstrap.Tooltip(th);
        }
    });
}

function previsualizarRankingAuto(idOrden, idTipoServicio, idTareaCola = 0) {
    seleccionAutoActual = { id_orden: idOrden, id_tipo_servicio: idTipoServicio, id_tarea: idTareaCola };
    const panel = document.getElementById("panel_evaluacion_auto");
    const tbody = document.getElementById("tbody_ranking_auto");
    const alerta = document.getElementById("alerta_bloqueo_auto");
    const btnConfirmar = document.getElementById("btnConfirmarAuto");

    panel.classList.remove("d-none");
    tbody.innerHTML = `<tr><td colspan="15" class="text-center py-3 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Evaluando filtro duro y 10 métricas...</td></tr>`;
    btnConfirmar.disabled = true;

    const url = `${API_TIEMPOS}?action=previsualizar_asignacion_auto&id_orden=${idOrden}&id_tipo_servicio=${idTipoServicio}&id_tarea=${idTareaCola}`;
    fetch(url)
        .then(res => res.json())
        .then(res => {
            if (!res.success) {
                tbody.innerHTML = `<tr><td colspan="15" class="text-center text-danger py-3">${escaparHtml(res.message)}</td></tr>`;
                return;
            }

            const d = res.data;
            const ctx = d.contexto;
            const regla = d.regla;
            const config = d.configuracion || {};

            actualizarTooltipsCabeceraRanking(regla);

            const selBahiaAuto = document.getElementById("sel_bahia_auto");
            let htmlBahia = '<option value="">Automática</option>';
            (d.bahias_disponibles || []).forEach(b => {
                const selAttr = d.bahia_sugerida && b.id_bahia === d.bahia_sugerida.id_bahia ? "selected" : "";
                const tipoComp = b.tipo_compatibilidad || "Compatible";
                const sufijo = b.reutilizada ? ` — [${tipoComp} · Mismo vehículo]` : ` — [${tipoComp}]`;
                htmlBahia += `<option value="${b.id_bahia}" ${selAttr}>${escaparHtml(b.descripcion)}${escaparHtml(sufijo)}</option>`;
            });
            selBahiaAuto.innerHTML = htmlBahia;

            document.getElementById("lbl_pesos_regla").textContent =
                `Pe ${(regla.w_especialidad * 100).toFixed(0)}% | Pq ${(regla.w_calidad * 100).toFixed(0)}% | Pt ${(regla.w_eficiencia * 100).toFixed(0)}% | Pb ${(regla.w_equidad * 100).toFixed(0)}% | Pr ${(regla.w_exp_servicio * 100).toFixed(0)}% | Pm ${(regla.w_marca_veh * 100).toFixed(0)}% | Ps ${(regla.w_csat * 100).toFixed(0)}% | Pc ${(regla.w_confiabilidad * 100).toFixed(0)}% | Ph ${(regla.w_ajuste_jornada * 100).toFixed(0)}% | Pa ${(regla.w_constancia * 100).toFixed(0)}%`;

            const proyFin = ctx.fecha_fin_estimada_proyectada_fmt || "Al iniciar";
            document.getElementById("resumen_contexto_auto").innerHTML = `
                <div><strong>Orden:</strong> ORD-${ctx.id_orden} — ${escaparHtml(ctx.vehiculo_desc)}</div>
                <div><strong>Servicio:</strong> ${escaparHtml(ctx.nombre_servicio)} (${ctx.minutos_estimados} min)</div>
                <div><strong>Fin Estimado Proyectado:</strong> <span class="badge bg-info text-dark"><i class="far fa-clock me-1"></i>${escaparHtml(proyFin)}</span></div>
                <div><strong>Cupo:</strong> ${ctx.cantidad_mecanicos} técnico(s) ${ctx.es_indivisible ? '<span class="badge bg-dark">Indivisible</span>' : ""}</div>
                <div><strong>Esp. obligatoria:</strong> ${ctx.tiene_obligatoria ? '<span class="badge bg-danger">Sí</span>' : '<span class="badge bg-secondary">No</span>'}</div>
                <div><strong>Confirmación:</strong> ${config.min_confirmacion ?? 15} min | <strong>Tope pausa prol.:</strong> ${config.tope_min_pausa_prol ?? 60} min</div>
            `;

            if (!d.elegible_asignar) {
                alerta.classList.remove("d-none");
                const motivoColaBadge = d.motivo_espera_cola
                    ? ` <span class="badge bg-dark ms-1">Cola: ${escaparHtml(d.motivo_espera_cola)}</span>`
                    : "";
                alerta.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i>${escaparHtml(d.motivo_bloqueo || "Sin disponibilidad actual.")}${motivoColaBadge}`;
                btnConfirmar.disabled = Boolean(idTareaCola);
                btnConfirmar.innerHTML = `<i class="fas fa-hourglass-half me-1"></i>Registrar en Cola`;
            } else {
                alerta.classList.add("d-none");
                btnConfirmar.disabled = false;
                btnConfirmar.innerHTML = `<i class="fas fa-check-circle me-1"></i>Confirmar Asignación Automática`;
            }

            if (!d.candidatos || d.candidatos.length === 0) {
                tbody.innerHTML = `<tr><td colspan="15" class="text-center py-3 text-muted">Ningún mecánico de piso superó el filtro duro binario en este momento.</td></tr>`;
            } else {
                tbody.innerHTML = d.candidatos.map(c => {
                    const m = c.metricas;
                    const rowCls = c.seleccionado ? "table-success" : "";
                    const rolSugerido = c.rol_sugerido || (c.posicion === 1 ? "Principal" : "Auxiliar");
                    const badgeSel = c.seleccionado
                        ? `<span class="badge bg-success ms-1">Seleccionado (${escaparHtml(rolSugerido)})</span>`
                        : "";
                    const estadoCandHtml = c.en_pausa_prolongada
                        ? `<span class="badge bg-warning text-dark">Libre Temporal</span>`
                        : `<span class="badge bg-success-subtle text-success border border-success-subtle">Disponible</span>`;
                    const espTxt = c.especialidades && c.especialidades.length > 0 ? c.especialidades.join(", ") : "General";

                    return `
                        <tr class="${rowCls} text-center">
                            <td class="fw-bold">#${c.posicion}</td>
                            <td class="text-start">
                                <div class="fw-bold text-dark">${escaparHtml(c.nombre_completo)}${badgeSel}</div>
                                <small class="text-muted">${escaparHtml(c.puesto)} | Esp: ${escaparHtml(espTxt)}</small>
                            </td>
                            <td>${Number(m.Pe).toFixed(1)}</td>
                            <td>${Number(m.Pq).toFixed(1)}</td>
                            <td>${Number(m.Pt).toFixed(1)}</td>
                            <td>${Number(m.Pb).toFixed(1)}</td>
                            <td>${Number(m.Pr).toFixed(1)}</td>
                            <td>${Number(m.Pm).toFixed(1)}</td>
                            <td>${Number(m.Ps).toFixed(1)}</td>
                            <td>${Number(m.Pc).toFixed(1)}</td>
                            <td>${Number(m.Ph).toFixed(1)}</td>
                            <td>${Number(m.Pa).toFixed(1)}</td>
                            <td>${estadoCandHtml}</td>
                            <td class="small">${formatearInactividad(c.segundos_inactivo)}<br><span class="text-muted">RD$ ${Number(c.sueldo).toLocaleString()}</span></td>
                            <td><span class="badge bg-primary fs-6">${Number(c.puntaje_calculado).toFixed(2)}</span></td>
                        </tr>`;
                }).join("");
            }

            const contDesc = document.getElementById("contenedor_descartados_auto");
            if (!d.descartados || d.descartados.length === 0) {
                contDesc.innerHTML = `<span class="text-success"><i class="fas fa-check me-1"></i>Ningún mecánico de piso fue descartado.</span>`;
            } else {
                contDesc.innerHTML = d.descartados.map(x =>
                    `<span class="badge bg-light text-dark border me-2 mb-1 p-2"><strong>${escaparHtml(x.nombre_completo)} (${escaparHtml(x.puesto || "")}):</strong> ${escaparHtml(x.motivo)}</span>`
                ).join("");
            }
        });
}

function confirmarAsignacionAutoServicio() {
    if (!seleccionAutoActual) return;

    const fd = new FormData();
    fd.append("modo", "servicio");
    fd.append("id_orden", seleccionAutoActual.id_orden);
    fd.append("id_tipo_servicio", seleccionAutoActual.id_tipo_servicio);
    fd.append("prioridad", document.getElementById("sel_prioridad_auto").value);

    const idBahia = document.getElementById("sel_bahia_auto").value;
    if (idBahia) {
        fd.append("id_bahia", idBahia);
    }

    fetch(`${API_TIEMPOS}?action=ejecutar_asignacion_auto`, { method: "POST", body: fd })
        .then(res => res.json())
        .then(res => {
            if (res.success) {
                cerrarModalUI("modalAsignacionAuto");
                refrescarTableros();
                cargarDependencias();
                Swal.fire("Motor de Asignación", res.message, res.data && res.data.asignado ? "success" : "info");
            } else {
                Swal.fire("Atención", res.message, "warning");
            }
        });
}

function despacharColaCompleta() {
    const fd = new FormData();
    fd.append("modo", "cola_sucursal");

    fetch(`${API_TIEMPOS}?action=ejecutar_asignacion_auto`, { method: "POST", body: fd })
        .then(res => res.json())
        .then(res => {
            if (res.success) {
                refrescarTableros();
                cargarDependencias();
                const modalAuto = document.getElementById("modalAsignacionAuto");
                if (modalAuto && modalAuto.classList.contains("show")) {
                    abrirModalAsignacionAuto();
                }
                Swal.fire("Cola Procesada", res.message, res.asignados_count > 0 ? "success" : "info");
            } else {
                Swal.fire("Error", res.message, "error");
            }
        });
}

function verificarTimeouts(mostrarAlerta = true) {
    return fetch(`${API_TIEMPOS}?action=verificar_timeouts`, { method: "POST" })
        .then(res => res.json())
        .then(res => {
            if (res.success && res.data && res.data.vencidas > 0) {
                refrescarTableros();
                cargarDependencias();
                if (mostrarAlerta) {
                    Swal.fire("Vencimientos Procesados", res.message, "info");
                }
            } else if (mostrarAlerta) {
                Swal.fire("Sin Vencimientos", res.message || "Todas las tareas están en tiempo.", "success");
            }
        })
        .catch(() => {});
}

function rechazarAsignacion(idTarea) {
    Swal.fire({
        title: "¿Rechazar esta tarea?",
        text: "El técnico actual quedará registrado como Rechazado y excluido para este servicio; el motor asignará automáticamente al siguiente mejor candidato disponible o lo enviará a En Cola.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonColor: "#d33",
        confirmButtonText: "Sí, rechazar y reasignar",
        cancelButtonText: "Cancelar"
    }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append("id_tarea", idTarea);
        fetch(`${API_TIEMPOS}?action=rechazar_asignacion`, { method: "POST", body: fd })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    refrescarTableros();
                    cargarDependencias();
                    Swal.fire("Reasignación", data.message, "success");
                } else {
                    Swal.fire("Error", data.message, "error");
                }
            });
    });
}

function abrirModalPausa(idTarea) {
    document.getElementById("formPausa").reset();
    document.getElementById("id_tarea_pausa").value = idTarea;
    document.getElementById("tipo_pausa").value = "Corta";
    document.getElementById("causa_prolongada").value = "repuesto";
    document.getElementById("txt_filtrar_repuesto_pausa").value = "";
    renderizarSelectRepuestosPausa("");
    actualizarVisibilidadCamposPausa();
    abrirModalUI("modalPausa");
}

function actualizarVisibilidadCamposPausa() {
    const tipo = document.getElementById("tipo_pausa").value;
    const causa = document.getElementById("causa_prolongada").value;
    const bloqueProl = document.getElementById("bloque_pausa_prolongada");
    const bloqueArt = document.getElementById("bloque_articulo_espera");

    if (tipo === "Prolongada") {
        bloqueProl.classList.remove("d-none");
        if (causa === "repuesto") {
            bloqueArt.classList.remove("d-none");
        } else {
            bloqueArt.classList.add("d-none");
            document.getElementById("id_articulo_espera").value = "";
        }
    } else {
        bloqueProl.classList.add("d-none");
        document.getElementById("id_articulo_espera").value = "";
    }
}

function renderizarSelectRepuestosPausa(filtro) {
    const sel = document.getElementById("id_articulo_espera");
    if (!sel) return;
    const term = (filtro || "").toLowerCase().trim();
    const valorActual = sel.value;

    const lista = term
        ? cacheRepuestos.filter(r => r.nombre.toLowerCase().includes(term) || (r.num_serie && r.num_serie.toLowerCase().includes(term)) || String(r.id_articulo).includes(term))
        : cacheRepuestos;

    let html = '<option value="">Seleccione el artículo en espera...</option>';
    lista.slice(0, 150).forEach(r => {
        const serie = r.num_serie ? ` [${r.num_serie}]` : "";
        html += `<option value="${r.id_articulo}">#${r.id_articulo} - ${escaparHtml(r.nombre)}${escaparHtml(serie)}</option>`;
    });
    sel.innerHTML = html;
    if (valorActual) {
        sel.value = valorActual;
    }
}

function marcarListoReanudar(idTarea) {
    Swal.fire({
        title: "¿Marcar tarea Lista para Reanudar?",
        text: "Pasará a estado Listo_Reanudar con prioridad Urgente sin interrumpir el trabajo actual del mecánico.",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, marcar lista",
        cancelButtonText: "Cancelar"
    }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append("id_tarea", idTarea);
        fetch(`${API_TIEMPOS}?action=marcar_listo_reanudar`, { method: "POST", body: fd })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    refrescarTableros();
                    Swal.fire("Actualizado", data.message, "success");
                } else {
                    Swal.fire("Atención", data.message, "warning");
                }
            });
    });
}

function reanudarTrabajo(idTarea) {
    Swal.fire({
        title: "¿Reanudar este trabajo ahora?",
        text: "Se abrirá un nuevo tramo de tiempo activo y se recalculará la hora estimada de finalización en horario laborable.",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, reanudar",
        cancelButtonText: "Cancelar"
    }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append("id_tarea", idTarea);
        fetch(`${API_TIEMPOS}?action=reanudar_tiempo`, { method: "POST", body: fd })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    refrescarTableros();
                    cargarDependencias();
                    Swal.fire("En Curso", data.message, "success");
                } else {
                    Swal.fire("No se puede reanudar aún", data.message, "warning");
                }
            });
    });
}

function normalizarTextoBasico(str) {
    return String(str || "")
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .trim();
}

function actualizarSelectorBahiasManual(idBahiaPreferida = null) {
    const selBahia = document.getElementById("id_bahia");
    const lblEstado = document.getElementById("lbl_estado_bahia_manual");
    if (!selBahia) return;

    const idOrden = Number(document.getElementById("id_orden")?.value || 0);
    const selServ = document.getElementById("id_tipo_servicio");
    const idTipoServicio = Number(selServ?.value || 0);
    const idTareaEdit = Number(document.getElementById("id_tarea")?.value || 0);

    if (!idOrden || !idTipoServicio) {
        selBahia.innerHTML = '<option value="">Seleccione orden y servicio...</option>';
        selBahia.disabled = true;
        if (lblEstado) {
            lblEstado.innerHTML = "Seleccione orden y servicio para filtrar bahías compatibles.";
        }
        return;
    }

    const ordObj = cacheOrdenes.find(o => Number(o.id_orden) === idOrden);
    const idVehiculo = Number((ordObj && ordObj.id_vehiculo) ? ordObj.id_vehiculo : idVehiculoOrdenManual || 0);

    const optServ = selServ && selServ.selectedIndex >= 0 ? selServ.options[selServ.selectedIndex] : null;
    const minutosEstimados = Number(optServ?.getAttribute("data-minutos") || 60);

    const reglasServ = cacheServicioEspecialidades[idTipoServicio] || [];
    const tieneEspecialidades = reglasServ.length > 0;
    const idsEspServicio = new Set(reglasServ.map(r => Number(r.id_especialidad)));
    const esMecanicaGeneral = reglasServ.some(
        r => Number(r.id_especialidad) === 1 || normalizarTextoBasico(r.nombre) === "mecanica general"
    );
    const priorizarExpress = esMecanicaGeneral && minutosEstimados <= 45;

    let idBahiaActivaVehiculo = 0;
    let descBahiaActivaVehiculo = "";
    if (idVehiculo > 0) {
        Object.entries(cacheOcupacionesBahia || {}).forEach(([idBahiaKey, idVehOcup]) => {
            if (Number(idVehOcup) !== idVehiculo) return;
            const det = cacheOcupacionesBahiaDetalle ? cacheOcupacionesBahiaDetalle[idBahiaKey] : null;
            if (det && Array.isArray(det.tareas_ids)) {
                const otrasTareas = det.tareas_ids.filter(tid => Number(tid) !== idTareaEdit);
                if (otrasTareas.length === 0) return;
            }
            idBahiaActivaVehiculo = Number(idBahiaKey);
            const bahiaRef = cacheBahias.find(x => Number(x.id_bahia) === idBahiaActivaVehiculo);
            descBahiaActivaVehiculo = bahiaRef ? bahiaRef.descripcion : `Bahía #${idBahiaActivaVehiculo}`;
        });
    }

    const bahiasFiltradas = [];
    (cacheBahias || []).forEach(b => {
        const idB = Number(b.id_bahia);
        if (b.estado_bahia === "Mantenimiento") return;

        let prioridadUso = 1;
        let tipoCompatibilidad = "Compatible";
        if (tieneEspecialidades) {
            const espBahia = cacheBahiaEspecialidades[idB] || cacheBahiaEspecialidades[String(idB)] || [];
            const coincidencias = espBahia.filter(eb => idsEspServicio.has(Number(eb.id_especialidad)));
            if (coincidencias.length === 0) return;
            prioridadUso = Math.min(...coincidencias.map(eb => Number(eb.prioridad_uso || 2)));
            tipoCompatibilidad = prioridadUso === 1 ? "Dedicada" : "Compatible";
        }

        const idVehRaw = cacheOcupacionesBahia && cacheOcupacionesBahia[idB] !== undefined
            ? Number(cacheOcupacionesBahia[idB])
            : 0;
        const det = cacheOcupacionesBahiaDetalle ? (cacheOcupacionesBahiaDetalle[idB] || cacheOcupacionesBahiaDetalle[String(idB)]) : null;
        let idVehEfectivo = idVehRaw;
        let eraDeTareaEditada = false;
        if (det && Array.isArray(det.tareas_ids)) {
            if (idTareaEdit > 0 && det.tareas_ids.some(tid => Number(tid) === idTareaEdit)) {
                eraDeTareaEditada = true;
            }
            const otras = det.tareas_ids.filter(tid => Number(tid) !== idTareaEdit);
            if (otras.length === 0) {
                idVehEfectivo = 0;
            }
        }

        if (idVehEfectivo > 0 && idVehiculo > 0 && idVehEfectivo !== idVehiculo) {
            return;
        }
        if (idVehEfectivo > 0 && idVehiculo <= 0) {
            return;
        }
        if (idVehEfectivo === 0 && b.estado_bahia && b.estado_bahia !== "Disponible" && !eraDeTareaEditada) {
            return;
        }
        if (idBahiaActivaVehiculo > 0 && idB !== idBahiaActivaVehiculo) {
            return;
        }

        const mismoVehiculo = idVehEfectivo > 0 && idVehEfectivo === idVehiculo;
        const esExpressM6 = /m6|express/i.test(String(b.descripcion || ""));

        bahiasFiltradas.push({
            id_bahia: idB,
            descripcion: b.descripcion,
            prioridad_uso: prioridadUso,
            tipo_compatibilidad: tipoCompatibilidad,
            mismo_vehiculo: mismoVehiculo,
            es_express_m6: esExpressM6
        });
    });

    bahiasFiltradas.sort((a, b) => {
        if (a.mismo_vehiculo !== b.mismo_vehiculo) {
            return a.mismo_vehiculo ? -1 : 1;
        }
        if (priorizarExpress && a.es_express_m6 !== b.es_express_m6) {
            return a.es_express_m6 ? -1 : 1;
        }
        if (a.prioridad_uso !== b.prioridad_uso) {
            return a.prioridad_uso - b.prioridad_uso;
        }
        return a.id_bahia - b.id_bahia;
    });

    if (bahiasFiltradas.length === 0) {
        selBahia.disabled = true;
        if (idBahiaActivaVehiculo > 0) {
            selBahia.innerHTML = `<option value="">Vehículo ocupa ${escaparHtml(descBahiaActivaVehiculo)} (incompatible)</option>`;
            if (lblEstado) {
                lblEstado.innerHTML = `<span class="text-danger fw-semibold"><i class="fas fa-exclamation-triangle me-1"></i>El vehículo ya ocupa ${escaparHtml(descBahiaActivaVehiculo)}; libérela antes de asignar otra bahía.</span>`;
            }
        } else {
            selBahia.innerHTML = '<option value="">Sin bahías compatibles libres...</option>';
            if (lblEstado) {
                lblEstado.innerHTML = `<span class="text-danger fw-semibold"><i class="fas fa-exclamation-circle me-1"></i>No hay bahías compatibles libres para esta especialidad.</span>`;
            }
        }
        return;
    }

    selBahia.disabled = false;
    let html = '<option value="">Seleccione bahía compatible...</option>';
    bahiasFiltradas.forEach(b => {
        const icono = b.mismo_vehiculo ? "🔵" : "🟢";
        const detalle = b.mismo_vehiculo
            ? `${b.tipo_compatibilidad} · Mismo vehículo`
            : b.tipo_compatibilidad;
        html += `<option value="${b.id_bahia}">${icono} ${escaparHtml(b.descripcion)} — [${escaparHtml(detalle)}]</option>`;
    });
    selBahia.innerHTML = html;

    const idPref = idBahiaPreferida ? Number(idBahiaPreferida) : 0;
    if (idPref > 0 && bahiasFiltradas.some(b => b.id_bahia === idPref)) {
        selBahia.value = String(idPref);
    } else if (bahiasFiltradas.length === 1 || bahiasFiltradas[0].mismo_vehiculo) {
        selBahia.value = String(bahiasFiltradas[0].id_bahia);
    }

    if (lblEstado) {
        if (bahiasFiltradas[0].mismo_vehiculo) {
            lblEstado.innerHTML = `<span class="text-primary fw-semibold"><i class="fas fa-car-side me-1"></i>Reutilizando bahía actual del vehículo (${escaparHtml(bahiasFiltradas[0].tipo_compatibilidad)}).</span>`;
        } else {
            lblEstado.innerHTML = `<span class="text-success"><i class="fas fa-check-circle me-1"></i>${bahiasFiltradas.length} bahía(s) compatible(s) disponible(s).</span>`;
        }
    }
}

function cargarServiciosPorOrden(idOrden, idServicioPreseleccionado = null, idTareaEdit = 0) {
    const selServicio = document.getElementById("id_tipo_servicio");
    if (!idOrden) {
        selServicio.innerHTML = '<option value="" data-precio="" data-minutos="">Seleccione primero una orden válida...</option>';
        selServicio.disabled = true;
        document.getElementById("lbl_precio_sugerido").innerHTML = `Sugerido por servicio: <span class="fw-bold text-muted">RD$ 0.00</span>`;
        renderizarInfoEspecialidadServicio("");
        actualizarSelectorBahiasManual(null);
        evaluarBloqueAnulacionEspecialidad();
        return;
    }

    selServicio.innerHTML = '<option value="" data-precio="" data-minutos="">Cargando servicios disponibles...</option>';
    selServicio.disabled = true;
    actualizarSelectorBahiasManual(null);

    fetch(`${API_TIEMPOS}?action=cargar_servicios_orden&id_orden=${idOrden}&id_tarea=${idTareaEdit}`)
        .then(res => res.json())
        .then(data => {
            selServicio.innerHTML = "";
            if (data.success && data.data.length > 0) {
                selServicio.innerHTML = '<option value="" data-precio="" data-minutos="">Seleccione servicio de la lista...</option>';
                data.data.forEach(s => {
                    const minEst = s.minutos_estimados || 30;
                    selServicio.innerHTML += `<option value="${s.id_tipo_servicio}" data-precio="${s.precio}" data-minutos="${minEst}">${escaparHtml(s.nombre_servicio)}</option>`;
                });
                selServicio.disabled = false;

                if (idServicioPreseleccionado) {
                    selServicio.value = idServicioPreseleccionado;
                    selServicio.dispatchEvent(new Event("change"));
                } else {
                    renderizarInfoEspecialidadServicio("");
                    actualizarSelectorBahiasManual(null);
                    evaluarBloqueAnulacionEspecialidad();
                }
            } else {
                selServicio.innerHTML = '<option value="" data-precio="" data-minutos="">Todos los servicios ya fueron asignados</option>';
                selServicio.disabled = true;
                document.getElementById("lbl_precio_sugerido").innerHTML = `Sugerido por servicio: <span class="fw-bold text-muted">N/A</span>`;
                renderizarInfoEspecialidadServicio("");
                actualizarSelectorBahiasManual(null);
                evaluarBloqueAnulacionEspecialidad();
            }
        });
}

function obtenerReglasServicioActual() {
    const idTipo = document.getElementById("id_tipo_servicio")?.value || "";
    if (!idTipo) return [];
    return cacheServicioEspecialidades[idTipo] || [];
}

function obtenerEspecialidadesObligatoriasServicioActual() {
    return obtenerReglasServicioActual().filter(r => Number(r.es_obligatoria) === 1);
}

function obtenerFaltantesMecanico(mecanicoObj, obligatorias) {
    if (!obligatorias || obligatorias.length === 0) return [];
    const idsMec = new Set((mecanicoObj?.especialidades || []).map(e => Number(e.id_especialidad)));
    return obligatorias.filter(obl => !idsMec.has(Number(obl.id_especialidad))).map(obl => obl.nombre);
}

function obtenerIncumplimientosSeleccionados() {
    const obligatorias = obtenerEspecialidadesObligatoriasServicioActual();
    if (obligatorias.length === 0 || mecanicosSeleccionados.length === 0) return [];

    const resultado = [];
    mecanicosSeleccionados.forEach(idStr => {
        const mec = cacheMecanicos.find(m => String(m.id_empleado) === String(idStr));
        const faltantes = obtenerFaltantesMecanico(mec, obligatorias);
        if (faltantes.length > 0) {
            resultado.push({
                id_empleado: idStr,
                nombre: mec ? mec.nombre_completo : `Empleado #${idStr}`,
                faltantes
            });
        }
    });
    return resultado;
}

function renderizarInfoEspecialidadServicio(idTipoServicio) {
    const box = document.getElementById("info_especialidad_servicio");
    if (!box) return;
    if (!idTipoServicio) {
        box.classList.add("d-none");
        box.innerHTML = "";
        return;
    }

    const reglas = cacheServicioEspecialidades[idTipoServicio] || [];
    box.classList.remove("d-none");

    if (reglas.length === 0) {
        box.innerHTML = `<i class="fas fa-info-circle text-secondary me-1"></i><strong>Especialidad:</strong> Sin requisito específico registrado.`;
        return;
    }

    const cupoMax = Math.max(1, ...reglas.map(r => Number(r.cantidad_mecanicos || 1)));
    const itemsHtml = reglas.map(r => {
        const badge = Number(r.es_obligatoria) === 1
            ? `<span class="badge bg-danger ms-1">Obligatoria</span>`
            : `<span class="badge bg-info text-dark ms-1">Deseable</span>`;
        return `<span class="me-2">${escaparHtml(r.nombre)}${badge}</span>`;
    }).join("");

    box.innerHTML = `
        <div><i class="fas fa-certificate text-primary me-1"></i><strong>Requisito del servicio:</strong> ${itemsHtml}</div>
        <div class="text-muted mt-1" style="font-size:0.75rem;">Personal sugerido: ${cupoMax} mecánico(s)</div>`;
}

function renderizarBadgesMecanicosSeleccionados() {
    const contenedor = document.getElementById("contenedor_mecanicos");
    if (!contenedor) return;

    if (mecanicosSeleccionados.length === 0) {
        contenedor.innerHTML = '<p class="text-muted small m-0" id="msg_sin_mecanicos">No hay mecánicos seleccionados.</p>';
        return;
    }

    const obligatorias = obtenerEspecialidadesObligatoriasServicioActual();
    contenedor.innerHTML = '<p class="text-muted small m-0" id="msg_sin_mecanicos" style="display:none;">No hay mecánicos seleccionados.</p>';

    mecanicosSeleccionados.forEach((idStr, idx) => {
        const mec = cacheMecanicos.find(m => String(m.id_empleado) === String(idStr));
        const nombre = mec ? mec.nombre_completo : `Empleado #${idStr}`;
        const rolTxt = idx === 0 ? "Principal" : "Auxiliar";
        const espTxt = mec && mec.especialidades && mec.especialidades.length > 0
            ? ` (${mec.especialidades.map(e => e.nombre).join(", ")})`
            : " (Sin esp.)";
        const faltantes = obtenerFaltantesMecanico(mec, obligatorias);
        const incumple = obligatorias.length > 0 && faltantes.length > 0;

        const span = document.createElement("span");
        span.className = incumple
            ? "badge bg-warning text-dark border border-danger me-2 mb-2 p-2 fs-6 shadow-sm"
            : "badge bg-primary me-2 mb-2 p-2 fs-6 shadow-sm";
        span.id = `badge_mec_${idStr}`;
        const alertaIcon = incumple ? `<i class="fas fa-exclamation-triangle text-danger me-1" title="Falta: ${escaparHtml(faltantes.join(", "))}"></i>` : "";
        span.innerHTML = `${alertaIcon}${escaparHtml(nombre)} <span class="badge bg-light text-dark ms-1">${rolTxt}</span><small class="fw-normal">${escaparHtml(espTxt)}</small> <i class="fas fa-times ms-2" style="cursor:pointer" onclick="removerMecanico('${idStr}')"></i>`;
        contenedor.appendChild(span);
    });
}

function evaluarBloqueAnulacionEspecialidad() {
    const bloque = document.getElementById("bloque_anulacion_especialidad");
    const txtDetalle = document.getElementById("texto_incumplimiento_esp");
    const chk = document.getElementById("forzar_especialidad");
    const motivo = document.getElementById("motivo_anulacion");
    if (!bloque) return;

    const incumplimientos = obtenerIncumplimientosSeleccionados();
    if (incumplimientos.length === 0) {
        bloque.classList.add("d-none");
        if (chk) chk.checked = false;
        if (motivo) motivo.value = "";
        return;
    }

    const detalle = incumplimientos
        .map(i => `${i.nombre} no posee la especialidad obligatoria (${i.faltantes.join(", ")})`)
        .join("; ");
    if (txtDetalle) {
        txtDetalle.textContent = `${detalle}.`;
    }
    bloque.classList.remove("d-none");

    if (motivoAnulacionEdicion) {
        if (chk) chk.checked = true;
        if (motivo && !motivo.value) motivo.value = motivoAnulacionEdicion;
        motivoAnulacionEdicion = "";
    }
}

function agregarMecanicoLista() {
    const id = document.getElementById("id_empleado_temp").value;
    const nombre = document.getElementById("txt_buscar_empleado").value;
    if (!id || !nombre) {
        Swal.fire({
            title: "Atención",
            text: "Seleccione un mecánico de piso de la lista desplegable.",
            icon: "warning",
            target: document.getElementById("modalAsignacion")
        });
        return;
    }
    agregarMecanicoVisual(id, nombre);
    document.getElementById("id_empleado_temp").value = "";
    document.getElementById("txt_buscar_empleado").value = "";
}

function agregarMecanicoVisual(id) {
    const idStr = String(id);
    if (!mecanicosSeleccionados.includes(idStr)) {
        mecanicosSeleccionados.push(idStr);
    }
    renderizarBadgesMecanicosSeleccionados();
    evaluarBloqueAnulacionEspecialidad();
}

function removerMecanico(id) {
    const idStr = String(id);
    mecanicosSeleccionados = mecanicosSeleccionados.filter(i => i !== idStr);
    renderizarBadgesMecanicosSeleccionados();
    evaluarBloqueAnulacionEspecialidad();
}

function agregarMaquinariaLista() {
    const id = document.getElementById("id_maquinaria_temp").value;
    const nombre = document.getElementById("txt_buscar_maquinaria").value;
    if (!id || !nombre) {
        Swal.fire("Atención", "Seleccione una maquinaria de la lista.", "warning");
        return;
    }
    agregarMaquinariaVisual(id, nombre);
    document.getElementById("id_maquinaria_temp").value = "";
    document.getElementById("txt_buscar_maquinaria").value = "";
}

function agregarMaquinariaVisual(id, nombre) {
    const idStr = String(id);
    if (maquinariaSeleccionada.includes(idStr)) return;
    maquinariaSeleccionada.push(idStr);
    const msg = document.getElementById("msg_sin_maquinaria");
    if (msg) msg.style.display = "none";

    const div = document.createElement("span");
    div.className = "badge bg-info text-dark border border-secondary shadow-sm me-2 mb-2 p-2 fs-6";
    div.id = `badge_maq_${idStr}`;
    div.innerHTML = `${escaparHtml(nombre)} <i class="fas fa-times ms-2 text-danger" style="cursor:pointer" onclick="removerMaquinaria('${idStr}')"></i>`;
    document.getElementById("contenedor_maquinaria").appendChild(div);
}

function removerMaquinaria(id) {
    const idStr = String(id);
    maquinariaSeleccionada = maquinariaSeleccionada.filter(i => i !== idStr);
    const badge = document.getElementById(`badge_maq_${idStr}`);
    if (badge) badge.remove();
    if (maquinariaSeleccionada.length === 0) {
        const msg = document.getElementById("msg_sin_maquinaria");
        if (msg) msg.style.display = "block";
    }
}

function iniciarTrabajo(id) {
    Swal.fire({
        title: "¿Confirmar e iniciar este trabajo?",
        text: "Se confirmará la tarea y comenzará el registro de tiempo laborable.",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, confirmar e iniciar",
        cancelButtonText: "Cancelar"
    }).then(r => {
        if (!r.isConfirmed) return;
        const f = new FormData();
        f.append("id_tarea", id);
        fetch(`${API_TIEMPOS}?action=iniciar_tiempo`, { method: "POST", body: f })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    refrescarTableros();
                    cargarDependencias();
                } else {
                    Swal.fire("Atención", data.message, "error");
                }
            });
    });
}

function eliminarAsignacion(id) {
    Swal.fire({
        title: "¿Cancelar tarea?",
        text: "Liberará la bahía si no existen otros trabajos activos en ella.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonColor: "#d33",
        confirmButtonText: "Sí, cancelar",
        cancelButtonText: "Volver"
    }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append("id_tarea", id);
        fetch(`${API_TIEMPOS}?action=eliminar_asignacion`, { method: "POST", body: fd })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    refrescarTableros();
                    cargarDependencias();
                    Swal.fire("Cancelada", data.message, "success");
                } else {
                    Swal.fire("Error", data.message, "error");
                }
            });
    });
}

function nuevaAsignacion() {
    document.getElementById("tituloModalAsignacion").innerHTML = "Nueva Asignación Manual";
    document.getElementById("btnGuardarAsig").innerHTML = '<i class="fas fa-save me-2"></i>Crear Asignación Manual';

    document.getElementById("formAsignacion").reset();
    document.getElementById("id_tarea").value = "";
    document.getElementById("id_orden").value = "";
    document.getElementById("txt_buscar_orden").value = "";
    document.getElementById("txt_buscar_orden").disabled = false;
    document.getElementById("info_orden_seleccionada").classList.add("d-none");
    document.getElementById("lbl_precio_sugerido").innerHTML = `Sugerido por servicio: <span class="fw-bold text-muted">RD$ 0.00</span>`;

    idVehiculoOrdenManual = 0;
    idBahiaPreseleccionadaEdicion = null;
    mecanicosSeleccionados = [];
    motivoAnulacionEdicion = "";
    document.getElementById("contenedor_mecanicos").innerHTML = '<p class="text-muted small m-0" id="msg_sin_mecanicos">No hay mecánicos seleccionados.</p>';

    maquinariaSeleccionada = [];
    document.getElementById("contenedor_maquinaria").innerHTML = '<p class="text-muted small m-0" id="msg_sin_maquinaria">Ninguna asignada.</p>';

    const selServicio = document.getElementById("id_tipo_servicio");
    selServicio.innerHTML = '<option value="" data-precio="" data-minutos="">Seleccione primero una orden válida...</option>';
    selServicio.disabled = true;
    renderizarInfoEspecialidadServicio("");
    actualizarSelectorBahiasManual(null);
    evaluarBloqueAnulacionEspecialidad();

    const now = new Date();
    document.getElementById("fecha_asignacion").value =
        `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;
    document.getElementById("hora_prog").value =
        `${String(now.getHours()).padStart(2, "0")}:${String(now.getMinutes()).padStart(2, "0")}`;

    cargarDependencias();
    abrirModalUI("modalAsignacion");
}

function editarAsignacion(id) {
    document.getElementById("tituloModalAsignacion").innerHTML = "Editar Asignación Manual";
    document.getElementById("btnGuardarAsig").innerHTML = '<i class="fas fa-sync me-2"></i>Guardar Cambios';

    Promise.all([
        cargarDependencias(),
        fetch(`${API_TIEMPOS}?action=obtener_asignacion&id=${id}`).then(res => res.json())
    ])
        .then(([, data]) => {
            if (!data.success) {
                Swal.fire("Error", data.message, "error");
                return;
            }

            const d = data.data;
            document.getElementById("id_tarea").value = d.id_tarea;
            document.getElementById("id_orden").value = d.id_orden;
            document.getElementById("txt_buscar_orden").value = `ORD-${d.id_orden} (Edición)`;
            document.getElementById("txt_buscar_orden").disabled = true;

            const ordCache = cacheOrdenes.find(o => Number(o.id_orden) === Number(d.id_orden));
            idVehiculoOrdenManual = Number(d.id_vehiculo || (ordCache ? ordCache.id_vehiculo : 0) || 0);
            idBahiaPreseleccionadaEdicion = d.id_bahia || null;

            if (ordCache) {
                document.getElementById("info_orden_seleccionada").classList.remove("d-none");
                document.getElementById("lbl_orden_cliente").innerText = ordCache.cliente;
                document.getElementById("lbl_orden_vehiculo").innerText = ordCache.vehiculo;
            }

            motivoAnulacionEdicion = d.motivo_anulacion || "";
            document.getElementById("forzar_especialidad").checked = false;
            document.getElementById("motivo_anulacion").value = "";

            mecanicosSeleccionados = [];
            document.getElementById("contenedor_mecanicos").innerHTML = '<p class="text-muted small m-0" id="msg_sin_mecanicos">No hay mecánicos seleccionados.</p>';
            (d.mecanicos || []).forEach(idEmp => {
                agregarMecanicoVisual(idEmp);
            });

            actualizarSelectorBahiasManual(d.id_bahia || null);
            cargarServiciosPorOrden(d.id_orden, d.id_tipo_servicio, d.id_tarea);

            document.getElementById("id_precio").value = d.id_precio || "";
            document.getElementById("fecha_asignacion").value = d.fecha_asignacion;
            document.getElementById("hora_prog").value = (d.hora_prog || "08:00").substring(0, 5);

            maquinariaSeleccionada = [];
            document.getElementById("contenedor_maquinaria").innerHTML = '<p class="text-muted small m-0" id="msg_sin_maquinaria">Ninguna asignada.</p>';
            (d.maquinarias || []).forEach(idMaq => {
                const maq = cacheMaquinaria.find(m => Number(m.id_maquinaria) === Number(idMaq));
                if (maq) agregarMaquinariaVisual(maq.id_maquinaria, maq.nombre);
            });

            abrirModalUI("modalAsignacion");
        });
}

function abrirModalTiempos(id, inicio) {
    document.getElementById("id_tarea_tiempo").value = id;
    document.getElementById("lbl_hora_inicio").innerText = inicio;
    document.getElementById("lbl_hora_fin").innerText = new Date().toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
    document.getElementById("notas_hallazgos").value = "";
    const cb = document.getElementById("forzar_calidad");
    if (cb) cb.checked = false;
    abrirModalUI("modalTiempos");
}

function cerrarModalAsignacion() { cerrarModalUI("modalAsignacion"); }
function cerrarModalTiempos() { cerrarModalUI("modalTiempos"); }

function abrirModalUI(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.removeAttribute("aria-hidden");
    if (window.bootstrap) {
        bootstrap.Modal.getOrCreateInstance(el).show();
    } else {
        el.style.display = "block";
        el.classList.add("show");
    }
}

function cerrarModalUI(id) {
    const el = document.getElementById(id);
    if (!el) return;
    if (window.bootstrap) {
        const m = bootstrap.Modal.getInstance(el);
        if (m) m.hide();
    }
    el.style.display = "none";
    el.classList.remove("show");
    el.setAttribute("aria-hidden", "true");
    document.querySelectorAll(".modal-backdrop").forEach(mb => mb.remove());
    document.body.classList.remove("modal-open");
    document.body.style.overflow = "";
}

function formatearMinutosEspera(minutos) {
    const m = Math.max(0, parseInt(minutos || 0, 10));
    const dias = Math.floor(m / 1440);
    const horas = Math.floor((m % 1440) / 60);
    const mins = m % 60;
    if (dias > 0) return `${dias}d ${horas}h`;
    if (horas > 0) return `${horas}h ${mins}m`;
    return `${mins} min`;
}

function formatearInactividad(segundos) {
    const seg = Math.max(0, parseInt(segundos || 0, 10));
    const dias = Math.floor(seg / 86400);
    const horas = Math.floor((seg % 86400) / 3600);
    const mins = Math.floor((seg % 3600) / 60);
    if (dias > 0) return `${dias}d ${horas}h inactivo`;
    if (horas > 0) return `${horas}h ${mins}m inactivo`;
    return `${mins} min inactivo`;
}

function escaparHtml(str) {
    return String(str ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}
