<?php
include("../../controller/conexion.php");
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'listar':
        $sql = "SELECT 
                    m.id_maquinaria,
                    m.nombre AS maquinaria,
                    o.id_orden,
                    CONCAT(per.nombre, ' ', IFNULL(per.apellido_p, '')) AS mecanico,
                    ts.nombre AS servicio,
                    DATE_FORMAT(rt.hora_inicio, '%d/%m/%Y %h:%i %p') AS inicio,
                    DATE_FORMAT(rt.hora_fin, '%d/%m/%Y %h:%i %p') AS fin,
                    IFNULL(rt.minutos_efectivos, TIMESTAMPDIFF(MINUTE, rt.hora_inicio, rt.hora_fin)) AS minutos_uso
                FROM maquinaria m
                INNER JOIN orden_maquinaria om ON m.id_maquinaria = om.id_maquinaria
                INNER JOIN orden o ON om.id_orden = o.id_orden
                INNER JOIN orden_servicio os ON o.id_orden = os.id_orden
                INNER JOIN tarea t ON os.id_orden_servicio = t.id_orden_servicio AND t.estado != 'eliminado'
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN tarea_mecanico tm ON t.id_tarea = tm.id_tarea AND tm.estado = 'activo'
                INNER JOIN empleado e ON tm.id_empleado = e.id_empleado
                INNER JOIN persona per ON e.id_persona = per.id_persona
                INNER JOIN registro_tiempos rt ON t.id_tarea = rt.id_tarea AND rt.estado = 'activo'
                WHERE rt.hora_fin IS NOT NULL
                ORDER BY rt.hora_inicio DESC";
        $res = $conexion->query($sql);
        echo json_encode(['success' => true, 'data' => $res ? $res->fetch_all(MYSQLI_ASSOC) : []]);
        break;
}
