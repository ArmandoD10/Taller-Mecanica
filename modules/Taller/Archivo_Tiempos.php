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
    case 'listar_cola_trabajo':
        listar_cola_trabajo($conexion, $id_sucursal_activa);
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

function dbFetchAll(mysqli $conexion, string $sql, string $types = '', array $params = []): array
{
    if ($types === '') {
        $res = $conexion->query($sql);
        if (!$res) {
            return [];
        }
        try {
            return $res->fetch_all(MYSQLI_ASSOC);
        } finally {
            if ($res instanceof mysqli_result) {
                $res->free();
            }
        }
    }

    $stmt = $conexion->prepare($sql);
    $res = null;
    try {
        $vals = array_values($params);
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $res = $stmt->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    } finally {
        if ($res instanceof mysqli_result) {
            $res->free();
        }
        $stmt->close();
    }
}

function dbFetchOne(mysqli $conexion, string $sql, string $types = '', array $params = []): ?array
{
    $rows = dbFetchAll($conexion, $sql, $types, $params);
    return $rows[0] ?? null;
}

function dbExec(mysqli $conexion, string $sql, string $types = '', array $params = []): int
{
    $stmt = $conexion->prepare($sql);
    try {
        if ($types !== '') {
            $vals = array_values($params);
            $stmt->bind_param($types, ...$vals);
        }
        $stmt->execute();
        return (int)$stmt->insert_id;
    } finally {
        $stmt->close();
    }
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
        $row = dbFetchOne($conexion, $sql, "i", [$idUsuario]);
        if ($row) {
            $_SESSION['id_sucursal'] = (int)$row['id_sucursal'];
            return (int)$row['id_sucursal'];
        }
    }

    return 1;
}

function listar(mysqli $conexion, int $idSucursal): void
{
    try {
        $sql = "SELECT t.id_tarea,
                       os.id_orden,
                       os.id_orden_servicio,
                       o.descripcion AS orden_desc,
                       IF(per_cli.tipo_persona = 'Juridica', per_cli.nombre, CONCAT(per_cli.nombre, ' ', IFNULL(per_cli.apellido_p, ''))) AS cliente,
                       TRIM(CONCAT(IFNULL(m_veh.nombre, ''), ' ', IFNULL(v.modelo, ''))) AS vehiculo,
                       IFNULL(v.placa, '') AS placa,
                       os.id_tipo_servicio,
                       ts.nombre AS servicio,
                       GROUP_CONCAT(DISTINCT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) ORDER BY FIELD(tm.rol_en_tarea, 'Principal', 'Auxiliar') SEPARATOR ', ') AS mecanicos_nombres,
                       GROUP_CONCAT(DISTINCT CONCAT(tm.id_empleado, '|', p.nombre, ' ', IFNULL(p.apellido_p, ''), '|', tm.rol_en_tarea, '|', tm.estado_participacion) ORDER BY FIELD(tm.rol_en_tarea, 'Principal', 'Auxiliar'), tm.id_empleado ASC SEPARATOR ';;') AS mecanicos_detalle,
                       COUNT(DISTINCT tm.id_empleado) AS total_mecanicos,
                       t.estado_tarea,
                       t.modo_asignacion,
                       t.motivo_anulacion,
                       t.puntaje_calculado,
                       t.prioridad,
                       t.es_temporal_pausa,
                       t.fecha_limite_confirmacion,
                       TIMESTAMPDIFF(MINUTE, NOW(), t.fecha_limite_confirmacion) AS min_restantes_confirmacion,
                       t.tiempo_estimado_min,
                       t.tiempo_real_min,
                       DATE_FORMAT(COALESCE(rt_ult.hora_inicio, t.fecha_inicio_real), '%h:%i %p') AS hora_inicio_tramo_fmt,
                       DATE_FORMAT(rt_ult.hora_fin, '%h:%i %p') AS hora_fin_tramo_fmt,
                       DATE_FORMAT(COALESCE(t.fecha_inicio_real, MIN(rt.hora_inicio)), '%h:%i %p') AS hora_inicio_fmt,
                       IF(t.estado_tarea = 'Completado', DATE_FORMAT(COALESCE(t.fecha_fin_real, MAX(rt.hora_fin)), '%h:%i %p'), NULL) AS hora_fin_fmt,
                       t.fecha_fin_estimada,
                       t.fecha_fin_real,
                       DATE_FORMAT(t.fecha_fin_estimada, '%d/%m/%Y %h:%i %p') AS fecha_fin_estimada_larga_fmt,
                       DATE_FORMAT(t.fecha_fin_estimada, '%d/%m %h:%i %p') AS fecha_fin_estimada_fmt,
                       rt_ult.hora_inicio AS tramo_actual_inicio,
                       rt_ult.hora_fin AS tramo_actual_fin,
                       rt_ult.tipo_pausa AS ultimo_tipo_pausa,
                       rt_ult.motivo_pausa AS ultimo_motivo_pausa,
                       rt_ult.id_articulo_espera,
                       ra.nombre AS articulo_espera_nombre,
                       b.descripcion AS bahia_nombre,
                       ct.motivo_espera AS motivo_espera_cola
                FROM tarea t
                INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio AND os.estado = 'activo'
                INNER JOIN orden o ON os.id_orden = o.id_orden AND o.estado = 'activo'
                INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                LEFT JOIN marca m_veh ON v.id_marca = m_veh.id_marca
                INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                INNER JOIN persona per_cli ON c.id_persona = per_cli.id_persona
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                LEFT JOIN bahia b ON t.id_bahia = b.id_bahia
                LEFT JOIN tarea_mecanico tm ON t.id_tarea = tm.id_tarea AND tm.estado = 'activo'
                LEFT JOIN empleado e ON tm.id_empleado = e.id_empleado
                LEFT JOIN persona p ON e.id_persona = p.id_persona
                LEFT JOIN cola_trabajo ct ON ct.id_tarea = t.id_tarea AND ct.estado_cola = 'Esperando'
                LEFT JOIN registro_tiempos rt ON t.id_tarea = rt.id_tarea AND rt.estado = 'activo'
                LEFT JOIN registro_tiempos rt_ult ON rt_ult.id_tiempo = (
                    SELECT MAX(rt2.id_tiempo)
                    FROM registro_tiempos rt2
                    WHERE rt2.id_tarea = t.id_tarea AND rt2.estado = 'activo'
                )
                LEFT JOIN repuesto_articulo ra ON rt_ult.id_articulo_espera = ra.id_articulo
                WHERE t.estado = 'activo'
                  AND t.estado_tarea != 'Cancelado'
                  AND o.id_sucursal = ?
                GROUP BY t.id_tarea, os.id_orden, os.id_orden_servicio, o.descripcion,
                         per_cli.tipo_persona, per_cli.nombre, per_cli.apellido_p,
                         m_veh.nombre, v.modelo, v.placa,
                         os.id_tipo_servicio, ts.nombre,
                         t.estado_tarea, t.modo_asignacion, t.motivo_anulacion, t.puntaje_calculado, t.prioridad,
                         t.es_temporal_pausa, t.fecha_limite_confirmacion, t.tiempo_estimado_min, t.tiempo_real_min,
                         t.fecha_inicio_real, t.fecha_fin_real, t.fecha_fin_estimada,
                         rt_ult.hora_inicio, rt_ult.hora_fin,
                         rt_ult.tipo_pausa, rt_ult.motivo_pausa, rt_ult.id_articulo_espera, ra.nombre, b.descripcion, ct.motivo_espera
                ORDER BY os.id_orden DESC, t.id_tarea ASC";
        $rows = dbFetchAll($conexion, $sql, "i", [$idSucursal]);

        $motor = new MotorAsignacionService($conexion);
        $horario = $motor->obtenerHorarioDepartamento('Mecánica');
        $ahora = new DateTime();

        $ordenesMap = [];
        foreach ($rows as &$r) {
            $idOrd = (int)$r['id_orden'];
            $estMin = max(0, (int)($r['tiempo_estimado_min'] ?? 0));
            $realMin = max(0, (int)($r['tiempo_real_min'] ?? 0));
            $enVivoMin = $realMin;

            if ($r['estado_tarea'] === 'En Curso' && !empty($r['tramo_actual_inicio']) && empty($r['tramo_actual_fin'])) {
                $enVivoMin += $motor->calcularMinutosLaborables(new DateTime($r['tramo_actual_inicio']), $ahora, $horario);
            }

            $r['id_tarea'] = (int)$r['id_tarea'];
            $r['id_orden'] = $idOrd;
            $r['id_orden_servicio'] = (int)$r['id_orden_servicio'];
            $r['id_tipo_servicio'] = (int)$r['id_tipo_servicio'];
            $r['tiempo_estimado_min'] = $estMin;
            $r['tiempo_real_min'] = $realMin;
            $r['tiempo_real_efectivo_actual'] = $enVivoMin;
            $r['cliente'] = trim((string)($r['cliente'] ?? ''));
            $r['vehiculo'] = trim((string)($r['vehiculo'] ?? ''));
            $r['placa'] = trim((string)($r['placa'] ?? ''));

            if (!isset($ordenesMap[$idOrd])) {
                $ordenesMap[$idOrd] = [
                    'id_orden' => $idOrd,
                    'cliente' => $r['cliente'],
                    'vehiculo' => $r['vehiculo'],
                    'placa' => $r['placa'],
                    'orden_desc' => $r['orden_desc'] ?? '',
                    'tiempo_estimado_total_min' => 0,
                    'tiempo_real_total_min' => 0,
                    'tiempo_real_efectivo_total_min' => 0,
                    'minutos_pendientes_sin_inicio' => 0,
                    'tareas_totales' => 0,
                    'tareas_completadas' => 0,
                    'max_fecha_fin_estimada' => null,
                    'max_fecha_fin_real' => null,
                    'tareas' => [],
                ];
            }

            $ordenesMap[$idOrd]['tiempo_estimado_total_min'] += $estMin;
            $ordenesMap[$idOrd]['tiempo_real_total_min'] += $realMin;
            $ordenesMap[$idOrd]['tiempo_real_efectivo_total_min'] += $enVivoMin;
            $ordenesMap[$idOrd]['tareas_totales']++;

            if ($r['estado_tarea'] === 'Completado') {
                $ordenesMap[$idOrd]['tareas_completadas']++;
                if (!empty($r['fecha_fin_real'])) {
                    if ($ordenesMap[$idOrd]['max_fecha_fin_real'] === null || $r['fecha_fin_real'] > $ordenesMap[$idOrd]['max_fecha_fin_real']) {
                        $ordenesMap[$idOrd]['max_fecha_fin_real'] = $r['fecha_fin_real'];
                    }
                }
            } else {
                $ordenesMap[$idOrd]['minutos_pendientes_sin_inicio'] += max(0, $estMin - $enVivoMin);
            }

            if (!empty($r['fecha_fin_estimada'])) {
                if ($ordenesMap[$idOrd]['max_fecha_fin_estimada'] === null || $r['fecha_fin_estimada'] > $ordenesMap[$idOrd]['max_fecha_fin_estimada']) {
                    $ordenesMap[$idOrd]['max_fecha_fin_estimada'] = $r['fecha_fin_estimada'];
                }
            }

            $ordenesMap[$idOrd]['tareas'][] = $r;
        }
        unset($r);

        foreach ($ordenesMap as &$ord) {
            $ord['orden_completada'] = ($ord['tareas_totales'] > 0 && $ord['tareas_completadas'] >= $ord['tareas_totales']);
            $esProyectada = false;

            if ($ord['max_fecha_fin_estimada'] !== null) {
                $finOrdStr = $ord['max_fecha_fin_estimada'];
            } elseif ($ord['orden_completada'] && $ord['max_fecha_fin_real'] !== null) {
                $finOrdStr = $ord['max_fecha_fin_real'];
            } else {
                $minProyectar = $ord['minutos_pendientes_sin_inicio'] > 0
                    ? $ord['minutos_pendientes_sin_inicio']
                    : $ord['tiempo_estimado_total_min'];
                $finOrdStr = $motor->calcularFechaFinLaborable($ahora, $minProyectar, $horario)->format('Y-m-d H:i:s');
                $esProyectada = true;
            }

            $dtFinOrd = new DateTime($finOrdStr);
            $ord['fecha_fin_estimada_orden'] = $finOrdStr;
            $ord['fecha_fin_estimada_orden_fmt'] = $dtFinOrd->format('d/m h:i A');
            $ord['fecha_fin_estimada_orden_larga_fmt'] = $dtFinOrd->format('d/m/Y h:i A');
            $ord['es_fin_orden_proyectado'] = $esProyectada;
            unset($ord['max_fecha_fin_estimada'], $ord['max_fecha_fin_real'], $ord['minutos_pendientes_sin_inicio']);
        }
        unset($ord);

        $ordenesLista = array_values($ordenesMap);
        usort($ordenesLista, function (array $a, array $b): int {
            $grupoA = $a['orden_completada'] ? 1 : 0;
            $grupoB = $b['orden_completada'] ? 1 : 0;
            if ($grupoA !== $grupoB) {
                return $grupoA <=> $grupoB;
            }
            return $b['id_orden'] <=> $a['id_orden'];
        });

        $filasOrdenadas = [];
        foreach ($ordenesLista as &$ord) {
            usort($ord['tareas'], fn(array $ta, array $tb): int => $ta['id_tarea'] <=> $tb['id_tarea']);
            foreach ($ord['tareas'] as &$tareaItem) {
                $tareaItem['tiempo_estimado_total_min'] = $ord['tiempo_estimado_total_min'];
                $tareaItem['tiempo_real_total_min'] = $ord['tiempo_real_total_min'];
                $tareaItem['tiempo_real_efectivo_total_min'] = $ord['tiempo_real_efectivo_total_min'];
                $tareaItem['tareas_totales'] = $ord['tareas_totales'];
                $tareaItem['tareas_completadas'] = $ord['tareas_completadas'];
                $tareaItem['orden_completada'] = $ord['orden_completada'];
                $tareaItem['fecha_fin_estimada_orden'] = $ord['fecha_fin_estimada_orden'];
                $tareaItem['fecha_fin_estimada_orden_fmt'] = $ord['fecha_fin_estimada_orden_fmt'];
                $tareaItem['fecha_fin_estimada_orden_larga_fmt'] = $ord['fecha_fin_estimada_orden_larga_fmt'];
                $tareaItem['es_fin_orden_proyectado'] = $ord['es_fin_orden_proyectado'];
                $filasOrdenadas[] = $tareaItem;
            }
            unset($tareaItem);
        }
        unset($ord);

        echo json_encode([
            'success' => true,
            'data' => $filasOrdenadas,
            'ordenes' => $ordenesLista,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Error SQL: ' . $e->getMessage()]);
    }
}

function listar_cola_trabajo(mysqli $conexion, int $idSucursal): void
{
    try {
        $sql = "SELECT ct.id_cola,
                       ct.id_tarea,
                       ct.id_sucursal,
                       ct.prioridad,
                       ct.motivo_espera,
                       ct.fecha_ingreso,
                       DATE_FORMAT(ct.fecha_ingreso, '%d/%m/%Y %h:%i %p') AS fecha_ingreso_fmt,
                       GREATEST(0, TIMESTAMPDIFF(MINUTE, ct.fecha_ingreso, NOW())) AS minutos_espera,
                       t.tiempo_estimado_min,
                       os.id_orden,
                       os.id_tipo_servicio,
                       ts.nombre AS servicio,
                       CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', IFNULL(v.placa, ''), ']') AS vehiculo,
                       IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente
                FROM cola_trabajo ct
                INNER JOIN tarea t ON ct.id_tarea = t.id_tarea
                INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                INNER JOIN orden o ON os.id_orden = o.id_orden
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                LEFT JOIN marca m ON v.id_marca = m.id_marca
                INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                INNER JOIN persona p ON c.id_persona = p.id_persona
                WHERE ct.id_sucursal = ?
                  AND ct.estado_cola = 'Esperando'
                  AND t.estado = 'activo'
                  AND os.estado = 'activo'
                  AND o.estado = 'activo'
                ORDER BY FIELD(ct.prioridad, 'Urgente', 'Alta', 'Normal', 'Baja'),
                         ct.fecha_ingreso ASC,
                         ct.id_cola ASC";
        $rows = dbFetchAll($conexion, $sql, "i", [$idSucursal]);

        foreach ($rows as $idx => &$r) {
            $r['posicion'] = $idx + 1;
        }
        unset($r);

        echo json_encode(['success' => true, 'data' => $rows]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Error SQL: ' . $e->getMessage()]);
    }
}

function cargar_dependencias(mysqli $conexion, int $idSucursal): void
{
    try {
        $data = [];

        $sqlOrdenes = "SELECT DISTINCT o.id_orden, o.descripcion,
                              i.id_vehiculo, v.placa,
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
                       WHERE o.estado = 'activo'
                         AND o.id_sucursal = ?
                       HAVING IFNULL(ultimo_estado, '') NOT IN ('Control Calidad', 'Listo', 'Entregado')
                       ORDER BY o.id_orden DESC";
        $data['ordenes'] = dbFetchAll($conexion, $sqlOrdenes, "i", [$idSucursal]);

        $sqlBahias = "SELECT b.id_bahia, b.descripcion, b.estado_bahia,
                             (CASE WHEN b.estado_bahia != 'Disponible' OR EXISTS (
                                 SELECT 1
                                 FROM tarea t
                                 WHERE t.id_bahia = b.id_bahia
                                   AND t.estado = 'activo'
                                   AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                             ) THEN 1 ELSE 0 END) AS en_uso
                      FROM bahia b
                      INNER JOIN departamento d ON b.id_departamento = d.id_departamento
                      WHERE b.estado = 'activo'
                        AND b.id_sucursal = ?
                        AND d.nombre = 'Mecánica'
                        AND d.estado = 'activo'
                      ORDER BY b.id_bahia ASC";
        $data['bahias'] = dbFetchAll($conexion, $sqlBahias, "i", [$idSucursal]);

        $bahiaEspecialidades = [];
        $rowsBahiaEsp = dbFetchAll(
            $conexion,
            "SELECT be.id_bahia, be.id_especialidad, esp.nombre, be.prioridad_uso
             FROM bahia_especialidad be
             INNER JOIN bahia b ON be.id_bahia = b.id_bahia
             INNER JOIN especialidad esp ON be.id_especialidad = esp.id_especialidad
             WHERE be.estado = 'activo'
               AND b.estado = 'activo'
               AND b.id_sucursal = ?
               AND esp.estado = 'activo'
             ORDER BY be.prioridad_uso ASC, esp.nombre ASC",
            "i",
            [$idSucursal]
        );
        foreach ($rowsBahiaEsp as $rbe) {
            $idB = (int)$rbe['id_bahia'];
            $prioUso = (int)$rbe['prioridad_uso'];
            $bahiaEspecialidades[$idB][] = [
                'id_especialidad' => (int)$rbe['id_especialidad'],
                'nombre' => $rbe['nombre'],
                'prioridad_uso' => $prioUso,
                'tipo' => $prioUso === 1 ? 'Dedicada' : 'Compatible',
            ];
        }
        $data['bahia_especialidades'] = (object)$bahiaEspecialidades;

        $ocupacionesBahia = [];
        $ocupacionesBahiaDetalle = [];
        $rowsOcup = dbFetchAll(
            $conexion,
            "SELECT t.id_bahia, t.id_tarea, i.id_vehiculo, v.placa, os.id_orden
             FROM tarea t
             INNER JOIN orden_servicio os ON os.id_orden_servicio = t.id_orden_servicio
             INNER JOIN orden o ON o.id_orden = os.id_orden
             INNER JOIN inspeccion i ON i.id_inspeccion = o.id_inspeccion
             INNER JOIN vehiculo v ON v.sec_vehiculo = i.id_vehiculo
             WHERE t.estado = 'activo'
               AND t.id_bahia IS NOT NULL
               AND o.id_sucursal = ?
               AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
             ORDER BY t.id_tarea ASC",
            "i",
            [$idSucursal]
        );
        foreach ($rowsOcup as $ro) {
            $idB = (int)$ro['id_bahia'];
            $idV = (int)$ro['id_vehiculo'];
            $ocupacionesBahia[$idB] = $idV;
            if (!isset($ocupacionesBahiaDetalle[$idB])) {
                $ocupacionesBahiaDetalle[$idB] = [
                    'id_vehiculo' => $idV,
                    'placa' => $ro['placa'],
                    'id_orden' => (int)$ro['id_orden'],
                    'tareas_ids' => [],
                ];
            }
            $ocupacionesBahiaDetalle[$idB]['tareas_ids'][] = (int)$ro['id_tarea'];
        }
        $data['ocupaciones_bahia'] = (object)$ocupacionesBahia;
        $data['ocupaciones_bahia_detalle'] = (object)$ocupacionesBahiaDetalle;

        $sqlMaq = "SELECT m.id_maquinaria, m.nombre,
                          (CASE WHEN EXISTS (
                              SELECT 1
                              FROM orden_maquinaria om
                              INNER JOIN orden_servicio os ON om.id_orden = os.id_orden AND os.estado = 'activo'
                              INNER JOIN tarea t ON os.id_orden_servicio = t.id_orden_servicio AND t.estado = 'activo'
                              WHERE om.id_maquinaria = m.id_maquinaria
                                AND om.estado = 'activo'
                                AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                          ) THEN 1 ELSE 0 END) AS en_uso
                   FROM maquinaria m
                   WHERE m.estado = 'activo' AND m.id_sucursal = ?";
        $data['maquinaria'] = dbFetchAll($conexion, $sqlMaq, "i", [$idSucursal]);

        $sqlMec = "SELECT e.id_empleado,
                          CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_completo,
                          pu.nombre AS puesto
                   FROM empleado e
                   INNER JOIN persona p ON e.id_persona = p.id_persona
                   INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto
                       AND pu.estado = 'activo'
                       AND pu.nombre IN ('Mecanico', 'Tec. Mecanica')
                   INNER JOIN departamento d ON pu.id_departamento = d.id_departamento
                       AND d.nombre = 'Mecánica'
                       AND d.estado = 'activo'
                   INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
                   WHERE e.estado = 'activo'
                      AND es.id_sucursal = ?
                      AND es.estado = 'activo'
                      AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
                   GROUP BY e.id_empleado, p.nombre, p.apellido_p, pu.nombre
                   ORDER BY p.nombre ASC";
        $mecanicosRows = dbFetchAll($conexion, $sqlMec, "i", [$idSucursal]);

        $mapaEspMec = [];
        $rowsEspMec = dbFetchAll(
            $conexion,
            "SELECT ee.id_empleado, ee.id_especialidad, esp.nombre
             FROM empleado_especialidad ee
             INNER JOIN especialidad esp ON ee.id_especialidad = esp.id_especialidad
             WHERE ee.estado = 'activo' AND esp.estado = 'activo'
             ORDER BY esp.nombre ASC"
        );
        foreach ($rowsEspMec as $re) {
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
        $rowsServEsp = dbFetchAll(
            $conexion,
            "SELECT se.id_tipo_servicio, se.id_especialidad, esp.nombre, se.es_obligatoria, se.cantidad_mecanicos, se.es_indivisible
             FROM servicio_especialidad se
             INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
             WHERE esp.estado = 'activo'
             ORDER BY se.es_obligatoria DESC, esp.nombre ASC"
        );
        foreach ($rowsServEsp as $rse) {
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

        $data['precios'] = dbFetchAll($conexion, "SELECT id_precio, monto FROM precio WHERE estado = 'activo' ORDER BY monto ASC");
        $data['repuestos'] = dbFetchAll($conexion, "SELECT id_articulo, nombre, IFNULL(num_serie, '') AS num_serie FROM repuesto_articulo WHERE estado = 'activo' ORDER BY nombre ASC");

        echo json_encode(['success' => true, 'data' => $data]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
}

function cargar_servicios_orden(mysqli $conexion): void
{
    $id = (int)($_GET['id_orden'] ?? 0);
    $idTareaEdit = (int)($_GET['id_tarea'] ?? 0);

    $rowCC = dbFetchOne(
        $conexion,
        "SELECT COUNT(*) AS cc_count
         FROM orden_estado oe
         INNER JOIN estado e ON oe.id_estado = e.id_estado
         WHERE oe.id_orden = ? AND e.nombre = 'Control Calidad'",
        "i",
        [$id]
    );
    $pasoPorCC = (int)($rowCC['cc_count'] ?? 0) > 0;

    $resEst = dbFetchOne(
        $conexion,
        "SELECT e.nombre
         FROM orden_estado oe
         INNER JOIN estado e ON oe.id_estado = e.id_estado
         WHERE oe.id_orden = ?
         ORDER BY oe.sec_orden_estado DESC
         LIMIT 1",
        "i",
        [$id]
    );
    $estadoOrden = $resEst['nombre'] ?? '';

    $esDevuelta = ($pasoPorCC && in_array($estadoOrden, ['Reparación', 'Diagnóstico', 'En Proceso'], true));

    if ($esDevuelta) {
        $sql = "SELECT os.id_orden_servicio, os.id_tipo_servicio, ts.nombre AS nombre_servicio, ts.precio, ts.tiempo_estimado,
                       GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(ts.tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados
                FROM orden_servicio os
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                WHERE os.id_orden = ? AND os.estado = 'activo'";
        $rows = dbFetchAll($conexion, $sql, "i", [$id]);
    } else {
        $sql = "SELECT os.id_orden_servicio, os.id_tipo_servicio, ts.nombre AS nombre_servicio, ts.precio, ts.tiempo_estimado,
                       GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(ts.tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados
                FROM orden_servicio os
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                WHERE os.id_orden = ?
                  AND os.estado = 'activo'
                  AND NOT EXISTS (
                      SELECT 1
                      FROM tarea t
                      WHERE t.id_orden_servicio = os.id_orden_servicio
                        AND t.estado != 'eliminado'
                        AND t.estado_tarea NOT IN ('En Cola', 'Cancelado')
                        AND t.id_tarea != ?
                  )";
        $rows = dbFetchAll($conexion, $sql, "ii", [$id, $idTareaEdit]);
    }

    echo json_encode(['success' => true, 'data' => $rows]);
}

function obtener_asignacion(mysqli $conexion): void
{
    $id = (int)($_GET['id'] ?? 0);
    $sql = "SELECT t.id_tarea,
                   os.id_orden,
                   os.id_tipo_servicio,
                   i.id_vehiculo,
                   t.motivo_anulacion,
                   t.estado_tarea,
                   DATE(t.fecha_asignacion) AS fecha_asignacion,
                   DATE_FORMAT(t.fecha_asignacion, '%H:%i') AS hora_prog,
                   t.id_bahia,
                   tal.id_precio
            FROM tarea t
            INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
            INNER JOIN orden o ON os.id_orden = o.id_orden
            LEFT JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
            LEFT JOIN taller tal ON tal.id_orden = os.id_orden AND tal.estado = 'activo'
            WHERE t.id_tarea = ?
            LIMIT 1";
    $data = dbFetchOne($conexion, $sql, "i", [$id]);

    if ($data) {
        $idOrd = (int)$data['id_orden'];
        $rowsMaq = dbFetchAll(
            $conexion,
            "SELECT id_maquinaria FROM orden_maquinaria WHERE id_orden = ? AND id_maquinaria IS NOT NULL",
            "i",
            [$idOrd]
        );
        $data['maquinarias'] = array_column($rowsMaq, 'id_maquinaria');

        $rowsMec = dbFetchAll(
            $conexion,
            "SELECT id_empleado
             FROM tarea_mecanico
             WHERE id_tarea = ? AND estado = 'activo'
             ORDER BY FIELD(rol_en_tarea, 'Principal', 'Auxiliar')",
            "i",
            [$id]
        );
        $data['mecanicos'] = array_column($rowsMec, 'id_empleado');

        echo json_encode(['success' => true, 'data' => $data]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No se encontró la tarea.']);
    }
}

function guardar_asignacion(mysqli $conexion, int $usuario, int $idSucursal): void
{
    $idTarea = !empty($_POST['id_tarea']) ? (int)$_POST['id_tarea'] : 0;
    $idOrden = (int)($_POST['id_orden'] ?? 0);
    $idTipoServ = (int)($_POST['id_tipo_servicio'] ?? 0);
    $idBahia = (int)($_POST['id_bahia'] ?? 0);
    $idPrecio = (int)($_POST['id_precio'] ?? 0);
    $fechaProg = $_POST['fecha_asignacion'] ?? date('Y-m-d');
    $horaProg = $_POST['hora_prog'] ?? date('H:i:s');
    if (strlen($horaProg) === 5) {
        $horaProg .= ':00';
    }

    $mecanicos = json_decode(stripslashes($_POST['mecanicos'] ?? '[]'), true);
    $maquinarias = json_decode(stripslashes($_POST['maquinarias'] ?? '[]'), true);

    if ($idOrden <= 0 || $idTipoServ <= 0 || $idBahia <= 0 || $idPrecio <= 0 || empty($mecanicos)) {
        echo json_encode(['success' => false, 'message' => 'Faltan campos obligatorios.']);
        return;
    }

    $ordenRow = dbFetchOne(
        $conexion,
        "SELECT o.id_orden, o.id_sucursal, o.estado, i.id_vehiculo,
                IFNULL(NULLIF(TRIM(v.placa), ''), CONCAT('#', v.sec_vehiculo)) AS placa
         FROM orden o
         INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
         INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
         WHERE o.id_orden = ? AND o.estado = 'activo'
         LIMIT 1",
        "i",
        [$idOrden]
    );
    if (!$ordenRow || (int)$ordenRow['id_sucursal'] !== $idSucursal) {
        echo json_encode(['success' => false, 'message' => 'La orden seleccionada no está activa en esta sucursal.']);
        return;
    }
    $idVehiculoOrden = (int)$ordenRow['id_vehiculo'];
    $placaOrden = $ordenRow['placa'];

    $bahiaOk = dbFetchOne(
        $conexion,
        "SELECT b.id_bahia, b.descripcion, b.estado_bahia
         FROM bahia b
         INNER JOIN departamento d ON b.id_departamento = d.id_departamento
         WHERE b.id_bahia = ?
           AND b.id_sucursal = ?
           AND d.nombre = 'Mecánica'
           AND d.estado = 'activo'
           AND b.estado = 'activo'
         LIMIT 1",
        "ii",
        [$idBahia, $idSucursal]
    );
    if (!$bahiaOk) {
        echo json_encode(['success' => false, 'message' => 'La bahía seleccionada no pertenece al departamento de Mecánica de esta sucursal.']);
        return;
    }
    if ($bahiaOk['estado_bahia'] === 'Mantenimiento') {
        echo json_encode(['success' => false, 'message' => 'La bahía seleccionada se encuentra en Mantenimiento.']);
        return;
    }

    $tieneEspServ = dbFetchOne(
        $conexion,
        "SELECT 1 FROM servicio_especialidad WHERE id_tipo_servicio = ? LIMIT 1",
        "i",
        [$idTipoServ]
    );
    if ($tieneEspServ) {
        $bahiaCompatible = dbFetchOne(
            $conexion,
            "SELECT be.prioridad_uso
             FROM bahia_especialidad be
             INNER JOIN servicio_especialidad se ON se.id_especialidad = be.id_especialidad
             WHERE be.id_bahia = ?
               AND be.estado = 'activo'
               AND se.id_tipo_servicio = ?
             LIMIT 1",
            "ii",
            [$idBahia, $idTipoServ]
        );
        if (!$bahiaCompatible) {
            echo json_encode([
                'success' => false,
                'message' => "La bahía seleccionada ({$bahiaOk['descripcion']}) no es compatible con la especialidad requerida por este servicio.",
            ]);
            return;
        }
    }

    $rowOS = dbFetchOne(
        $conexion,
        "SELECT id_orden_servicio
         FROM orden_servicio
         WHERE id_orden = ? AND id_tipo_servicio = ? AND estado = 'activo'
         LIMIT 1",
        "ii",
        [$idOrden, $idTipoServ]
    );
    if (!$rowOS) {
        echo json_encode(['success' => false, 'message' => 'El servicio seleccionado no pertenece a la orden activa.']);
        return;
    }
    $idOrdenServicio = (int)$rowOS['id_orden_servicio'];

    if ($idTarea === 0) {
        $rCola = dbFetchOne(
            $conexion,
            "SELECT id_tarea
             FROM tarea
             WHERE id_orden_servicio = ?
               AND estado = 'activo'
               AND estado_tarea = 'En Cola'
             LIMIT 1",
            "i",
            [$idOrdenServicio]
        );
        if ($rCola) {
            $idTarea = (int)$rCola['id_tarea'];
        }
    }

    $dup = dbFetchOne(
        $conexion,
        "SELECT estado_tarea
         FROM tarea
         WHERE id_orden_servicio = ?
           AND estado != 'eliminado'
           AND estado_tarea NOT IN ('En Cola', 'Cancelado')
           AND id_tarea != ?
         LIMIT 1",
        "ii",
        [$idOrdenServicio, $idTarea]
    );
    if ($dup) {
        $rowCC = dbFetchOne(
            $conexion,
            "SELECT COUNT(*) AS cc_count FROM orden_estado oe INNER JOIN estado e ON oe.id_estado = e.id_estado WHERE oe.id_orden = ? AND e.nombre = 'Control Calidad'",
            "i",
            [$idOrden]
        );
        $pasoPorCC = (int)($rowCC['cc_count'] ?? 0) > 0;

        $rowEO = dbFetchOne(
            $conexion,
            "SELECT e.nombre FROM orden_estado oe INNER JOIN estado e ON oe.id_estado = e.id_estado WHERE oe.id_orden = ? ORDER BY oe.sec_orden_estado DESC LIMIT 1",
            "i",
            [$idOrden]
        );
        $estadoActual = $rowEO['nombre'] ?? '';

        if (!($pasoPorCC && in_array($estadoActual, ['Reparación', 'Diagnóstico', 'En Proceso'], true))) {
            echo json_encode(['success' => false, 'message' => 'Este servicio ya fue asignado o realizado. Solo se puede reasignar si fue devuelto desde Control de Calidad.']);
            return;
        }
    }

    $bahiaOcOtroVeh = dbFetchOne(
        $conexion,
        "SELECT os2.id_orden, IFNULL(NULLIF(TRIM(v2.placa), ''), CONCAT('#', v2.sec_vehiculo)) AS placa
         FROM tarea t2
         INNER JOIN orden_servicio os2 ON t2.id_orden_servicio = os2.id_orden_servicio
         INNER JOIN orden o2 ON os2.id_orden = o2.id_orden
         LEFT JOIN inspeccion i2 ON o2.id_inspeccion = i2.id_inspeccion
         LEFT JOIN vehiculo v2 ON i2.id_vehiculo = v2.sec_vehiculo
         WHERE t2.id_bahia = ?
           AND t2.id_tarea != ?
           AND t2.estado = 'activo'
           AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
           AND (i2.id_vehiculo IS NULL OR i2.id_vehiculo != ?)
         LIMIT 1",
        "iii",
        [$idBahia, $idTarea, $idVehiculoOrden]
    );
    if ($bahiaOcOtroVeh) {
        echo json_encode([
            'success' => false,
            'message' => "La bahía seleccionada ({$bahiaOk['descripcion']}) ya está ocupada por otro vehículo [{$bahiaOcOtroVeh['placa']}] (ORD-{$bahiaOcOtroVeh['id_orden']}).",
        ]);
        return;
    }

    $mismoVehEnOtraBahia = dbFetchOne(
        $conexion,
        "SELECT b2.descripcion
         FROM tarea t2
         INNER JOIN orden_servicio os2 ON t2.id_orden_servicio = os2.id_orden_servicio
         INNER JOIN orden o2 ON os2.id_orden = o2.id_orden
         INNER JOIN inspeccion i2 ON o2.id_inspeccion = i2.id_inspeccion
         INNER JOIN bahia b2 ON t2.id_bahia = b2.id_bahia
         WHERE t2.estado = 'activo'
           AND t2.id_tarea != ?
           AND i2.id_vehiculo = ?
           AND t2.id_bahia IS NOT NULL
           AND t2.id_bahia != ?
           AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
         LIMIT 1",
        "iii",
        [$idTarea, $idVehiculoOrden, $idBahia]
    );
    if ($mismoVehEnOtraBahia) {
        echo json_encode([
            'success' => false,
            'message' => "El vehículo [{$placaOrden}] ya ocupa otra bahía activa ({$mismoVehEnOtraBahia['descripcion']}); debe liberarla antes de asignarle una bahía diferente.",
        ]);
        return;
    }

    $motor = new MotorAsignacionService($conexion);
    $config = $motor->obtenerConfiguracionTaller($idSucursal);
    $topeMinPausaProl = (int)$config['tope_min_pausa_prol'];

    $rowMin = dbFetchOne(
        $conexion,
        "SELECT GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(tiempo_estimado, '00:30:00')) / 60)) AS min_est FROM tipo_servicio WHERE id_tipo_servicio = ? LIMIT 1",
        "i",
        [$idTipoServ]
    );
    $minEstimados = (int)($rowMin['min_est'] ?? 30);

    $esTemporalPausa = 0;
    foreach ($mecanicos as $idEmpRaw) {
        $idEmp = (int)$idEmpRaw;

        $mecOk = dbFetchOne(
            $conexion,
            "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_mec
             FROM empleado e
             INNER JOIN persona p ON e.id_persona = p.id_persona
             INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto
                 AND pu.estado = 'activo'
                 AND pu.nombre IN ('Mecanico', 'Tec. Mecanica')
             INNER JOIN departamento d ON pu.id_departamento = d.id_departamento
                 AND d.nombre = 'Mecánica'
                 AND d.estado = 'activo'
             INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
             WHERE e.id_empleado = ?
               AND e.estado = 'activo'
               AND es.id_sucursal = ?
               AND es.estado = 'activo'
               AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
             LIMIT 1",
            "ii",
            [$idEmp, $idSucursal]
        );
        if (!$mecOk) {
            echo json_encode([
                'success' => false,
                'message' => "Operación denegada: El empleado #$idEmp no es un mecánico de piso activo ('Mecanico' o 'Tec. Mecanica') en esta sucursal.",
            ]);
            return;
        }

        $rowPerm = dbFetchOne(
            $conexion,
            "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_mec
             FROM permiso_empleado pe
             INNER JOIN empleado e ON pe.id_empleado = e.id_empleado
             INNER JOIN persona p ON e.id_persona = p.id_persona
             WHERE pe.id_empleado = ?
               AND pe.estado = 'activo'
               AND (pe.fecha_inicio IS NULL OR pe.fecha_inicio <= CURDATE())
               AND (pe.fecha_fin IS NULL OR pe.fecha_fin >= CURDATE())
             LIMIT 1",
            "i",
            [$idEmp]
        );
        if ($rowPerm) {
            echo json_encode([
                'success' => false,
                'message' => "Operación denegada: {$rowPerm['nombre_mec']} posee un permiso activo en la fecha actual.",
            ]);
            return;
        }

        $rowDisp = dbFetchOne(
            $conexion,
            "SELECT t.estado_tarea, ts.nombre AS servicio, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_mec
             FROM tarea_mecanico tm
             INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
             INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
             INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
             INNER JOIN empleado e ON tm.id_empleado = e.id_empleado
             INNER JOIN persona p ON e.id_persona = p.id_persona
             WHERE tm.id_empleado = ?
               AND tm.estado = 'activo'
               AND t.estado = 'activo'
               AND t.id_tarea != ?
               AND (
                   t.estado_tarea IN ('En Curso', 'Pendiente', 'Pausado_Corta', 'Listo_Reanudar')
                   OR EXISTS (
                       SELECT 1 FROM registro_tiempos rt
                       WHERE rt.id_tarea = t.id_tarea AND rt.estado = 'activo' AND rt.hora_fin IS NULL
                   )
               )
             LIMIT 1",
            "ii",
            [$idEmp, $idTarea]
        );
        if ($rowDisp) {
            echo json_encode([
                'success' => false,
                'message' => "Operación denegada: {$rowDisp['nombre_mec']} tiene un trabajo en estado '{$rowDisp['estado_tarea']}' ({$rowDisp['servicio']}).",
            ]);
            return;
        }

        $rowPP = dbFetchOne(
            $conexion,
            "SELECT 1
             FROM tarea_mecanico tm
             INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
             WHERE tm.id_empleado = ?
               AND tm.estado = 'activo'
               AND t.estado = 'activo'
               AND t.id_tarea != ?
               AND t.estado_tarea = 'Pausado_Prolongada'
             LIMIT 1",
            "ii",
            [$idEmp, $idTarea]
        );
        if ($rowPP) {
            if ($minEstimados > $topeMinPausaProl) {
                echo json_encode([
                    'success' => false,
                    'message' => "El mecánico seleccionado está en Pausa Prolongada y solo puede tomar servicios de hasta {$topeMinPausaProl} min (este servicio dura {$minEstimados} min).",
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
        $rowNiv = dbFetchOne($conexion, "SELECT id_nivel FROM usuario WHERE id_usuario = ? LIMIT 1", "i", [$usuario]);
        if ($rowNiv) {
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
        $bahiaLock = dbFetchOne(
            $conexion,
            "SELECT id_bahia, descripcion, estado_bahia
             FROM bahia
             WHERE id_bahia = ? AND id_sucursal = ? AND estado = 'activo' AND estado_bahia != 'Mantenimiento'
             LIMIT 1
             FOR UPDATE",
            "ii",
            [$idBahia, $idSucursal]
        );
        if (!$bahiaLock) {
            throw new Exception("La bahía seleccionada dejó de estar disponible.");
        }

        if ($tieneEspServ) {
            $compLock = dbFetchOne(
                $conexion,
                "SELECT 1
                 FROM bahia_especialidad be
                 INNER JOIN servicio_especialidad se ON se.id_especialidad = be.id_especialidad
                 WHERE be.id_bahia = ? AND be.estado = 'activo' AND se.id_tipo_servicio = ?
                 LIMIT 1",
                "ii",
                [$idBahia, $idTipoServ]
            );
            if (!$compLock) {
                throw new Exception("La bahía seleccionada ({$bahiaLock['descripcion']}) no es compatible con la especialidad del servicio.");
            }
        }

        $otroVehLock = dbFetchOne(
            $conexion,
            "SELECT os2.id_orden
             FROM tarea t2
             INNER JOIN orden_servicio os2 ON t2.id_orden_servicio = os2.id_orden_servicio
             INNER JOIN orden o2 ON os2.id_orden = o2.id_orden
             LEFT JOIN inspeccion i2 ON o2.id_inspeccion = i2.id_inspeccion
             WHERE t2.id_bahia = ?
               AND t2.id_tarea != ?
               AND t2.estado = 'activo'
               AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
               AND (i2.id_vehiculo IS NULL OR i2.id_vehiculo != ?)
             LIMIT 1
             FOR UPDATE",
            "iii",
            [$idBahia, $idTarea, $idVehiculoOrden]
        );
        if ($otroVehLock) {
            throw new Exception("La bahía seleccionada ya está ocupada por otro vehículo activo.");
        }

        $otraBahiaVehLock = dbFetchOne(
            $conexion,
            "SELECT b2.descripcion
             FROM tarea t2
             INNER JOIN orden_servicio os2 ON t2.id_orden_servicio = os2.id_orden_servicio
             INNER JOIN orden o2 ON os2.id_orden = o2.id_orden
             INNER JOIN inspeccion i2 ON o2.id_inspeccion = i2.id_inspeccion
             INNER JOIN bahia b2 ON t2.id_bahia = b2.id_bahia
             WHERE t2.estado = 'activo'
               AND t2.id_tarea != ?
               AND i2.id_vehiculo = ?
               AND t2.id_bahia IS NOT NULL
               AND t2.id_bahia != ?
               AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
             LIMIT 1
             FOR UPDATE",
            "iii",
            [$idTarea, $idVehiculoOrden, $idBahia]
        );
        if ($otraBahiaVehLock) {
            throw new Exception("El vehículo [{$placaOrden}] ya ocupa otra bahía activa ({$otraBahiaVehLock['descripcion']}); debe liberarla primero.");
        }

        $rowMonto = dbFetchOne($conexion, "SELECT monto FROM precio WHERE id_precio = ? LIMIT 1", "i", [$idPrecio]);
        $montoReal = (float)($rowMonto['monto'] ?? 0);

        dbExec($conexion, "UPDATE orden_servicio SET precio_estimado = ? WHERE id_orden_servicio = ?", "di", [$montoReal, $idOrdenServicio]);

        $fp = $fechaProg . ' ' . $horaProg;
        $esInsert = ($idTarea === 0);
        $motivoPrevio = null;

        if ($esInsert) {
            $sqlIns = "INSERT INTO tarea
                       (id_orden_servicio, id_bahia, id_regla, estado_tarea, modo_asignacion,
                        motivo_anulacion, puntaje_calculado, prioridad, es_temporal_pausa,
                        fecha_asignacion, fecha_limite_confirmacion, tiempo_estimado_min,
                        tiempo_real_min, estado, usuario_creacion)
                       VALUES (?, ?, NULL, 'Pendiente', 'Manual', ?, NULL, 'Normal', ?, ?, NULL, ?, 0, 'activo', ?)";
            $idTareaFinal = dbExec(
                $conexion,
                $sqlIns,
                "iisisii",
                [$idOrdenServicio, $idBahia, $motivoAnulacionFinal, $esTemporalPausa, $fp, $minEstimados, $usuario]
            );
            $msg = 'Asignación manual creada exitosamente.';
        } else {
            $idTareaFinal = $idTarea;
            $rowPrev = dbFetchOne(
                $conexion,
                "SELECT motivo_anulacion, id_bahia FROM tarea WHERE id_tarea = ? LIMIT 1 FOR UPDATE",
                "i",
                [$idTareaFinal]
            );
            $motivoPrevio = $rowPrev['motivo_anulacion'] ?? null;
            $bahiaPrevia = !empty($rowPrev['id_bahia']) ? (int)$rowPrev['id_bahia'] : 0;

            $sqlUpd = "UPDATE tarea
                       SET id_orden_servicio = ?,
                           id_bahia = ?,
                           id_regla = NULL,
                           estado_tarea = 'Pendiente',
                           modo_asignacion = 'Manual',
                           motivo_anulacion = ?,
                           puntaje_calculado = NULL,
                           es_temporal_pausa = ?,
                           fecha_asignacion = ?,
                           fecha_limite_confirmacion = NULL,
                           tiempo_estimado_min = ?
                       WHERE id_tarea = ?";
            dbExec(
                $conexion,
                $sqlUpd,
                "iisisii",
                [$idOrdenServicio, $idBahia, $motivoAnulacionFinal, $esTemporalPausa, $fp, $minEstimados, $idTareaFinal]
            );

            dbExec($conexion, "DELETE FROM tarea_mecanico WHERE id_tarea = ? AND estado_participacion = 'Asignado'", "i", [$idTareaFinal]);
            dbExec($conexion, "UPDATE tarea_mecanico SET estado = 'inactivo' WHERE id_tarea = ? AND estado = 'activo'", "i", [$idTareaFinal]);
            dbExec(
                $conexion,
                "UPDATE cola_trabajo SET estado_cola = 'Despachada', fecha_despacho = NOW() WHERE id_tarea = ? AND estado_cola = 'Esperando'",
                "i",
                [$idTareaFinal]
            );

            if ($bahiaPrevia > 0 && $bahiaPrevia !== $idBahia) {
                $motor->liberarBahiaSiSinTareasActivas($bahiaPrevia);
            }

            $msg = 'Asignación manual actualizada correctamente.';
        }

        $rowT = dbFetchOne($conexion, "SELECT id_taller FROM taller WHERE id_orden = ? AND estado = 'activo' LIMIT 1", "i", [$idOrden]);
        if ($rowT) {
            dbExec($conexion, "UPDATE taller SET id_bahia = ?, id_precio = ? WHERE id_taller = ?", "iii", [$idBahia, $idPrecio, (int)$rowT['id_taller']]);
        } else {
            dbExec($conexion, "INSERT INTO taller (id_orden, id_bahia, id_precio, estado, usuario_creacion) VALUES (?, ?, ?, 'activo', ?)", "iiii", [$idOrden, $idBahia, $idPrecio, $usuario]);
        }

        dbExec($conexion, "UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?", "i", [$idBahia]);
        dbExec($conexion, "DELETE FROM orden_maquinaria WHERE id_orden = ?", "i", [$idOrden]);

        if (!empty($maquinarias)) {
            $stmtMaq = $conexion->prepare("INSERT INTO orden_maquinaria (id_orden, id_maquinaria, tiempo_estimado, estado) VALUES (?, ?, '01:00:00', 'activo')");
            try {
                foreach ($maquinarias as $m) {
                    $idM = (int)$m;
                    if ($idM > 0) {
                        $stmtMaq->bind_param("ii", $idOrden, $idM);
                        $stmtMaq->execute();
                    }
                }
            } finally {
                $stmtMaq->close();
            }
        }

        $stmtInsMec = $conexion->prepare(
            "INSERT INTO tarea_mecanico
             (id_tarea, id_empleado, rol_en_tarea, estado_participacion, fecha_asignacion, fecha_respuesta, estado)
             VALUES (?, ?, ?, 'Asignado', NOW(), NULL, 'activo')
             ON DUPLICATE KEY UPDATE
                 rol_en_tarea = VALUES(rol_en_tarea),
                 estado_participacion = 'Asignado',
                 fecha_asignacion = NOW(),
                 fecha_respuesta = NULL,
                 estado = 'activo'"
        );
        try {
            $idxMec = 0;
            foreach ($mecanicos as $idEmpRaw) {
                $idEmp = (int)$idEmpRaw;
                if ($idEmp > 0) {
                    $rol = ($idxMec === 0) ? 'Principal' : 'Auxiliar';
                    $stmtInsMec->bind_param("iis", $idTareaFinal, $idEmp, $rol);
                    $stmtInsMec->execute();
                    $idxMec++;
                }
            }
        } finally {
            $stmtInsMec->close();
        }

        if ($motivoAnulacionFinal !== null) {
            registrarAuditoria(
                $conexion,
                'tarea',
                $idTareaFinal,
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
    $idTarea = !empty($_REQUEST['id_tarea']) ? (int)$_REQUEST['id_tarea'] : null;

    if ($idOrden <= 0 || $idTipoServicio <= 0) {
        echo json_encode(['success' => false, 'message' => 'Debe indicar la orden y el servicio a evaluar.']);
        return;
    }

    try {
        $motor = new MotorAsignacionService($conexion);
        $evaluacion = $motor->evaluarCandidatos($idOrden, $idTipoServicio, $idTarea);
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
                    ? 'Se despacharon y asignaron automáticamente ' . count($asignados) . ' tarea(s) de la cola.'
                    : 'No hay técnicos o bahías disponibles para despachar tareas en cola en este momento.',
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
            $msg = "Tarea registrada 'En Cola' ({$res['motivo_espera']}): {$res['motivo']}";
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
    $idTarea = (int)($_POST['id_tarea'] ?? 0);
    if ($idTarea <= 0) {
        echo json_encode(['success' => false, 'message' => 'Tarea inválida.']);
        return;
    }

    try {
        $resA = dbFetchOne(
            $conexion,
            "SELECT n.nombre FROM usuario u INNER JOIN nivel n ON u.id_nivel = n.id_nivel WHERE u.id_usuario = ? LIMIT 1",
            "i",
            [$idUsuarioSesion]
        );
        $esAdmin = ($resA && stripos($resA['nombre'], 'Admin') !== false);

        $motor = new MotorAsignacionService($conexion);
        $res = $motor->iniciarTarea($idTarea, $idUsuarioSesion, $esAdmin, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => 'Tarea confirmada y cronómetro iniciado.',
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function rechazar_asignacion(mysqli $conexion, int $idUsuario): void
{
    $idTarea = (int)($_POST['id_tarea'] ?? 0);
    $idEmpleado = !empty($_POST['id_empleado']) ? (int)$_POST['id_empleado'] : null;

    if ($idTarea <= 0) {
        echo json_encode(['success' => false, 'message' => 'Tarea inválida.']);
        return;
    }

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->rechazarAsignacion($idTarea, $idEmpleado, $idUsuario, true, false);

        if ($res['reasignado']) {
            $nuevos = implode(', ', array_column($res['resultado']['tecnicos'], 'nombre_completo'));
            $msg = "Tarea rechazada y reasignada automáticamente a: {$nuevos}.";
        } else {
            $msg = "Tarea rechazada. Sin otro técnico elegible libre; el servicio pasó a 'En Cola'.";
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
                ? "Se procesaron {$res['vencidas']} tarea(s) vencida(s): {$res['reasignadas']} reasignada(s), {$res['en_cola']} enviada(s) a cola."
                : 'No existen tareas con tiempo de confirmación vencido.',
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function pausar_tiempo(mysqli $conexion, int $idUsuario): void
{
    $idTarea = (int)($_POST['id_tarea'] ?? 0);
    $tipoPausa = $_POST['tipo_pausa'] ?? '';
    $motivoPausa = $_POST['motivo_pausa'] ?? '';
    $idArticuloEspera = !empty($_POST['id_articulo_espera']) ? (int)$_POST['id_articulo_espera'] : null;

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->pausarAsignacion($idTarea, $tipoPausa, $motivoPausa, $idArticuloEspera, $idUsuario, true);

        $msg = $tipoPausa === 'Corta'
            ? 'Trabajo en Pausa Corta. Técnico y bahía permanecen reservados.'
            : 'Trabajo en Pausa Prolongada. Bahía reservada y técnico habilitado temporalmente para trabajos cortos.';
        if (!empty($res['cola_despachada'])) {
            $msg .= " Se despacharon {$res['cola_despachada']} tarea(s) corta(s) desde la cola.";
        }

        echo json_encode(['success' => true, 'data' => $res, 'message' => $msg]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function marcar_listo_reanudar(mysqli $conexion): void
{
    $idTarea = (int)($_POST['id_tarea'] ?? 0);

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->marcarListoReanudar($idTarea, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => "Tarea marcada como 'Listo_Reanudar' con prioridad Urgente.",
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function reanudar_tiempo(mysqli $conexion, int $idUsuario): void
{
    $idTarea = (int)($_POST['id_tarea'] ?? 0);

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->reanudarAsignacion($idTarea, $idUsuario, true);
        echo json_encode([
            'success' => true,
            'data' => $res,
            'message' => 'Trabajo reanudado correctamente. Se recalculó la fecha estimada de finalización en horario laborable.',
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function finalizar_tiempo(mysqli $conexion, int $idSucursal, int $usuario): void
{
    $idTarea = (int)($_POST['id_tarea_tiempo'] ?? 0);
    $notas = $_POST['notas_hallazgos'] ?? '';
    $forzarCalidad = ($_POST['forzar_calidad'] ?? '0') === '1';

    if ($idTarea <= 0) {
        echo json_encode(['success' => false, 'message' => 'Tarea inválida.']);
        return;
    }

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->finalizarTarea($idTarea, $notas, $idSucursal, $usuario, $forzarCalidad, true);

        $msg = 'Servicio finalizado correctamente.';
        if (!empty($res['reanudaciones_urgentes'])) {
            $ordenesUrg = implode(', ', array_unique(array_map(fn(array $r): string => 'ORD-' . $r['id_orden'], $res['reanudaciones_urgentes'])));
            $msg .= " Atención Prioridad 1: {$ordenesUrg} está(n) en Listo_Reanudar esperando reanudación.";
        }
        if (!empty($res['cola_asignada'])) {
            $msg .= ' Se asignaron automáticamente ' . count($res['cola_asignada']) . ' tarea(s) en cola.';
        }

        echo json_encode([
            'success' => true,
            'message' => $msg,
            'tiempo_real_min' => $res['tiempo_real_min'],
            'reanudaciones_urgentes' => $res['reanudaciones_urgentes'],
            'cola_asignada' => $res['cola_asignada'],
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function eliminar_asignacion(mysqli $conexion, int $idSucursal, int $idUsuario): void
{
    $idTarea = (int)($_POST['id_tarea'] ?? 0);
    if ($idTarea <= 0) {
        echo json_encode(['success' => false, 'message' => 'Tarea inválida.']);
        return;
    }

    try {
        $motor = new MotorAsignacionService($conexion);
        $res = $motor->cancelarTarea($idTarea, $idUsuario, $idSucursal, true);
        $msg = 'Tarea cancelada correctamente.';
        if (!empty($res['cola_asignada'])) {
            $msg .= ' Se despacharon automáticamente ' . count($res['cola_asignada']) . ' tarea(s) en cola.';
        }
        echo json_encode([
            'success' => true,
            'message' => $msg,
            'data' => $res,
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}
