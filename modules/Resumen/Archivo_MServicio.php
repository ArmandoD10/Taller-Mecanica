<?php
include("../../controller/conexion.php");
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'datos_servicios':
        $sqlServ = "SELECT ts.nombre, COUNT(t.id_tarea) AS total
                    FROM tarea t
                    INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                    INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                    WHERE t.estado_tarea = 'Completado' AND t.estado != 'eliminado'
                    GROUP BY ts.id_tipo_servicio, ts.nombre
                    ORDER BY total DESC
                    LIMIT 5";
        $resServ = $conexion->query($sqlServ)->fetch_all(MYSQLI_ASSOC);

        $sqlDanos = "SELECT ts.descripcion AS nombre, COUNT(it.id_inspeccion) AS total
                     FROM inspeccion_trabajo it
                     INNER JOIN trabajo_solicitado ts ON it.id_trabajo = ts.id_trabajo
                     GROUP BY ts.id_trabajo, ts.descripcion
                     ORDER BY total DESC
                     LIMIT 5";
        $resDanos = $conexion->query($sqlDanos)->fetch_all(MYSQLI_ASSOC);

        $sqlSuc = "SELECT s.nombre, COUNT(o.id_orden) AS total
                   FROM orden o
                   INNER JOIN sucursal s ON o.id_sucursal = s.id_sucursal
                   WHERE o.estado != 'eliminado'
                   GROUP BY s.id_sucursal, s.nombre";
        $resSuc = $conexion->query($sqlSuc)->fetch_all(MYSQLI_ASSOC);

        echo json_encode([
            'servicios' => $resServ,
            'danos' => $resDanos,
            'sucursales' => $resSuc,
        ]);
        break;

    case 'listar_tabla_servicios':
        $sqlTabla = "SELECT 
                        o.id_orden,
                        ts.nombre AS servicio,
                        IFNULL(
                            (SELECT GROUP_CONCAT(DISTINCT CONCAT(per2.nombre, ' ', IFNULL(per2.apellido_p, '')) SEPARATOR ', ')
                             FROM tarea t2
                             INNER JOIN tarea_mecanico tm2 ON t2.id_tarea = tm2.id_tarea
                             INNER JOIN empleado e2 ON tm2.id_empleado = e2.id_empleado
                             INNER JOIN persona per2 ON e2.id_persona = per2.id_persona
                             WHERE t2.id_orden_servicio = os.id_orden_servicio
                               AND t2.estado != 'eliminado'
                               AND tm2.estado = 'activo'),
                            '<span class=\"text-muted\">Sin asignar</span>'
                        ) AS mecanico,
                        DATE_FORMAT(o.fecha_creacion, '%d/%m/%Y') AS fecha,
                        s.nombre AS sucursal
                     FROM orden o
                     INNER JOIN orden_servicio os ON o.id_orden = os.id_orden
                     INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                     INNER JOIN sucursal s ON o.id_sucursal = s.id_sucursal
                     WHERE o.estado != 'eliminado' AND os.estado != 'eliminado'
                     GROUP BY o.id_orden, os.id_orden_servicio, ts.nombre, o.fecha_creacion, s.nombre
                     ORDER BY o.id_orden DESC
                     LIMIT 50";

        $res = $conexion->query($sqlTabla);
        echo json_encode(['data' => $res ? $res->fetch_all(MYSQLI_ASSOC) : []]);
        break;
}
