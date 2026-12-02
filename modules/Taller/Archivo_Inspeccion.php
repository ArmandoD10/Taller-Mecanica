<?php
include("../../controller/conexion.php");
require_once("../../services/Taller/MotorAsignacionService.php");
require_once("../../services/Taller/ColaInspeccionService.php");

header('Content-Type: application/json');
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$action = $_GET['action'] ?? '';
$id_usuario_sesion = (int)($_SESSION['id_usuario'] ?? 0);
$id_sucursal_activa = obtenerSucursalInspeccion($conexion, $id_usuario_sesion);

switch ($action) {
    case 'cargar_datos_iniciales':
        cargar_datos_iniciales($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'cargar_vehiculos_cliente':
        cargar_vehiculos_cliente($conexion);
        break;
    case 'cargar_datos_orden':
        cargar_datos_orden($conexion);
        break;
    case 'listar_cola_inspeccion':
        listar_cola_inspeccion($conexion, $id_sucursal_activa);
        break;
    case 'obtener_inspeccion_activa':
        obtener_inspeccion_activa($conexion, $id_sucursal_activa);
        break;
    case 'registrar_llegada_cola':
        registrar_llegada_cola($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'tomar_siguiente_inspeccion':
        tomar_siguiente_inspeccion($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'finalizar_inspeccion':
        finalizar_inspeccion($conexion, $id_usuario_sesion);
        break;
    case 'guardar':
        guardar($conexion, $id_sucursal_activa, $id_usuario_sesion);
        break;
    case 'listar_historial':
        listar_historial($conexion);
        break;
    case 'ver_detalle':
        ver_detalle($conexion);
        break;
    default:
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
        break;
}

function obtenerSucursalInspeccion(mysqli $conexion, int $idUsuario): int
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

function resolverEmpleadoUsuario(mysqli $conexion, int $idUsuario): int
{
    if ($idUsuario <= 0) {
        return 0;
    }
    $stmt = $conexion->prepare("SELECT id_empleado FROM empleado_usuario WHERE id_usuario = ? AND estado = 'activo' LIMIT 1");
    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int)$row['id_empleado'] : 0;
}

function resolverInfoEmpleadoUsuario(mysqli $conexion, int $idUsuario): ?array
{
    if ($idUsuario <= 0) {
        return null;
    }

    $sql = "SELECT e.id_empleado,
                   CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_empleado,
                   pu.nombre AS puesto,
                   d.nombre AS departamento
            FROM empleado_usuario eu
            INNER JOIN empleado e ON eu.id_empleado = e.id_empleado AND e.estado = 'activo'
            INNER JOIN persona p ON e.id_persona = p.id_persona
            LEFT JOIN puesto pu ON e.id_puesto = pu.id_puesto
            LEFT JOIN departamento d ON pu.id_departamento = d.id_departamento
            WHERE eu.id_usuario = ?
              AND eu.estado = 'activo'
            LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return null;
    }

    return [
        'id_empleado' => (int)$row['id_empleado'],
        'nombre_empleado' => trim($row['nombre_empleado']),
        'puesto' => $row['puesto'] ?? '',
        'departamento' => $row['departamento'] ?? '',
        'es_asesor_tecnico' => (($row['puesto'] ?? '') === 'Asesor Técnico' && ($row['departamento'] ?? '') === 'Mecánica'),
    ];
}

function cargar_datos_iniciales(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    try {
        $colaService = new ColaInspeccionService($conexion);
        $data = [];

        $resClientes = $conexion->query(
            "SELECT c.id_cliente,
                    IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS nombre_cliente,
                    p.cedula
             FROM persona p
             INNER JOIN cliente c ON p.id_persona = c.id_persona
             WHERE c.estado = 'activo'"
        );
        $data['clientes'] = $resClientes ? $resClientes->fetch_all(MYSQLI_ASSOC) : [];

        $asesoresSucursal = $colaService->listarAsesoresTecnicos($idSucursal, true);
        $data['asesores_sucursal_vacia'] = empty($asesoresSucursal);
        $data['empleados'] = $asesoresSucursal;
        $data['empleado_sesion'] = resolverInfoEmpleadoUsuario($conexion, $idUsuario);
        $data['cola_inspeccion'] = $colaService->obtenerEstadoCola($idSucursal);

        echo json_encode(['success' => true, 'data' => $data]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function obtener_inspeccion_activa(mysqli $conexion, int $idSucursal): void
{
    $idInspeccion = (int)($_GET['id_inspeccion'] ?? 0);
    if ($idInspeccion <= 0) {
        echo json_encode(['success' => false, 'message' => 'Identificador de inspección inválido.']);
        return;
    }

    $sql = "SELECT i.id_inspeccion,
                   i.id_sucursal,
                   i.id_vehiculo,
                   i.id_empleado,
                   i.kilometraje_recepcion AS kilometraje_inicial,
                   i.nivel_combustible,
                   i.observacion,
                   i.tiempo_estimado_min,
                   i.hora_inicio_inspeccion,
                   i.hora_fin_estimada,
                   i.estado_inspeccion,
                   ci.id_cola_inspeccion,
                   ci.id_cotizacion,
                   v.id_cliente,
                   CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', v.placa, ']') AS vehiculo_desc,
                   IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente_nombre,
                   CONCAT(emp_p.nombre, ' ', IFNULL(emp_p.apellido_p, '')) AS asesor_nombre
            FROM inspeccion i
            INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
            LEFT JOIN marca m ON v.id_marca = m.id_marca
            INNER JOIN cliente c ON v.id_cliente = c.id_cliente
            INNER JOIN persona p ON c.id_persona = p.id_persona
            LEFT JOIN empleado emp ON i.id_empleado = emp.id_empleado
            LEFT JOIN persona emp_p ON emp.id_persona = emp_p.id_persona
            LEFT JOIN cola_inspeccion ci ON ci.id_inspeccion = i.id_inspeccion
            WHERE i.id_inspeccion = ?
              AND i.id_sucursal = ?
              AND i.estado = 'activo'
            LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("ii", $idInspeccion, $idSucursal);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'No se encontró la inspección solicitada en esta sucursal.']);
        return;
    }

    echo json_encode(['success' => true, 'data' => $row]);
}

function cargar_datos_orden(mysqli $conexion): void
{
    $id_orden = (int)($_GET['id_orden'] ?? 0);
    if ($id_orden <= 0) {
        echo json_encode(['success' => true, 'data' => null]);
        return;
    }

    $sql = "SELECT o.id_orden, o.id_inspeccion, o.descripcion, v.id_cliente, v.sec_vehiculo AS id_vehiculo,
                   i.id_empleado, i.kilometraje_recepcion, i.nivel_combustible, i.observacion,
                   i.tiempo_estimado_min, i.hora_inicio_inspeccion, i.hora_fin_estimada, i.estado_inspeccion,
                   IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS nombre_cliente,
                   CONCAT(IFNULL(m.nombre, ''), ' ', v.modelo, ' [', v.placa, ']') AS vehiculo_desc
            FROM orden o
            INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
            INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
            INNER JOIN cliente c ON v.id_cliente = c.id_cliente
            INNER JOIN persona p ON c.id_persona = p.id_persona
            LEFT JOIN marca m ON v.id_marca = m.id_marca
            WHERE o.id_orden = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id_orden);
    $stmt->execute();
    $res = $stmt->get_result();
    echo json_encode(['success' => true, 'data' => $res->fetch_assoc()]);
}

function cargar_vehiculos_cliente(mysqli $conexion): void
{
    $id_cliente = (int)($_GET['id_cliente'] ?? 0);
    $sql = "SELECT v.sec_vehiculo AS id_vehiculo, v.placa, v.vin_chasis,
                   IFNULL(v.kilometraje_actual, 0) AS kilometraje_actual,
                   m.nombre AS marca, v.modelo AS modelo,
                   (SELECT o.id_orden
                    FROM orden o
                    INNER JOIN inspeccion i ON i.id_inspeccion = o.id_inspeccion
                    WHERE i.id_vehiculo = v.sec_vehiculo
                      AND o.estado = 'activo'
                      AND COALESCE(
                          (SELECT oe.id_estado
                           FROM orden_estado oe
                           WHERE oe.id_orden = o.id_orden
                           ORDER BY oe.sec_orden_estado DESC
                           LIMIT 1),
                          1
                      ) <> 6
                    ORDER BY o.id_orden DESC
                    LIMIT 1) AS id_orden_activa
            FROM vehiculo v
            LEFT JOIN marca m ON v.id_marca = m.id_marca
            WHERE v.id_cliente = ? AND v.estado = 'activo'";
    $stmt = $conexion->prepare($sql);
    $res = null;
    try {
        $stmt->bind_param("i", $id_cliente);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    } finally {
        if ($res instanceof mysqli_result) {
            $res->free();
        }
        $stmt->close();
    }
    echo json_encode(['success' => true, 'data' => $rows]);
}

function listar_cola_inspeccion(mysqli $conexion, int $idSucursal): void
{
    try {
        $suc = !empty($_GET['id_sucursal']) ? (int)$_GET['id_sucursal'] : $idSucursal;
        $colaService = new ColaInspeccionService($conexion);
        echo json_encode([
            'success' => true,
            'data' => $colaService->obtenerEstadoCola($suc),
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function registrar_llegada_cola(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    if ($idUsuario <= 0) {
        echo json_encode(['success' => false, 'message' => 'Sesión expirada.']);
        return;
    }

    $idVehiculo = (int)($_POST['id_vehiculo'] ?? 0);
    $idCotizacion = !empty($_POST['id_cotizacion']) ? (int)$_POST['id_cotizacion'] : null;
    $suc = !empty($_POST['id_sucursal']) ? (int)$_POST['id_sucursal'] : $idSucursal;

    try {
        $colaService = new ColaInspeccionService($conexion);
        $colaService->validarSinOrdenActivaVehiculo($idVehiculo, false);
        $res = $colaService->encolarVehiculo($suc, $idVehiculo, $idUsuario, $idCotizacion, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => "Vehículo registrado en cola de inspección (Posición #{$res['posicion']}, tiempo estimado: {$res['tiempo_estimado_min']} min).",
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function tomar_siguiente_inspeccion(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    if ($idUsuario <= 0) {
        echo json_encode(['success' => false, 'message' => 'Sesión expirada.']);
        return;
    }

    $idEmpleadoAsesor = !empty($_POST['id_empleado'])
        ? (int)$_POST['id_empleado']
        : resolverEmpleadoUsuario($conexion, $idUsuario);
    $suc = !empty($_POST['id_sucursal']) ? (int)$_POST['id_sucursal'] : $idSucursal;

    try {
        $colaService = new ColaInspeccionService($conexion);
        $res = $colaService->tomarSiguienteInspeccion($suc, $idEmpleadoAsesor, $idUsuario, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => "Inspección #{$res['id_inspeccion']} iniciada por {$res['asesor_nombre']} para {$res['vehiculo_desc']}.",
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function finalizar_inspeccion(mysqli $conexion, int $idUsuario): void
{
    if ($idUsuario <= 0) {
        echo json_encode(['success' => false, 'message' => 'Sesión expirada.']);
        return;
    }

    $idInspeccion = (int)($_POST['id_inspeccion'] ?? 0);
    if ($idInspeccion <= 0) {
        echo json_encode(['success' => false, 'message' => 'Debe indicar una inspección válida a finalizar.']);
        return;
    }

    $datos = [
        'materializar_cotizacion' => true,
    ];
    if (!empty($_POST['id_empleado'])) {
        $datos['id_empleado'] = (int)$_POST['id_empleado'];
    }
    if (isset($_POST['kilometraje_recepcion']) && $_POST['kilometraje_recepcion'] !== '') {
        $datos['kilometraje_recepcion'] = (int)$_POST['kilometraje_recepcion'];
    }
    if (!empty($_POST['nivel_combustible'])) {
        $datos['nivel_combustible'] = $_POST['nivel_combustible'];
    }
    if (isset($_POST['motivo_visita']) || isset($_POST['observacion'])) {
        $datos['observacion'] = $_POST['observacion'] ?? $_POST['motivo_visita'];
    }
    if (!empty($_POST['firma_cliente'])) {
        $datos['firma_cliente'] = $_POST['firma_cliente'];
    }

    $trabajosSeleccionados = $_POST['trabajos'] ?? [];

    $conexion->begin_transaction();
    try {
        $colaService = new ColaInspeccionService($conexion);
        $res = $colaService->finalizarInspeccion($idInspeccion, $datos, $idUsuario, false);

        guardarChecklistYTrabajos($conexion, $idInspeccion, $trabajosSeleccionados, $_POST, true);

        $conexion->commit();
        $msg = "Inspección #{$idInspeccion} finalizada ({$res['duracion_inspeccion_min']} min laborables).";
        if (!empty($res['orden_generada']['id_orden'])) {
            $msg .= " Se generó automáticamente la Orden ORD-{$res['orden_generada']['id_orden']}.";
        }

        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => $msg,
        ]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function guardarChecklistYTrabajos(
    mysqli $conexion,
    int $idInspeccion,
    array $trabajosSeleccionados,
    array $postData,
    bool $limpiarPrevios = false
): void {
    if (!empty($trabajosSeleccionados)) {
        if ($limpiarPrevios) {
            $stmtDelT = $conexion->prepare("DELETE FROM inspeccion_trabajo WHERE id_inspeccion = ?");
            $stmtDelT->bind_param("i", $idInspeccion);
            $stmtDelT->execute();
        }

        $stmtTrabajo = $conexion->prepare("INSERT INTO inspeccion_trabajo (id_inspeccion, id_trabajo) VALUES (?, ?)");
        foreach ($trabajosSeleccionados as $idTrabajo) {
            $idTrabLimpio = (int)$idTrabajo;
            if ($idTrabLimpio > 0) {
                $stmtTrabajo->bind_param("ii", $idInspeccion, $idTrabLimpio);
                $stmtTrabajo->execute();
            }
        }
    }

    $itemsInterior = ['Beeper', 'Pito/Bocina', 'Luces int.', 'Aire Cond.', 'Radio', 'Cristales', 'Seguros', 'Retrovisor'];
    $itemsExt = ['Goma Rep.', 'Gato', 'Herram.', 'Llave Rueda', 'Luces Tras.', 'Tapa Comb.', 'Botiquín', 'Triángulo'];
    $itemsMot = ['Varilla Aceite', 'Tapón Aceite', 'Radiador', 'Batería', 'Agua L/V', 'Filtro Aire', 'Correas', 'Tapas'];

    $hayChecklist = false;
    foreach (['int_0', 'ext_0', 'mot_0'] as $k) {
        if (isset($postData[$k])) {
            $hayChecklist = true;
            break;
        }
    }

    if (!$hayChecklist) {
        return;
    }

    if ($limpiarPrevios) {
        $stmtDelD = $conexion->prepare("DELETE FROM inspeccion_detalle WHERE id_inspeccion = ?");
        $stmtDelD->bind_param("i", $idInspeccion);
        $stmtDelD->execute();
    }

    $stmtDet = $conexion->prepare("INSERT INTO inspeccion_detalle (id_inspeccion, categoria, elemento, estado) VALUES (?, ?, ?, ?)");
    $insertarCategoria = function (string $prefijo, array $items, string $categoria) use ($stmtDet, $idInspeccion, $postData): void {
        foreach ($items as $i => $item) {
            if (isset($postData[$prefijo . '_' . $i])) {
                $estado = $postData[$prefijo . '_' . $i];
                $stmtDet->bind_param("isss", $idInspeccion, $categoria, $item, $estado);
                $stmtDet->execute();
            }
        }
    };

    $insertarCategoria('int', $itemsInterior, 'Interior');
    $insertarCategoria('ext', $itemsExt, 'Exterior');
    $insertarCategoria('mot', $itemsMot, 'Motor');
}

function guardar(mysqli $conexion, int $idSucursalFallback, int $usuarioCreacion): void
{
    $idVehiculo = (int)($_POST['id_vehiculo'] ?? 0);
    $idEmpleado = (int)($_POST['id_empleado'] ?? 0);
    $idOrdenPrevia = (int)($_POST['id_orden'] ?? 0);
    $idInspeccionCurso = (int)($_POST['id_inspeccion'] ?? 0);
    $kilometraje = max(0, (int)($_POST['kilometraje_recepcion'] ?? 0));
    $combustible = $_POST['nivel_combustible'] ?? '1/2';
    $motivoVisita = mb_substr(trim($_POST['motivo_visita'] ?? ''), 0, 75, 'UTF-8');
    $trabajosSeleccionados = $_POST['trabajos'] ?? [];

    if ($usuarioCreacion <= 0) {
        echo json_encode(['success' => false, 'message' => 'Sesión expirada.']);
        return;
    }

    $conexion->begin_transaction();
    try {
        $idSucursalActual = obtenerSucursalInspeccion($conexion, $usuarioCreacion);
        if ($idSucursalActual <= 0) {
            $idSucursalActual = $idSucursalFallback > 0 ? $idSucursalFallback : 1;
        }

        $colaService = new ColaInspeccionService($conexion);
        $motor = new MotorAsignacionService($conexion);

        $colaService->validarAsesorTecnico($idEmpleado, $idSucursalActual, true);

        $resAuto = null;

        if ($idOrdenPrevia > 0) {
            $stmtGet = $conexion->prepare("SELECT id_inspeccion FROM orden WHERE id_orden = ? LIMIT 1 FOR UPDATE");
            $resGet = null;
            try {
                $stmtGet->bind_param("i", $idOrdenPrevia);
                $stmtGet->execute();
                $resGet = $stmtGet->get_result();
                $rowOrd = $resGet ? $resGet->fetch_assoc() : null;
            } finally {
                if ($resGet instanceof mysqli_result) {
                    $resGet->free();
                }
                $stmtGet->close();
            }
            if (!$rowOrd || empty($rowOrd['id_inspeccion'])) {
                throw new Exception("No se encontró la inspección asociada a la orden ORD-$idOrdenPrevia.");
            }
            $idInspeccion = (int)$rowOrd['id_inspeccion'];

            $colaService->finalizarInspeccion(
                $idInspeccion,
                [
                    'id_empleado' => $idEmpleado,
                    'kilometraje_recepcion' => $kilometraje,
                    'nivel_combustible' => $combustible,
                    'observacion' => $motivoVisita,
                    'permitir_actualizar_completada' => true,
                ],
                $usuarioCreacion,
                false
            );

            guardarChecklistYTrabajos($conexion, $idInspeccion, $trabajosSeleccionados, $_POST, true);

            $resEst = $conexion->query("SELECT id_estado FROM estado WHERE nombre = 'Reparación' LIMIT 1");
            if ($resEst) {
                try {
                    if ($resEst->num_rows > 0) {
                        $idEstRep = (int)$resEst->fetch_assoc()['id_estado'];
                        $stmtOE = $conexion->prepare("INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES (?, ?, ?)");
                        try {
                            $stmtOE->bind_param("iii", $idOrdenPrevia, $idEstRep, $usuarioCreacion);
                            $stmtOE->execute();
                        } finally {
                            $stmtOE->close();
                        }
                    }
                } finally {
                    $resEst->free();
                }
            }

            $resAuto = $motor->asignarOrdenCompleta($idOrdenPrevia, $usuarioCreacion, true, false);
            $msg = "Inspección completada por Asesor Técnico. La Orden ORD-$idOrdenPrevia pasó a Reparación.";
            if ($resAuto['asignados'] > 0) {
                $msg .= " Asignación automática: {$resAuto['asignados']} servicio(s) asignado(s).";
            }
            if ($resAuto['en_cola'] > 0) {
                $msg .= " En cola: {$resAuto['en_cola']} servicio(s).";
            }
        } else {
            if ($idInspeccionCurso <= 0 && $idVehiculo > 0) {
                $stmtCurso = $conexion->prepare(
                    "SELECT id_inspeccion
                     FROM inspeccion
                     WHERE id_vehiculo = ?
                       AND id_sucursal = ?
                       AND estado = 'activo'
                       AND estado_inspeccion = 'En Curso'
                     ORDER BY id_inspeccion DESC
                     LIMIT 1
                     FOR UPDATE"
                );
                $resCurso = null;
                try {
                    $stmtCurso->bind_param("ii", $idVehiculo, $idSucursalActual);
                    $stmtCurso->execute();
                    $resCurso = $stmtCurso->get_result();
                    if ($resCurso && ($rCurso = $resCurso->fetch_assoc())) {
                        $idInspeccionCurso = (int)$rCurso['id_inspeccion'];
                    }
                } finally {
                    if ($resCurso instanceof mysqli_result) {
                        $resCurso->free();
                    }
                    $stmtCurso->close();
                }
            }

            if ($idInspeccionCurso > 0) {
                $idInspeccion = $idInspeccionCurso;
                $resFin = $colaService->finalizarInspeccion(
                    $idInspeccion,
                    [
                        'id_empleado' => $idEmpleado,
                        'kilometraje_recepcion' => $kilometraje,
                        'nivel_combustible' => $combustible,
                        'observacion' => $motivoVisita,
                        'materializar_cotizacion' => true,
                    ],
                    $usuarioCreacion,
                    false
                );
                guardarChecklistYTrabajos($conexion, $idInspeccion, $trabajosSeleccionados, $_POST, true);

                $msg = "Inspección #{$idInspeccion} completada ({$resFin['duracion_inspeccion_min']} min laborables).";
                if (!empty($resFin['orden_generada']['id_orden'])) {
                    $idOrdGen = (int)$resFin['orden_generada']['id_orden'];
                    $resAuto = $resFin['orden_generada']['asignacion_auto'] ?? null;
                    $msg .= " Se generó la Orden ORD-{$idOrdGen} desde cotización.";
                }
            } else {
                if ($idVehiculo <= 0) {
                    throw new Exception("Debe seleccionar un vehículo válido.");
                }

                $colaService->validarSinOrdenActivaVehiculo($idVehiculo, true);

                $config = $motor->obtenerConfiguracionTaller($idSucursalActual);
                $tiempoEstMin = max(1, (int)$config['tiempo_estimado_inspeccion_min']);
                $horarioDepto = $motor->obtenerHorarioDepartamento('Mecánica');

                $ahora = new DateTime();
                $inicioDt = !empty($_POST['hora_inicio_inspeccion'])
                    ? new DateTime($_POST['hora_inicio_inspeccion'])
                    : clone $ahora;
                if ($inicioDt > $ahora) {
                    $inicioDt = clone $ahora;
                }
                $inicioStr = $inicioDt->format('Y-m-d H:i:s');
                $finStr = $ahora->format('Y-m-d H:i:s');
                $finEstStr = $motor->calcularFechaFinLaborable($inicioDt, $tiempoEstMin, $horarioDepto)->format('Y-m-d H:i:s');
                $duracionMin = $motor->calcularMinutosLaborables($inicioDt, $ahora, $horarioDepto);

                $sqlIns = "INSERT INTO inspeccion
                           (id_vehiculo, id_empleado, id_sucursal, kilometraje_recepcion, nivel_combustible,
                            observacion, tiempo_estimado_min, hora_inicio_inspeccion, hora_fin_estimada,
                            hora_fin_inspeccion, duracion_inspeccion_min, estado_inspeccion, estado, usuario_creacion)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Completada', 'activo', ?)";
                $stmtIns = $conexion->prepare($sqlIns);
                try {
                    $stmtIns->bind_param(
                        "iiiississsii",
                        $idVehiculo,
                        $idEmpleado,
                        $idSucursalActual,
                        $kilometraje,
                        $combustible,
                        $motivoVisita,
                        $tiempoEstMin,
                        $inicioStr,
                        $finEstStr,
                        $finStr,
                        $duracionMin,
                        $usuarioCreacion
                    );
                    $stmtIns->execute();
                    $idInspeccion = (int)$stmtIns->insert_id;
                } finally {
                    $stmtIns->close();
                }

                guardarChecklistYTrabajos($conexion, $idInspeccion, $trabajosSeleccionados, $_POST, false);

                $stmtColaEsp = $conexion->prepare(
                    "SELECT id_cola_inspeccion, id_cotizacion
                     FROM cola_inspeccion
                     WHERE id_sucursal = ?
                       AND id_vehiculo = ?
                       AND estado_cola = 'En Espera'
                     ORDER BY fecha_llegada ASC, id_cola_inspeccion ASC
                     LIMIT 1
                     FOR UPDATE"
                );
                $resColaEsp = null;
                $rowCola = null;
                try {
                    $stmtColaEsp->bind_param("ii", $idSucursalActual, $idVehiculo);
                    $stmtColaEsp->execute();
                    $resColaEsp = $stmtColaEsp->get_result();
                    $rowCola = $resColaEsp ? $resColaEsp->fetch_assoc() : null;
                } finally {
                    if ($resColaEsp instanceof mysqli_result) {
                        $resColaEsp->free();
                    }
                    $stmtColaEsp->close();
                }

                if ($rowCola) {
                    $idColaEsp = (int)$rowCola['id_cola_inspeccion'];
                    $stmtUpdCola = $conexion->prepare(
                        "UPDATE cola_inspeccion
                         SET id_inspeccion = ?,
                             fecha_inicio_atencion = ?,
                             fecha_fin_estimada = ?,
                             estado_cola = 'Completada'
                         WHERE id_cola_inspeccion = ?"
                    );
                    try {
                        $stmtUpdCola->bind_param("issi", $idInspeccion, $inicioStr, $finEstStr, $idColaEsp);
                        $stmtUpdCola->execute();
                    } finally {
                        $stmtUpdCola->close();
                    }

                    if ($rowCola['id_cotizacion'] !== null) {
                        $ordGen = $colaService->materializarOrdenDesdeCotizacion(
                            $idInspeccion,
                            (int)$rowCola['id_cotizacion'],
                            $idSucursalActual,
                            $usuarioCreacion
                        );
                        if (!empty($ordGen['id_orden'])) {
                            $resAuto = $ordGen['asignacion_auto'] ?? null;
                        }
                    }
                }

                $msg = "Inspección guardada correctamente por Asesor Técnico. Lista para procesar en Gestión de Órdenes.";
            }
        }

        $conexion->commit();
        echo json_encode(['success' => true, 'message' => $msg, 'asignacion_auto' => $resAuto]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function listar_historial(mysqli $conexion): void
{
    $sql = "SELECT i.id_inspeccion,
                   DATE_FORMAT(i.fecha_inspeccion, '%d/%m/%Y %h:%i %p') AS fecha,
                   DATE(i.fecha_inspeccion) AS fecha_db,
                   v.placa,
                   CONCAT(IFNULL(m.nombre, ''), ' ', v.modelo) AS vehiculo,
                   IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente,
                   CONCAT(emp_p.nombre, ' ', IFNULL(emp_p.apellido_p, '')) AS asesor,
                   i.estado_inspeccion,
                   i.tiempo_estimado_min,
                   i.duracion_inspeccion_min,
                   i.estado
            FROM inspeccion i
            INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
            INNER JOIN cliente c ON v.id_cliente = c.id_cliente
            INNER JOIN persona p ON c.id_persona = p.id_persona
            LEFT JOIN marca m ON v.id_marca = m.id_marca
            LEFT JOIN empleado e ON i.id_empleado = e.id_empleado
            LEFT JOIN persona emp_p ON e.id_persona = emp_p.id_persona
            ORDER BY i.id_inspeccion DESC
            LIMIT 500";

    $res = $conexion->query($sql);
    echo json_encode(['success' => true, 'data' => $res ? $res->fetch_all(MYSQLI_ASSOC) : []]);
}

function ver_detalle(mysqli $conexion): void
{
    $id = (int)($_GET['id'] ?? 0);

    $sql_info = "SELECT i.id_inspeccion,
                        DATE_FORMAT(i.fecha_inspeccion, '%d/%m/%Y %h:%i %p') AS fecha,
                        DATE_FORMAT(i.hora_inicio_inspeccion, '%d/%m/%Y %h:%i %p') AS hora_inicio_fmt,
                        DATE_FORMAT(i.hora_fin_inspeccion, '%d/%m/%Y %h:%i %p') AS hora_fin_fmt,
                        i.tiempo_estimado_min,
                        i.duracion_inspeccion_min,
                        i.estado_inspeccion,
                        i.kilometraje_recepcion,
                        i.nivel_combustible,
                        i.observacion,
                        v.placa,
                        CONCAT(IFNULL(m.nombre, ''), ' ', v.modelo) AS vehiculo,
                        IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente,
                        CONCAT(emp_p.nombre, ' ', IFNULL(emp_p.apellido_p, '')) AS asesor
                 FROM inspeccion i
                 INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                 INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                 INNER JOIN persona p ON c.id_persona = p.id_persona
                 LEFT JOIN marca m ON v.id_marca = m.id_marca
                 INNER JOIN empleado e ON i.id_empleado = e.id_empleado
                 INNER JOIN persona emp_p ON e.id_persona = emp_p.id_persona
                 WHERE i.id_inspeccion = ?";

    $stmt = $conexion->prepare($sql_info);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();

    $sql_trabajos = "SELECT ts.descripcion
                     FROM inspeccion_trabajo it
                     INNER JOIN trabajo_solicitado ts ON it.id_trabajo = ts.id_trabajo
                     WHERE it.id_inspeccion = ?";
    $stmt_t = $conexion->prepare($sql_trabajos);
    $stmt_t->bind_param("i", $id);
    $stmt_t->execute();
    $trabajos = $stmt_t->get_result()->fetch_all(MYSQLI_ASSOC);

    $sql_check = "SELECT categoria, elemento, estado FROM inspeccion_detalle WHERE id_inspeccion = ?";
    $stmt_c = $conexion->prepare($sql_check);
    $stmt_c->bind_param("i", $id);
    $stmt_c->execute();
    $checklist = $stmt_c->get_result()->fetch_all(MYSQLI_ASSOC);

    echo json_encode([
        'success' => true,
        'info' => $info,
        'trabajos' => $trabajos,
        'checklist' => $checklist,
    ]);
}
