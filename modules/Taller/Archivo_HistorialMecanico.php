<?php
include("../../controller/conexion.php");
header('Content-Type: application/json');
session_start();

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'listar':
        $sql = "SELECT 
                    CONCAT(per.nombre, ' ', IFNULL(per.apellido_p, '')) AS mecanico,
                    o.id_orden,
                    ts.nombre AS servicio,
                    t.estado_tarea,
                    DATE_FORMAT(COALESCE(rt.hora_inicio, t.fecha_inicio_real), '%d/%m/%Y %h:%i %p') AS inicio,
                    DATE_FORMAT(COALESCE(rt.hora_fin, t.fecha_fin_real), '%d/%m/%Y %h:%i %p') AS fin,
                    IFNULL(rt.minutos_efectivos, t.tiempo_real_min) AS minutos_efectivos,
                    rt.notas_hallazgos
                FROM empleado e
                INNER JOIN persona per ON e.id_persona = per.id_persona
                INNER JOIN tarea_mecanico tm ON e.id_empleado = tm.id_empleado AND tm.estado = 'activo'
                INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN orden o ON os.id_orden = o.id_orden
                LEFT JOIN registro_tiempos rt ON t.id_tarea = rt.id_tarea AND rt.estado = 'activo'
                WHERE t.estado != 'eliminado'
                ORDER BY COALESCE(rt.hora_inicio, t.fecha_asignacion) DESC, t.id_tarea DESC";

        $res = $conexion->query($sql);

        if ($res) {
            echo json_encode(['success' => true, 'data' => $res->fetch_all(MYSQLI_ASSOC)]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error en Base de Datos: ' . $conexion->error]);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
        break;
}
