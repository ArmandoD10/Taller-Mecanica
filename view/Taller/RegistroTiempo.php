<?php
require("../../layout.php");
require("../../header.php");
?>

<style>
    .fila-cabecera-orden > td {
        background-color: #f1f5fb !important;
        border-top: 2px solid #cbd5e1 !important;
        border-bottom: 1px solid #cbd5e1 !important;
    }
    .fila-cabecera-orden.orden-completada > td {
        background-color: #f2fbf5 !important;
        border-top: 2px solid #b7e4c7 !important;
    }
    .fila-tarea-orden > td:first-child {
        border-left: 3px solid #0d6efd;
    }
    .fila-tarea-orden.tarea-orden-completada > td:first-child {
        border-left: 3px solid #198754;
    }
</style>

<main class="contenido">
    <div class="container-fluid px-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mt-4 mb-3 gap-2">
            <div>
                <h2 class="mb-0"><i class="fas fa-stopwatch me-2 text-primary"></i>Gestión de Tiempos y Asignaciones</h2>
                <small class="text-muted">Control operativo de bahías de Mecánica, horario laborable (08:00–18:00), scoring de 10 métricas y cola de trabajo</small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-outline-secondary shadow-sm" type="button" onclick="verificarTimeouts(true)" title="Reasignar pendientes con tiempo vencido">
                    <i class="fas fa-hourglass-end me-1"></i>Verificar Vencimientos
                </button>
                <button class="btn btn-success fw-bold shadow-sm" type="button" onclick="abrirModalAsignacionAuto()">
                    <i class="fas fa-robot me-2"></i>Asignación Automática
                </button>
                <button class="btn btn-primary fw-bold shadow-sm" type="button" onclick="nuevaAsignacion()">
                    <i class="fas fa-plus me-2"></i>Asignación Manual
                </button>
            </div>
        </div>

        <ul class="nav nav-tabs mb-3 border-bottom" id="tabsTiemposTaller" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active fw-bold text-dark" id="btn-tab-tareas" data-bs-toggle="tab" data-bs-target="#pane-tareas-piso" type="button" role="tab">
                    <i class="fas fa-tasks text-primary me-2"></i>Tareas Operativas
                    <span class="badge bg-primary ms-1" id="badge_total_tareas">0</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-bold text-primary" id="btn-tab-cola" data-bs-toggle="tab" data-bs-target="#pane-cola-trabajo" type="button" role="tab">
                    <i class="fas fa-layer-group text-warning me-2"></i>Cola de Trabajo
                    <span class="badge bg-danger ms-1" id="badge_total_cola_trabajo">0</span>
                </button>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="pane-tareas-piso" role="tabpanel">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white py-2 px-3 border-bottom">
                        <div class="row g-2 align-items-center">
                            <div class="col-lg-6 col-md-7">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                                    <input type="text" class="form-control" id="txt_filtro_tareas_orden" placeholder="Filtrar por ORD-X, cliente, vehículo, placa, servicio o mecánico...">
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-5">
                                <select class="form-select form-select-sm" id="sel_filtro_estado_orden">
                                    <option value="todas">Todas las órdenes y estados</option>
                                    <option value="ordenes_activas">Órdenes con tareas pendientes/activas</option>
                                    <option value="ordenes_completadas">Órdenes 100% completadas</option>
                                    <option value="En Curso">Tareas En Curso</option>
                                    <option value="Pendiente">Tareas Pendientes de confirmar</option>
                                    <option value="En Cola">Tareas En Cola</option>
                                    <option value="Pausado_Corta">Tareas en Pausa Corta</option>
                                    <option value="Pausado_Prolongada">Tareas en Pausa Prolongada</option>
                                    <option value="Listo_Reanudar">Tareas Listo Reanudar (P1)</option>
                                </select>
                            </div>
                            <div class="col-lg-3 col-md-12 text-lg-end d-flex gap-1 justify-content-lg-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="cambiarColapsoTodasOrdenes(false)" title="Expandir todas las órdenes">
                                    <i class="fas fa-expand-alt me-1"></i>Expandir
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="cambiarColapsoTodasOrdenes(true)" title="Contraer todas las órdenes">
                                    <i class="fas fa-compress-alt me-1"></i>Contraer
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th class="ps-3">Tarea / Orden</th>
                                        <th>Servicio / Bahía</th>
                                        <th>Mecánicos Asignados</th>
                                        <th>Estado</th>
                                        <th>Estimado / Fin Laborable</th>
                                        <th>Tramo (Inicio / Fin)</th>
                                        <th class="text-center">Tiempo Real Efectivo</th>
                                        <th class="text-center" style="min-width: 170px;">Control</th>
                                    </tr>
                                </thead>
                                <tbody id="cuerpoTablaAsignaciones"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pane-cola-trabajo" role="tabpanel">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
                        <div>
                            <h5 class="mb-0 fw-bold text-dark">
                                <i class="fas fa-hourglass-half text-warning me-2"></i>Tareas en Espera de Recursos (`cola_trabajo`)
                            </h5>
                            <small class="text-muted">Ordenadas por prioridad operativa y antigüedad de ingreso (FIFO dentro de cada prioridad)</small>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm fw-bold" onclick="cargarColaTrabajo()">
                                <i class="fas fa-sync-alt me-1"></i>Actualizar
                            </button>
                            <button type="button" class="btn btn-success btn-sm fw-bold shadow-sm" onclick="despacharColaCompleta()">
                                <i class="fas fa-bolt me-1"></i>Procesar Cola
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light text-uppercase small text-muted">
                                    <tr>
                                        <th class="ps-3">#</th>
                                        <th>Orden / Vehículo</th>
                                        <th>Servicio</th>
                                        <th class="text-center">Prioridad</th>
                                        <th>Motivo de Espera</th>
                                        <th>Ingreso / Tiempo en Espera</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody id="cuerpoColaTrabajo">
                                    <tr><td colspan="7" class="text-center py-4 text-muted">Cargando cola de trabajo...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalAsignacionAuto" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 94vw;">
            <div class="modal-content border-success border-2 shadow-lg">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-robot me-2"></i>Motor de Asignación Automática y Scoring (10 Métricas)</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="cerrarModalUI('modalAsignacionAuto')"></button>
                </div>
                <div class="modal-body bg-light">
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-body">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-6">
                                    <label class="fw-bold small text-dark mb-1">Servicio Pendiente o En Cola</label>
                                    <select class="form-select border-secondary" id="sel_servicio_pendiente_auto">
                                        <option value="">Cargando servicios pendientes...</option>
                                    </select>
                                </div>
                                <div class="col-lg-2 col-md-4">
                                    <label class="fw-bold small text-dark mb-1">Prioridad</label>
                                    <select class="form-select border-secondary" id="sel_prioridad_auto">
                                        <option value="Normal">Normal</option>
                                        <option value="Alta">Alta</option>
                                        <option value="Urgente">Urgente</option>
                                        <option value="Baja">Baja</option>
                                    </select>
                                </div>
                                <div class="col-lg-2 col-md-4">
                                    <label class="fw-bold small text-dark mb-1">Bahía Mecánica</label>
                                    <select class="form-select border-secondary" id="sel_bahia_auto">
                                        <option value="">Automática</option>
                                    </select>
                                </div>
                                <div class="col-lg-2 col-md-4">
                                    <button type="button" class="btn btn-outline-success w-100 fw-bold" onclick="despacharColaCompleta()">
                                        <i class="fas fa-bolt me-1"></i>Procesar Cola
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="panel_evaluacion_auto" class="d-none">
                        <div id="alerta_bloqueo_auto" class="alert alert-warning fw-bold small d-none mb-3"></div>

                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-body py-2 px-3 small d-flex flex-wrap justify-content-between align-items-center gap-2" id="resumen_contexto_auto"></div>
                        </div>

                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-header bg-white fw-bold small d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span><i class="fas fa-trophy text-warning me-2"></i>Ranking de Candidatos Elegibles (10 Métricas Ponderadas 0–100)</span>
                                <span class="text-muted" id="lbl_pesos_regla"></span>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover align-middle mb-0">
                                        <thead class="table-light small text-center">
                                            <tr>
                                                <th>#</th>
                                                <th class="text-start">Técnico / Especialidades</th>
                                                <th id="th_metrica_pe" data-bs-toggle="tooltip" title="Especialidad Técnica (22%)">Pe</th>
                                                <th id="th_metrica_pq" data-bs-toggle="tooltip" title="Calidad / Cero Retrabajos 90d (16%)">Pq</th>
                                                <th id="th_metrica_pt" data-bs-toggle="tooltip" title="Eficiencia en Tiempo Laborable 90d (12%)">Pt</th>
                                                <th id="th_metrica_pb" data-bs-toggle="tooltip" title="Equidad de Carga Diaria Hoy (10%)">Pb</th>
                                                <th id="th_metrica_pr" data-bs-toggle="tooltip" title="Experiencia en el Servicio Exacto 180d (9%)">Pr</th>
                                                <th id="th_metrica_pm" data-bs-toggle="tooltip" title="Experiencia en Marca y Vehículo (8%)">Pm</th>
                                                <th id="th_metrica_ps" data-bs-toggle="tooltip" title="Satisfacción del Cliente CSAT 90d (8%)">Ps</th>
                                                <th id="th_metrica_pc" data-bs-toggle="tooltip" title="Confiabilidad Operativa 90d (6%)">Pc</th>
                                                <th id="th_metrica_ph" data-bs-toggle="tooltip" title="Ajuste a Jornada Laboral Proyectada (5%)">Ph</th>
                                                <th id="th_metrica_pa" data-bs-toggle="tooltip" title="Constancia Laboral y Antigüedad (4%)">Pa</th>
                                                <th>Estado</th>
                                                <th>Inactividad / Sueldo</th>
                                                <th>Score</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tbody_ranking_auto"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white fw-bold small text-secondary">
                                <i class="fas fa-filter me-1"></i>Excluidos por Filtro Duro Binario
                            </div>
                            <div class="card-body p-2 small" id="contenedor_descartados_auto"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-white border-top">
                    <button type="button" class="btn btn-secondary" onclick="cerrarModalUI('modalAsignacionAuto')">Cerrar</button>
                    <button type="button" class="btn btn-success fw-bold" id="btnConfirmarAuto" onclick="confirmarAsignacionAutoServicio()" disabled>
                        <i class="fas fa-check-circle me-1"></i>Ejecutar Asignación Automática
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalAsignacion" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-primary border-2 shadow-lg">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title fw-bold" id="tituloModalAsignacion">Asignación Manual</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="cerrarModalAsignacion()"></button>
                </div>
                <form id="formAsignacion">
                    <div class="modal-body bg-light">
                        <input type="hidden" id="id_tarea" name="id_tarea">

                        <div class="row">
                            <div class="col-md-6 mb-3 position-relative">
                                <label class="fw-bold text-dark">1. Seleccionar Orden <span class="text-danger">*</span></label>
                                <div class="input-group shadow-sm">
                                    <span class="input-group-text bg-white border-secondary"><i class="fas fa-search text-primary"></i></span>
                                    <input type="text" class="form-control border-secondary" id="txt_buscar_orden" placeholder="Escriba ORD-X o descripción..." autocomplete="off" required>
                                </div>

                                <div id="info_orden_seleccionada" class="mt-2 p-2 border border-info rounded bg-white shadow-sm d-none">
                                    <small class="d-block text-dark mb-1"><i class="fas fa-user text-primary me-2"></i><strong>Cliente:</strong> <span id="lbl_orden_cliente" class="text-muted"></span></small>
                                    <small class="d-block text-dark"><i class="fas fa-car text-primary me-2"></i><strong>Vehículo:</strong> <span id="lbl_orden_vehiculo" class="text-muted"></span></small>
                                </div>

                                <input type="hidden" name="id_orden" id="id_orden" required>
                                <ul class="list-group position-absolute w-100 d-none shadow" id="lista_ordenes" style="z-index:1000; max-height: 200px; overflow-y: auto; top: 100%;"></ul>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="fw-bold text-dark">2. Servicio de la Orden <span class="text-danger">*</span></label>
                                <select class="form-select border-secondary shadow-sm" name="id_tipo_servicio" id="id_tipo_servicio" required disabled>
                                    <option value="">Seleccione primero una orden...</option>
                                </select>
                                <div id="info_especialidad_servicio" class="mt-2 p-2 rounded border bg-white shadow-sm small d-none"></div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="fw-bold text-dark">Bahía (Mecánica) <span class="text-danger">*</span></label>
                                <select class="form-select border-secondary shadow-sm" name="id_bahia" id="id_bahia" required disabled>
                                    <option value="">Seleccione orden y servicio...</option>
                                </select>
                                <small class="text-muted d-block mt-1" id="lbl_estado_bahia_manual">Seleccione orden y servicio...</small>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="fw-bold text-dark">Tarifa a Aplicar <span class="text-danger">*</span></label>
                                <select class="form-select border-secondary shadow-sm" name="id_precio" id="id_precio" required>
                                    <option value="">Cargando tarifas...</option>
                                </select>
                                <small class="text-muted d-block mt-1" id="lbl_precio_sugerido">Sugerido por servicio: <span class="fw-bold text-muted">RD$ 0.00</span></small>
                            </div>
                            <div class="col-md-4 mb-3 position-relative">
                                <label class="fw-bold text-dark">Maquinaria <small class="text-muted">(Opcional)</small></label>
                                <div class="input-group shadow-sm">
                                    <input type="text" class="form-control border-secondary" id="txt_buscar_maquinaria" placeholder="Buscar..." autocomplete="off">
                                    <button class="btn btn-outline-primary border-secondary fw-bold" type="button" onclick="agregarMaquinariaLista()">
                                        <i class="fas fa-plus"></i>
                                    </button>
                                </div>
                                <input type="hidden" id="id_maquinaria_temp">
                                <ul class="list-group position-absolute w-100 d-none shadow" id="lista_maquinaria" style="z-index:1000; max-height: 150px; overflow-y: auto; top: 100%;"></ul>

                                <div class="mt-2 p-2 border border-secondary rounded bg-white shadow-sm" id="contenedor_maquinaria" style="min-height: 50px;">
                                    <p class="text-muted small m-0" id="msg_sin_maquinaria">Ninguna asignada.</p>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12 mb-3 position-relative">
                                <label class="fw-bold text-dark">Asignar Mecánicos de Piso (`Mecanico` / `Tec. Mecanica`) <span class="text-danger">*</span></label>
                                <small class="text-muted d-block mb-1">El primer técnico añadido asume el rol <strong>Principal</strong> y los adicionales <strong>Auxiliar</strong> (excluye Asesor Técnico y Gerencia).</small>
                                <div class="input-group shadow-sm">
                                    <span class="input-group-text bg-white border-secondary"><i class="fas fa-user-cog text-dark"></i></span>
                                    <input type="text" class="form-control border-secondary border-start-0" id="txt_buscar_empleado" placeholder="Buscar mecánico de piso por nombre o especialidad..." autocomplete="off">
                                    <button class="btn btn-primary fw-bold px-4" type="button" onclick="agregarMecanicoLista()">
                                        <i class="fas fa-plus me-1"></i> Añadir
                                    </button>
                                </div>
                                <input type="hidden" id="id_empleado_temp">
                                <ul class="list-group position-absolute w-100 d-none shadow" id="lista_empleado" style="z-index:1000; max-height: 150px; overflow-y: auto; top: 100%;"></ul>

                                <div class="mt-2 p-2 border border-secondary rounded bg-white shadow-sm" id="contenedor_mecanicos" style="min-height: 60px;">
                                    <p class="text-muted small m-0" id="msg_sin_mecanicos">No hay mecánicos seleccionados.</p>
                                </div>

                                <div id="bloque_anulacion_especialidad" class="alert alert-warning border-warning mt-3 mb-0 shadow-sm d-none">
                                    <div class="fw-bold text-dark small mb-2">
                                        <i class="fas fa-exclamation-triangle text-danger me-1"></i>
                                        <span id="texto_incumplimiento_esp">El mecánico seleccionado no cumple con la especialidad obligatoria del servicio.</span>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input border-dark" type="checkbox" id="forzar_especialidad" name="forzar_especialidad" value="1">
                                        <label class="form-check-label fw-bold small text-dark" for="forzar_especialidad" style="cursor:pointer;">
                                            Autorización de Jefe de Taller: Forzar asignación sin especialidad obligatoria
                                        </label>
                                    </div>
                                    <div>
                                        <label class="fw-bold small text-dark mb-1">Motivo de anulación auditada <span class="text-danger">*</span> <small class="text-muted">(mínimo 10 caracteres)</small></label>
                                        <textarea class="form-control form-control-sm border-secondary" id="motivo_anulacion" name="motivo_anulacion" rows="2" maxlength="200" placeholder="Justifique el motivo operativo para autorizar esta asignación..."></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="fw-bold text-dark">Fecha programada</label>
                                <input type="date" class="form-control border-secondary shadow-sm" name="fecha_asignacion" id="fecha_asignacion" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="fw-bold text-dark">Hora de inicio</label>
                                <input type="time" class="form-control border-secondary shadow-sm" name="hora_prog" id="hora_prog" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light border-top">
                        <button type="button" class="btn btn-secondary" onclick="cerrarModalAsignacion()">Cancelar</button>
                        <button type="submit" class="btn btn-primary fw-bold" id="btnGuardarAsig"><i class="fas fa-save me-2"></i>Guardar Asignación</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalPausa" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-warning border-2 shadow-lg">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold"><i class="fas fa-pause-circle me-2"></i>Registrar Pausa de Trabajo</h5>
                    <button type="button" class="btn-close" onclick="cerrarModalUI('modalPausa')"></button>
                </div>
                <form id="formPausa">
                    <div class="modal-body bg-light">
                        <input type="hidden" id="id_tarea_pausa" name="id_tarea">

                        <div class="mb-3">
                            <label class="fw-bold text-dark mb-1">Tipo de Pausa <span class="text-danger">*</span></label>
                            <select class="form-select border-secondary" id="tipo_pausa" name="tipo_pausa" required>
                                <option value="Corta">Pausa Corta (Técnico y bahía siguen bloqueados)</option>
                                <option value="Prolongada">Pausa Prolongada (Bahía ocupada; técnico libre para servicios cortos)</option>
                            </select>
                        </div>

                        <div id="bloque_pausa_prolongada" class="d-none border rounded p-3 bg-white mb-3 shadow-sm">
                            <div class="small text-muted mb-2">
                                <i class="fas fa-info-circle text-primary me-1"></i>Solo válida por espera de repuesto o servicio externo (prohibida por cotización).
                            </div>
                            <div class="mb-2">
                                <label class="fw-bold small text-dark">Causa de Espera</label>
                                <select class="form-select form-select-sm border-secondary" id="causa_prolongada">
                                    <option value="repuesto">Espera de Repuesto (se reactiva al recibir en almacén)</option>
                                    <option value="externo">Servicio Externo (torno, rectificadora, laboratorio)</option>
                                </select>
                            </div>
                            <div id="bloque_articulo_espera">
                                <label class="fw-bold small text-dark">Repuesto Esperado <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm mb-1" id="txt_filtrar_repuesto_pausa" placeholder="Filtrar repuesto por nombre o serie...">
                                <select class="form-select form-select-sm border-secondary" id="id_articulo_espera" name="id_articulo_espera">
                                    <option value="">Seleccione el artículo en espera...</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="fw-bold text-dark mb-1">Motivo Detallado <span class="text-danger">*</span></label>
                            <textarea class="form-control border-secondary" id="motivo_pausa" name="motivo_pausa" rows="3" maxlength="150" placeholder="Describa el motivo de la pausa..." required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-white border-top">
                        <button type="button" class="btn btn-secondary" onclick="cerrarModalUI('modalPausa')">Cancelar</button>
                        <button type="submit" class="btn btn-warning fw-bold text-dark">
                            <i class="fas fa-pause me-1"></i>Confirmar Pausa
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalTiempos" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-danger border-2 shadow-lg">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold"><i class="fas fa-flag-checkered me-2"></i>Finalizar Trabajo</h5>
                    <button type="button" class="btn-close btn-close-white" onclick="cerrarModalTiempos()"></button>
                </div>
                <form id="formTiempos">
                    <div class="modal-body bg-light">
                        <input type="hidden" id="id_tarea_tiempo" name="id_tarea_tiempo">

                        <div class="row mb-3 text-center bg-white p-2 rounded border shadow-sm mx-1">
                            <div class="col-6 border-end">
                                <span class="text-muted small fw-bold d-block">HORA INICIO</span>
                                <h4 id="lbl_hora_inicio" class="text-primary mb-0">--:--</h4>
                            </div>
                            <div class="col-6">
                                <span class="text-muted small fw-bold d-block">HORA FIN (AHORA)</span>
                                <h4 id="lbl_hora_fin" class="text-danger mb-0">--:--</h4>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold text-dark">Notas y Hallazgos <span class="text-danger">*</span></label>
                            <textarea class="form-control border-secondary shadow-sm" name="notas_hallazgos" id="notas_hallazgos" rows="3" maxlength="150" placeholder="Indique los hallazgos técnicos..." required></textarea>
                        </div>

                        <div class="form-check text-start bg-white p-2 border border-info rounded shadow-sm">
                            <input class="form-check-input ms-1 border-info" type="checkbox" id="forzar_calidad" name="forzar_calidad" value="1">
                            <label class="form-check-label fw-bold text-dark ms-2" for="forzar_calidad" style="cursor: pointer;">
                                Enviar vehículo a Control de Calidad
                            </label>
                            <small class="d-block text-muted ms-2 mt-1" style="font-size: 11px;">Marque esta casilla si este es el último servicio que se le realizará al vehículo y no quedan servicios pausados.</small>
                        </div>
                    </div>
                    <div class="modal-footer bg-light border-top">
                        <button type="button" class="btn btn-secondary" onclick="cerrarModalTiempos()">Cancelar</button>
                        <button type="submit" class="btn btn-danger fw-bold"><i class="fas fa-stop-circle me-2"></i>Confirmar y Finalizar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<script src="/Taller/Taller-Mecanica/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="../../modules/Taller/Scripts_Tiempos.js?v=<?php echo filemtime(__DIR__ . '/../../modules/Taller/Scripts_Tiempos.js'); ?>"></script>
</body>
</html>
