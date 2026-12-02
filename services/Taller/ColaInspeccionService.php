<?php

require_once __DIR__ . '/MotorAsignacionService.php';

class ColaInspeccionService
{
    private mysqli $db;
    private MotorAsignacionService $motor;

    public function __construct(mysqli $conexion)
    {
        $this->db = $conexion;
        $this->motor = new MotorAsignacionService($conexion);
    }

    private function fetchAll(string $sql, string $types = '', array $params = []): array
    {
        if ($types === '') {
            $res = $this->db->query($sql);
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

        $stmt = $this->db->prepare($sql);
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

    public function obtenerOrdenActivaVehiculo(int $idVehiculo, bool $forUpdate = false): ?array
    {
        if ($idVehiculo <= 0) {
            return null;
        }

        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT o.id_orden,
                       IFNULL(NULLIF(TRIM(v.placa), ''), CONCAT('#', v.sec_vehiculo)) AS placa
                FROM orden o
                INNER JOIN inspeccion i ON i.id_inspeccion = o.id_inspeccion
                INNER JOIN vehiculo v ON v.sec_vehiculo = i.id_vehiculo
                WHERE i.id_vehiculo = ?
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
                LIMIT 1" . $lock;

        $row = $this->fetchOne($sql, "i", [$idVehiculo]);
        if (!$row) {
            return null;
        }

        return [
            'id_orden' => (int)$row['id_orden'],
            'placa' => $row['placa'],
        ];
    }

    public function validarSinOrdenActivaVehiculo(int $idVehiculo, bool $forUpdate = false): void
    {
        $activa = $this->obtenerOrdenActivaVehiculo($idVehiculo, $forUpdate);
        if ($activa !== null) {
            throw new Exception("El vehículo [{$activa['placa']}] ya tiene la orden activa ORD-{$activa['id_orden']} en proceso.");
        }
    }

    private function fetchOne(string $sql, string $types = '', array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $types, $params);
        return $rows[0] ?? null;
    }

    private function executeStatement(string $sql, string $types = '', array $params = []): int
    {
        $stmt = $this->db->prepare($sql);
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

    public function listarAsesoresTecnicos(int $idSucursal, bool $filtrarSucursal = true): array
    {
        $filtroSuc = ($filtrarSucursal && $idSucursal > 0)
            ? "INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
                   AND es.id_sucursal = ?
                   AND es.estado = 'activo'
                   AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())"
            : "LEFT JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado AND es.estado = 'activo'";

        $sql = "SELECT e.id_empleado,
                       CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_empleado,
                       pu.nombre AS puesto,
                       i_act.id_inspeccion AS id_inspeccion_en_curso,
                       i_act.hora_fin_estimada
                FROM empleado e
                INNER JOIN persona p ON e.id_persona = p.id_persona
                INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto
                    AND pu.estado = 'activo'
                    AND pu.nombre = 'Asesor Técnico'
                INNER JOIN departamento d ON pu.id_departamento = d.id_departamento
                    AND d.nombre = 'Mecánica'
                    AND d.estado = 'activo'
                $filtroSuc
                LEFT JOIN inspeccion i_act
                       ON i_act.id_empleado = e.id_empleado
                      AND i_act.estado = 'activo'
                      AND i_act.estado_inspeccion = 'En Curso'
                WHERE e.estado = 'activo'
                GROUP BY e.id_empleado, p.nombre, p.apellido_p, pu.nombre, i_act.id_inspeccion, i_act.hora_fin_estimada
                ORDER BY p.nombre ASC";

        $rows = ($filtrarSucursal && $idSucursal > 0)
            ? $this->fetchAll($sql, "i", [$idSucursal])
            : $this->fetchAll($sql);

        foreach ($rows as &$r) {
            $r['id_empleado'] = (int)$r['id_empleado'];
            $r['nombre_empleado'] = trim($r['nombre_empleado']);
            $r['id_inspeccion_en_curso'] = $r['id_inspeccion_en_curso'] !== null ? (int)$r['id_inspeccion_en_curso'] : null;
            $r['disponible'] = ($r['id_inspeccion_en_curso'] === null);
        }
        unset($r);

        return $rows;
    }

    public function validarAsesorTecnico(int $idEmpleado, ?int $idSucursal = null, bool $forUpdate = false): array
    {
        if ($idEmpleado <= 0) {
            throw new Exception("Debe especificar un Asesor Técnico válido.");
        }

        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT e.id_empleado,
                       CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_empleado,
                       pu.nombre AS puesto,
                       d.nombre AS departamento
                FROM empleado e
                INNER JOIN persona p ON e.id_persona = p.id_persona
                INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto AND pu.estado = 'activo'
                INNER JOIN departamento d ON pu.id_departamento = d.id_departamento AND d.estado = 'activo'
                WHERE e.id_empleado = ? AND e.estado = 'activo'
                LIMIT 1" . $lock;
        $emp = $this->fetchOne($sql, "i", [$idEmpleado]);

        if (!$emp) {
            throw new Exception("El empleado #$idEmpleado no existe o no se encuentra activo.");
        }

        if ($emp['departamento'] !== 'Mecánica' || $emp['puesto'] !== 'Asesor Técnico') {
            throw new Exception("Operación denegada: Solo empleados con puesto activo 'Asesor Técnico' pueden realizar inspecciones (puesto actual: {$emp['puesto']}).");
        }

        if ($idSucursal !== null && $idSucursal > 0) {
            $sucOk = $this->fetchOne(
                "SELECT 1
                 FROM empleado_sucursal
                 WHERE id_empleado = ?
                   AND id_sucursal = ?
                   AND estado = 'activo'
                   AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())
                 LIMIT 1",
                "ii",
                [$idEmpleado, $idSucursal]
            );
            if (!$sucOk) {
                throw new Exception("El Asesor Técnico {$emp['nombre_empleado']} no está asignado activamente a esta sucursal.");
            }
        }

        $permAct = $this->fetchOne(
            "SELECT 1
             FROM permiso_empleado
             WHERE id_empleado = ?
               AND estado = 'activo'
               AND (fecha_inicio IS NULL OR fecha_inicio <= CURDATE())
               AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())
             LIMIT 1",
            "i",
            [$idEmpleado]
        );
        if ($permAct) {
            throw new Exception("El Asesor Técnico {$emp['nombre_empleado']} posee un permiso activo en la fecha actual.");
        }

        return [
            'id_empleado' => (int)$emp['id_empleado'],
            'nombre_empleado' => trim($emp['nombre_empleado']),
            'puesto' => $emp['puesto'],
        ];
    }

    public function encolarVehiculo(
        int $idSucursal,
        int $idVehiculo,
        int $usuarioId,
        ?int $idCotizacion = null,
        bool $transaccionPropia = false
    ): array {
        if ($idSucursal <= 0 || $idVehiculo <= 0 || $usuarioId <= 0) {
            throw new Exception("Datos inválidos para registrar el vehículo en la cola de inspección.");
        }

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $vehOk = $this->fetchOne(
                "SELECT sec_vehiculo FROM vehiculo WHERE sec_vehiculo = ? AND estado = 'activo' LIMIT 1",
                "i",
                [$idVehiculo]
            );
            if (!$vehOk) {
                throw new Exception("El vehículo indicado (#$idVehiculo) no existe o no está activo.");
            }

            $this->validarSinOrdenActivaVehiculo($idVehiculo, true);

            $idCot = ($idCotizacion !== null && $idCotizacion > 0) ? $idCotizacion : null;

            $existente = $this->fetchOne(
                "SELECT id_cola_inspeccion, estado_cola, id_cotizacion, tiempo_estimado_min
                 FROM cola_inspeccion
                 WHERE id_sucursal = ?
                   AND id_vehiculo = ?
                   AND estado_cola IN ('En Espera', 'En Inspeccion')
                 LIMIT 1
                 FOR UPDATE",
                "ii",
                [$idSucursal, $idVehiculo]
            );
            if ($existente) {
                if ($idCot !== null && $existente['id_cotizacion'] === null && $existente['estado_cola'] === 'En Espera') {
                    $idColaEx = (int)$existente['id_cola_inspeccion'];
                    $this->executeStatement(
                        "UPDATE cola_inspeccion SET id_cotizacion = ? WHERE id_cola_inspeccion = ?",
                        "ii",
                        [$idCot, $idColaEx]
                    );

                    if ($transaccionPropia) {
                        $this->db->commit();
                    }

                    return [
                        'id_cola_inspeccion' => $idColaEx,
                        'id_sucursal' => $idSucursal,
                        'id_vehiculo' => $idVehiculo,
                        'id_cotizacion' => $idCot,
                        'tiempo_estimado_min' => (int)$existente['tiempo_estimado_min'],
                        'estado_cola' => 'En Espera',
                    ];
                }
                throw new Exception("El vehículo ya se encuentra en la cola de inspección ({$existente['estado_cola']}).");
            }

            $config = $this->motor->obtenerConfiguracionTaller($idSucursal);
            $tiempoEstMin = max(1, (int)($config['tiempo_estimado_inspeccion_min'] ?? 45));

            $idCola = $this->executeStatement(
                "INSERT INTO cola_inspeccion
                 (id_sucursal, id_vehiculo, id_cotizacion, tiempo_estimado_min, fecha_llegada, estado_cola, usuario_creacion)
                 VALUES (?, ?, ?, ?, NOW(), 'En Espera', ?)",
                "iiiii",
                [$idSucursal, $idVehiculo, $idCot, $tiempoEstMin, $usuarioId]
            );

            $rowPos = $this->fetchOne(
                "SELECT COUNT(*) AS pos
                 FROM cola_inspeccion
                 WHERE id_sucursal = ?
                   AND estado_cola = 'En Espera'
                   AND id_cola_inspeccion <= ?",
                "ii",
                [$idSucursal, $idCola]
            );
            $posicion = (int)($rowPos['pos'] ?? 1);

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_cola_inspeccion' => $idCola,
                'id_sucursal' => $idSucursal,
                'id_vehiculo' => $idVehiculo,
                'id_cotizacion' => $idCot,
                'tiempo_estimado_min' => $tiempoEstMin,
                'estado_cola' => 'En Espera',
                'posicion' => $posicion,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function tomarSiguienteInspeccion(
        int $idSucursal,
        int $idEmpleadoAsesor,
        int $usuarioId,
        bool $transaccionPropia = true
    ): array {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $asesor = $this->validarAsesorTecnico($idEmpleadoAsesor, $idSucursal, true);

            $act = $this->fetchOne(
                "SELECT id_inspeccion
                 FROM inspeccion
                 WHERE id_empleado = ?
                   AND estado = 'activo'
                   AND estado_inspeccion = 'En Curso'
                 LIMIT 1
                 FOR UPDATE",
                "i",
                [$idEmpleadoAsesor]
            );
            if ($act) {
                throw new Exception("El Asesor Técnico {$asesor['nombre_empleado']} ya tiene la inspección #{$act['id_inspeccion']} 'En Curso'. Debe finalizarla antes de tomar otra.");
            }

            $turno = $this->fetchOne(
                "SELECT id_cola_inspeccion, id_sucursal, id_vehiculo, id_cotizacion,
                        tiempo_estimado_min, fecha_llegada
                 FROM cola_inspeccion
                 WHERE id_sucursal = ?
                   AND estado_cola = 'En Espera'
                 ORDER BY fecha_llegada ASC, id_cola_inspeccion ASC
                 LIMIT 1
                 FOR UPDATE",
                "i",
                [$idSucursal]
            );

            if (!$turno) {
                throw new Exception("No hay vehículos en espera dentro de la cola de inspección de esta sucursal.");
            }

            $idCola = (int)$turno['id_cola_inspeccion'];
            $idVehiculo = (int)$turno['id_vehiculo'];
            $idCotizacion = $turno['id_cotizacion'] !== null ? (int)$turno['id_cotizacion'] : null;
            $tiempoEstMin = max(1, (int)$turno['tiempo_estimado_min']);

            $this->validarSinOrdenActivaVehiculo($idVehiculo, true);

            $vehInfo = $this->fetchOne(
                "SELECT IFNULL(v.kilometraje_actual, 0) AS km,
                        v.id_cliente,
                        CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', v.placa, ']') AS vehiculo_desc,
                        IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente_nombre
                 FROM vehiculo v
                 LEFT JOIN marca m ON v.id_marca = m.id_marca
                 INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                 INNER JOIN persona p ON c.id_persona = p.id_persona
                 WHERE v.sec_vehiculo = ?
                 LIMIT 1",
                "i",
                [$idVehiculo]
            );
            $kmInicial = (int)($vehInfo['km'] ?? 0);

            $ahora = new DateTime();
            $ahoraStr = $ahora->format('Y-m-d H:i:s');
            $horarioDepto = $this->motor->obtenerHorarioDepartamento('Mecánica');
            $horaFinEstStr = $this->motor->calcularFechaFinLaborable($ahora, $tiempoEstMin, $horarioDepto)->format('Y-m-d H:i:s');

            $idInspeccion = $this->executeStatement(
                "INSERT INTO inspeccion
                 (id_vehiculo, id_empleado, id_sucursal, kilometraje_recepcion, nivel_combustible,
                  tiempo_estimado_min, hora_inicio_inspeccion, hora_fin_estimada,
                  estado_inspeccion, estado, usuario_creacion)
                 VALUES (?, ?, ?, ?, '1/2', ?, ?, ?, 'En Curso', 'activo', ?)",
                "iiiiissi",
                [$idVehiculo, $idEmpleadoAsesor, $idSucursal, $kmInicial, $tiempoEstMin, $ahoraStr, $horaFinEstStr, $usuarioId]
            );

            $this->executeStatement(
                "UPDATE cola_inspeccion
                 SET id_inspeccion = ?,
                     fecha_inicio_atencion = ?,
                     fecha_fin_estimada = ?,
                     estado_cola = 'En Inspeccion'
                 WHERE id_cola_inspeccion = ?",
                "issi",
                [$idInspeccion, $ahoraStr, $horaFinEstStr, $idCola]
            );

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_cola_inspeccion' => $idCola,
                'id_inspeccion' => $idInspeccion,
                'id_sucursal' => $idSucursal,
                'id_vehiculo' => $idVehiculo,
                'id_cliente' => isset($vehInfo['id_cliente']) ? (int)$vehInfo['id_cliente'] : null,
                'cliente_nombre' => isset($vehInfo['cliente_nombre']) ? trim($vehInfo['cliente_nombre']) : null,
                'vehiculo_desc' => isset($vehInfo['vehiculo_desc']) ? trim($vehInfo['vehiculo_desc']) : null,
                'kilometraje_inicial' => $kmInicial,
                'id_cotizacion' => $idCotizacion,
                'id_empleado' => $idEmpleadoAsesor,
                'asesor_nombre' => $asesor['nombre_empleado'],
                'tiempo_estimado_min' => $tiempoEstMin,
                'hora_inicio_inspeccion' => $ahoraStr,
                'hora_fin_estimada' => $horaFinEstStr,
                'estado_inspeccion' => 'En Curso',
                'estado_cola' => 'En Inspeccion',
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function finalizarInspeccion(
        int $idInspeccion,
        array $datos = [],
        ?int $usuarioId = null,
        bool $transaccionPropia = true
    ): array {
        if ($idInspeccion <= 0) {
            throw new Exception("Inspección inválida.");
        }

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $ins = $this->fetchOne(
                "SELECT *
                 FROM inspeccion
                 WHERE id_inspeccion = ? AND estado != 'eliminado'
                 LIMIT 1
                 FOR UPDATE",
                "i",
                [$idInspeccion]
            );

            if (!$ins) {
                throw new Exception("La inspección #$idInspeccion no existe.");
            }
            if ($ins['estado_inspeccion'] === 'Cancelada') {
                throw new Exception("No se puede finalizar una inspección cancelada.");
            }
            if ($ins['estado_inspeccion'] === 'Completada' && empty($datos['permitir_actualizar_completada'])) {
                throw new Exception("La inspección #$idInspeccion ya fue completada previamente.");
            }

            $idEmpleado = !empty($datos['id_empleado']) ? (int)$datos['id_empleado'] : (int)$ins['id_empleado'];
            $idSucursal = (int)$ins['id_sucursal'];
            $this->validarAsesorTecnico($idEmpleado, $idSucursal, false);

            $km = array_key_exists('kilometraje_recepcion', $datos) && $datos['kilometraje_recepcion'] !== null
                ? max(0, (int)$datos['kilometraje_recepcion'])
                : (int)$ins['kilometraje_recepcion'];

            $nivelesValidos = ['Reserva', '1/4', '1/2', '3/4', 'Lleno'];
            $combustible = (isset($datos['nivel_combustible']) && in_array($datos['nivel_combustible'], $nivelesValidos, true))
                ? $datos['nivel_combustible']
                : $ins['nivel_combustible'];

            $observacion = array_key_exists('observacion', $datos)
                ? ($datos['observacion'] !== null ? mb_substr(trim((string)$datos['observacion']), 0, 75, 'UTF-8') : null)
                : $ins['observacion'];

            $firma = array_key_exists('firma_cliente', $datos)
                ? $datos['firma_cliente']
                : $ins['firma_cliente'];

            $ahora = new DateTime();
            $ahoraStr = $ins['hora_fin_inspeccion'] && !empty($datos['permitir_actualizar_completada'])
                ? $ins['hora_fin_inspeccion']
                : $ahora->format('Y-m-d H:i:s');
            $finDt = new DateTime($ahoraStr);
            $inicioDt = new DateTime($ins['hora_inicio_inspeccion']);

            $horarioDepto = $this->motor->obtenerHorarioDepartamento('Mecánica');
            $duracionMin = $this->motor->calcularMinutosLaborables($inicioDt, $finDt, $horarioDepto);

            $this->executeStatement(
                "UPDATE inspeccion
                 SET id_empleado = ?,
                     kilometraje_recepcion = ?,
                     nivel_combustible = ?,
                     observacion = ?,
                     firma_cliente = ?,
                     hora_fin_inspeccion = ?,
                     duracion_inspeccion_min = ?,
                     estado_inspeccion = 'Completada',
                     estado = 'activo'
                 WHERE id_inspeccion = ?",
                "iissssii",
                [$idEmpleado, $km, $combustible, $observacion, $firma, $ahoraStr, $duracionMin, $idInspeccion]
            );

            $idCola = null;
            $idCotizacion = null;
            $rowCola = $this->fetchOne(
                "SELECT id_cola_inspeccion, id_cotizacion
                 FROM cola_inspeccion
                 WHERE id_inspeccion = ?
                 LIMIT 1
                 FOR UPDATE",
                "i",
                [$idInspeccion]
            );
            if ($rowCola) {
                $idCola = (int)$rowCola['id_cola_inspeccion'];
                $idCotizacion = $rowCola['id_cotizacion'] !== null ? (int)$rowCola['id_cotizacion'] : null;

                $this->executeStatement(
                    "UPDATE cola_inspeccion SET estado_cola = 'Completada' WHERE id_cola_inspeccion = ?",
                    "i",
                    [$idCola]
                );
            }

            $ordenCotizacion = null;
            if ($idCotizacion !== null && !empty($datos['materializar_cotizacion'])) {
                $usr = ($usuarioId !== null && $usuarioId > 0) ? $usuarioId : (int)$ins['usuario_creacion'];
                $ordenCotizacion = $this->materializarOrdenDesdeCotizacion($idInspeccion, $idCotizacion, $idSucursal, $usr);
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_inspeccion' => $idInspeccion,
                'id_cola_inspeccion' => $idCola,
                'id_cotizacion' => $idCotizacion,
                'hora_inicio_inspeccion' => $ins['hora_inicio_inspeccion'],
                'hora_fin_inspeccion' => $ahoraStr,
                'duracion_inspeccion_min' => $duracionMin,
                'estado_inspeccion' => 'Completada',
                'orden_generada' => $ordenCotizacion,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function materializarOrdenDesdeCotizacion(
        int $idInspeccion,
        int $idCotizacion,
        int $idSucursal,
        int $usuarioId
    ): ?array {
        $ex = $this->fetchOne(
            "SELECT id_orden FROM orden WHERE id_inspeccion = ? AND estado != 'eliminado' LIMIT 1",
            "i",
            [$idInspeccion]
        );
        if ($ex) {
            $idOrdenExistente = (int)$ex['id_orden'];
            $resAuto = $this->motor->asignarOrdenCompleta($idOrdenExistente, $usuarioId, true, false);
            return [
                'id_orden' => $idOrdenExistente,
                'asignacion_auto' => $resAuto,
            ];
        }

        $cot = $this->fetchOne("SELECT * FROM cotizacion WHERE id_cotizacion = ? LIMIT 1", "i", [$idCotizacion]);
        if (!$cot) {
            return null;
        }

        $insVeh = $this->fetchOne("SELECT id_vehiculo FROM inspeccion WHERE id_inspeccion = ? LIMIT 1 FOR UPDATE", "i", [$idInspeccion]);
        if ($insVeh && !empty($insVeh['id_vehiculo'])) {
            $this->validarSinOrdenActivaVehiculo((int)$insVeh['id_vehiculo'], true);
        }

        $descOrd = "Orden desde Cotización COT-" . $idCotizacion;
        $montoTotal = (float)($cot['monto_total'] ?? 0);
        $idOrden = $this->executeStatement(
            "INSERT INTO orden (id_inspeccion, id_sucursal, descripcion, monto_total, estado, usuario_creacion)
             VALUES (?, ?, ?, ?, 'activo', ?)",
            "iisdi",
            [$idInspeccion, $idSucursal, $descOrd, $montoTotal, $usuarioId]
        );

        $detalles = $this->fetchAll("SELECT * FROM cotizacion_detalle WHERE id_cotizacion = ?", "i", [$idCotizacion]);

        if (!empty($detalles)) {
            $stmtOS = $this->db->prepare(
                "INSERT INTO orden_servicio (id_orden, id_tipo_servicio, cantidad, precio_estimado, estado)
                 VALUES (?, ?, ?, ?, 'activo')
                 ON DUPLICATE KEY UPDATE cantidad = VALUES(cantidad), precio_estimado = VALUES(precio_estimado), estado = 'activo'"
            );
            $stmtOR = $this->db->prepare(
                "INSERT INTO orden_repuesto (id_orden, id_articulo, cantidad, precio_base, sub_total, estado)
                 VALUES (?, ?, ?, ?, ?, 'activo')"
            );
            try {
                foreach ($detalles as $d) {
                    $idItem = (int)$d['id_item'];
                    $cant = max(1, (int)$d['cantidad']);
                    $precioUnit = (float)$d['precio_unitario'];
                    $subTotal = (float)$d['subtotal'];
                    if ($d['tipo_item'] === 'servicio') {
                        $stmtOS->bind_param("iiid", $idOrden, $idItem, $cant, $precioUnit);
                        $stmtOS->execute();
                    } else {
                        $stmtOR->bind_param("iiidd", $idOrden, $idItem, $cant, $precioUnit, $subTotal);
                        $stmtOR->execute();
                    }
                }
            } finally {
                $stmtOS->close();
                $stmtOR->close();
            }
        }

        $rowEst = $this->fetchOne("SELECT id_estado FROM estado WHERE nombre = 'Reparación' LIMIT 1");
        if ($rowEst) {
            $this->executeStatement(
                "INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES (?, ?, ?)",
                "iii",
                [$idOrden, (int)$rowEst['id_estado'], $usuarioId]
            );
        }

        $resAuto = $this->motor->asignarOrdenCompleta($idOrden, $usuarioId, true, false);

        return [
            'id_orden' => $idOrden,
            'asignacion_auto' => $resAuto,
        ];
    }

    public function obtenerEstadoCola(int $idSucursal): array
    {
        $config = $this->motor->obtenerConfiguracionTaller($idSucursal);
        $asesores = $this->listarAsesoresTecnicos($idSucursal, true);

        $ahora = new DateTime();
        $horarioDepto = $this->motor->obtenerHorarioDepartamento('Mecánica');
        $disponibilidadAsesores = [];
        $asesoresLibres = 0;

        foreach ($asesores as $a) {
            if ($a['disponible']) {
                $disponibilidadAsesores[] = 0;
                $asesoresLibres++;
            } else {
                $minRest = 0;
                if (!empty($a['hora_fin_estimada'])) {
                    $finEst = new DateTime($a['hora_fin_estimada']);
                    if ($finEst > $ahora) {
                        $minRest = $this->motor->calcularMinutosLaborables($ahora, $finEst, $horarioDepto);
                    }
                }
                $disponibilidadAsesores[] = max(1, $minRest);
            }
        }

        if (empty($disponibilidadAsesores)) {
            $disponibilidadAsesores[] = 0;
        }

        $sql = "SELECT ci.id_cola_inspeccion,
                       ci.id_sucursal,
                       ci.id_vehiculo,
                       ci.id_cotizacion,
                       ci.id_inspeccion,
                       ci.tiempo_estimado_min,
                       ci.fecha_llegada,
                       ci.fecha_inicio_atencion,
                       ci.fecha_fin_estimada,
                       ci.estado_cola,
                       v.placa,
                       CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', v.placa, ']') AS vehiculo_desc,
                       c.id_cliente,
                       IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente_nombre,
                       i.id_empleado AS id_empleado_asesor,
                       CONCAT(emp_p.nombre, ' ', IFNULL(emp_p.apellido_p, '')) AS asesor_activo
                FROM cola_inspeccion ci
                INNER JOIN vehiculo v ON ci.id_vehiculo = v.sec_vehiculo
                LEFT JOIN marca m ON v.id_marca = m.id_marca
                INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                INNER JOIN persona p ON c.id_persona = p.id_persona
                LEFT JOIN inspeccion i ON ci.id_inspeccion = i.id_inspeccion
                LEFT JOIN empleado emp ON i.id_empleado = emp.id_empleado
                LEFT JOIN persona emp_p ON emp.id_persona = emp_p.id_persona
                WHERE ci.id_sucursal = ?
                  AND ci.estado_cola IN ('En Inspeccion', 'En Espera')
                ORDER BY FIELD(ci.estado_cola, 'En Inspeccion', 'En Espera'),
                         ci.fecha_llegada ASC,
                         ci.id_cola_inspeccion ASC";

        $rows = $this->fetchAll($sql, "i", [$idSucursal]);

        $cola = [];
        $posEspera = 0;
        $totalEnEspera = 0;
        $totalEnInspeccion = 0;

        foreach ($rows as $r) {
            $dur = max(1, (int)$r['tiempo_estimado_min']);
            if ($r['estado_cola'] === 'En Inspeccion') {
                $totalEnInspeccion++;
                $minRestAtencion = 0;
                if (!empty($r['fecha_fin_estimada'])) {
                    $finEst = new DateTime($r['fecha_fin_estimada']);
                    if ($finEst > $ahora) {
                        $minRestAtencion = $this->motor->calcularMinutosLaborables($ahora, $finEst, $horarioDepto);
                    }
                }
                $cola[] = [
                    'id_cola_inspeccion' => (int)$r['id_cola_inspeccion'],
                    'posicion' => 0,
                    'estado_cola' => $r['estado_cola'],
                    'id_vehiculo' => (int)$r['id_vehiculo'],
                    'placa' => $r['placa'],
                    'vehiculo_desc' => trim($r['vehiculo_desc']),
                    'id_cliente' => (int)$r['id_cliente'],
                    'cliente_nombre' => trim($r['cliente_nombre']),
                    'id_cotizacion' => $r['id_cotizacion'] !== null ? (int)$r['id_cotizacion'] : null,
                    'id_inspeccion' => $r['id_inspeccion'] !== null ? (int)$r['id_inspeccion'] : null,
                    'id_empleado_asesor' => $r['id_empleado_asesor'] !== null ? (int)$r['id_empleado_asesor'] : null,
                    'asesor_activo' => $r['asesor_activo'] !== null ? trim($r['asesor_activo']) : null,
                    'fecha_llegada' => $r['fecha_llegada'],
                    'fecha_inicio_atencion' => $r['fecha_inicio_atencion'],
                    'fecha_fin_estimada' => $r['fecha_fin_estimada'],
                    'fecha_fin_proyectada' => $r['fecha_fin_estimada'],
                    'tiempo_estimado_min' => $dur,
                    'tiempo_espera_min' => 0,
                    'tiempo_espera_acumulado_min' => $minRestAtencion,
                ];
            } else {
                $posEspera++;
                $totalEnEspera++;
                sort($disponibilidadAsesores, SORT_NUMERIC);
                $esperaInicio = (int)$disponibilidadAsesores[0];
                $esperaAcumulada = $esperaInicio + $dur;
                $disponibilidadAsesores[0] = $esperaAcumulada;

                $inicioProyStr = $esperaInicio > 0
                    ? $this->motor->calcularFechaFinLaborable($ahora, $esperaInicio, $horarioDepto)->format('Y-m-d H:i:s')
                    : $ahora->format('Y-m-d H:i:s');
                $finProyStr = $this->motor->calcularFechaFinLaborable($ahora, $esperaAcumulada, $horarioDepto)->format('Y-m-d H:i:s');

                $cola[] = [
                    'id_cola_inspeccion' => (int)$r['id_cola_inspeccion'],
                    'posicion' => $posEspera,
                    'estado_cola' => $r['estado_cola'],
                    'id_vehiculo' => (int)$r['id_vehiculo'],
                    'placa' => $r['placa'],
                    'vehiculo_desc' => trim($r['vehiculo_desc']),
                    'id_cliente' => (int)$r['id_cliente'],
                    'cliente_nombre' => trim($r['cliente_nombre']),
                    'id_cotizacion' => $r['id_cotizacion'] !== null ? (int)$r['id_cotizacion'] : null,
                    'id_inspeccion' => null,
                    'id_empleado_asesor' => null,
                    'asesor_activo' => null,
                    'fecha_llegada' => $r['fecha_llegada'],
                    'fecha_inicio_atencion' => $inicioProyStr,
                    'fecha_fin_estimada' => null,
                    'fecha_fin_proyectada' => $finProyStr,
                    'tiempo_estimado_min' => $dur,
                    'tiempo_espera_min' => $esperaInicio,
                    'tiempo_espera_acumulado_min' => $esperaAcumulada,
                ];
            }
        }

        return [
            'id_sucursal' => $idSucursal,
            'tiempo_estimado_config_min' => (int)$config['tiempo_estimado_inspeccion_min'],
            'asesores_disponibles' => $asesoresLibres,
            'asesores' => $asesores,
            'total_en_inspeccion' => $totalEnInspeccion,
            'total_en_espera' => $totalEnEspera,
            'cola' => $cola,
        ];
    }
}
