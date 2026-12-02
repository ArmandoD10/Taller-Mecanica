<?php
include("../../controller/conexion.php");
header('Content-Type: application/json');
session_start();

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'listar':
        // Listado general del historial de órdenes
        $sql = "SELECT o.id_orden, DATE_FORMAT(o.fecha_creacion, '%d/%m/%Y') as fecha_fmt,
                       DATE(o.fecha_creacion) as fecha_db,
                       CONCAT(IFNULL(m.nombre, ''), ' ', v.modelo) as vehiculo,
                       v.placa,
                       IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) as cliente,
                       e.nombre as estado_orden,
                       CONCAT('RD$ ', FORMAT(o.monto_total, 2)) as monto_total_fmt
                FROM orden o
                JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                JOIN cliente c ON v.id_cliente = c.id_cliente
                JOIN persona p ON c.id_persona = p.id_persona
                LEFT JOIN marca m ON v.id_marca = m.id_marca
                JOIN orden_estado oe ON o.id_orden = oe.id_orden
                JOIN estado e ON oe.id_estado = e.id_estado
                WHERE oe.sec_orden_estado = (SELECT MAX(sec_orden_estado) FROM orden_estado WHERE id_orden = o.id_orden)
                ORDER BY o.id_orden DESC LIMIT 500";
        
        $res = $conexion->query($sql);
        echo json_encode(['success' => true, 'data' => $res ? $res->fetch_all(MYSQLI_ASSOC) : []]);
        break;

    case 'reporte_pdf':
    reporte_pdf($conexion);
    break;

    case 'obtener_detalles':
    $id_orden = (int)$_GET['id_orden'];
    
    // 1. CABECERA (Actualizada para incluir la Sucursal)
    $sql_cabecera = "SELECT o.id_orden, DATE_FORMAT(o.fecha_creacion, '%d/%m/%Y %h:%i %p') as fecha_fmt,
                            e.nombre as estado_orden,
                            IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) as cliente,
                            p.cedula,
                            CONCAT(IFNULL(m.nombre, ''), ' ', v.modelo) as vehiculo,
                            v.placa, v.vin_chasis, i.kilometraje_recepcion as kilometraje,
                            CONCAT('RD$ ', FORMAT(o.monto_total, 2)) as monto_total_fmt,
                            o.id_inspeccion,
                            s.nombre as sucursal_nombre -- <--- Agregamos el nombre de la sucursal
                     FROM orden o
                     JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                     JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                     JOIN cliente c ON v.id_cliente = c.id_cliente
                     JOIN persona p ON c.id_persona = p.id_persona
                     LEFT JOIN marca m ON v.id_marca = m.id_marca
                     JOIN orden_estado oe ON o.id_orden = oe.id_orden
                     JOIN estado e ON oe.id_estado = e.id_estado
                     JOIN sucursal s ON o.id_sucursal = s.id_sucursal -- <--- JOIN con la tabla sucursal
                     WHERE o.id_orden = ?
                     ORDER BY oe.sec_orden_estado DESC LIMIT 1";

    $stmt_c = $conexion->prepare($sql_cabecera);
    $stmt_c->bind_param("i", $id_orden);
    $stmt_c->execute();
    $cabecera = $stmt_c->get_result()->fetch_assoc();

    // 2. TRABAJOS SOLICITADOS (Se mantiene igual)
    $id_inspeccion = $cabecera['id_inspeccion'] ?? 0;
    $sql_trabajos = "SELECT ts.descripcion 
                     FROM inspeccion_trabajo it 
                     JOIN trabajo_solicitado ts ON it.id_trabajo = ts.id_trabajo 
                     WHERE it.id_inspeccion = ?";
    $stmt_t = $conexion->prepare($sql_trabajos);
    $stmt_t->bind_param("i", $id_inspeccion);
    $stmt_t->execute();
    $trabajos = $stmt_t->get_result()->fetch_all(MYSQLI_ASSOC);

    // 3. SERVICIOS Y TIEMPOS
    $sql_servicios = "SELECT ts.nombre AS servicio,
                             GROUP_CONCAT(DISTINCT CONCAT(per.nombre, ' ', IFNULL(per.apellido_p, '')) SEPARATOR ', ') AS mecanicos,
                             DATE_FORMAT(COALESCE(MIN(t.fecha_inicio_real), MIN(rt.hora_inicio)), '%h:%i %p') AS hora_inicio,
                             DATE_FORMAT(COALESCE(MAX(t.fecha_fin_real), MAX(rt.hora_fin)), '%h:%i %p') AS hora_fin,
                             MAX(t.estado_tarea) AS estado_tarea,
                             GROUP_CONCAT(DISTINCT rt.notas_hallazgos SEPARATOR '; ') AS notas_hallazgos
                      FROM orden_servicio os
                      INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                      LEFT JOIN tarea t ON t.id_orden_servicio = os.id_orden_servicio AND t.estado != 'eliminado'
                      LEFT JOIN tarea_mecanico tm ON tm.id_tarea = t.id_tarea AND tm.estado = 'activo'
                      LEFT JOIN empleado emp ON tm.id_empleado = emp.id_empleado
                      LEFT JOIN persona per ON emp.id_persona = per.id_persona
                      LEFT JOIN registro_tiempos rt ON rt.id_tarea = t.id_tarea AND rt.estado = 'activo'
                      WHERE os.id_orden = ? AND os.estado != 'eliminado'
                      GROUP BY os.id_orden_servicio, ts.nombre";
    $stmt_s = $conexion->prepare($sql_servicios);
    $stmt_s->bind_param("i", $id_orden);
    $stmt_s->execute();
    $servicios = $stmt_s->get_result()->fetch_all(MYSQLI_ASSOC);

    // 4. REPUESTOS UTILIZADOS (Se mantiene igual)
    $sql_repuestos = "SELECT ra.nombre, o_r.cantidad, o_r.precio_base,
                             (o_r.cantidad * o_r.precio_base) as subtotal
                      FROM orden_repuesto o_r
                      JOIN repuesto_articulo ra ON o_r.id_articulo = ra.id_articulo
                      WHERE o_r.id_orden = ?";
    $stmt_r = $conexion->prepare($sql_repuestos);
    $stmt_r->bind_param("i", $id_orden);
    $stmt_r->execute();
    $repuestos = $stmt_r->get_result()->fetch_all(MYSQLI_ASSOC);

    echo json_encode([
        'success' => true, 
        'data' => [
            'cabecera' => $cabecera,
            'trabajos' => $trabajos,
            'servicios' => $servicios,
            'repuestos' => $repuestos
        ]
    ]);
    break;

        
}

function reporte_pdf($conexion) {
    $sql = "SELECT o.id_orden, DATE_FORMAT(o.fecha_creacion, '%d/%m/%Y') as fecha_fmt,
                   CONCAT(IFNULL(m.nombre, ''), ' ', v.modelo) as vehiculo,
                   v.placa,
                   IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) as cliente,
                   e.nombre as estado_orden,
                   o.monto_total
            FROM orden o
            JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
            JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
            JOIN cliente c ON v.id_cliente = c.id_cliente
            JOIN persona p ON c.id_persona = p.id_persona
            LEFT JOIN marca m ON v.id_marca = m.id_marca
            JOIN orden_estado oe ON o.id_orden = oe.id_orden
            JOIN estado e ON oe.id_estado = e.id_estado
            WHERE o.estado != 'eliminado'
            ORDER BY o.id_orden DESC";
            
    $res = $conexion->query($sql);
    $data = [];
    while($row = $res->fetch_assoc()) {
        $data[] = $row;
    }
    echo json_encode(['success' => true, 'data' => $data]);
    exit;
}
?>