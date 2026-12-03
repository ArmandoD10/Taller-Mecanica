<?php
require("../../layout.php");
require("../../header.php");

$id_usuario_vista = (int)($_SESSION['id_usuario'] ?? 0);
$id_nivel_vista = (int)($_SESSION['id_nivel'] ?? 0);
$es_admin_vista = ($id_usuario_vista > 0 && $id_nivel_vista === 1);
?>

<style>
    .metrica-item-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 0.5rem;
        padding: 0.6rem 0.75rem;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .metrica-item-card:focus-within {
        border-color: #0d6efd;
        box-shadow: 0 0 0 0.18rem rgba(13, 110, 253, 0.12);
    }
    .metrica-codigo-pill {
        width: 38px;
        height: 38px;
        border-radius: 0.45rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 0.85rem;
        flex-shrink: 0;
    }
    .param-operativo-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-left: 4px solid #0d6efd;
        border-radius: 0.5rem;
        padding: 0.75rem 0.9rem;
    }
    .param-operativo-card.borde-warning {
        border-left-color: #ffc107;
    }
    .param-operativo-card.borde-danger {
        border-left-color: #dc3545;
    }
    .jornada-info-card {
        background: linear-gradient(135deg, #f8fafc 0%, #eef4ff 100%);
        border: 1px solid #cbd5e1;
        border-radius: 0.5rem;
        padding: 0.8rem 0.95rem;
    }
    .fila-esp-modal {
        border: 1px solid #e2e8f0;
        border-radius: 0.45rem;
        padding: 0.55rem 0.75rem;
        background-color: #ffffff;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    .fila-esp-modal.activa {
        background-color: #f0f7ff;
        border-color: #9ec5fe;
    }
</style>

<main class="contenido mb-5">
    <div class="container-fluid px-4">
        <?php if (!$es_admin_vista) : ?>
            <div class="row justify-content-center mt-5">
                <div class="col-lg-6 col-md-8">
                    <div class="card border-danger border-2 shadow-sm">
                        <div class="card-header bg-danger text-white py-3">
                            <h5 class="mb-0 fw-bold">
                                <i class="fas fa-shield-alt me-2"></i>Acceso Restringido — Solo Administrador
                            </h5>
                        </div>
                        <div class="card-body p-4 text-center">
                            <i class="fas fa-user-lock text-danger mb-3" style="font-size: 3rem;"></i>
                            <p class="text-dark fw-semibold mb-2">
                                No cuenta con privilegios de Administrador para modificar la configuración del Motor de Asignación.
                            </p>
                            <p class="text-muted small mb-4">
                                Si requiere ajustar reglas de scoring, parámetros de sucursal o matrices de bahías, contacte al Administrador del sistema.
                            </p>
                            <a href="/Taller/Taller-Mecanica/Menu.php" class="btn btn-primary fw-bold px-4">
                                <i class="fas fa-arrow-left me-2"></i>Volver al Menú Principal
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php else : ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center mt-4 mb-4 gap-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h2 class="mb-0 fw-bold text-dark">
                            <i class="fas fa-sliders-h me-2 text-primary"></i>Configuración del Motor de Asignación
                        </h2>
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="badge_regla_activa_id">Regla #--</span>
                    </div>
                    <small class="text-muted">
                        Ponderación multicriterio de 10 métricas, tiempos operativos por sucursal, matriz física de bahías y reglas técnicas de servicios
                    </small>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="input-group shadow-sm" style="min-width: 280px;">
                        <span class="input-group-text bg-white border-secondary fw-semibold text-dark">
                            <i class="fas fa-building text-primary me-2"></i>Sucursal
                        </span>
                        <select class="form-select border-secondary fw-semibold" id="sel_sucursal_config" aria-label="Sucursal activa">
                            <option value="">Cargando sucursales...</option>
                        </select>
                    </div>
                    <button type="button" class="btn btn-outline-secondary shadow-sm fw-semibold" onclick="cargarTodoConfig()" title="Recargar datos desde MariaDB">
                        <i class="fas fa-sync-alt me-1"></i>Sincronizar
                    </button>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-xl-7 col-lg-7">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white py-3 border-bottom">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <h5 class="mb-0 fw-bold text-dark">
                                        <i class="fas fa-balance-scale text-primary me-2"></i>10 Métricas Ponderadas
                                    </h5>
                                    <small class="text-muted" id="lbl_meta_regla_activa">Cada cambio archiva la versión previa y preserva trazabilidad en tareas históricas</small>
                                </div>
                                <span class="badge bg-success fs-6 px-3 py-2 shadow-sm" id="badge_suma_pesos">
                                    Suma: 100.00 % ✓
                                </span>
                            </div>
                            <div class="progress mt-2" style="height: 7px;">
                                <div class="progress-bar bg-success" id="barra_progreso_pesos" role="progressbar" style="width: 100%;" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>

                        <form id="formReglaScoring" class="d-flex flex-column flex-grow-1">
                            <div class="card-body bg-light flex-grow-1">
                                <div class="row g-2" id="contenedor_metricas_inputs"></div>

                                <div class="mt-3 pt-2 border-top">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="small fw-bold text-secondary">
                                            <i class="fas fa-history me-1"></i>Historial reciente de reglas anteriores (últimas 5)
                                        </span>
                                    </div>
                                    <div id="contenedor_historial_reglas" class="small text-muted">
                                        Sin versiones previas archivadas.
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer bg-white py-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold" onclick="restaurarPesosPredeterminados()">
                                    <i class="fas fa-undo me-1"></i>Restaurar Predeterminados (22/16/12/10/9/8/8/6/5/4)
                                </button>
                                <button type="submit" class="btn btn-primary fw-bold px-4 shadow-sm" id="btn_guardar_regla">
                                    <i class="fas fa-save me-2"></i>Guardar Regla
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="col-xl-5 col-lg-5">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <h5 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-cogs text-success me-2"></i>Parámetros Operativos
                                </h5>
                                <small class="text-muted">Tiempos de control aplicados a la sucursal seleccionada</small>
                            </div>
                            <span class="badge bg-dark px-2 py-1" id="badge_sucursal_parametros">Sucursal</span>
                        </div>

                        <form id="formConfigTaller" class="d-flex flex-column flex-grow-1">
                            <div class="card-body bg-light d-flex flex-column gap-3 flex-grow-1">
                                <div class="param-operativo-card shadow-sm">
                                    <div class="d-flex justify-content-between align-items-center gap-3">
                                        <div>
                                            <label class="fw-bold text-dark mb-0 d-block" for="cfg_tiempo_inspeccion">
                                                <i class="fas fa-clipboard-check text-primary me-1"></i>Tiempo Est. Inspección
                                            </label>
                                            <small class="text-muted">Duración base proyectada en cola FIFO de recepción</small>
                                        </div>
                                        <div class="input-group input-group-sm" style="width: 135px; flex-shrink: 0;">
                                            <input type="number" class="form-control fw-bold text-center border-secondary" id="cfg_tiempo_inspeccion" name="tiempo_estimado_inspeccion_min" min="1" max="480" required>
                                            <span class="input-group-text bg-light fw-semibold">min</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="param-operativo-card borde-warning shadow-sm">
                                    <div class="d-flex justify-content-between align-items-center gap-3">
                                        <div>
                                            <label class="fw-bold text-dark mb-0 d-block" for="cfg_tope_pausa_prol">
                                                <i class="fas fa-pause-circle text-warning me-1"></i>Tope Trabajo Temporal en Pausa Prolongada
                                            </label>
                                            <small class="text-muted">Duración máxima de servicios asignables a técnicos en pausa prolongada</small>
                                        </div>
                                        <div class="input-group input-group-sm" style="width: 135px; flex-shrink: 0;">
                                            <input type="number" class="form-control fw-bold text-center border-secondary" id="cfg_tope_pausa_prol" name="tope_min_pausa_prol" min="1" max="600" required>
                                            <span class="input-group-text bg-light fw-semibold">min</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="param-operativo-card borde-danger shadow-sm">
                                    <div class="d-flex justify-content-between align-items-center gap-3">
                                        <div>
                                            <label class="fw-bold text-dark mb-0 d-block" for="cfg_min_confirmacion">
                                                <i class="fas fa-hourglass-half text-danger me-1"></i>Límite de Confirmación de Mecánico
                                            </label>
                                            <small class="text-muted">Ventana máxima antes de marcar Timeout y reasignar automáticamente</small>
                                        </div>
                                        <div class="input-group input-group-sm" style="width: 135px; flex-shrink: 0;">
                                            <input type="number" class="form-control fw-bold text-center border-secondary" id="cfg_min_confirmacion" name="min_confirmacion" min="1" max="180" required>
                                            <span class="input-group-text bg-light fw-semibold">min</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="jornada-info-card mt-auto">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="fw-bold text-dark small text-uppercase">
                                            <i class="far fa-clock text-primary me-1"></i>Jornada Laborable de Mecánica (`departamento`)
                                        </span>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Informativo</span>
                                    </div>
                                    <div class="row g-2 text-center">
                                        <div class="col-4">
                                            <div class="bg-white border rounded py-1 px-2">
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">Horario</small>
                                                <strong class="text-dark small" id="lbl_jornada_horario">08:00 – 18:00</strong>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <div class="bg-white border rounded py-1 px-2">
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">Días Laborables</small>
                                                <strong class="text-dark small" id="lbl_jornada_dias">6 días (Lun–Sáb)</strong>
                                            </div>
                                        </div>
                                        <div class="col-4">
                                            <div class="bg-white border rounded py-1 px-2">
                                                <small class="text-muted d-block" style="font-size: 0.7rem;">Capacidad / Día</small>
                                                <strong class="text-primary small" id="lbl_jornada_minutos">600 min</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer bg-white py-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <small class="text-muted" id="lbl_meta_config_taller">Sincronizado con sucursal activa</small>
                                <button type="submit" class="btn btn-success fw-bold px-4 shadow-sm" id="btn_guardar_config">
                                    <i class="fas fa-check-circle me-2"></i>Guardar Parámetros
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs mb-3 border-bottom" id="tabsConfigMotor" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-bold text-dark" id="btn-tab-bahias" data-bs-toggle="tab" data-bs-target="#pane-matriz-bahias" type="button" role="tab">
                        <i class="fas fa-warehouse text-primary me-2"></i>Matriz de Bahías
                        <span class="badge bg-primary ms-1" id="badge_total_bahias_cfg">0</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-bold text-primary" id="btn-tab-servicios" data-bs-toggle="tab" data-bs-target="#pane-reglas-servicios" type="button" role="tab">
                        <i class="fas fa-tools text-success me-2"></i>Reglas de Servicios
                        <span class="badge bg-success ms-1" id="badge_total_servicios_cfg">0</span>
                    </button>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade show active" id="pane-matriz-bahias" role="tabpanel">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <h5 class="mb-0 fw-bold text-dark">
                                    <i class="fas fa-th-large text-primary me-2"></i>Especialidades Habilitadas por Bahía Mecánica
                                </h5>
                                <small class="text-muted">
                                    <strong>Dedicada (P1)</strong> tiene prioridad primaria de ruteo; <strong>Compatible (P2)</strong> actúa como respaldo cuando las bahías dedicadas están ocupadas
                                </small>
                            </div>
                            <div class="d-flex gap-2 align-items-center small">
                                <span class="badge bg-primary"><i class="fas fa-star me-1"></i>P1 = Dedicada</span>
                                <span class="badge bg-info text-dark"><i class="fas fa-check me-1"></i>P2 = Compatible</span>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th class="ps-3" style="width: 80px;">ID</th>
                                            <th>Bahía Mecánica</th>
                                            <th class="text-center" style="width: 145px;">Estado Actual</th>
                                            <th>Especialidades Dedicadas (P1)</th>
                                            <th>Especialidades Compatibles (P2)</th>
                                            <th class="text-center" style="width: 140px;">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody_matriz_bahias">
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">Cargando bahías mecánicas...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="pane-reglas-servicios" role="tabpanel">
                    <div class="card shadow-sm border-0">
                        <div class="card-header bg-white py-3 border-bottom">
                            <div class="row g-2 align-items-center">
                                <div class="col-lg-5 col-md-6">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-light"><i class="fas fa-search text-muted"></i></span>
                                        <input type="text" class="form-control" id="txt_buscar_servicio_cfg" placeholder="Buscar servicio por nombre, ID o especialidad...">
                                    </div>
                                </div>
                                <div class="col-lg-4 col-md-3">
                                    <select class="form-select form-select-sm" id="sel_filtro_esp_servicio">
                                        <option value="">Todas las especialidades</option>
                                    </select>
                                </div>
                                <div class="col-lg-3 col-md-3">
                                    <select class="form-select form-select-sm" id="sel_filtro_obl_servicio">
                                        <option value="todos">Todos (Obligatoria y Opcional)</option>
                                        <option value="1">Solo Especialidad Obligatoria</option>
                                        <option value="0">Solo Especialidad Opcional</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th class="ps-3" style="width: 75px;">ID</th>
                                            <th>Servicio (`tipo_servicio`)</th>
                                            <th class="text-center" style="width: 130px;">Tiempo Est.</th>
                                            <th>Especialidad Requerida</th>
                                            <th class="text-center" style="width: 145px;">Tipo Requisito</th>
                                            <th class="text-center" style="width: 145px;">Cant. Mecánicos</th>
                                            <th class="text-center" style="width: 130px;">Indivisible</th>
                                            <th class="text-center" style="width: 120px;">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tbody_reglas_servicios">
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">Cargando reglas de servicios...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="modalConfigBahia" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content border-primary border-2 shadow-lg">
                        <div class="modal-header bg-primary text-white">
                            <h5 class="modal-title fw-bold">
                                <i class="fas fa-warehouse me-2"></i>Configurar Especialidades de Bahía
                            </h5>
                            <button type="button" class="btn-close btn-close-white" onclick="cerrarModalCfg('modalConfigBahia')"></button>
                        </div>
                        <form id="formConfigBahia">
                            <div class="modal-body bg-light">
                                <input type="hidden" id="modal_id_bahia" value="">
                                <div class="d-flex flex-wrap justify-content-between align-items-center bg-white border rounded p-3 mb-3 shadow-sm gap-2">
                                    <div>
                                        <small class="text-muted d-block text-uppercase fw-bold" style="font-size: 0.7rem;">Bahía Seleccionada</small>
                                        <span class="fw-bold text-dark fs-6" id="lbl_modal_bahia_desc">-</span>
                                    </div>
                                    <span class="badge bg-primary fs-6" id="badge_modal_bahia_conteo">0 seleccionadas</span>
                                </div>

                                <div class="d-flex flex-column gap-2" id="contenedor_especialidades_bahia_modal"></div>
                            </div>
                            <div class="modal-footer bg-white border-top">
                                <button type="button" class="btn btn-secondary" onclick="cerrarModalCfg('modalConfigBahia')">Cancelar</button>
                                <button type="submit" class="btn btn-primary fw-bold px-4" id="btn_guardar_bahia_esp">
                                    <i class="fas fa-save me-2"></i>Guardar Configuración de Bahía
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="modalEditarServicioEsp" tabindex="-1" data-bs-backdrop="static" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-success border-2 shadow-lg">
                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title fw-bold">
                                <i class="fas fa-tools me-2"></i>Editar Regla Técnica del Servicio
                            </h5>
                            <button type="button" class="btn-close btn-close-white" onclick="cerrarModalCfg('modalEditarServicioEsp')"></button>
                        </div>
                        <form id="formEditarServicioEsp">
                            <div class="modal-body bg-light">
                                <input type="hidden" id="edit_id_tipo_servicio" value="">

                                <div class="bg-white border rounded p-3 mb-3 shadow-sm">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <small class="text-muted d-block text-uppercase fw-bold" style="font-size: 0.7rem;">Servicio</small>
                                            <span class="fw-bold text-dark" id="lbl_edit_servicio_nombre">-</span>
                                        </div>
                                        <span class="badge bg-dark" id="lbl_edit_servicio_tiempo">0 min</span>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold text-dark" for="edit_serv_id_especialidad">
                                        Especialidad Requerida <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select border-secondary shadow-sm" id="edit_serv_id_especialidad" required></select>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark" for="edit_serv_es_obligatoria">
                                            Carácter del Requisito
                                        </label>
                                        <select class="form-select border-secondary shadow-sm" id="edit_serv_es_obligatoria">
                                            <option value="1">Obligatoria (Filtro Duro)</option>
                                            <option value="0">Opcional / Deseable (Scoring)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold text-dark" for="edit_serv_cantidad_mecanicos">
                                            Cantidad de Mecánicos <span class="text-danger">*</span>
                                        </label>
                                        <div class="input-group shadow-sm">
                                            <input type="number" class="form-control border-secondary fw-bold text-center" id="edit_serv_cantidad_mecanicos" min="1" max="15" value="1" required>
                                            <span class="input-group-text bg-white">técnico(s)</span>
                                        </div>
                                        <small class="text-muted">Permite 1, 2, 3 o más mecánicos</small>
                                    </div>
                                </div>

                                <div class="bg-white border rounded p-3 shadow-sm">
                                    <div class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="edit_serv_es_indivisible" value="1">
                                        <label class="form-check-label fw-bold text-dark" for="edit_serv_es_indivisible" style="cursor: pointer;">
                                            Servicio Indivisible (Cupo Estricto)
                                        </label>
                                    </div>
                                    <small class="text-muted d-block mt-1">
                                        Si está activo, el motor solo asignará la tarea cuando estén disponibles simultáneamente todos los mecánicos requeridos; de lo contrario la enviará a cola.
                                    </small>
                                </div>
                            </div>
                            <div class="modal-footer bg-white border-top">
                                <button type="button" class="btn btn-secondary" onclick="cerrarModalCfg('modalEditarServicioEsp')">Cancelar</button>
                                <button type="submit" class="btn btn-success fw-bold px-4" id="btn_guardar_serv_esp">
                                    <i class="fas fa-save me-2"></i>Guardar Regla
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<script src="/Taller/Taller-Mecanica/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<?php if ($es_admin_vista) : ?>
<script src="../../modules/Taller/Scripts_ConfigMotor.js?v=<?php echo filemtime(__DIR__ . '/../../modules/Taller/Scripts_ConfigMotor.js'); ?>"></script>
<?php endif; ?>
</body>
</html>
