<?php
require_once __DIR__ . "/conexion.php";

function registrarEvento($id_usuario, $tipo)
{
    // Reservado para eventos de sesión (Login/Logout)
}

function registrarAuditoria(
    mysqli $conexion,
    string $nombreTabla,
    int $idRegistro,
    string $tipoOperacion,
    string $nombreCampo,
    ?string $valorAnterior,
    ?string $valorNuevo,
    int $idUsuario
): bool {
    try {
        $operacion = in_array($tipoOperacion, ['INSERT', 'UPDATE', 'DELETE'], true) ? $tipoOperacion : 'INSERT';
        $tabla = mb_substr(trim($nombreTabla), 0, 25, 'UTF-8');
        $campo = mb_substr(trim($nombreCampo), 0, 25, 'UTF-8');

        $resEq = $conexion->query("SELECT id_equipo FROM equipo WHERE estado = 'activo' ORDER BY id_equipo ASC LIMIT 1");
        if (!$resEq || $resEq->num_rows === 0) {
            $resEq = $conexion->query("SELECT id_equipo FROM equipo ORDER BY id_equipo ASC LIMIT 1");
        }
        if (!$resEq || $resEq->num_rows === 0) {
            return false;
        }

        $idEquipo = (int)$resEq->fetch_assoc()['id_equipo'];
        $sql = "INSERT INTO auditoria
                (nombre_tabla, id_registro, tipo_operacion, nombre_campo, valor_anterior, valor_nuevo, usuario_modifico, fecha_modificacion, id_equipo)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("sissssii", $tabla, $idRegistro, $operacion, $campo, $valorAnterior, $valorNuevo, $idUsuario, $idEquipo);
        return $stmt->execute();
    } catch (Throwable $e) {
        return false;
    }
}
