<?php
include("../../controller/conexion.php");
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'cargar_vehiculos':
        cargar_vehiculos($conexion);
        break;
    case 'buscar_historial':
        buscar_historial($conexion);
        break;
}

function cargar_vehiculos($conexion) {
    $sql = "SELECT v.sec_vehiculo, v.placa, v.vin_chasis, m.nombre AS marca, v.modelo,
                   CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS cliente
            FROM vehiculo v
            INNER JOIN marca m ON v.id_marca = m.id_marca
            INNER JOIN cliente c ON v.id_cliente = c.id_cliente
            INNER JOIN persona p ON c.id_persona = p.id_persona
            WHERE v.estado = 'activo'";
    $res = $conexion->query($sql);
    echo json_encode(['success' => true, 'data' => $res ? $res->fetch_all(MYSQLI_ASSOC) : []]);
}

function buscar_historial($conexion) {
    $id = (int)($_GET['id_vehiculo'] ?? 0);

    $sqlV = "SELECT v.*, m.nombre AS marca, col.nombre AS color,
                    CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS propietario, p.cedula,
                    (SELECT t.numero FROM telefono t INNER JOIN cliente_telefono ct ON t.id_telefono = ct.id_telefono WHERE ct.id_cliente = c.id_cliente LIMIT 1) AS telefono
             FROM vehiculo v
             INNER JOIN marca m ON v.id_marca = m.id_marca
             INNER JOIN color col ON v.id_color = col.id_color
             INNER JOIN cliente c ON v.id_cliente = c.id_cliente
             INNER JOIN persona p ON c.id_persona = p.id_persona
             WHERE v.sec_vehiculo = ?";
    $stmtV = $conexion->prepare($sqlV);
    $stmtV->bind_param("i", $id);
    $stmtV->execute();
    $vehiculo = $stmtV->get_result()->fetch_assoc();

    $sqlH = "SELECT o.id_orden, o.fecha_creacion, o.descripcion AS falla_reportada,
                    o.monto_total,
                    GROUP_CONCAT(DISTINCT rt.notas_hallazgos SEPARATOR '; ') AS diagnostico_tecnico,
                    ts.nombre AS servicio_realizado,
                    GROUP_CONCAT(DISTINCT CONCAT(per.nombre, ' ', IFNULL(per.apellido_p, '')) SEPARATOR ', ') AS mecanicos
             FROM orden o
             INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
             INNER JOIN orden_servicio os ON o.id_orden = os.id_orden
             INNER JOIN tarea t ON os.id_orden_servicio = t.id_orden_servicio
             INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
             LEFT JOIN registro_tiempos rt ON t.id_tarea = rt.id_tarea AND rt.estado = 'activo'
             LEFT JOIN tarea_mecanico tm ON t.id_tarea = tm.id_tarea AND tm.estado = 'activo'
             LEFT JOIN empleado emp ON tm.id_empleado = emp.id_empleado
             LEFT JOIN persona per ON emp.id_persona = per.id_persona
             WHERE i.id_vehiculo = ?
               AND t.estado_tarea = 'Completado'
               AND t.estado != 'eliminado'
             GROUP BY t.id_tarea, o.id_orden, o.fecha_creacion, o.descripcion, o.monto_total, ts.nombre
             ORDER BY o.fecha_creacion DESC";
    $stmtH = $conexion->prepare($sqlH);
    $stmtH->bind_param("i", $id);
    $stmtH->execute();
    $historial = $stmtH->get_result()->fetch_all(MYSQLI_ASSOC);

    echo json_encode([
        'success' => true,
        'vehiculo' => $vehiculo,
        'historial' => $historial,
    ]);
}
