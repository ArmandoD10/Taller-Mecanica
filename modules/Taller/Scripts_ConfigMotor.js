const API_CONFIG_MOTOR = "../../modules/Taller/Archivo_ConfigMotor.php";

const DEFINICION_METRICAS = [
    {
        campo: "w_especialidad",
        codigo: "Pe",
        titulo: "Especialidad Técnica",
        descripcion: "Coincidencia exacta con la especialidad requerida del servicio",
        colorCls: "bg-primary text-white",
        predeterminado: 22
    },
    {
        campo: "w_calidad",
        codigo: "Pq",
        titulo: "Calidad (Cero Retrabajos)",
        descripcion: "Desempeño sin reclamos de garantía aprobados en 90 días",
        colorCls: "bg-success text-white",
        predeterminado: 16
    },
    {
        campo: "w_eficiencia",
        codigo: "Pt",
        titulo: "Eficiencia en Tiempo Laborable",
        descripcion: "Relación entre minutos estimados y minutos reales efectivos (90d)",
        colorCls: "bg-info text-dark",
        predeterminado: 12
    },
    {
        campo: "w_equidad",
        codigo: "Pb",
        titulo: "Equidad de Carga Diaria",
        descripcion: "Balance de minutos trabajados durante la jornada actual",
        colorCls: "bg-warning text-dark",
        predeterminado: 10
    },
    {
        campo: "w_exp_servicio",
        codigo: "Pr",
        titulo: "Experiencia en el Servicio",
        descripcion: "Historial de ejecuciones exitosas en ese servicio (180d)",
        colorCls: "bg-secondary text-white",
        predeterminado: 9
    },
    {
        campo: "w_marca_veh",
        codigo: "Pm",
        titulo: "Experiencia en Marca y Vehículo",
        descripcion: "Trabajos previos en la marca y atención previa al vehículo",
        colorCls: "bg-dark text-white",
        predeterminado: 8
    },
    {
        campo: "w_csat",
        codigo: "Ps",
        titulo: "Satisfacción del Cliente (CSAT)",
        descripcion: "Promedio normalizado de encuestas post-servicio en 90 días",
        colorCls: "bg-primary-subtle text-primary border border-primary-subtle",
        predeterminado: 8
    },
    {
        campo: "w_confiabilidad",
        codigo: "Pc",
        titulo: "Confiabilidad Operativa",
        descripcion: "Tasa de confirmaciones vs. rechazos, timeouts y pausas cortas",
        colorCls: "bg-success-subtle text-success border border-success-subtle",
        predeterminado: 6
    },
    {
        campo: "w_ajuste_jornada",
        codigo: "Ph",
        titulo: "Ajuste a Jornada Laboral",
        descripcion: "Capacidad proyectada de concluir dentro del horario de hoy",
        colorCls: "bg-info-subtle text-info-emphasis border border-info-subtle",
        predeterminado: 5
    },
    {
        campo: "w_constancia",
        codigo: "Pa",
        titulo: "Constancia y Antigüedad",
        descripcion: "Permanencia activa en la sucursal y baja tasa de permisos (90d)",
        colorCls: "bg-secondary-subtle text-secondary border border-secondary-subtle",
        predeterminado: 4
    }
];

let estadoSucursalSeleccionada = 0;
let cacheSucursalesCfg = [];
let cacheBahiasCfg = [];
let cacheServiciosCfg = [];
let cacheEspecialidadesCfg = [];

document.addEventListener("DOMContentLoaded", () => {
    construirTarjetasMetricasDOM();
    configurarTabsConfigMotor();
    configurarEventosConfigMotor();
    cargarTodoConfig();
});

function escaparHtmlCfg(valor) {
    return String(valor ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function construirTarjetasMetricasDOM() {
    const contenedor = document.getElementById("contenedor_metricas_inputs");
    if (!contenedor) return;

    contenedor.innerHTML = DEFINICION_METRICAS.map(m => `
        <div class="col-md-6">
            <div class="metrica-item-card h-100 d-flex justify-content-between align-items-center gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="metrica-codigo-pill ${m.colorCls}">${escaparHtmlCfg(m.codigo)}</span>
                    <div>
                        <label class="fw-bold text-dark small mb-0 d-block" for="input_${m.campo}">
                            ${escaparHtmlCfg(m.titulo)}
                        </label>
                        <small class="text-muted d-block" style="font-size: 0.72rem; line-height: 1.2;">
                            ${escaparHtmlCfg(m.descripcion)}
                        </small>
                    </div>
                </div>
                <div class="input-group input-group-sm" style="width: 102px; flex-shrink: 0;">
                    <input type="number"
                           class="form-control fw-bold text-end border-secondary input-peso-metrica"
                           id="input_${m.campo}"
                           name="${m.campo}"
                           data-campo="${m.campo}"
                           min="0"
                           max="100"
                           step="1"
                           value="${m.predeterminado}"
                           required>
                    <span class="input-group-text bg-light fw-semibold">%</span>
                </div>
            </div>
        </div>
    `).join("");

    contenedor.querySelectorAll(".input-peso-metrica").forEach(inp => {
        inp.addEventListener("input", recalcularSumaPesosUI);
        inp.addEventListener("change", recalcularSumaPesosUI);
    });
}

function configurarTabsConfigMotor() {
    const botones = document.querySelectorAll("#tabsConfigMotor [data-bs-toggle='tab']");
    botones.forEach(btn => {
        btn.addEventListener("click", function () {
            botones.forEach(b => {
                b.classList.remove("active", "text-dark");
                b.classList.add("text-primary");
            });
            this.classList.add("active", "text-dark");
            this.classList.remove("text-primary");

            const destino = this.getAttribute("data-bs-target");
            document.querySelectorAll("#pane-matriz-bahias, #pane-reglas-servicios").forEach(p => {
                p.classList.remove("show", "active");
            });
            const pane = document.querySelector(destino);
            if (pane) {
                pane.classList.add("show", "active");
            }
        });
    });
}

function configurarEventosConfigMotor() {
    const selSucursal = document.getElementById("sel_sucursal_config");
    if (selSucursal) {
        selSucursal.addEventListener("change", function () {
            const nuevaSuc = parseInt(this.value || "0", 10);
            if (nuevaSuc > 0) {
                estadoSucursalSeleccionada = nuevaSuc;
                cargarTodoConfig(nuevaSuc);
            }
        });
    }

    const txtBuscarServ = document.getElementById("txt_buscar_servicio_cfg");
    const selFiltroEsp = document.getElementById("sel_filtro_esp_servicio");
    const selFiltroObl = document.getElementById("sel_filtro_obl_servicio");
    if (txtBuscarServ) txtBuscarServ.addEventListener("input", renderizarTablaServiciosCfg);
    if (selFiltroEsp) selFiltroEsp.addEventListener("change", renderizarTablaServiciosCfg);
    if (selFiltroObl) selFiltroObl.addEventListener("change", renderizarTablaServiciosCfg);

    const formRegla = document.getElementById("formReglaScoring");
    if (formRegla) {
        formRegla.addEventListener("submit", guardarReglaScoringSubmit);
    }

    const formCfg = document.getElementById("formConfigTaller");
    if (formCfg) {
        formCfg.addEventListener("submit", guardarConfigTallerSubmit);
    }

    const formBahia = document.getElementById("formConfigBahia");
    if (formBahia) {
        formBahia.addEventListener("submit", guardarBahiaEspecialidadSubmit);
    }

    const formServ = document.getElementById("formEditarServicioEsp");
    if (formServ) {
        formServ.addEventListener("submit", guardarServicioEspecialidadSubmit);
    }
}

function cargarTodoConfig(idSucursalForzada = null) {
    const sucQuery = idSucursalForzada || estadoSucursalSeleccionada || "";
    const url = sucQuery
        ? `${API_CONFIG_MOTOR}?action=cargar_todo&id_sucursal=${encodeURIComponent(sucQuery)}`
        : `${API_CONFIG_MOTOR}?action=cargar_todo`;

    fetch(url)
        .then(async res => {
            const payload = await res.json();
            if (res.status === 403) {
                Swal.fire({
                    title: "Acceso Restringido",
                    text: payload.message || "Solo usuarios Administradores pueden acceder a esta pantalla.",
                    icon: "error",
                    confirmButtonText: "Ir al Menú"
                }).then(() => {
                    window.location.href = "/Taller/Taller-Mecanica/Menu.php";
                });
                return null;
            }
            return payload;
        })
        .then(resp => {
            if (!resp) return;
            if (!resp.success || !resp.data) {
                Swal.fire("Error", resp.message || "No fue posible cargar la configuración del motor.", "error");
                return;
            }

            const d = resp.data;
            estadoSucursalSeleccionada = parseInt(d.id_sucursal_actual || 1, 10);
            cacheSucursalesCfg = Array.isArray(d.sucursales) ? d.sucursales : [];
            cacheBahiasCfg = Array.isArray(d.bahias) ? d.bahias : [];
            cacheServiciosCfg = Array.isArray(d.servicios) ? d.servicios : [];
            cacheEspecialidadesCfg = Array.isArray(d.especialidades) ? d.especialidades : [];

            renderizarSelectorSucursalesCfg();
            aplicarReglaScoringUI(d.regla_activa || {}, d.historial_reglas || []);
            aplicarConfigTallerUI(d.configuracion_taller || {}, d.horario_mecanica || {});
            poblarSelectoresEspecialidadesCfg();
            renderizarMatrizBahiasCfg();
            renderizarTablaServiciosCfg();
        })
        .catch(() => {
            Swal.fire("Error de Conexión", "No se pudo comunicar con el controlador de configuración.", "error");
        });
}

function renderizarSelectorSucursalesCfg() {
    const sel = document.getElementById("sel_sucursal_config");
    const badgeSuc = document.getElementById("badge_sucursal_parametros");
    if (!sel) return;

    if (cacheSucursalesCfg.length === 0) {
        sel.innerHTML = `<option value="${estadoSucursalSeleccionada}">Sucursal #${estadoSucursalSeleccionada}</option>`;
        return;
    }

    sel.innerHTML = cacheSucursalesCfg
        .map(s => `<option value="${s.id_sucursal}">${escaparHtmlCfg(s.nombre)}</option>`)
        .join("");
    sel.value = String(estadoSucursalSeleccionada);

    const actualObj = cacheSucursalesCfg.find(s => Number(s.id_sucursal) === Number(estadoSucursalSeleccionada));
    if (badgeSuc) {
        badgeSuc.textContent = actualObj ? actualObj.nombre : `Sucursal #${estadoSucursalSeleccionada}`;
    }
}

function aplicarReglaScoringUI(regla, historial) {
    const badgeId = document.getElementById("badge_regla_activa_id");
    const lblMeta = document.getElementById("lbl_meta_regla_activa");
    const pesosPct = regla.pesos_porcentaje || {};

    if (badgeId) {
        badgeId.textContent = regla.id_regla ? `Regla Activa #${regla.id_regla}` : "Regla Predeterminada";
    }
    if (lblMeta) {
        if (regla.id_regla && regla.fecha_creacion_fmt) {
            lblMeta.textContent = `Vigente desde ${regla.fecha_creacion_fmt} (${regla.usuario_nombre || "Admin"})`;
        } else {
            lblMeta.textContent = "Cada cambio archiva la versión previa y preserva trazabilidad en tareas históricas";
        }
    }

    DEFINICION_METRICAS.forEach(m => {
        const inp = document.getElementById(`input_${m.campo}`);
        if (!inp) return;
        const val = pesosPct[m.campo] !== undefined
            ? Number(pesosPct[m.campo])
            : (regla[m.campo] !== undefined ? Math.round(Number(regla[m.campo]) * 100) : m.predeterminado);
        inp.value = String(Math.round(val));
    });

    recalcularSumaPesosUI();
    renderizarHistorialReglasUI(historial);
}

function renderizarHistorialReglasUI(historial) {
    const cont = document.getElementById("contenedor_historial_reglas");
    if (!cont) return;

    if (!Array.isArray(historial) || historial.length === 0) {
        cont.innerHTML = `<span class="text-muted fst-italic">No existen reglas anteriores archivadas aún.</span>`;
        return;
    }

    cont.innerHTML = `
        <div class="d-flex flex-wrap gap-1 mt-1">
            ${historial.map(h => {
                const p = h.pesos_porcentaje || {};
                const resumen = DEFINICION_METRICAS.map(m => Math.round(Number(p[m.campo] ?? (h[m.campo] * 100) ?? 0))).join("/");
                return `<span class="badge bg-white text-dark border shadow-sm fw-normal py-1 px-2" title="Creada: ${escaparHtmlCfg(h.fecha_creacion_fmt || "")} por ${escaparHtmlCfg(h.usuario_nombre || "")}">
                    <strong class="text-secondary">#${h.id_regla}</strong>: ${escaparHtmlCfg(resumen)}
                </span>`;
            }).join("")}
        </div>
    `;
}

function recalcularSumaPesosUI() {
    const badge = document.getElementById("badge_suma_pesos");
    const barra = document.getElementById("barra_progreso_pesos");
    const btnGuardar = document.getElementById("btn_guardar_regla");

    let suma = 0;
    let todosValidos = true;
    let tieneFraccion = false;

    DEFINICION_METRICAS.forEach(m => {
        const inp = document.getElementById(`input_${m.campo}`);
        if (!inp) return;
        const raw = inp.value.trim();
        const num = Number(raw);
        if (raw === "" || Number.isNaN(num) || num < 0 || num > 100) {
            todosValidos = false;
            inp.classList.add("is-invalid");
            return;
        }
        if (Math.abs(num - Math.round(num)) > 0.0001) {
            tieneFraccion = true;
            todosValidos = false;
            inp.classList.add("is-invalid");
            suma += num;
            return;
        }
        inp.classList.remove("is-invalid");
        suma += num;
    });

    const sumaRedondeada = Math.round(suma * 100) / 100;
    const cuadraExacto = todosValidos && !tieneFraccion && Math.abs(sumaRedondeada - 100) < 0.0001;

    if (badge) {
        if (cuadraExacto) {
            badge.className = "badge bg-success fs-6 px-3 py-2 shadow-sm";
            badge.textContent = `Suma: ${sumaRedondeada.toFixed(2)} % ✓`;
        } else {
            badge.className = "badge bg-danger fs-6 px-3 py-2 shadow-sm";
            badge.textContent = tieneFraccion
                ? `Suma: ${sumaRedondeada.toFixed(2)} % (Use enteros %)`
                : `Suma: ${sumaRedondeada.toFixed(2)} % ✕`;
        }
    }

    if (barra) {
        const ancho = Math.max(0, Math.min(100, sumaRedondeada));
        barra.style.width = `${ancho}%`;
        barra.className = cuadraExacto ? "progress-bar bg-success" : "progress-bar bg-danger";
    }

    if (btnGuardar) {
        btnGuardar.disabled = !cuadraExacto;
    }

    return cuadraExacto;
}

function restaurarPesosPredeterminados() {
    DEFINICION_METRICAS.forEach(m => {
        const inp = document.getElementById(`input_${m.campo}`);
        if (inp) {
            inp.value = String(m.predeterminado);
        }
    });
    recalcularSumaPesosUI();
}

function guardarReglaScoringSubmit(e) {
    e.preventDefault();
    if (!recalcularSumaPesosUI()) {
        Swal.fire("Suma Inválida", "La suma exacta de las 10 métricas debe ser 100%.", "warning");
        return;
    }

    const fd = new FormData();
    fd.append("formato", "porcentaje");
    DEFINICION_METRICAS.forEach(m => {
        const inp = document.getElementById(`input_${m.campo}`);
        fd.append(m.campo, inp ? inp.value.trim() : "0");
    });

    const btn = document.getElementById("btn_guardar_regla");
    if (btn) btn.disabled = true;

    fetch(`${API_CONFIG_MOTOR}?action=guardar_regla_scoring`, {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(resp => {
            recalcularSumaPesosUI();
            if (resp.success) {
                Swal.fire("Regla Activada", resp.message, "success");
                cargarTodoConfig(estadoSucursalSeleccionada);
            } else {
                Swal.fire("Validación", resp.message || "No se pudo guardar la regla de scoring.", "warning");
            }
        })
        .catch(() => {
            recalcularSumaPesosUI();
            Swal.fire("Error", "Fallo de red al guardar la regla de scoring.", "error");
        });
}

function aplicarConfigTallerUI(cfg, horario) {
    const inpInsp = document.getElementById("cfg_tiempo_inspeccion");
    const inpPausa = document.getElementById("cfg_tope_pausa_prol");
    const inpConf = document.getElementById("cfg_min_confirmacion");
    const lblMeta = document.getElementById("lbl_meta_config_taller");

    if (inpInsp) inpInsp.value = cfg.tiempo_estimado_inspeccion_min ?? 45;
    if (inpPausa) inpPausa.value = cfg.tope_min_pausa_prol ?? 60;
    if (inpConf) inpConf.value = cfg.min_confirmacion ?? 15;

    if (lblMeta) {
        lblMeta.textContent = cfg.fecha_actualizacion_fmt
            ? `Últ. actualización: ${cfg.fecha_actualizacion_fmt} (${cfg.usuario_nombre || "Admin"})`
            : "Valores predeterminados para esta sucursal";
    }

    const lblHor = document.getElementById("lbl_jornada_horario");
    const lblDias = document.getElementById("lbl_jornada_dias");
    const lblMin = document.getElementById("lbl_jornada_minutos");

    if (lblHor) {
        lblHor.textContent = `${horario.hora_ini_fmt || "08:00"} – ${horario.hora_fin_fmt || "18:00"}`;
    }
    if (lblDias) {
        const dLab = Number(horario.dias_lab || 6);
        const descDias = dLab === 6 ? "6 días (Lun–Sáb)" : (dLab === 5 ? "5 días (Lun–Vie)" : `${dLab} días/sem`);
        lblDias.textContent = descDias;
    }
    if (lblMin) {
        lblMin.textContent = `${horario.jornada_minutos || 600} min`;
    }
}

function guardarConfigTallerSubmit(e) {
    e.preventDefault();
    const tiempoInsp = parseInt(document.getElementById("cfg_tiempo_inspeccion")?.value || "0", 10);
    const topePausa = parseInt(document.getElementById("cfg_tope_pausa_prol")?.value || "0", 10);
    const minConf = parseInt(document.getElementById("cfg_min_confirmacion")?.value || "0", 10);

    if (tiempoInsp <= 0 || topePausa <= 0 || minConf <= 0) {
        Swal.fire("Valores Inválidos", "Todos los tiempos operativos deben ser enteros mayores a 0 minutos.", "warning");
        return;
    }

    const fd = new FormData();
    fd.append("id_sucursal", String(estadoSucursalSeleccionada));
    fd.append("tiempo_estimado_inspeccion_min", String(tiempoInsp));
    fd.append("tope_min_pausa_prol", String(topePausa));
    fd.append("min_confirmacion", String(minConf));

    const btn = document.getElementById("btn_guardar_config");
    if (btn) btn.disabled = true;

    fetch(`${API_CONFIG_MOTOR}?action=guardar_config_taller`, {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(resp => {
            if (btn) btn.disabled = false;
            if (resp.success) {
                Swal.fire("Parámetros Guardados", resp.message, "success");
                if (resp.data) {
                    aplicarConfigTallerUI(resp.data, {
                        hora_ini_fmt: document.getElementById("lbl_jornada_horario")?.textContent.split("–")[0]?.trim() || "08:00",
                        hora_fin_fmt: document.getElementById("lbl_jornada_horario")?.textContent.split("–")[1]?.trim() || "18:00",
                        dias_lab: 6,
                        jornada_minutos: parseInt(document.getElementById("lbl_jornada_minutos")?.textContent || "600", 10)
                    });
                } else {
                    cargarTodoConfig(estadoSucursalSeleccionada);
                }
            } else {
                Swal.fire("Validación", resp.message || "No se pudieron actualizar los parámetros.", "warning");
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            Swal.fire("Error", "Fallo de comunicación al guardar los parámetros.", "error");
        });
}

function poblarSelectoresEspecialidadesCfg() {
    const selFiltro = document.getElementById("sel_filtro_esp_servicio");
    const selModalServ = document.getElementById("edit_serv_id_especialidad");

    if (selFiltro) {
        const actual = selFiltro.value;
        let html = '<option value="">Todas las especialidades</option>';
        cacheEspecialidadesCfg.forEach(e => {
            html += `<option value="${e.id_especialidad}">${escaparHtmlCfg(e.nombre)}</option>`;
        });
        html += '<option value="sin_asignar">Sin especialidad configurada</option>';
        selFiltro.innerHTML = html;
        if (actual) selFiltro.value = actual;
    }

    if (selModalServ) {
        let htmlM = '<option value="">Seleccione especialidad...</option>';
        cacheEspecialidadesCfg.forEach(e => {
            htmlM += `<option value="${e.id_especialidad}">${escaparHtmlCfg(e.nombre)}</option>`;
        });
        selModalServ.innerHTML = htmlM;
    }
}

function renderizarMatrizBahiasCfg() {
    const tbody = document.getElementById("tbody_matriz_bahias");
    const badgeTotal = document.getElementById("badge_total_bahias_cfg");
    if (badgeTotal) {
        badgeTotal.textContent = String(cacheBahiasCfg.length);
    }
    if (!tbody) return;

    if (cacheBahiasCfg.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="6" class="text-center py-4 text-muted">
                    No existen bahías activas del departamento de Mecánica en esta sucursal.
                </td>
            </tr>`;
        return;
    }

    tbody.innerHTML = cacheBahiasCfg.map(b => {
        const espList = Array.isArray(b.especialidades) ? b.especialidades : [];
        const dedicadas = espList.filter(e => Number(e.prioridad_uso) === 1);
        const compatibles = espList.filter(e => Number(e.prioridad_uso) === 2);

        let badgeEstado = `<span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Disponible</span>`;
        if (b.estado_bahia === "Ocupada") {
            badgeEstado = `<span class="badge bg-warning text-dark"><i class="fas fa-car me-1"></i>Ocupada</span>`;
        } else if (b.estado_bahia === "Mantenimiento") {
            badgeEstado = `<span class="badge bg-danger"><i class="fas fa-wrench me-1"></i>Mantenimiento</span>`;
        }

        const htmlDedicadas = dedicadas.length > 0
            ? dedicadas.map(e => `<span class="badge bg-primary me-1 mb-1"><i class="fas fa-star me-1"></i>${escaparHtmlCfg(e.nombre)} (P1)</span>`).join("")
            : `<span class="text-muted small fst-italic">Ninguna dedicada</span>`;

        const htmlCompatibles = compatibles.length > 0
            ? compatibles.map(e => `<span class="badge bg-info text-dark me-1 mb-1">${escaparHtmlCfg(e.nombre)} (P2)</span>`).join("")
            : `<span class="text-muted small fst-italic">Sin respaldo P2</span>`;

        return `
            <tr>
                <td class="ps-3 fw-bold text-primary">#${b.id_bahia}</td>
                <td class="fw-semibold text-dark">
                    <i class="fas fa-warehouse text-secondary me-2"></i>${escaparHtmlCfg(b.descripcion || `Bahía #${b.id_bahia}`)}
                </td>
                <td class="text-center">${badgeEstado}</td>
                <td>${htmlDedicadas}</td>
                <td>${htmlCompatibles}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-primary fw-bold shadow-sm" onclick="abrirModalConfigBahia(${b.id_bahia})">
                        <i class="fas fa-sliders-h me-1"></i>Configurar
                    </button>
                </td>
            </tr>
        `;
    }).join("");
}

function abrirModalConfigBahia(idBahia) {
    const bahia = cacheBahiasCfg.find(b => Number(b.id_bahia) === Number(idBahia));
    if (!bahia) return;

    document.getElementById("modal_id_bahia").value = String(bahia.id_bahia);
    document.getElementById("lbl_modal_bahia_desc").textContent = bahia.descripcion || `Bahía #${bahia.id_bahia}`;

    const mapaActual = new Map();
    (bahia.especialidades || []).forEach(e => {
        mapaActual.set(Number(e.id_especialidad), Number(e.prioridad_uso || 1));
    });

    const cont = document.getElementById("contenedor_especialidades_bahia_modal");
    cont.innerHTML = cacheEspecialidadesCfg.map(esp => {
        const idE = Number(esp.id_especialidad);
        const activa = mapaActual.has(idE);
        const prio = activa ? mapaActual.get(idE) : 1;

        return `
            <div class="fila-esp-modal d-flex flex-wrap justify-content-between align-items-center gap-2 ${activa ? "activa" : ""}" id="fila_modal_esp_${idE}">
                <div class="form-check mb-0">
                    <input class="form-check-input chk-esp-bahia" type="checkbox" id="chk_bahia_esp_${idE}" value="${idE}" ${activa ? "checked" : ""}>
                    <label class="form-check-label fw-bold text-dark" for="chk_bahia_esp_${idE}" style="cursor: pointer;">
                        ${escaparHtmlCfg(esp.nombre)}
                        <small class="d-block text-muted fw-normal">${escaparHtmlCfg(esp.descripcion || "")}</small>
                    </label>
                </div>
                <div style="width: 220px;">
                    <select class="form-select form-select-sm border-secondary fw-semibold sel-prio-bahia" id="sel_prio_esp_${idE}" ${activa ? "" : "disabled"}>
                        <option value="1" ${prio === 1 ? "selected" : ""}>P1 — Dedicada (Primaria)</option>
                        <option value="2" ${prio === 2 ? "selected" : ""}>P2 — Compatible (Respaldo)</option>
                    </select>
                </div>
            </div>
        `;
    }).join("");

    cont.querySelectorAll(".chk-esp-bahia").forEach(chk => {
        chk.addEventListener("change", function () {
            const idE = this.value;
            const fila = document.getElementById(`fila_modal_esp_${idE}`);
            const sel = document.getElementById(`sel_prio_esp_${idE}`);
            if (fila) fila.classList.toggle("activa", this.checked);
            if (sel) sel.disabled = !this.checked;
            actualizarConteoModalBahia();
        });
    });

    actualizarConteoModalBahia();
    abrirModalCfg("modalConfigBahia");
}

function actualizarConteoModalBahia() {
    const total = document.querySelectorAll("#contenedor_especialidades_bahia_modal .chk-esp-bahia:checked").length;
    const badge = document.getElementById("badge_modal_bahia_conteo");
    const btn = document.getElementById("btn_guardar_bahia_esp");
    if (badge) {
        badge.textContent = `${total} seleccionada(s)`;
        badge.className = total > 0 ? "badge bg-primary fs-6" : "badge bg-danger fs-6";
    }
    if (btn) {
        btn.disabled = total === 0;
    }
}

function guardarBahiaEspecialidadSubmit(e) {
    e.preventDefault();
    const idBahia = parseInt(document.getElementById("modal_id_bahia")?.value || "0", 10);
    const seleccionadas = [];

    document.querySelectorAll("#contenedor_especialidades_bahia_modal .chk-esp-bahia:checked").forEach(chk => {
        const idEsp = parseInt(chk.value, 10);
        const selPrio = document.getElementById(`sel_prio_esp_${idEsp}`);
        const prio = parseInt(selPrio ? selPrio.value : "1", 10);
        seleccionadas.push({
            id_especialidad: idEsp,
            prioridad_uso: prio === 2 ? 2 : 1
        });
    });

    if (seleccionadas.length === 0) {
        Swal.fire({
            title: "Especialidad Requerida",
            text: "Toda bahía mecánica debe tener al menos 1 especialidad activa asignada.",
            icon: "warning",
            target: document.getElementById("modalConfigBahia")
        });
        return;
    }

    const fd = new FormData();
    fd.append("id_bahia", String(idBahia));
    fd.append("especialidades", JSON.stringify(seleccionadas));

    const btn = document.getElementById("btn_guardar_bahia_esp");
    if (btn) btn.disabled = true;

    fetch(`${API_CONFIG_MOTOR}?action=guardar_bahia_especialidad`, {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(resp => {
            if (btn) btn.disabled = false;
            if (resp.success) {
                const idx = cacheBahiasCfg.findIndex(b => Number(b.id_bahia) === idBahia);
                if (idx >= 0 && resp.data && Array.isArray(resp.data.especialidades)) {
                    cacheBahiasCfg[idx].especialidades = resp.data.especialidades;
                }
                renderizarMatrizBahiasCfg();
                cerrarModalCfg("modalConfigBahia");
                Swal.fire("Bahía Actualizada", resp.message, "success");
            } else {
                Swal.fire({
                    title: "Atención",
                    text: resp.message || "No se pudo actualizar la bahía.",
                    icon: "warning",
                    target: document.getElementById("modalConfigBahia")
                });
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            Swal.fire({
                title: "Error",
                text: "Error de conexión al guardar las especialidades de la bahía.",
                icon: "error",
                target: document.getElementById("modalConfigBahia")
            });
        });
}

function renderizarTablaServiciosCfg() {
    const tbody = document.getElementById("tbody_reglas_servicios");
    const badgeTotal = document.getElementById("badge_total_servicios_cfg");
    if (badgeTotal) {
        badgeTotal.textContent = String(cacheServiciosCfg.length);
    }
    if (!tbody) return;

    const termino = (document.getElementById("txt_buscar_servicio_cfg")?.value || "").toLowerCase().trim();
    const filtroEsp = document.getElementById("sel_filtro_esp_servicio")?.value || "";
    const filtroObl = document.getElementById("sel_filtro_obl_servicio")?.value || "todos";

    const filtrados = cacheServiciosCfg.filter(s => {
        if (filtroEsp === "sin_asignar" && s.id_especialidad) return false;
        if (filtroEsp && filtroEsp !== "sin_asignar" && String(s.id_especialidad || "") !== String(filtroEsp)) return false;

        if (filtroObl !== "todos") {
            if (!s.id_especialidad) return false;
            if (String(s.es_obligatoria) !== String(filtroObl)) return false;
        }

        if (!termino) return true;
        const texto = `#${s.id_tipo_servicio} ${s.nombre || ""} ${s.descripcion || ""} ${s.especialidad_nombre || ""}`.toLowerCase();
        return texto.includes(termino);
    });

    if (filtrados.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center py-4 text-muted">
                    Ningún servicio coincide con el criterio de búsqueda.
                </td>
            </tr>`;
        return;
    }

    tbody.innerHTML = filtrados.map(s => {
        const tieneEsp = Boolean(s.id_especialidad);
        const espHtml = tieneEsp
            ? `<span class="fw-semibold text-dark"><i class="fas fa-certificate text-primary me-1"></i>${escaparHtmlCfg(s.especialidad_nombre)}</span>`
            : `<span class="badge bg-secondary-subtle text-secondary border">Sin asignar</span>`;

        let reqHtml = `<span class="text-muted small">—</span>`;
        if (tieneEsp) {
            reqHtml = Number(s.es_obligatoria) === 1
                ? `<span class="badge bg-danger"><i class="fas fa-lock me-1"></i>Obligatoria</span>`
                : `<span class="badge bg-info text-dark">Opcional</span>`;
        }

        const cantMec = Math.max(1, parseInt(s.cantidad_mecanicos || 1, 10));
        const clsMec = cantMec >= 3
            ? "bg-dark text-white"
            : (cantMec === 2 ? "bg-primary text-white" : "bg-light text-dark border");

        const indivHtml = Number(s.es_indivisible) === 1
            ? `<span class="badge bg-warning text-dark border border-warning"><i class="fas fa-link me-1"></i>Indivisible</span>`
            : `<span class="badge bg-light text-muted border">Flexible</span>`;

        return `
            <tr>
                <td class="ps-3 fw-bold text-primary">#${s.id_tipo_servicio}</td>
                <td>
                    <div class="fw-bold text-dark">${escaparHtmlCfg(s.nombre)}</div>
                    ${s.descripcion ? `<small class="text-muted">${escaparHtmlCfg(s.descripcion)}</small>` : ""}
                </td>
                <td class="text-center">
                    <span class="badge bg-light text-dark border font-monospace">${s.minutos_estimados} min</span>
                    <small class="d-block text-muted" style="font-size: 0.7rem;">${escaparHtmlCfg(s.tiempo_estimado_fmt || "")}</small>
                </td>
                <td>${espHtml}</td>
                <td class="text-center">${reqHtml}</td>
                <td class="text-center">
                    <span class="badge ${clsMec} px-2 py-1"><i class="fas fa-user-cog me-1"></i>${cantMec} mecánico${cantMec > 1 ? "s" : ""}</span>
                </td>
                <td class="text-center">${indivHtml}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-success fw-bold shadow-sm" onclick="abrirModalEditarServicio(${s.id_tipo_servicio})">
                        <i class="fas fa-edit me-1"></i>Editar
                    </button>
                </td>
            </tr>
        `;
    }).join("");
}

function abrirModalEditarServicio(idTipoServicio) {
    const serv = cacheServiciosCfg.find(s => Number(s.id_tipo_servicio) === Number(idTipoServicio));
    if (!serv) return;

    document.getElementById("edit_id_tipo_servicio").value = String(serv.id_tipo_servicio);
    document.getElementById("lbl_edit_servicio_nombre").textContent = `#${serv.id_tipo_servicio} — ${serv.nombre}`;
    document.getElementById("lbl_edit_servicio_tiempo").textContent = `${serv.minutos_estimados} min (${serv.tiempo_estimado_fmt || ""})`;

    const selEsp = document.getElementById("edit_serv_id_especialidad");
    if (selEsp) {
        selEsp.value = serv.id_especialidad ? String(serv.id_especialidad) : "";
    }

    const selObl = document.getElementById("edit_serv_es_obligatoria");
    if (selObl) {
        selObl.value = String(Number(serv.es_obligatoria) === 1 ? 1 : 0);
    }

    const inpCant = document.getElementById("edit_serv_cantidad_mecanicos");
    if (inpCant) {
        inpCant.value = String(Math.max(1, parseInt(serv.cantidad_mecanicos || 1, 10)));
    }

    const chkIndiv = document.getElementById("edit_serv_es_indivisible");
    if (chkIndiv) {
        chkIndiv.checked = Number(serv.es_indivisible) === 1;
    }

    abrirModalCfg("modalEditarServicioEsp");
}

function guardarServicioEspecialidadSubmit(e) {
    e.preventDefault();
    const idTipoServicio = parseInt(document.getElementById("edit_id_tipo_servicio")?.value || "0", 10);
    const idEspecialidad = parseInt(document.getElementById("edit_serv_id_especialidad")?.value || "0", 10);
    const esObligatoria = parseInt(document.getElementById("edit_serv_es_obligatoria")?.value || "0", 10) === 1 ? 1 : 0;
    const cantidadMecanicos = parseInt(document.getElementById("edit_serv_cantidad_mecanicos")?.value || "0", 10);
    const esIndivisible = document.getElementById("edit_serv_es_indivisible")?.checked ? 1 : 0;

    if (idEspecialidad <= 0) {
        Swal.fire({
            title: "Especialidad Requerida",
            text: "Seleccione la especialidad requerida para este servicio.",
            icon: "warning",
            target: document.getElementById("modalEditarServicioEsp")
        });
        return;
    }

    if (!cantidadMecanicos || cantidadMecanicos < 1) {
        Swal.fire({
            title: "Cantidad Inválida",
            text: "La cantidad de mecánicos debe ser al menos 1.",
            icon: "warning",
            target: document.getElementById("modalEditarServicioEsp")
        });
        return;
    }

    const fd = new FormData();
    fd.append("id_tipo_servicio", String(idTipoServicio));
    fd.append("id_especialidad", String(idEspecialidad));
    fd.append("es_obligatoria", String(esObligatoria));
    fd.append("cantidad_mecanicos", String(cantidadMecanicos));
    fd.append("es_indivisible", String(esIndivisible));

    const btn = document.getElementById("btn_guardar_serv_esp");
    if (btn) btn.disabled = true;

    fetch(`${API_CONFIG_MOTOR}?action=guardar_servicio_especialidad`, {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(resp => {
            if (btn) btn.disabled = false;
            if (resp.success && resp.data) {
                const idx = cacheServiciosCfg.findIndex(s => Number(s.id_tipo_servicio) === idTipoServicio);
                if (idx >= 0) {
                    cacheServiciosCfg[idx].id_especialidad = resp.data.id_especialidad;
                    cacheServiciosCfg[idx].especialidad_nombre = resp.data.especialidad_nombre;
                    cacheServiciosCfg[idx].es_obligatoria = resp.data.es_obligatoria;
                    cacheServiciosCfg[idx].cantidad_mecanicos = resp.data.cantidad_mecanicos;
                    cacheServiciosCfg[idx].es_indivisible = resp.data.es_indivisible;
                }
                renderizarTablaServiciosCfg();
                cerrarModalCfg("modalEditarServicioEsp");
                Swal.fire("Regla Actualizada", resp.message, "success");
            } else {
                Swal.fire({
                    title: "Atención",
                    text: resp.message || "No se pudo guardar la regla del servicio.",
                    icon: "warning",
                    target: document.getElementById("modalEditarServicioEsp")
                });
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            Swal.fire({
                title: "Error",
                text: "Error de conexión al guardar la regla del servicio.",
                icon: "error",
                target: document.getElementById("modalEditarServicioEsp")
            });
        });
}

function abrirModalCfg(id) {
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

function cerrarModalCfg(id) {
    const el = document.getElementById(id);
    if (!el) return;
    if (window.bootstrap) {
        const inst = bootstrap.Modal.getInstance(el);
        if (inst) inst.hide();
    }
    el.style.display = "none";
    el.classList.remove("show");
    el.setAttribute("aria-hidden", "true");
    document.querySelectorAll(".modal-backdrop").forEach(mb => mb.remove());
    document.body.classList.remove("modal-open");
    document.body.style.overflow = "";
}
