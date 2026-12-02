<?php
require("../../layout.php");
require("../../header.php");
?>

<style>
    :root { --form-border-color: #0b2a70; --form-bg-header: #e6edff; }
    .hoja-inspeccion { background: #fff; border: 2px solid var(--form-border-color); padding: 20px; max-width: 1000px; margin: 0 auto; font-family: Arial, sans-serif; font-size: 11px; color: #000; }
    .section-title { background-color: var(--form-border-color); color: white; padding: 5px 10px; font-weight: bold; text-align: center; margin-top: 10px; margin-bottom: 8px; font-size: 13px; }
    .sub-section-title { background-color: var(--form-bg-header); color: var(--form-border-color); border: 1px solid var(--form-border-color); padding: 4px; text-align: center; font-weight: bold; }
    .table-inspeccion { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    .table-inspeccion th, .table-inspeccion td { border: 1px solid #ccc; padding: 2px 4px; vertical-align: middle; }
    .car-diagram-box { border: 1px solid #ccc; text-align: center; padding: 5px; }
    .img-referencia { max-width: 100%; height: auto; object-fit: contain; }

    #lista_clientes_busqueda, #lista_clientes_cola, #resultados_trabajos { z-index: 1060; max-height: 200px; overflow-y: auto; }
    .fila-cola-resaltada { background-color: #fff8e1 !important; transition: background-color 0.4s ease; }

    @page { size: letter; margin: 0; }
    @media print {
        body * { visibility: hidden; }
        #hoja-impresion, #hoja-impresion * { visibility: visible; }
        #hoja-impresion { position: absolute; left: 0; top: 0; width: 100%; border: none; padding: 10mm; margin: 0; }
        .btn-imprimir, .no-print, .modal, .modal-backdrop, header, footer, .sidebar, nav, .navbar { display: none !important; }
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        
        select, input { border: none !important; background: transparent !important; appearance: none; -webkit-appearance: none; -moz-appearance: none; font-weight: bold; padding: 0 !important; }
        #lista_clientes_busqueda, #buscar_trabajo_container, .btn-close { display: none !important; } 
        .input-group-text { background: transparent !important; border: none !important; }
        #msg_contexto { display: none !important; }
        #lista_trabajos_agregados { border: none !important; background: transparent !important; padding: 0 !important; }
        .badge { color: #000 !important; background-color: transparent !important; border: 1px solid #000 !important; padding: 2px 5px !important; margin-bottom: 2px !important; }
    }
</style>

<main class="contenido mb-5">
    <div class="container-fluid px-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 mt-3 btn-imprimir">
            <div>
                <h3 class="mb-0 fw-bold"><i class="fas fa-clipboard-check text-primary me-2"></i>Recepción e Inspección de Vehículos</h3>
                <small class="text-muted">Cola estricta de llegada (FIFO) atendida exclusivamente por Asesores Técnicos</small>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="/Taller/Taller-Mecanica/view/Taller/CHistorialInspeccion.php" class="btn btn-outline-secondary">
                    <i class="fas fa-history me-1"></i>Historial
                </a>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print me-1"></i>Imprimir Hoja
                </button>
                <button type="submit" form="formulario_inspeccion" class="btn btn-success fw-bold" id="btnGuardar">
                    <i class="fas fa-save me-1"></i>Guardar Inspección
                </button>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3 btn-imprimir" id="panel_cola_inspeccion">
            <div class="card-header bg-dark text-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <span class="fw-bold"><i class="fas fa-stream text-info me-2"></i>Cola de Inspección en Vivo (FIFO)</span>
                    <span class="badge bg-warning text-dark" id="badge_cola_espera">En Espera: 0</span>
                    <span class="badge bg-primary" id="badge_cola_en_curso">En Inspección: 0</span>
                    <span class="badge bg-success" id="badge_asesores_libres">Asesores Disponibles: 0</span>
                    <span class="badge bg-secondary" id="badge_tiempo_est_insp">Est. 45 min laborables</span>
                </div>
                <button type="button" class="btn btn-sm btn-outline-light" onclick="cargarColaInspeccion()" title="Actualizar tablero FIFO">
                    <i class="fas fa-sync-alt me-1"></i>Actualizar
                </button>
            </div>
            <div class="card-body py-3">
                <div id="alerta_restriccion_asesor" class="d-none mb-3"></div>

                <div class="row g-2 align-items-center mb-3">
                    <div class="col-lg-4 col-md-12">
                        <button type="button" class="btn btn-outline-primary w-100 fw-bold" onclick="abrirModalLlegadaCola()">
                            <i class="fas fa-car-side me-2"></i>Registrar Llegada a Cola
                        </button>
                    </div>
                    <div class="col-lg-8 col-md-12">
                        <div class="input-group">
                            <span class="input-group-text bg-light fw-bold">
                                <i class="fas fa-user-tie text-primary me-1"></i>Asesor Técnico
                            </span>
                            <select class="form-select" id="sel_asesor_cola">
                                <option value="">Cargando asesores técnicos...</option>
                            </select>
                            <button type="button" class="btn btn-primary fw-bold" id="btnTomarSiguienteCola" onclick="tomarSiguienteInspeccionFIFO()">
                                <i class="fas fa-play me-1"></i>Tomar Siguiente Inspección (FIFO)
                            </button>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle table-sm mb-0" id="tabla_cola_inspeccion">
                        <thead class="table-light text-secondary small text-uppercase">
                            <tr>
                                <th class="text-center" style="width: 90px;">Posición</th>
                                <th>Vehículo / Cliente</th>
                                <th class="text-center" style="width: 150px;">Origen</th>
                                <th class="text-center" style="width: 145px;">Hora Llegada</th>
                                <th class="text-center" style="width: 115px;">Tiempo Est.</th>
                                <th class="text-center" style="width: 200px;">Fin Estimado / Espera</th>
                                <th class="text-center" style="width: 170px;">Estado / Asesor</th>
                                <th class="text-center" style="width: 130px;">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbody_cola_inspeccion">
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">Cargando cola de inspección...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card border-success shadow-sm mb-3 d-none btn-imprimir" id="panel_inspeccion_activa">
            <div class="card-body py-2 px-3 bg-success bg-opacity-10">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <span class="badge bg-success fs-6 px-3 py-2" id="lbl_id_insp_activa">INSPECCIÓN EN CURSO</span>
                        <div>
                            <div class="fw-bold text-dark" id="lbl_vehiculo_insp_activa">-</div>
                            <small class="text-muted">Asesor Técnico: <strong id="lbl_asesor_insp_activa">-</strong></small>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="text-center px-2 border-end border-success border-opacity-25">
                            <small class="text-muted d-block" style="font-size: 11px;">Hora Inicio</small>
                            <span class="fw-bold text-dark small" id="lbl_hora_inicio_insp">--:--</span>
                        </div>
                        <div class="text-center px-2 border-end border-success border-opacity-25">
                            <small class="text-muted d-block" style="font-size: 11px;">Fin Estimado (Laborable)</small>
                            <span class="fw-bold text-primary small" id="lbl_hora_fin_est_insp">--:--</span>
                        </div>
                        <div class="text-center px-2">
                            <small class="text-muted d-block" style="font-size: 11px;">Tiempo Transcurrido</small>
                            <span class="badge bg-dark font-monospace fs-6" id="lbl_tiempo_transcurrido_insp">00:00</span>
                        </div>
                        <button type="button" class="btn btn-success fw-bold shadow-sm" id="btnFinalizarInspeccion" onclick="ejecutarFinalizarInspeccion()">
                            <i class="fas fa-check-double me-1"></i>Finalizar Inspección
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="hoja-inspeccion" id="hoja-impresion">
            <form id="formulario_inspeccion" method="POST">
                
                <input type="hidden" id="id_orden" name="id_orden" value="">
                <input type="hidden" id="id_inspeccion" name="id_inspeccion" value="">
                <input type="hidden" id="hora_inicio_inspeccion" name="hora_inicio_inspeccion" value="">
                <div id="msg_contexto"></div>
                <div class="row align-items-center mb-2">
                    <div class="col-4 text-center">
                        <img src="../../img/logo.png" alt="Logo Taller" style="max-width: 180px; height: auto; display: block; margin: 0 auto;">
                        <small class="fw-bold d-block mt-1" style="color: var(--form-border-color); font-size: 10px;">MECÁNICA AUTOMOTRIZ</small>
                    </div>
                    <div class="col-4 text-center"><h5 class="fw-bold mb-0">HOJA DE INSPECCIÓN</h5></div>
                    <div class="col-4">
                        <table class="table table-bordered table-sm mb-0">
                            <tr><th class="bg-light p-1">FECHA</th><td><input type="date" class="form-control form-control-sm border-0" value="<?= date('Y-m-d') ?>"></td></tr>
                            <tr><th class="bg-light p-1">ASESOR</th><td><select class="form-select form-select-sm border-0 fw-bold" id="id_empleado" name="id_empleado" required></select></td></tr>
                        </table>
                    </div>
                </div>

                <div class="section-title text-start ps-3 mt-0">INFORMACIÓN DEL CLIENTE Y VEHÍCULO</div>
                <div class="row px-2">
                    <div class="col-6 mb-1 position-relative">
                        <label class="fw-bold">Buscar Cliente:</label>
                        <input type="text" class="form-control form-control-sm border-dark" id="txt_buscar_cliente" placeholder="Nombre o Cédula..." autocomplete="off">
                        <input type="hidden" id="id_cliente" name="id_cliente" required>
                        <ul class="list-group position-absolute w-100 d-none shadow" id="lista_clientes_busqueda"></ul>
                    </div>
                    <div class="col-6 mb-1">
                        <label class="fw-bold">Vehículo Vinculado:</label>
                        <select class="form-select form-select-sm border-dark" id="id_vehiculo" name="id_vehiculo" required>
                            <option value="">Seleccione un cliente primero...</option>
                        </select>
                        <div id="badges_vehiculos_activos_hoja" class="mt-1 d-flex flex-wrap gap-1 no-print"></div>
                    </div>
                </div>

                <div class="row px-2 mt-2">
                    <div class="col-6">
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text fw-bold">KM</span>
                            <input type="number" class="form-control border-dark" id="kilometraje_recepcion" name="kilometraje_recepcion" min="0" required>
                            <div class="input-group-text border-dark">
                                <input class="form-check-input mt-0 me-1" type="radio" name="km_milla" value="Kms" checked> Kms
                                <input class="form-check-input mt-0 ms-2 me-1" type="radio" name="km_milla" value="Millas"> Mi
                            </div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="input-group input-group-sm mb-2">
                            <span class="input-group-text fw-bold">Nivel Combustible</span>
                            <select class="form-select border-dark" id="nivel_combustible" name="nivel_combustible" required>
                                <option value="Reserva">Reserva (E)</option>
                                <option value="1/4">1/4</option>
                                <option value="1/2" selected>1/2</option>
                                <option value="3/4">3/4</option>
                                <option value="Lleno">Lleno (F)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="section-title text-start ps-3 mt-2">MOTIVO DE VISITA / TRABAJOS SOLICITADOS</div>
                <div class="row px-2 mb-2">
                    <div class="col-md-12 mb-2" id="buscar_trabajo_container">
                        <div class="input-group input-group-sm position-relative">
                            <span class="input-group-text bg-white border-dark"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="buscar_trabajo" class="form-control border-dark" placeholder="Buscar y añadir trabajos del catálogo..." oninput="buscarTrabajos(this.value)">
                            <div id="resultados_trabajos" class="list-group position-absolute w-100 shadow d-none" style="top: 100%;"></div>
                        </div>
                    </div>
                    
                    <div class="col-md-12 mb-2">
                        <div id="lista_trabajos_agregados" class="d-flex flex-wrap gap-1 p-2 bg-light rounded border border-dark min-vh-50" style="min-height: 40px;">
                            <span class="text-muted w-100 text-center pt-1" style="font-style: italic;">No se han añadido trabajos específicos.</span>
                        </div>
                    </div>

                    <div class="col-md-12">
                        <textarea class="form-control form-control-sm border-dark" name="motivo_visita" id="motivo_visita" rows="2" placeholder="Notas adicionales del cliente..."></textarea>
                    </div>
                </div>

                <div class="section-title text-start ps-3 mt-2">ESTADO GENERAL DEL VEHÍCULO</div>
                <div class="text-center fw-bold mb-2" style="font-size: 12px; color: var(--form-border-color);">
                    LEYENDA: &nbsp;&nbsp; <span class="border px-2 py-1 mx-1">B = Bueno</span> &nbsp;&nbsp; <span class="border px-2 py-1 mx-1">F = Faltante</span> &nbsp;&nbsp; <span class="border px-2 py-1 mx-1">D = Dañado</span>
                </div>

                <div class="row px-2">
                    <div class="col-4">
                        <div class="sub-section-title">Interior</div>
                        <table class="table-inspeccion">
                            <thead><tr><th>Elemento</th><th>B</th><th>F</th><th>D</th></tr></thead>
                            <tbody>
                                <?php
                                $items = ['Beeper', 'Pito/Bocina', 'Luces int.', 'Aire Cond.', 'Radio', 'Cristales', 'Seguros', 'Retrovisor'];
                                foreach ($items as $i => $item) {
                                    echo "<tr><td>$item</td><td class='text-center'><input type='radio' name='int_$i' value='B' checked></td><td class='text-center'><input type='radio' name='int_$i' value='F'></td><td class='text-center'><input type='radio' name='int_$i' value='D'></td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-4">
                        <div class="sub-section-title">Exterior</div>
                        <table class="table-inspeccion">
                            <thead><tr><th>Elemento</th><th>B</th><th>F</th><th>D</th></tr></thead>
                            <tbody>
                                <?php
                                $items_ext = ['Goma Rep.', 'Gato', 'Herram.', 'Llave Rueda', 'Luces Tras.', 'Tapa Comb.', 'Botiquín', 'Triángulo'];
                                foreach ($items_ext as $i => $item) {
                                    echo "<tr><td>$item</td><td class='text-center'><input type='radio' name='ext_$i' value='B' checked></td><td class='text-center'><input type='radio' name='ext_$i' value='F'></td><td class='text-center'><input type='radio' name='ext_$i' value='D'></td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="col-4">
                        <div class="sub-section-title">Motor</div>
                        <table class="table-inspeccion">
                            <thead><tr><th>Elemento</th><th>B</th><th>F</th><th>D</th></tr></thead>
                            <tbody>
                                <?php
                                $items_mot = ['Varilla Aceite', 'Tapón Aceite', 'Radiador', 'Batería', 'Agua L/V', 'Filtro Aire', 'Correas', 'Tapas'];
                                foreach ($items_mot as $i => $item) {
                                    echo "<tr><td>$item</td><td class='text-center'><input type='radio' name='mot_$i' value='B' checked></td><td class='text-center'><input type='radio' name='mot_$i' value='F'></td><td class='text-center'><input type='radio' name='mot_$i' value='D'></td></tr>";
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="section-title text-start ps-3 mt-2">ESTADO FÍSICO Y TESTIGOS</div>
                <div class="row px-2">
                    <div class="col-3">
                        <div class="border p-2 bg-light mb-2">
                            <p class="mb-1 fw-bold">Simbología Daños:</p>
                            <ul class="list-unstyled mb-0 ms-1" style="font-size: 10px;">
                                <li><strong>X</strong> = Falta pieza | <strong>O</strong> = Abolladura</li>
                                <li><strong>—</strong> = Rayazo | <strong>∆</strong> = Roto</li>
                            </ul>
                        </div>
                        <img src="../../img/iconos_motor.jpeg" alt="Testigos" class="img-referencia">
                    </div>
                    <div class="col-9">
                        <div class="car-diagram-box">
                            <div class="row gx-1">
                                <div class="col-6 border-end" style="height: 250px;"><img src="../../img/vehicle-diagram-Converted.jpg" class="img-referencia" style="max-height: 100%;"></div>
                                <div class="col-6" style="height: 250px;"><img src="../../img/interior.png" class="img-referencia" style="max-height: 100%;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row text-center mt-5 mb-2 pb-2">
                    <div class="col-6 mb-2">
                        <div class="mx-auto" style="width: 70%; border-bottom: 1px solid #000; height: 40px;"></div>
                        <label class="fw-bold mt-1 text-dark" style="font-size: 12px;">Firma del Cliente</label>
                        <p class="text-muted mb-0" style="font-size: 9px;">Acepta las condiciones de recepción</p>
                    </div>
                    <div class="col-6 mb-2">
                        <div class="mx-auto" style="width: 70%; border-bottom: 1px solid #000; height: 40px;"></div>
                        <label class="fw-bold mt-1 text-dark" style="font-size: 12px;">Firma Asesor de Servicio</label>
                        <p class="text-muted mb-0" style="font-size: 9px;">Mecánica Automotriz Díaz & Pantaleón</p>
                    </div>
                </div>

            </form>
        </div>
    </div>
</main>

<div class="modal fade no-print" id="modalRegistrarLlegadaCola" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold">
                    <i class="fas fa-car-side me-2"></i>Registrar Llegada a Cola de Inspección
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small text-muted mb-3">
                    <i class="fas fa-clock text-primary me-1"></i>El vehículo ingresará por orden estricto de llegada (FIFO) con tiempo estimado configurado en taller (<strong id="lbl_modal_est_min">45</strong> min laborables).
                </div>
                <div class="mb-3 position-relative">
                    <label class="form-label fw-bold small">1. Buscar Cliente <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="txt_buscar_cliente_cola" placeholder="Escriba nombre o cédula/RNC..." autocomplete="off">
                    <input type="hidden" id="id_cliente_cola" value="">
                    <ul class="list-group position-absolute w-100 d-none shadow" id="lista_clientes_cola"></ul>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold small">2. Seleccionar Vehículo <span class="text-danger">*</span></label>
                    <select class="form-select" id="id_vehiculo_cola">
                        <option value="">Seleccione un cliente primero...</option>
                    </select>
                    <div id="badges_vehiculos_activos_cola" class="mt-2 d-flex flex-wrap gap-1"></div>
                </div>
                <div class="mb-1">
                    <label class="form-label fw-bold small">Cotización Asociada <span class="text-muted fw-normal">(Opcional)</span></label>
                    <input type="number" class="form-control" id="id_cotizacion_cola" min="1" placeholder="Dejar vacío para Llegada Directa">
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary fw-bold" id="btnConfirmarLlegadaCola" onclick="confirmarLlegadaCola()">
                    <i class="fas fa-plus-circle me-1"></i>Encolar Vehículo
                </button>
            </div>
        </div>
    </div>
</div>

<script src="/Taller/Taller-Mecanica/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="/Taller/Taller-Mecanica/modules/Taller/Scripts_Inspeccion.js?v=<?php echo filemtime(__DIR__ . '/../../modules/Taller/Scripts_Inspeccion.js'); ?>"></script>
</body>
</html>