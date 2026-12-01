<?php
include("../../controller/conexion.php");
require_once("../../controller/log_auditoria.php");
require_once("../../services/Taller/MotorAsignacionService.php");

header('Content-Type: application/json');
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$action = $_GET['action'] ?? '';
$id_usuario_sesion = (int)($_SESSION['id_usuario'] ?? 1);
$id_sucursal_activa = obtenerSucursalActiva($conexion, $id_usuario_sesion);

switch ($action) {
    case 'listar':
        listar($conexion, $id_sucursal_activa);
        break;
    case 'cargar_dependencias':
        cargar_dependencias($conexion, $id_sucursal_activa);
        break;
    case 'cargar_servicios_orden':
        cargar_servicios_orden($conexion);
        break;
    case 'guardar_asignacion':
        guardar_asignacion($conexion, $id_usuario_sesion, $id_sucursal_activa);
        break;
    case 'obtener_asignacion':
        obtener_asignacion($conexion);
        break;
    case 'listar_pendientes_auto':
        listar_pendientes_auto($conexion, $id_sucursal_activa);
        break;
    case 'previsualizar_asignacion_auto':
        previsualizar_asignacion_auto($conexion);
        break;
    case 'ejecutar_asignacion_auto':
        ejecutar_asignacion_auto($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'iniciar_tiempo':
        iniciar_tiempo($conexion, $id_usuario_sesion);
        break;
    case 'rechazar_asignacion':
        rechazar_asignacion($conexion, $id_usuario_sesion);
        break;
    case 'verificar_timeouts':
        verificar_timeouts($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'pausar_tiempo':
        pausar_tiempo($conexion, $id_usuario_sesion);
        break;
    case 'marcar_listo_reanudar':
        marcar_listo_reanudar($conexion);
        break;
    case 'reanudar_tiempo':
        reanudar_tiempo($conexion, $id_usuario_sesion);
        break;
    case 'finalizar_tiempo':
        finalizar_tiempo($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'eliminar_asignacion':
        eliminar_asignacion($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
        break;
}

function obtenerSucursalActiva(mysqli $conexion, int $idUsuario): int
{
    $sucSesion = (int)($_SESSION['id_sucursal'] ?? 0);
    if ($sucSesion > 0) {
        return $sucSesion;
    }

    if ($idUsuario > 0) {
        $sql = "SELECT es.id_sucursal
                FROM empleado_usuario eu
                INNER JOIN empleado_sucursal es ON eu.id_empleado = es.id_empleado
                WHERE eu.id_usuario = ?
                  AND eu.estado = 'activo'
                  AND es.estado = 'activo'
                  AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
                LIMIT 1";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $idUsuario);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            $_SESSION['id_sucursal'] = (int)$row['id_sucursal'];
            return (int)$row['id_sucursal'];
        }
    }

    return 1;
}

function listar(mysqli $conexion, int $idSucursal): void
{
    try {
        $sql = "SELECT ap.id_asignacion,
                       ao.id_orden,
                       o.descripcion AS orden_desc,
                       ap.id_tipo_servicio,
                       ts.nombre AS servicio,
                       GROUP_CONCAT(DISTINCT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) SEPARATOR ', ') AS mecanicos_nombres,
                       ap.estado_asignacion,
                       ap.modo_asignacion,
                       ap.motivo_anulacion,
                       ap.puntaje_calculado,
                       ap.prioridad,
                       ap.es_temporal_pausa,
                       ap.fecha_limite_confirmacion,
                       TIMESTAMPDIFF(MINUTE, NOW(), ap.fecha_limite_confirmacion) AS min_restantes_confirmacion,
                       DATE_FORMAT(MIN(rt.hora_inicio), '%h:%i %p') AS hora_inicio_fmt,
                       IF(ap.estado_asignacion = 'Completado', DATE_FORMAT(MAX(rt.hora_fin), '%h:%i %p'), NULL) AS hora_fin_fmt,
                       rt_ult.tipo_pausa AS ultimo_tipo_pausa,
                       rt_ult.motivo_pausa AS ultimo_motivo_pausa,
                       rt_ult.id_articulo_espera,
                       ra.nombre AS articulo_espera_nombre,
                       b.descripcion AS bahia_nombre
                FROM asignacion_personal ap
                INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                INNER JOIN orden o ON ao.id_orden = o.id_orden
                INNER JOIN tipo_servicio ts ON ap.id_tipo_servicio = ts.id_tipo_servicio
                LEFT JOIN taller t ON o.id_orden = t.id_orden AND t.estado = 'activo'
                LEFT JOIN bahia b ON t.id_bahia = b.id_bahia
                LEFT JOIN detalle_asignacion_p dap ON ap.id_asignacion = dap.id_asignacion AND dap.estado = 'activo'
                LEFT JOIN empleado e ON dap.id_empleado = e.id_empleado
                LEFT JOIN persona p ON e.id_persona = p.id_persona
                LEFT JOIN registro_tiempos rt ON ap.id_asignacion = rt.id_asignacion AND rt.estado = 'activo'
                LEFT JOIN registro_tiempos rt_ult ON rt_ult.id_tiempo = (
                    SELECT MAX(rt2.id_tiempo)
                    FROM registro_tiempos rt2
                    WHERE rt2.id_asignacion = ap.id_asignacion AND rt2.estado = 'activo'
                )
                LEFT JOIN repuesto_articulo ra ON rt_ult.id_articulo_espera = ra.id_articulo
                WHERE ap.estado != 'eliminado'
                  AND ap.estado_asignacion != 'Cancelado'
                  AND o.id_sucursal = ?
                GROUP BY ap.id_asignacion, ao.id_orden, o.descripcion, ap.id_tipo_servicio, ts.nombre,
                         ap.estado_asignacion, ap.modo_asignacion, ap.motivo_anulacion, ap.puntaje_calculado, ap.prioridad,
                         ap.es_temporal_pausa, ap.fecha_limite_confirmacion,
                         rt_ult.tipo_pausa, rt_ult.motivo_pausa, rt_ult.id_articulo_espera, ra.nombre, b.descripcion
                ORDER BY FIELD(ap.estado_asignacion, 'Listo_Reanudar', 'En Curso', 'Pausado_Corta', 'Pendiente', 'En Cola', 'Pausado_Prolongada', 'Completado'),
                         FIELD(ap.prioridad, 'Urgente', 'Alta', 'Normal', 'Baja'),
                         ap.id_asignacion DESC";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $idSucursal);
        $stmt->execute();
        echo json_encode(['success' => true, 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Error SQL: ' . $e->getMessage()]);
    }
}

function cargar_dependencias(mysqli $conexion, int $idSucursal): void
{
    try {
        $data = [];

        $sqlOrdenes = "SELECT DISTINCT o.id_orden, o.descripcion,
                              (SELECT e.nombre FROM orden_estado oe INNER JOIN estado e ON oe.id_estado = e.id_estado
                               WHERE oe.id_orden = o.id_orden ORDER BY oe.sec_orden_estado DESC LIMIT 1) AS ultimo_estado,
                              IF(per.tipo_persona = 'Juridica', per.nombre, CONCAT(per.nombre, ' ', IFNULL(per.apellido_p, ''))) AS cliente,
                              CONCAT(IFNULL(mar.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', v.placa, ']') AS vehiculo
                       FROM orden o
                       INNER JOIN orden_servicio os ON o.id_orden = os.id_orden AND os.estado = 'activo'
                       INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                       INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                       LEFT JOIN marca mar ON v.id_marca = mar.id_marca
                       INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                       INNER JOIN persona per ON c.id_persona = per.id_persona
                       WHERE o.estado != 'eliminado'
                         AND o.id_sucursal = ?
                       HAVING IFNULL(ultimo_estado, '') NOT IN ('Control Calidad', 'Listo', 'Entregado')
                       ORDER BY o.id_orden DESC";
        $stmtOrd = $conexion->prepare($sqlOrdenes);
        $stmtOrd->bind_param("i", $idSucursal);
        $stmtOrd->execute();
        $data['ordenes'] = $stmtOrd->get_result()->fetch_all(MYSQLI_ASSOC);

        $sqlBahias = "SELECT b.id_bahia, b.descripcion,
                             (CASE WHEN b.estado_bahia != 'Disponible' OR EXISTS (
                                 SELECT 1
                                 FROM taller t
                                 INNER JOIN asignacion_orden ao ON t.id_orden = ao.id_orden AND ao.estado = 'activo'
                                 INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion AND ap.estado = 'activo'
                                 WHERE t.id_bahia = b.id_bahia
                                   AND t.estado = 'activo'
                                   AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                             ) THEN 1 ELSE 0 END) AS en_uso
                      FROM bahia b
                      WHERE b.estado = 'activo'
                        AND b.id_sucursal = ?
                        AND b.id_departamento = 6
                      ORDER BY b.id_bahia ASC";
        $stmtBah = $conexion->prepare($sqlBahias);
        $stmtBah->bind_param("i", $idSucursal);
        $stmtBah->execute();
        $data['bahias'] = $stmtBah->get_result()->fetch_all(MYSQLI_ASSOC);

        $sqlMaq = "SELECT m.id_maquinaria, m.nombre,
                          (CASE WHEN EXISTS (
                              SELECT 1
                              FROM orden_maquinaria om
                              INNER JOIN asignacion_orden ao ON om.id_orden = ao.id_orden AND ao.estado = 'activo'
                              INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion AND ap.estado = 'activo'
                              WHERE om.id_maquinaria = m.id_maquinaria
                                AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                          ) THEN 1 ELSE 0 END) AS en_uso
                   FROM maquinaria m
                   WHERE m.estado = 'activo' AND m.id_sucursal = ?";
        $stmtMaq = $conexion->prepare($sqlMaq);
        $stmtMaq->bind_param("i", $idSucursal);
        $stmtMaq->execute();
        $data['maquinaria'] = $stmtMaq->get_result()->fetch_all(MYSQLI_ASSOC);

        $sqlMec = "SELECT e.id_empleado, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_completo
                   FROM empleado e
                   INNER JOIN persona p ON e.id_persona = p.id_persona
                   INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto AND pu.estado = 'activo'
                   INNER JOIN departamento d ON pu.id_departamento = d.id_departamento
                       AND d.nombre = 'Mecánica'
                       AND d.estado = 'activo'
                   INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
                   WHERE e.estado = 'activo'
                     AND es.id_sucursal = ?
                     AND es.estado = 'activo'
                     AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
                   GROUP BY e.id_empleado, p.nombre, p.apellido_p
                   ORDER BY p.nombre ASC";
        $stmtMec = $conexion->prepare($sqlMec);
        $stmtMec->bind_param("i", $idSucursal);
        $stmtMec->execute();
        $mecanicosRows = $stmtMec->get_result()->fetch_all(MYSQLI_ASSOC);

        $mapaEspMec = [];
        $resEspMec = $conexion->query(
            "SELECT ee.id_empleado, ee.id_especialidad, esp.nombre
             FROM empleado_especialidad ee
             INNER JOIN especialidad esp ON ee.id_especialidad = esp.id_especialidad
             WHERE ee.estado = 'activo' AND esp.estado = 'activo'
             ORDER BY esp.nombre ASC"
        );
        while ($re = $resEspMec->fetch_assoc()) {
            $mapaEspMec[(int)$re['id_empleado']][] = [
                'id_especialidad' => (int)$re['id_especialidad'],
                'nombre' => $re['nombre'],
            ];
        }
        foreach ($mecanicosRows as &$mecRow) {
            $idE = (int)$mecRow['id_empleado'];
            $mecRow['especialidades'] = $mapaEspMec[$idE] ?? [];
        }
        unset($mecRow);
        $data['mecanicos'] = $mecanicosRows;

        $servicioEspecialidades = [];
        $resServEsp = $conexion->query(
            "SELECT se.id_tipo_servicio, se.id_especialidad, esp.nombre, se.es_obligatoria, se.cantidad_mecanicos, se.es_indivisible
             FROM servicio_especialidad se
             INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
             WHERE esp.estado = 'activo'
             ORDER BY se.es_obligatoria DESC, esp.nombre ASC"
        );
        while ($rse = $resServEsp->fetch_assoc()) {
            $idTS = (int)$rse['id_tipo_servicio'];
            $servicioEspecialidades[$idTS][] = [
                'id_especialidad' => (int)$rse['id_especialidad'],
                'nombre' => $rse['nombre'],
                'es_obligatoria' => (int)$rse['es_obligatoria'],
                'cantidad_mecanicos' => (int)$rse['cantidad_mecanicos'],
                'es_indivisible' => (int)$rse['es_indivisible'],
            ];
        }
        $data['servicio_especialidades'] = $servicioEspecialidades;

        $data['precios'] = $conexion->query("SELECT id_precio, monto FROM precio WHERE estado = 'activo' ORDER BY monto ASC")->fetch_all(MYSQLI_ASSOC);
        $data['repuestos'] = $conexion->query("SELECT id_articulo, nombre, IFNULL(num_serie, '') AS num_serie FROM repuesto_articulo WHERE estado = 'activo' ORDER BY nombre ASC")->fetch_all(MYSQLI_ASSOC);

        echo json_encode(['success' => true, 'data' => $data]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
}

function cargar_servicios_orden(mysqli $conexion): void
{
    $id = (int)($_GET['id_orden'] ?? 0);
    $idAsigEdit = (int)($_GET['id_asig'] ?? 0);

    $stmtCC = $conexion->prepare(
        "SELECT COUNT(*) AS cc_count
         FROM orden_estado oe
         INNER JOIN estado e ON oe.id_estado = e.id_estado
         WHERE oe.id_orden = ? AND e.nombre = 'Control Calidad'"
    );
    $stmtCC->bind_param("i", $id);
    $stmtCC->execute();
    $pasoPorCC = (int)($stmtCC->get_result()->fetch_assoc()['cc_count'] ?? 0) > 0;

    $stmtEst = $conexion->prepare(
        "SELECT e.nombre
         FROM orden_estado oe
         INNER JOIN estado e ON oe.id_estado = e.id_estado
         WHERE oe.id_orden = ?
         ORDER BY oe.sec_orden_estado DESC
         LIMIT 1"
    );
    $stmtEst->bind_param("i", $id);
    $stmtEst->execute();
    $resEst = $stmtEst->get_result()->fetch_assoc();
    $estadoOrden = $resEst['nombre'] ?? '';

    $esDevuelta = ($pasoPorCC && in_array($estadoOrden, ['Reparación', 'Diagnóstico', 'En Proceso'], true));

    if ($esDevuelta) {
        $sql = "SELECT os.id_tipo_servicio, ts.nombre AS nombre_servicio, ts.precio, ts.tiempo_estimado
                FROM orden_servicio os
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                WHERE os.id_orden = ? AND os.estado = 'activo'";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $id);
    } else {
        $sql = "SELECT os.id_tipo_servicio, ts.nombre AS nombre_servicio, ts.precio, ts.tiempo_estimado
                FROM orden_servicio os
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                WHERE os.id_orden = ?
                  AND os.estado = 'activo'
                  AND os.id_tipo_servicio NOT IN (
                      SELECT ap.id_tipo_servicio
                      FROM asignacion_orden ao
                      INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                      WHERE ao.id_orden = ?
                        AND ao.estado = 'activo'
                        AND ap.estado != 'eliminado'
                        AND ap.estado_asignacion NOT IN ('En Cola', 'Cancelado')
                        AND ap.id_asignacion != ?
                  )";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("iii", $id, $id, $idAsigEdit);
    }

    $stmt->execute();
    echo json_encode(['success' => true, 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
}

function obtener_asignacion(mysqli $conexion): void
{
    $id = (int)($_GET['id'] ?? 0);
    $sql = "SELECT ap.id_asignacion, ao.id_orden, ap.id_tipo_servicio,
                   ap.motivo_anulacion,
                   DATE(ap.fecha_asignacion) AS fecha_asignacion,
                   TIME(ap.hora_asignacion) AS hora_asignacion,
                   t.id_bahia, t.id_precio
            FROM asignacion_personal ap
            INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
            LEFT JOIN taller t ON t.id_orden = ao.id_orden AND t.estado = 'activo'
            WHERE ap.id_asignacion = ?
            LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();

    if ($data = $stmt->get_result()->fetch_assoc()) {
        $idOrd = (int)$data['id_orden'];
        $maquinarias = [];
        $resMaq = $conexion->query("SELECT id_maquinaria FROM orden_maquinaria WHERE id_orden = $idOrd AND id_maquinaria IS NOT NULL");
        while ($row = $resMaq->fetch_assoc()) {
            $maquinarias[] = $row['id_maquinaria'];
        }
        $data['maquinarias'] = $maquinarias;

        $mecanicos = [];
        $resMec = $conexion->query("SELECT id_empleado FROM detalle_asignacion_p WHERE id_asignacion = $id AND estado = 'activo'");
        while ($row = $resMec->fetch_assoc()) {
            $mecanicos[] = $row['id_empleado'];
        }
        $data['mecanicos'] = $mecanicos;

        echo json_encode(['success' => true, 'data' => $data]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No se encontró la asignación.']);
    }
}

function guardar_asignacion(mysqli $conexion, int $usuario, int $idSucursal): void
{
    $idAsignacion = !empty($_POST['id_asignacion']) ? (int)$_POST['id_asignacion'] : 0;
    $idOrden = (int)($_POST['id_orden'] ?? 0);
    $idTipoServ = (int)($_POST['id_tipo_servicio'] ?? 0);
    $idBahia = (int)($_POST['id_bahia'] ?? 0);
    $idPrecio = (int)($_POST['id_precio'] ?? 0);
    $fechaProg = $_POST['fecha_asignacion'] ?? date('Y-m-d');
    $horaProg = $_POST['hora_asignacion'] ?? date('H:i:s');
    if (strlen($horaProg) === 5) {
        $horaProg .= ':00';
    }

    $mecanicos = json_decode(stripslashes($_POST['mecanicos'] ?? '[]'), true);
    $maquinarias = json_decode(stripslashes($_POST['maquinarias'] ?? '[]'), true);

    if ($idOrden <= 0 || $idTipoServ <= 0 || $idBahia <= 0 || $idPrecio <= 0 || empty($mecanicos)) {
        echo json_encode(['success' => false, 'message' => 'Faltan campos obligatorios.']);
        return;
    }

    $stmtDepBahia = $conexion->prepare("SELECT id_bahia FROM bahia WHERE id_bahia = ? AND id_departamento = 6 AND estado = 'activo' LIMIT 1");
    $stmtDepBahia->bind_param("i", $idBahia);
    $stmtDepBahia->execute();
    if ($stmtDepBahia->get_result()->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'La bahía seleccionada no pertenece al departamento de Mecánica.']);
        return;
    }

    if ($idAsignacion === 0) {
        $stmtCola = $conexion->prepare(
            "SELECT ap.id_asignacion
             FROM asignacion_orden ao
             INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
             WHERE ao.id_orden = ?
               AND ao.estado = 'activo'
               AND ap.id_tipo_servicio = ?
               AND ap.estado = 'activo'
               AND ap.estado_asignacion = 'En Cola'
             LIMIT 1"
        );
        $stmtCola->bind_param("ii", $idOrden, $idTipoServ);
        $stmtCola->execute();
        if ($rCola = $stmtCola->get_result()->fetch_assoc()) {
            $idAsignacion = (int)$rCola['id_asignacion'];
        }
    }

    $stmtDup = $conexion->prepare(
        "SELECT ap.estado_asignacion
         FROM asignacion_orden ao
         INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
         WHERE ao.id_orden = ?
           AND ao.estado = 'activo'
           AND ap.id_tipo_servicio = ?
           AND ap.estado != 'eliminado'
           AND ap.estado_asignacion NOT IN ('En Cola', 'Cancelado')
           AND ap.id_asignacion != ?
         LIMIT 1"
    );
    $stmtDup->bind_param("iii", $idOrden, $idTipoServ, $idAsignacion);
    $stmtDup->execute();
    if ($stmtDup->get_result()->num_rows > 0) {
        $stmtCC = $conexion->prepare(
            "SELECT COUNT(*) AS cc_count FROM orden_estado oe INNER JOIN estado e ON oe.id_estado = e.id_estado WHERE oe.id_orden = ? AND e.nombre = 'Control Calidad'"
        );
        $stmtCC->bind_param("i", $idOrden);
        $stmtCC->execute();
        $pasoPorCC = (int)($stmtCC->get_result()->fetch_assoc()['cc_count'] ?? 0) > 0;

        $stmtEO = $conexion->prepare(
            "SELECT e.nombre FROM orden_estado oe INNER JOIN estado e ON oe.id_estado = e.id_estado WHERE oe.id_orden = ? ORDER BY oe.sec_orden_estado DESC LIMIT 1"
        );
        $stmtEO->bind_param("i", $idOrden);
        $stmtEO->execute();
        $estadoActual = $stmtEO->get_result()->fetch_assoc()['nombre'] ?? '';

        if (!($pasoPorCC && in_array($estadoActual, ['Reparación', 'Diagnóstico', 'En Proceso'], true))) {
            echo json_encode(['success' => false, 'message' => 'Este servicio ya fue asignado o realizado. Solo se puede reasignar si fue devuelto desde Control de Calidad.']);
            return;
        }
    }

    $stmtBahiaOc = $conexion->prepare(
        "SELECT 1
         FROM taller t
         INNER JOIN asignacion_orden ao ON t.id_orden = ao.id_orden AND ao.estado = 'activo'
         INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion AND ap.estado = 'activo'
         WHERE t.id_bahia = ?
           AND t.id_orden != ?
           AND t.estado = 'activo'
           AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
         LIMIT 1"
    );
    $stmtBahiaOc->bind_param("ii", $idBahia, $idOrden);
    $stmtBahiaOc->execute();
    if ($stmtBahiaOc->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'La bahía seleccionada ya está ocupada por otra orden activa.']);
        return;
    }

    $motor = new MotorAsignacionService($conexion);
    $regla = $motor->obtenerReglaActiva();
    $stmtMin = $conexion->prepare("SELECT GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(tiempo_estimado, '00:30:00')) / 60)) AS min_est FROM tipo_servicio WHERE id_tipo_servicio = ? LIMIT 1");
    $stmtMin->bind_param("i", $idTipoServ);
    $stmtMin->execute();
    $minEstimados = (int)($stmtMin->get_result()->fetch_assoc()['min_est'] ?? 30);

    $esTemporalPausa = 0;
    foreach ($mecanicos as $idEmpRaw) {
        $idEmp = (int)$idEmpRaw;

        $stmtDepMec = $conexion->prepare(
            "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_mec
             FROM empleado e
             INNER JOIN persona p ON e.id_persona = p.id_persona
             INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto AND pu.estado = 'activo'
             INNER JOIN departamento d ON pu.id_departamento = d.id_departamento AND d.nombre = 'Mecánica' AND d.estado = 'activo'
             INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
             WHERE e.id_empleado = ?
               AND e.estado = 'activo'
               AND es.id_sucursal = ?
               AND es.estado = 'activo'
               AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
             LIMIT 1"
        );
        $stmtDepMec->bind_param("ii", $idEmp, $idSucursal);
        $stmtDepMec->execute();
        if ($stmtDepMec->get_result()->num_rows === 0) {
            echo json_encode([
                'success' => false,
                'message' => "Operación denegada: El empleado #$idEmp no pertenece al departamento de Mecánica activo en esta sucursal.",
            ]);
            return;
        }

        $stmtPerm = $conexion->prepare(
            "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_mec
             FROM permiso_empleado pe
             INNER JOIN empleado e ON pe.id_empleado = e.id_empleado
             INNER JOIN persona p ON e.id_persona = p.id_persona
             WHERE pe.id_empleado = ?
               AND pe.estado = 'activo'
               AND (pe.fecha_inicio IS NULL OR pe.fecha_inicio <= CURDATE())
               AND (pe.fecha_fin IS NULL OR pe.fecha_fin >= CURDATE())
             LIMIT 1"
        );
        $stmtPerm->bind_param("i", $idEmp);
        $stmtPerm->execute();
        if ($rowPerm = $stmtPerm->get_result()->fetch_assoc()) {
            echo json_encode([
                'success' => false,
                'message' => "Operación denegada: {$rowPerm['nombre_mec']} posee un permiso activo en la fecha actual.",
            ]);
            return;
        }

        $stmtDisp = $conexion->prepare(
            "SELECT ap.estado_asignacion, ts.nombre AS servicio, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_mec
             FROM detalle_asignacion_p dap
             INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
             INNER JOIN tipo_servicio ts ON ap.id_tipo_servicio = ts.id_tipo_servicio
             INNER JOIN empleado e ON dap.id_empleado = e.id_empleado
             INNER JOIN persona p ON e.id_persona = p.id_persona
             WHERE dap.id_empleado = ?
               AND dap.estado = 'activo'
               AND ap.estado = 'activo'
               AND ap.id_asignacion != ?
               AND (
                   ap.estado_asignacion IN ('En Curso', 'Pendiente', 'Pausado_Corta', 'Listo_Reanudar')
                   OR EXISTS (
                       SELECT 1 FROM registro_tiempos rt
                       WHERE rt.id_asignacion = ap.id_asignacion AND rt.estado = 'activo' AND rt.hora_fin IS NULL
                   )
               )
             LIMIT 1"
        );
        $stmtDisp->bind_param("ii", $idEmp, $idAsignacion);
        $stmtDisp->execute();
        if ($rowDisp = $stmtDisp->get_result()->fetch_assoc()) {
            echo json_encode([
                'success' => false,
                'message' => "Operación denegada: {$rowDisp['nombre_mec']} tiene un trabajo en estado '{$rowDisp['estado_asignacion']}' ({$rowDisp['servicio']}).",
            ]);
            return;
        }

        $stmtPP = $conexion->prepare(
            "SELECT 1
             FROM detalle_asignacion_p dap
             INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
             WHERE dap.id_empleado = ?
               AND dap.estado = 'activo'
               AND ap.estado = 'activo'
               AND ap.id_asignacion != ?
               AND ap.estado_asignacion = 'Pausado_Prolongada'
             LIMIT 1"
        );
        $stmtPP->bind_param("ii", $idEmp, $idAsignacion);
        $stmtPP->execute();
        if ($stmtPP->get_result()->num_rows > 0) {
            if ($minEstimados > (int)$regla['tope_min_pausa_prol']) {
                echo json_encode([
                    'success' => false,
                    'message' => "El mecánico seleccionado está en Pausa Prolongada y solo puede tomar servicios de hasta {$regla['tope_min_pausa_prol']} min (este servicio dura {$minEstimados} min).",
                ]);
                return;
            }
            $esTemporalPausa = 1;
        }
    }

    $valEsp = $motor->validarEspecialidadesManual($idTipoServ, $mecanicos);
    $motivoAnulacionFinal = null;

    if (!$valEsp['cumple']) {
        $partesFalta = [];
        foreach ($valEsp['incumplimientos'] as $inc) {
            $partesFalta[] = "{$inc['nombre_completo']} (requiere: " . implode(', ', $inc['faltantes']) . ")";
        }
        $detalleFalta = implode('; ', $partesFalta);

        $forzarEspecialidad = ((int)($_POST['forzar_especialidad'] ?? 0) === 1);
        $motivoRaw = preg_replace('/\s+/u', ' ', trim($_POST['motivo_anulacion'] ?? ''));
        $motivoInput = mb_substr($motivoRaw, 0, 200, 'UTF-8');

        $idNivelSesion = (int)($_SESSION['id_nivel'] ?? 0);
        $stmtNivel = $conexion->prepare("SELECT id_nivel FROM usuario WHERE id_usuario = ? LIMIT 1");
        $stmtNivel->bind_param("i", $usuario);
        $stmtNivel->execute();
        if ($rowNiv = $stmtNivel->get_result()->fetch_assoc()) {
            $idNivelSesion = (int)$rowNiv['id_nivel'];
        }

        if (!$forzarEspecialidad) {
            echo json_encode([
                'success' => false,
                'requiere_anulacion' => true,
                'message' => "Especialidad obligatoria no cumplida: {$detalleFalta}. Marque la autorización de Jefe de Taller e indique el motivo.",
            ]);
            return;
        }

        if ($idNivelSesion === 4) {
            echo json_encode([
                'success' => false,
                'message' => 'Acceso denegado: Un usuario con rol básico de Mecánico no puede autorizar la anulación de especialidad obligatoria.',
            ]);
            return;
        }

        if (mb_strlen($motivoInput, 'UTF-8') < 10) {
            echo json_encode([
                'success' => false,
                'message' => 'El motivo de anulación debe tener al menos 10 caracteres válidos.',
            ]);
            return;
        }

        $motivoAnulacionFinal = $motivoInput;
    }

    $conexion->begin_transaction();
    try {
        $stmtMonto = $conexion->prepare("SELECT monto FROM precio WHERE id_precio = ? LIMIT 1");
        $stmtMonto->bind_param("i", $idPrecio);
        $stmtMonto->execute();
        $montoReal = (float)($stmtMonto->get_result()->fetch_assoc()['monto'] ?? 0);

        $stmtUpdOS = $conexion->prepare("UPDATE orden_servicio SET precio_estimado = ? WHERE id_orden = ? AND id_tipo_servicio = ?");
        $stmtUpdOS->bind_param("dii", $montoReal, $idOrden, $idTipoServ);
        $stmtUpdOS->execute();

        $fp = $fechaProg . ' ' . $horaProg;
        $esInsert = ($idAsignacion === 0);
        $motivoPrevio = null;

        if ($esInsert) {
            $sqlIns = "INSERT INTO asignacion_personal
                       (id_empleado, id_tipo_servicio, id_regla, fecha_asignacion, hora_asignacion,
                        estado_asignacion, modo_asignacion, motivo_anulacion, puntaje_calculado, prioridad,
                        es_temporal_pausa, fecha_limite_confirmacion, estado, usuario_creacion)
                       VALUES (NULL, ?, NULL, ?, ?, 'Pendiente', 'Manual', ?, NULL, 'Normal', ?, NULL, 'activo', ?)";
            $stmtA = $conexion->prepare($sqlIns);
            $stmtA->bind_param("isssii", $idTipoServ, $fp, $horaProg, $motivoAnulacionFinal, $esTemporalPausa, $usuario);
            $stmtA->execute();
            $idAsigFinal = (int)$stmtA->insert_id;

            $stmtAO = $conexion->prepare("INSERT INTO asignacion_orden (id_orden, id_asignacion, estado) VALUES (?, ?, 'activo')");
            $stmtAO->bind_param("ii", $idOrden, $idAsigFinal);
            $stmtAO->execute();
            $msg = 'Asignación manual creada exitosamente.';
        } else {
            $idAsigFinal = $idAsignacion;
            $stmtPrev = $conexion->prepare("SELECT motivo_anulacion FROM asignacion_personal WHERE id_asignacion = ? LIMIT 1");
            $stmtPrev->bind_param("i", $idAsigFinal);
            $stmtPrev->execute();
            $motivoPrevio = $stmtPrev->get_result()->fetch_assoc()['motivo_anulacion'] ?? null;

            $sqlUpd = "UPDATE asignacion_personal
                       SET id_empleado = NULL,
                           id_tipo_servicio = ?,
                           id_regla = NULL,
                           fecha_asignacion = ?,
                           hora_asignacion = ?,
                           estado_asignacion = 'Pendiente',
                           modo_asignacion = 'Manual',
                           motivo_anulacion = ?,
                           puntaje_calculado = NULL,
                           es_temporal_pausa = ?,
                           fecha_limite_confirmacion = NULL
                       WHERE id_asignacion = ?";
            $stmtU = $conexion->prepare($sqlUpd);
            $stmtU->bind_param("isssii", $idTipoServ, $fp, $horaProg, $motivoAnulacionFinal, $esTemporalPausa, $idAsigFinal);
            $stmtU->execute();

            $stmtDelDet = $conexion->prepare("DELETE FROM detalle_asignacion_p WHERE id_asignacion = ?");
            $stmtDelDet->bind_param("i", $idAsigFinal);
            $stmtDelDet->execute();
            $msg = 'Asignación manual actualizada correctamente.';
        }

        $stmtTaller = $conexion->prepare("SELECT id_taller FROM taller WHERE id_orden = ? AND estado = 'activo' LIMIT 1");
        $stmtTaller->bind_param("i", $idOrden);
        $stmtTaller->execute();
        if ($rowT = $stmtTaller->get_result()->fetch_assoc()) {
            $idTaller = (int)$rowT['id_taller'];
            $stmtUT = $conexion->prepare("UPDATE taller SET id_bahia = ?, id_precio = ? WHERE id_taller = ?");
            $stmtUT->bind_param("iii", $idBahia, $idPrecio, $idTaller);
            $stmtUT->execute();
        } else {
            $stmtIT = $conexion->prepare("INSERT INTO taller (id_orden, id_bahia, id_precio, estado, usuario_creacion) VALUES (?, ?, ?, 'activo', ?)");
            $stmtIT->bind_param("iiii", $idOrden, $idBahia, $idPrecio, $usuario);
            $stmtIT->execute();
        }

        $stmtOccB = $conexion->prepare("UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?");
        $stmtOccB->bind_param("i", $idBahia);
        $stmtOccB->execute();

        $stmtDelMaq = $conexion->prepare("DELETE FROM orden_maquinaria WHERE id_orden = ?");
        $stmtDelMaq->bind_param("i", $idOrden);
        $stmtDelMaq->execute();

        if (!empty($maquinarias)) {
            $stmtMaq = $conexion->prepare("INSERT INTO orden_maquinaria (id_orden, id_maquinaria, tiempo_estimado, estado) VALUES (?, ?, '01:00:00', 'activo')");
            foreach ($maquinarias as $m) {
                $idM = (int)$m;
                if ($idM > 0) {
                    $stmtMaq->bind_param("ii", $idOrden, $idM);
                    $stmtMaq->execute();
                }
            }
        }

        $stmtInsMec = $conexion->prepare("INSERT INTO detalle_asignacion_p (id_asignacion, id_empleado, estado) VALUES (?, ?, 'activo')");
        foreach ($mecanicos as $idEmpRaw) {
            $idEmp = (int)$idEmpRaw;
            if ($idEmp > 0) {
                $stmtInsMec->bind_param("ii", $idAsigFinal, $idEmp);
                $stmtInsMec->execute();
            }
        }

        if ($motivoAnulacionFinal !== null) {
            registrarAuditoria(
                $conexion,
                'asignacion_personal',
                $idAsigFinal,
                $esInsert ? 'INSERT' : 'UPDATE',
                'motivo_anulacion',
                $motivoPrevio,
                "ORD-$idOrden | Serv-$idTipoServ | Motivo: $motivoAnulacionFinal",
                $usuario
            );
            $msg .= ' (Anulación de especialidad registrada).';
        }

        $conexion->commit();
        echo json_encode(['success' => true, 'message' => $msg]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function listar_pendientes_auto(mysqli $conexion, int $idSucursal): void
{
    try {
        $motor = new MotorAsignacionService($conexion);
        echo json_encode([
            'success' => true,
            'data' => $motor->listarServiciosPendientesAuto($idSucursal),
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function previsualizar_asignacion_auto(mysqli $conexion): void
{
    $idOrden = (int)($_REQUEST['id_orden'] ?? 0);
    $idTipoServicio = (int)($_REQUEST['id_tipo_servicio'] ?? 0);
    $idAsignacion = !empty($_REQUEST['id_asignacion']) ? (int)$_REQUEST['id_asignacion'] : null;

    if ($idOrden <= 0 || $idTipoServicio <= 0) {
        echo json_encode(['success' => false, 'message' => 'Debe indicar la orden y el servicio a evaluar.']);
        return;
    }

    try {
        $motor = new MotorAsignacionService($conexion);
        $evaluacion = $motor->evaluarCandidatos($idOrden, $idTipoServicio, $idAsignacion);
        echo json_encode([
            'success' => true,
            'data' => $evaluacion,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function ejecutar_asignacion_auto(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    $modo = $_POST['modo'] ?? 'servicio';
    $idOrden = (int)($_POST['id_orden'] ?? 0);
    $idTipoServicio = (int)($_POST['id_tipo_servicio'] ?? 0);
    $prioridad = $_POST['prioridad'] ?? 'Normal';
    $idBahia = !empty($_POST['id_bahia']) ? (int)$_POST['id_bahia'] : null;

    try {
        $motor = new MotorAsignacionService($conexion);

        if ($modo === 'cola_sucursal') {
            $asignados = $motor->procesarColaSucursal($idSucursal, $idUsuario, true);
            echo json_encode([
                'success' => true,
                'asignados_count' => count($asignados),
                'data' => $asignados,
                'message' => count($asignados) > 0
                    ? 'Se asignaron automáticamente ' . count($asignados) . ' servicio(s) de la cola.'
                    : 'No hay técnicos o bahías disponibles para despachar servicios en cola en este momento.',
            ]);
            return;
        }

        if ($modo === 'orden' || ($idOrden > 0 && $idTipoServicio <= 0)) {
            if ($idOrden <= 0) {
                throw new Exception("Debe indicar una orden válida.");
            }
            $res = $motor->asignarOrdenCompleta($idOrden, $idUsuario, true, true);
            echo json_encode([
                'success' => true,
                'data' => $res,
                'message' => "Orden procesada: {$res['asignados']} asignado(s), {$res['en_cola']} en cola.",
            ]);
            return;
        }

        if ($idOrden <= 0 || $idTipoServicio <= 0) {
            throw new Exception("Debe indicar la orden y el servicio.");
        }

        $res = $motor->asignarServicioAutomatico(
            $idOrden,
            $idTipoServicio,
            $idUsuario,
            [
                'prioridad' => $prioridad,
                'id_bahia' => $idBahia,
                'encolar_si_no_disponible' => true,
            ],
            true
        );

        if (!empty($res['asignado'])) {
            $nombres = implode(', ', array_column($res['tecnicos'], 'nombre_completo'));
            $msg = "Asignado automáticamente a {$nombres} (Score: {$res['puntaje_calculado']}) en {$res['bahia_descripcion']}.";
        } elseif (!empty($res['en_cola'])) {
            $msg = "Servicio registrado 'En Cola': {$res['motivo']}";
        } else {
            $msg = $res['motivo'] ?? 'No se pudo asignar el servicio.';
        }

        echo json_encode([
            'success' => !empty($res['asignado']) || !empty($res['en_cola']),
            'data' => $res,
            'message' => $msg,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function iniciar_tiempo(mysqli $conexion, int $idUsuarioSesion): void
{
    $id = (int)($_POST['id_asignacion'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Asignación inválida.']);
        return;
    }

    $conexion->begin_transaction();
    try {
        $stmtAdmin = $conexion->prepare("SELECT n.nombre FROM usuario u INNER JOIN nivel n ON u.id_nivel = n.id_nivel WHERE u.id_usuario = ? LIMIT 1");
        $stmtAdmin->bind_param("i", $idUsuarioSesion);
        $stmtAdmin->execute();
        $resA = $stmtAdmin->get_result()->fetch_assoc();
        $esAdmin = ($resA && stripos($resA['nombre'], 'Admin') !== false);

        if (!$esAdmin) {
            $stmtCheck = $conexion->prepare(
                "SELECT 1
                 FROM detalle_asignacion_p dap
                 INNER JOIN empleado_usuario eu ON dap.id_empleado = eu.id_empleado AND eu.estado = 'activo'
                 WHERE dap.id_asignacion = ?
                   AND dap.estado = 'activo'
                   AND eu.id_usuario = ?
                 LIMIT 1"
            );
            $stmtCheck->bind_param("ii", $id, $idUsuarioSesion);
            $stmtCheck->execute();
            if ($stmtCheck->get_result()->num_rows === 0) {
                throw new Exception("Acceso denegado: Solo el personal administrativo o el mecánico asignado puede confirmar e iniciar este servicio.");
            }
        }

        $stmtEst = $conexion->prepare("SELECT estado_asignacion FROM asignacion_personal WHERE id_asignacion = ? AND estado = 'activo' LIMIT 1");
        $stmtEst->bind_param("i", $id);
        $stmtEst->execute();
        $rowEst = $stmtEst->get_result()->fetch_assoc();
        if (!$rowEst || $rowEst['estado_asignacion'] !== 'Pendiente') {
            throw new Exception("Solo se pueden confirmar e iniciar servicios en estado 'Pendiente'.");
        }

        $stmtEnCurso = $conexion->prepare(
            "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS mecanico, ts.nombre AS servicio
             FROM detalle_asignacion_p dap
             INNER JOIN detalle_asignacion_p dap2 ON dap.id_empleado = dap2.id_empleado AND dap2.estado = 'activo'
             INNER JOIN asignacion_personal ap2 ON dap2.id_asignacion = ap2.id_asignacion AND ap2.estado = 'activo'
             INNER JOIN tipo_servicio ts ON ap2.id_tipo_servicio = ts.id_tipo_servicio
             INNER JOIN empleado e ON dap.id_empleado = e.id_empleado
             INNER JOIN persona p ON e.id_persona = p.id_persona
             WHERE dap.id_asignacion = ?
               AND dap.estado = 'activo'
               AND ap2.id_asignacion != ?
               AND (
                   ap2.estado_asignacion IN ('En Curso', 'Pausado_Corta')
                   OR EXISTS (
                       SELECT 1 FROM registro_tiempos rt
                       WHERE rt.id_asignacion = ap2.id_asignacion AND rt.estado = 'activo' AND rt.hora_fin IS NULL
                   )
               )
             LIMIT 1"
        );
        $stmtEnCurso->bind_param("ii", $id, $id);
        $stmtEnCurso->execute();
        if ($oc = $stmtEnCurso->get_result()->fetch_assoc()) {
            throw new Exception("El mecánico {$oc['mecanico']} ya tiene en curso '{$oc['servicio']}'.");
        }

        $stmtRT = $conexion->prepare(
            "INSERT INTO registro_tiempos (id_asignacion, hora_inicio, tipo_pausa, estado, usuario_creacion)
             VALUES (?, NOW(), 'Ninguna', 'activo', ?)"
        );
        $stmtRT->bind_param("ii", $id, $idUsuarioSesion);
        $stmtRT->execute();

        $stmtUpd = $conexion->prepare(
            "UPDATE asignacion_personal
             SET estado_asignacion = 'En Curso', fecha_limite_confirmacion = NULL
             WHERE id_asignacion = ?"
        );
        $stmtUpd->bind_param("i", $id);
        $stmtUpd->execute();

        $stmtBahia = $conexion->prepare(
            "SELECT t.id_bahia
             FROM asignacion_orden ao
             INNER JOIN taller t ON ao.id_orden = t.id_orden AND t.estado = 'activo'
             WHERE ao.id_asignacion = ?
             LIMIT 1"
        );
        $stmtBahia->bind_param("i", $id);
        $stmtBahia->execute();
        if ($resBahia = $stmtBahia->get_result()->fetch_assoc()) {
            if (!empty($resBahia['id_bahia'])) {
                $idB = (int)$resBahia['id_bahia'];
                $conexion->query("UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = $idB");
            }
        }

        $stmtMaq = $conexion->prepare(
            "SELECT om.id_maquinaria
             FROM orden_maquinaria om
             INNER JOIN asignacion_orden ao ON om.id_orden = ao.id_orden
             WHERE ao.id_asignacion = ?"
        );
        $stmtMaq->bind_param("i", $id);
        $stmtMaq->execute();
        $resMaq = $stmtMaq->get_result();
        while ($row = $resMaq->fetch_assoc()) {
            if (!empty($row['id_maquinaria'])) {
                $idM = (int)$row['id_maquinaria'];
                $conexion->query("UPDATE maquinaria SET estado_maquina = 'Ocupada' WHERE id_maquinaria = $idM");
            }
        }

        $conexion->commit();
        echo json_encode(['success' => true, 'message' => 'Asignación confirmada y cronómetro iniciado.']);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function rechazar_asignacion(mysqli $conexion, int $idUsuario): void
{
    $idAsignacion = (int)($_POST['id_asignacion'] ?? 0);
    $idEmpleado = !empty($_POST['id_empleado']) ? (int)$_POST['id_empleado'] : null;

    if ($idAsignacion <= 0) {
        echo json_encode(['success' => false, 'message' => 'Asignación inválida.']);
        return;
    }

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->rechazarAsignacion($idAsignacion, $idEmpleado, $idUsuario, true);

        if ($res['reasignado']) {
            $nuevos = implode(', ', array_column($res['resultado']['tecnicos'], 'nombre_completo'));
            $msg = "Asignación rechazada y reasignada automáticamente a: {$nuevos}.";
        } else {
            $msg = "Asignación rechazada. Sin otro técnico elegible libre; el servicio pasó a 'En Cola'.";
        }

        echo json_encode(['success' => true, 'data' => $res, 'message' => $msg]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function verificar_timeouts(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->verificarTimeoutsSucursal($idSucursal, $idUsuario, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => $res['vencidas'] > 0
                ? "Se procesaron {$res['vencidas']} asignación(es) vencida(s): {$res['reasignadas']} reasignada(s), {$res['en_cola']} enviada(s) a cola."
                : 'No existen asignaciones con tiempo de confirmación vencido.',
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function pausar_tiempo(mysqli $conexion, int $idUsuario): void
{
    $idAsignacion = (int)($_POST['id_asignacion'] ?? 0);
    $tipoPausa = $_POST['tipo_pausa'] ?? '';
    $motivoPausa = $_POST['motivo_pausa'] ?? '';
    $idArticuloEspera = !empty($_POST['id_articulo_espera']) ? (int)$_POST['id_articulo_espera'] : null;

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->pausarAsignacion($idAsignacion, $tipoPausa, $motivoPausa, $idArticuloEspera, $idUsuario, true);

        $msg = $tipoPausa === 'Corta'
            ? 'Trabajo en Pausa Corta. Técnico y bahía permanecen reservados.'
            : 'Trabajo en Pausa Prolongada. Bahía reservada y técnico habilitado temporalmente para trabajos cortos.';
        if (!empty($res['cola_despachada'])) {
            $msg .= " Se despacharon {$res['cola_despachada']} servicio(s) corto(s) desde la cola.";
        }

        echo json_encode(['success' => true, 'data' => $res, 'message' => $msg]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function marcar_listo_reanudar(mysqli $conexion): void
{
    $idAsignacion = (int)($_POST['id_asignacion'] ?? 0);

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->marcarListoReanudar($idAsignacion, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => "Orden marcada como 'Listo_Reanudar' con prioridad Urgente.",
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function reanudar_tiempo(mysqli $conexion, int $idUsuario): void
{
    $idAsignacion = (int)($_POST['id_asignacion'] ?? 0);

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->reanudarAsignacion($idAsignacion, $idUsuario, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => 'Trabajo reanudado correctamente. Nuevo tramo de tiempo en curso.',
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function finalizar_tiempo(mysqli $conexion, int $idSucursal, int $usuario): void
{
    $idAsignacion = (int)($_POST['id_asignacion_tiempo'] ?? 0);
    $notas = mb_substr(trim($_POST['notas_hallazgos'] ?? ''), 0, 150, 'UTF-8');
    $forzarCalidad = $_POST['forzar_calidad'] ?? '0';

    if ($idAsignacion <= 0) {
        echo json_encode(['success' => false, 'message' => 'Asignación inválida.']);
        return;
    }

    $conexion->begin_transaction();
    try {
        $stmtMecs = $conexion->prepare("SELECT id_empleado FROM detalle_asignacion_p WHERE id_asignacion = ? AND estado = 'activo'");
        $stmtMecs->bind_param("i", $idAsignacion);
        $stmtMecs->execute();
        $resMecs = $stmtMecs->get_result();
        $idsEmpleados = [];
        while ($rm = $resMecs->fetch_assoc()) {
            $idsEmpleados[] = (int)$rm['id_empleado'];
        }

        $stmt = $conexion->prepare(
            "UPDATE registro_tiempos
             SET hora_fin = NOW(), notas_hallazgos = ?
             WHERE id_asignacion = ? AND estado = 'activo' AND hora_fin IS NULL"
        );
        $stmt->bind_param("si", $notas, $idAsignacion);
        $stmt->execute();

        $stmtComp = $conexion->prepare("UPDATE asignacion_personal SET estado_asignacion = 'Completado' WHERE id_asignacion = ?");
        $stmtComp->bind_param("i", $idAsignacion);
        $stmtComp->execute();

        $stmtInfo = $conexion->prepare(
            "SELECT ao.id_orden, t.id_bahia
             FROM asignacion_orden ao
             LEFT JOIN taller t ON ao.id_orden = t.id_orden AND t.estado = 'activo'
             WHERE ao.id_asignacion = ?
             LIMIT 1"
        );
        $stmtInfo->bind_param("i", $idAsignacion);
        $stmtInfo->execute();
        $resInfo = $stmtInfo->get_result()->fetch_assoc();
        $idOrden = (int)$resInfo['id_orden'];

        $stmtActBahia = $conexion->prepare(
            "SELECT COUNT(*) AS act
             FROM asignacion_orden ao
             INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
             WHERE ao.id_orden = ?
               AND ao.estado = 'activo'
               AND ap.estado = 'activo'
               AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')"
        );
        $stmtActBahia->bind_param("i", $idOrden);
        $stmtActBahia->execute();
        $activosBahia = (int)($stmtActBahia->get_result()->fetch_assoc()['act'] ?? 0);

        if ($activosBahia === 0) {
            if (!empty($resInfo['id_bahia'])) {
                $idB = (int)$resInfo['id_bahia'];
                $conexion->query("UPDATE bahia SET estado_bahia = 'Disponible' WHERE id_bahia = $idB");
            }
            $resMaq = $conexion->query("SELECT id_maquinaria FROM orden_maquinaria WHERE id_orden = $idOrden");
            while ($row = $resMaq->fetch_assoc()) {
                if (!empty($row['id_maquinaria'])) {
                    $idM = (int)$row['id_maquinaria'];
                    $conexion->query("UPDATE maquinaria SET estado_maquina = 'Activo' WHERE id_maquinaria = $idM");
                }
            }
        }

        $totalS = (int)($conexion->query("SELECT COUNT(DISTINCT id_tipo_servicio) AS total FROM orden_servicio WHERE id_orden = $idOrden AND estado = 'activo'")->fetch_assoc()['total'] ?? 0);
        $compS = (int)($conexion->query("SELECT COUNT(DISTINCT ap.id_tipo_servicio) AS comp FROM asignacion_orden ao INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion WHERE ao.id_orden = $idOrden AND ao.estado = 'activo' AND ap.estado_asignacion = 'Completado' AND ap.estado != 'eliminado'")->fetch_assoc()['comp'] ?? 0);
        $pendS = (int)($conexion->query("SELECT COUNT(*) AS act FROM asignacion_orden ao INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion WHERE ao.id_orden = $idOrden AND ao.estado = 'activo' AND ap.estado_asignacion IN ('En Cola', 'Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar') AND ap.estado != 'eliminado'")->fetch_assoc()['act'] ?? 0);

        if (($forzarCalidad === '1' && $activosBahia === 0) || ($pendS === 0 && $compS >= $totalS && $totalS > 0)) {
            $montoS = (float)($conexion->query("SELECT IFNULL(SUM(precio_estimado * IFNULL(cantidad, 1)), 0) AS t FROM orden_servicio WHERE id_orden = $idOrden AND estado = 'activo'")->fetch_assoc()['t'] ?? 0);
            $montoR = (float)($conexion->query("SELECT IFNULL(SUM(cantidad * precio_base), 0) AS t FROM orden_repuesto WHERE id_orden = $idOrden AND estado = 'activo'")->fetch_assoc()['t'] ?? 0);
            $conexion->query("UPDATE orden SET monto_total = " . ($montoS + $montoR) . " WHERE id_orden = $idOrden");

            $resCC = $conexion->query("SELECT id_estado FROM estado WHERE nombre = 'Control Calidad' LIMIT 1");
            if ($resCC && $rowCC = $resCC->fetch_assoc()) {
                $idCC = (int)$rowCC['id_estado'];
                $conexion->query("INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES ($idOrden, $idCC, $usuario)");
            }
        }

        $motor = new MotorAsignacionService($conexion);
        $reanudacionesUrgentes = $motor->obtenerReanudacionesPendientesEmpleados($idsEmpleados);
        $colaAsignada = $motor->procesarColaSucursal($idSucursal, $usuario, false);

        $conexion->commit();

        $msg = 'Servicio finalizado correctamente.';
        if (!empty($reanudacionesUrgentes)) {
            $ordenesUrg = implode(', ', array_unique(array_map(fn(array $r): string => 'ORD-' . $r['id_orden'], $reanudacionesUrgentes)));
            $msg .= " Atención Prioridad 1: {$ordenesUrg} está(n) en Listo_Reanudar esperando reanudación.";
        }
        if (!empty($colaAsignada)) {
            $msg .= ' Se asignaron automáticamente ' . count($colaAsignada) . ' servicio(s) en cola.';
        }

        echo json_encode([
            'success' => true,
            'message' => $msg,
            'reanudaciones_urgentes' => $reanudacionesUrgentes,
            'cola_asignada' => $colaAsignada,
        ]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function eliminar_asignacion(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    $id = (int)($_POST['id_asignacion'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Asignación inválida.']);
        return;
    }

    $conexion->begin_transaction();
    try {
        $stmtUpd = $conexion->prepare("UPDATE asignacion_personal SET estado = 'eliminado', estado_asignacion = 'Cancelado' WHERE id_asignacion = ?");
        $stmtUpd->bind_param("i", $id);
        $stmtUpd->execute();

        $stmtOrd = $conexion->prepare("SELECT id_orden FROM asignacion_orden WHERE id_asignacion = ? LIMIT 1");
        $stmtOrd->bind_param("i", $id);
        $stmtOrd->execute();
        if ($rowO = $stmtOrd->get_result()->fetch_assoc()) {
            $idO = (int)$rowO['id_orden'];
            $quedan = (int)($conexion->query(
                "SELECT COUNT(*) AS q
                 FROM asignacion_orden ao
                 INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                 WHERE ao.id_orden = $idO
                   AND ao.estado = 'activo'
                   AND ap.estado != 'eliminado'
                   AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')"
            )->fetch_assoc()['q'] ?? 0);

            if ($quedan === 0) {
                $resB = $conexion->query("SELECT id_bahia FROM taller WHERE id_orden = $idO AND estado = 'activo' LIMIT 1");
                if ($resB && $rowB = $resB->fetch_assoc()) {
                    if (!empty($rowB['id_bahia'])) {
                        $idB = (int)$rowB['id_bahia'];
                        $conexion->query("UPDATE bahia SET estado_bahia = 'Disponible' WHERE id_bahia = $idB");
                    }
                }
            }
        }

        $motor = new MotorAsignacionService($conexion);
        $motor->procesarColaSucursal($idSucursal, $idUsuario, false);

        $conexion->commit();
        echo json_encode(['success' => true, 'message' => 'Asignación cancelada correctamente.']);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
