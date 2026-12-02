<?php
include("../../controller/conexion.php");
header('Content-Type: application/json');
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$action = $_GET['action'] ?? '';
$id_usuario_sesion = (int)($_SESSION['id_usuario'] ?? 0);

$id_sucursal_user = (int)($_SESSION['id_sucursal'] ?? 0);
if ($id_sucursal_user === 0 && $id_usuario_sesion > 0) {
    $sql_info = "SELECT es.id_sucursal
                 FROM empleado_usuario eu
                 INNER JOIN empleado_sucursal es ON eu.id_empleado = es.id_empleado
                 WHERE eu.id_usuario = ? AND es.estado = 'activo'
                 LIMIT 1";
    $stmt_info = $conexion->prepare($sql_info);
    $stmt_info->bind_param("i", $id_usuario_sesion);
    $stmt_info->execute();
    $res_info_q = $stmt_info->get_result();
    $res_info = $res_info_q ? $res_info_q->fetch_assoc() : null;
    if ($res_info_q) {
        $res_info_q->free();
    }
    $stmt_info->close();

    if ($res_info) {
        $id_sucursal_user = (int)$res_info['id_sucursal'];
    }
}
if ($id_sucursal_user === 0) {
    $id_sucursal_user = 1;
}

switch ($action) {
    case 'listar_inspecciones':
        if ($id_sucursal_user === 0) {
            $id_sucursal_user = 1;
        }

        $sql = "SELECT
                    i.id_inspeccion,
                    i.id_vehiculo,
                    DATE_FORMAT(i.fecha_inspeccion, '%d/%m/%Y %h:%i %p') as fecha_inspeccion,
                    v.placa, v.modelo, m.nombre as marca, col.nombre as color_nombre,
                    IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) as cliente_nombre,
                    (SELECT COUNT(*) FROM inspeccion_detalle idet WHERE idet.id_inspeccion = i.id_inspeccion AND idet.estado = 'D') as hallazgos_criticos,
                    (SELECT o2.id_orden
                     FROM orden o2
                     INNER JOIN inspeccion i2 ON i2.id_inspeccion = o2.id_inspeccion
                     WHERE i2.id_vehiculo = i.id_vehiculo
                       AND o2.estado = 'activo'
                       AND COALESCE(
                           (SELECT oe.id_estado
                            FROM orden_estado oe
                            WHERE oe.id_orden = o2.id_orden
                            ORDER BY oe.sec_orden_estado DESC
                            LIMIT 1),
                           1
                       ) <> 6
                     ORDER BY o2.id_orden DESC
                     LIMIT 1) as id_orden_activa
                FROM inspeccion i
                LEFT JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                LEFT JOIN cliente c ON v.id_cliente = c.id_cliente
                LEFT JOIN persona p ON c.id_persona = p.id_persona
                LEFT JOIN marca m ON v.id_marca = m.id_marca
                LEFT JOIN color col ON v.id_color = col.id_color
                LEFT JOIN orden o ON i.id_inspeccion = o.id_inspeccion AND o.estado != 'eliminado'
                WHERE (i.id_sucursal = ? OR i.id_sucursal IS NULL)
                  AND i.estado = 'activo'
                  AND i.estado_inspeccion = 'Completada'
                  AND o.id_orden IS NULL
                ORDER BY i.fecha_inspeccion DESC";

        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $id_sucursal_user);
        $stmt->execute();
        $res = $stmt->get_result();
        $resultado = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        if ($res) {
            $res->free();
        }
        $stmt->close();

        echo json_encode([
            'success' => true,
            'sucursal_detectada' => $id_sucursal_user,
            'data' => $resultado,
        ]);
        break;

    case 'obtener_detalle_inspeccion':
        $id_ins = (int)($_GET['id'] ?? 0);

        $sql_info = "SELECT
                        i.id_vehiculo,
                        v.placa, v.modelo, IFNULL(m.nombre, '') as marca,
                        IFNULL(col.nombre, 'No especificado') as color_nombre,
                        IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) as cliente_nombre,
                        (SELECT o2.id_orden
                         FROM orden o2
                         INNER JOIN inspeccion i2 ON i2.id_inspeccion = o2.id_inspeccion
                         WHERE i2.id_vehiculo = i.id_vehiculo
                           AND o2.estado = 'activo'
                           AND COALESCE(
                               (SELECT oe.id_estado
                                FROM orden_estado oe
                                WHERE oe.id_orden = o2.id_orden
                                ORDER BY oe.sec_orden_estado DESC
                                LIMIT 1),
                               1
                           ) <> 6
                         ORDER BY o2.id_orden DESC
                         LIMIT 1) as id_orden_activa
                     FROM inspeccion i
                     JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                     JOIN cliente c ON v.id_cliente = c.id_cliente
                     JOIN persona p ON c.id_persona = p.id_persona
                     LEFT JOIN marca m ON v.id_marca = m.id_marca
                     LEFT JOIN color col ON v.id_color = col.id_color
                     WHERE i.id_inspeccion = ?";
        $stmt_info = $conexion->prepare($sql_info);
        $stmt_info->bind_param("i", $id_ins);
        $stmt_info->execute();
        $res_info = $stmt_info->get_result();
        $info_vehiculo = $res_info ? $res_info->fetch_assoc() : null;
        if ($res_info) {
            $res_info->free();
        }
        $stmt_info->close();

        $sql_det = "SELECT elemento, categoria, estado FROM inspeccion_detalle
                    WHERE id_inspeccion = ? AND estado IN ('D', 'F')";
        $stmt_det = $conexion->prepare($sql_det);
        $stmt_det->bind_param("i", $id_ins);
        $stmt_det->execute();
        $res_det = $stmt_det->get_result();
        $hallazgos = $res_det ? $res_det->fetch_all(MYSQLI_ASSOC) : [];
        if ($res_det) {
            $res_det->free();
        }
        $stmt_det->close();

        $sql_trabajos = "SELECT ts.descripcion
                         FROM inspeccion_trabajo it
                         JOIN trabajo_solicitado ts ON it.id_trabajo = ts.id_trabajo
                         WHERE it.id_inspeccion = ?";
        $stmt_trab = $conexion->prepare($sql_trabajos);
        $stmt_trab->bind_param("i", $id_ins);
        $stmt_trab->execute();
        $res_trab = $stmt_trab->get_result();
        $trabajos = $res_trab ? $res_trab->fetch_all(MYSQLI_ASSOC) : [];
        if ($res_trab) {
            $res_trab->free();
        }
        $stmt_trab->close();

        echo json_encode([
            'success' => true,
            'info_vehiculo' => $info_vehiculo,
            'hallazgos' => $hallazgos,
            'trabajos' => $trabajos,
        ]);
        break;

    case 'listar_catalogo_servicios':
        $sql = "SELECT id_tipo_servicio, nombre, IFNULL(precio, 0) as precio_valor
                FROM tipo_servicio WHERE estado = 'activo'";
        $res = $conexion->query($sql);
        if ($res) {
            $rows = $res->fetch_all(MYSQLI_ASSOC);
            $res->free();
            echo json_encode(['success' => true, 'data' => $rows]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error SQL: ' . $conexion->error]);
        }
        break;

    case 'buscar_repuestos_stock':
        $termino = "%" . ($_GET['term'] ?? '') . "%";
        $sql = "SELECT a.id_articulo, a.nombre, a.precio_venta, a.imagen,
                       IFNULL(SUM(i.cantidad), 0) as stock_sucursal
                FROM repuesto_articulo a
                LEFT JOIN inventario i ON a.id_articulo = i.id_articulo
                LEFT JOIN gondola g ON i.id_gondola = g.id_gondola
                LEFT JOIN almacen alm ON g.id_almacen = alm.id_almacen
                WHERE (a.nombre LIKE ? OR a.id_articulo LIKE ?)
                  AND (alm.id_sucursal = ? OR alm.id_sucursal IS NULL)
                GROUP BY a.id_articulo LIMIT 10";

        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("ssi", $termino, $termino, $id_sucursal_user);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        if ($res) {
            $res->free();
        }
        $stmt->close();
        echo json_encode(['success' => true, 'data' => $rows]);
        break;

    case 'guardar_orden_maestra':
        $data = json_decode(file_get_contents("php://input"), true);

        if (!$data) {
            echo json_encode(['success' => false, 'message' => 'Datos no recibidos']);
            break;
        }

        $conexion->begin_transaction();
        try {
            $idInspeccion = (int)($data['id_inspeccion'] ?? 0);
            if ($idInspeccion <= 0) {
                throw new Exception("Inspección inválida para abrir orden de servicio.");
            }

            $stmtInsLock = $conexion->prepare(
                "SELECT i.id_inspeccion, i.id_vehiculo
                 FROM inspeccion i
                 WHERE i.id_inspeccion = ? AND i.estado = 'activo'
                 LIMIT 1
                 FOR UPDATE"
            );
            $resInsLock = null;
            $insLock = null;
            try {
                $stmtInsLock->bind_param("i", $idInspeccion);
                $stmtInsLock->execute();
                $resInsLock = $stmtInsLock->get_result();
                $insLock = $resInsLock ? $resInsLock->fetch_assoc() : null;
            } finally {
                if ($resInsLock instanceof mysqli_result) {
                    $resInsLock->free();
                }
                $stmtInsLock->close();
            }

            if (!$insLock) {
                throw new Exception("La inspección #$idInspeccion no existe o no está activa.");
            }

            $stmtOrdIns = $conexion->prepare(
                "SELECT id_orden FROM orden WHERE id_inspeccion = ? AND estado != 'eliminado' LIMIT 1 FOR UPDATE"
            );
            $resOrdIns = null;
            $ordInsEx = null;
            try {
                $stmtOrdIns->bind_param("i", $idInspeccion);
                $stmtOrdIns->execute();
                $resOrdIns = $stmtOrdIns->get_result();
                $ordInsEx = $resOrdIns ? $resOrdIns->fetch_assoc() : null;
            } finally {
                if ($resOrdIns instanceof mysqli_result) {
                    $resOrdIns->free();
                }
                $stmtOrdIns->close();
            }

            if ($ordInsEx) {
                throw new Exception("La inspección #$idInspeccion ya tiene asociada la orden ORD-{$ordInsEx['id_orden']}.");
            }

            require_once("../../services/Taller/ColaInspeccionService.php");
            $colaService = new ColaInspeccionService($conexion);
            $colaService->validarSinOrdenActivaVehiculo((int)$insLock['id_vehiculo'], true);

            if (!empty($data['repuestos'])) {
                $sql_check = "SELECT IFNULL(SUM(i.cantidad), 0) AS stock_disponible
                              FROM inventario i
                              INNER JOIN gondola g ON i.id_gondola = g.id_gondola
                              INNER JOIN almacen a ON g.id_almacen = a.id_almacen
                              WHERE i.id_articulo = ? AND a.id_sucursal = ?";
                $stmt_check = $conexion->prepare($sql_check);
                try {
                    foreach ($data['repuestos'] as $r) {
                        $idArt = (int)$r['id_art'];
                        $cantReq = (int)$r['cant'];
                        $stmt_check->bind_param("ii", $idArt, $id_sucursal_user);
                        $stmt_check->execute();
                        $res_q = $stmt_check->get_result();
                        $res_check = $res_q ? $res_q->fetch_assoc() : null;
                        if ($res_q) {
                            $res_q->free();
                        }

                        if (!$res_check || (int)$res_check['stock_disponible'] < $cantReq) {
                            throw new Exception("Stock insuficiente para el producto ID: " . $idArt);
                        }
                    }
                } finally {
                    $stmt_check->close();
                }
            }

            $usuarioOrden = $id_usuario_sesion > 0 ? $id_usuario_sesion : 1;
            $idInspeccion = (int)$data['id_inspeccion'];
            $descripcionOrden = (string)($data['descripcion'] ?? '');
            $montoTotalOrden = (float)($data['monto_total'] ?? 0);

            $sql_orden = "INSERT INTO orden (id_inspeccion, id_sucursal, descripcion, monto_total, usuario_creacion, estado)
                          VALUES (?, ?, ?, ?, ?, 'activo')";
            $stmt_o = $conexion->prepare($sql_orden);
            try {
                $stmt_o->bind_param(
                    "iisdi",
                    $idInspeccion,
                    $id_sucursal_user,
                    $descripcionOrden,
                    $montoTotalOrden,
                    $usuarioOrden
                );
                $stmt_o->execute();
                $id_orden = (int)$stmt_o->insert_id;
            } finally {
                $stmt_o->close();
            }

            $id_estado_inicial = 1;
            $sql_historial = "INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES (?, ?, ?)";
            $stmt_h = $conexion->prepare($sql_historial);
            try {
                $stmt_h->bind_param("iii", $id_orden, $id_estado_inicial, $usuarioOrden);
                $stmt_h->execute();
            } finally {
                $stmt_h->close();
            }

            if (!empty($data['servicios'])) {
                $sql_serv = "INSERT INTO orden_servicio (id_orden, id_tipo_servicio, cantidad, precio_estimado, estado) VALUES (?, ?, ?, ?, 'activo')";
                $stmt_s = $conexion->prepare($sql_serv);
                try {
                    foreach ($data['servicios'] as $s) {
                        $idTipo = (int)$s['id_tipo'];
                        $cantS = (int)$s['cant'];
                        $precioS = (float)$s['precio'];
                        $stmt_s->bind_param("iiid", $id_orden, $idTipo, $cantS, $precioS);
                        $stmt_s->execute();
                    }
                } finally {
                    $stmt_s->close();
                }
            }

            if (!empty($data['repuestos'])) {
                $sql_rep_ins = "INSERT INTO orden_repuesto (id_orden, id_articulo, cantidad, precio_base) VALUES (?, ?, ?, ?)";
                $stmt_r = $conexion->prepare($sql_rep_ins);

                $sql_update_inv = "UPDATE inventario i
                                   INNER JOIN gondola g ON i.id_gondola = g.id_gondola
                                   INNER JOIN almacen a ON g.id_almacen = a.id_almacen
                                   SET i.cantidad = i.cantidad - ?
                                   WHERE i.id_articulo = ? AND a.id_sucursal = ?";
                $stmt_inv = $conexion->prepare($sql_update_inv);

                try {
                    foreach ($data['repuestos'] as $r) {
                        $idArt = (int)$r['id_art'];
                        $cantR = (int)$r['cant'];
                        $precioR = (float)$r['precio'];

                        $stmt_r->bind_param("iiid", $id_orden, $idArt, $cantR, $precioR);
                        $stmt_r->execute();

                        $stmt_inv->bind_param("iii", $cantR, $idArt, $id_sucursal_user);
                        $stmt_inv->execute();
                    }
                } finally {
                    $stmt_r->close();
                    $stmt_inv->close();
                }
            }

            require_once("../../services/Taller/MotorAsignacionService.php");
            $motor = new MotorAsignacionService($conexion);
            $resAuto = $motor->asignarOrdenCompleta($id_orden, $usuarioOrden, true, false);

            $conexion->commit();
            echo json_encode([
                'success' => true,
                'id_orden' => $id_orden,
                'asignacion_auto' => $resAuto,
            ]);
        } catch (Throwable $e) {
            $conexion->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;

    case 'listar_monitor_taller':
        $sql = "SELECT
                    o.id_orden, o.monto_total,
                    v.placa, m.nombre as marca, v.modelo,
                    IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) as cliente_nombre,
                    e.nombre as nombre_proceso,
                    (SELECT COUNT(*) FROM orden_servicio WHERE id_orden = o.id_orden AND estado = 'activo') as total_servicios,
                    (SELECT COUNT(*) FROM orden_repuesto WHERE id_orden = o.id_orden AND estado = 'activo') as total_repuestos,
                    (SELECT COUNT(DISTINCT os2.id_orden_servicio) FROM orden_servicio os2 INNER JOIN tarea t2 ON os2.id_orden_servicio = t2.id_orden_servicio WHERE os2.id_orden = o.id_orden AND os2.estado = 'activo' AND t2.estado_tarea = 'Completado' AND t2.estado = 'activo') as servicios_listos,
                    (SELECT GROUP_CONCAT(DISTINCT per.nombre SEPARATOR ', ') FROM orden_servicio os3 INNER JOIN tarea t3 ON os3.id_orden_servicio = t3.id_orden_servicio INNER JOIN tarea_mecanico tm3 ON t3.id_tarea = tm3.id_tarea INNER JOIN empleado emp ON tm3.id_empleado = emp.id_empleado INNER JOIN persona per ON emp.id_persona = per.id_persona WHERE os3.id_orden = o.id_orden AND os3.estado = 'activo' AND t3.estado = 'activo' AND tm3.estado = 'activo') as tecnico_principal
                FROM orden o
                INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                INNER JOIN persona p ON c.id_persona = p.id_persona
                LEFT JOIN marca m ON v.id_marca = m.id_marca
                INNER JOIN orden_estado oe ON o.id_orden = oe.id_orden
                INNER JOIN estado e ON oe.id_estado = e.id_estado
                WHERE o.id_sucursal = ?
                  AND o.estado = 'activo'
                  AND oe.sec_orden_estado = (SELECT MAX(sec_orden_estado) FROM orden_estado WHERE id_orden = o.id_orden)
                  AND e.nombre NOT IN ('Entregado', 'Listo')
                ORDER BY o.id_orden DESC";

        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $id_sucursal_user);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        if ($res) {
            $res->free();
        }
        $stmt->close();
        echo json_encode(['success' => true, 'data' => $rows]);
        break;

    case 'obtener_detalle_orden_completo':
        $id_o = (int)($_GET['id'] ?? 0);

        $sql_s = "SELECT s.cantidad, s.precio_estimado AS precio, ts.nombre
                  FROM orden_servicio s
                  INNER JOIN tipo_servicio ts ON s.id_tipo_servicio = ts.id_tipo_servicio
                  WHERE s.id_orden = ?";
        $stmt_s = $conexion->prepare($sql_s);
        $stmt_s->bind_param("i", $id_o);
        $stmt_s->execute();
        $res_s = $stmt_s->get_result();
        $servicios = $res_s ? $res_s->fetch_all(MYSQLI_ASSOC) : [];
        if ($res_s) {
            $res_s->free();
        }
        $stmt_s->close();

        $sql_r = "SELECT r.cantidad, r.precio_base AS precio, ra.nombre, ra.imagen
                  FROM orden_repuesto r
                  INNER JOIN repuesto_articulo ra ON r.id_articulo = ra.id_articulo
                  WHERE r.id_orden = ?";
        $stmt_r = $conexion->prepare($sql_r);
        $stmt_r->bind_param("i", $id_o);
        $stmt_r->execute();
        $res_r = $stmt_r->get_result();
        $repuestos = $res_r ? $res_r->fetch_all(MYSQLI_ASSOC) : [];
        if ($res_r) {
            $res_r->free();
        }
        $stmt_r->close();

        $sql_t = "SELECT monto_total FROM orden WHERE id_orden = ?";
        $stmt_t = $conexion->prepare($sql_t);
        $stmt_t->bind_param("i", $id_o);
        $stmt_t->execute();
        $res_t = $stmt_t->get_result();
        $row_t = $res_t ? $res_t->fetch_assoc() : null;
        if ($res_t) {
            $res_t->free();
        }
        $stmt_t->close();
        $total = $row_t['monto_total'] ?? 0;

        echo json_encode([
            'success' => true,
            'servicios' => $servicios,
            'repuestos' => $repuestos,
            'total' => $total,
        ]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
        break;
}
