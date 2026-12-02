<?php

class MotorAsignacionService
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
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

    public function obtenerConfiguracionTaller(int $idSucursal): array
    {
        $sql = "SELECT id_config, id_sucursal, tiempo_estimado_inspeccion_min, tope_min_pausa_prol, min_confirmacion
                FROM configuracion_taller
                WHERE id_sucursal = ? AND estado = 'activo'
                LIMIT 1";
        $row = $this->fetchOne($sql, "i", [$idSucursal]);
        if ($row) {
            return [
                'id_config' => (int)$row['id_config'],
                'id_sucursal' => (int)$row['id_sucursal'],
                'tiempo_estimado_inspeccion_min' => (int)$row['tiempo_estimado_inspeccion_min'],
                'tope_min_pausa_prol' => (int)$row['tope_min_pausa_prol'],
                'min_confirmacion' => (int)$row['min_confirmacion'],
            ];
        }

        return [
            'id_config' => null,
            'id_sucursal' => $idSucursal,
            'tiempo_estimado_inspeccion_min' => 45,
            'tope_min_pausa_prol' => 60,
            'min_confirmacion' => 15,
        ];
    }

    public function obtenerReglaActiva(): array
    {
        $sql = "SELECT id_regla, w_especialidad, w_calidad, w_eficiencia, w_equidad,
                       w_exp_servicio, w_marca_veh, w_csat, w_confiabilidad,
                       w_ajuste_jornada, w_constancia
                FROM regla_scoring
                WHERE estado = 'activo'
                ORDER BY id_regla DESC
                LIMIT 1";
        $row = $this->fetchOne($sql);
        if ($row) {
            return [
                'id_regla' => (int)$row['id_regla'],
                'w_especialidad' => (float)$row['w_especialidad'],
                'w_calidad' => (float)$row['w_calidad'],
                'w_eficiencia' => (float)$row['w_eficiencia'],
                'w_equidad' => (float)$row['w_equidad'],
                'w_exp_servicio' => (float)$row['w_exp_servicio'],
                'w_marca_veh' => (float)$row['w_marca_veh'],
                'w_csat' => (float)$row['w_csat'],
                'w_confiabilidad' => (float)$row['w_confiabilidad'],
                'w_ajuste_jornada' => (float)$row['w_ajuste_jornada'],
                'w_constancia' => (float)$row['w_constancia'],
            ];
        }

        return [
            'id_regla' => null,
            'w_especialidad' => 0.22,
            'w_calidad' => 0.16,
            'w_eficiencia' => 0.12,
            'w_equidad' => 0.10,
            'w_exp_servicio' => 0.09,
            'w_marca_veh' => 0.08,
            'w_csat' => 0.08,
            'w_confiabilidad' => 0.06,
            'w_ajuste_jornada' => 0.05,
            'w_constancia' => 0.04,
        ];
    }

    public function obtenerHorarioDepartamento(string $nombreDepartamento = 'Mecánica'): array
    {
        $sql = "SELECT id_departamento, nombre, dias_lab, hora_ini, hora_fin
                FROM departamento
                WHERE nombre = ? AND estado = 'activo'
                LIMIT 1";
        $row = $this->fetchOne($sql, "s", [$nombreDepartamento]);
        if ($row) {
            $horaIni = $row['hora_ini'] ?: '08:00:00';
            $horaFin = $row['hora_fin'] ?: '18:00:00';
            [$hI, $mI, $sI] = $this->parsearHora($horaIni, [8, 0, 0]);
            [$hF, $mF, $sF] = $this->parsearHora($horaFin, [18, 0, 0]);
            $jornadaMin = intdiv(($hF * 3600 + $mF * 60 + $sF) - ($hI * 3600 + $mI * 60 + $sI), 60);

            return [
                'id_departamento' => (int)$row['id_departamento'],
                'nombre' => $row['nombre'],
                'dias_lab' => max(1, min(7, (int)($row['dias_lab'] ?? 6))),
                'hora_ini' => $horaIni,
                'hora_fin' => $horaFin,
                'jornada_minutos' => $jornadaMin >= 60 ? $jornadaMin : 600,
            ];
        }

        return [
            'id_departamento' => null,
            'nombre' => $nombreDepartamento,
            'dias_lab' => 6,
            'hora_ini' => '08:00:00',
            'hora_fin' => '18:00:00',
            'jornada_minutos' => 600,
        ];
    }

    public function calcularFechaFinLaborable(DateTime $inicio, int $minutos, array $horarioDepto): DateTime
    {
        $diasLab = max(1, min(7, (int)($horarioDepto['dias_lab'] ?? 6)));
        [$hIni, $mIni, $sIni] = $this->parsearHora($horarioDepto['hora_ini'] ?? '08:00:00', [8, 0, 0]);
        [$hFin, $mFin, $sFin] = $this->parsearHora($horarioDepto['hora_fin'] ?? '18:00:00', [18, 0, 0]);

        if (($hFin * 3600 + $mFin * 60 + $sFin) <= ($hIni * 3600 + $mIni * 60 + $sIni)) {
            [$hIni, $mIni, $sIni] = [8, 0, 0];
            [$hFin, $mFin, $sFin] = [18, 0, 0];
        }

        $cursor = clone $inicio;
        $cursor = $this->avanzarASiguienteVentanaLaborable($cursor, $diasLab, $hIni, $mIni, $sIni, $hFin, $mFin, $sFin);

        $segundosRestantes = max(0, $minutos) * 60;
        if ($segundosRestantes === 0) {
            return $cursor;
        }

        $iter = 0;
        while ($segundosRestantes > 0 && $iter < 1000) {
            $iter++;
            $cursor = $this->avanzarASiguienteVentanaLaborable($cursor, $diasLab, $hIni, $mIni, $sIni, $hFin, $mFin, $sFin);
            $cierreDia = (clone $cursor)->setTime($hFin, $mFin, $sFin);
            $disponiblesHoy = max(0, $cierreDia->getTimestamp() - $cursor->getTimestamp());

            if ($segundosRestantes <= $disponiblesHoy) {
                $cursor->modify("+{$segundosRestantes} seconds");
                $segundosRestantes = 0;
            } else {
                $segundosRestantes -= $disponiblesHoy;
                $cursor->modify('+1 day')->setTime($hIni, $mIni, $sIni);
            }
        }

        return $cursor;
    }

    public function calcularMinutosLaborables(DateTime $inicio, DateTime $fin, array $horarioDepto): int
    {
        if ($fin <= $inicio) {
            return 0;
        }

        $diasLab = max(1, min(7, (int)($horarioDepto['dias_lab'] ?? 6)));
        [$hIni, $mIni, $sIni] = $this->parsearHora($horarioDepto['hora_ini'] ?? '08:00:00', [8, 0, 0]);
        [$hFin, $mFin, $sFin] = $this->parsearHora($horarioDepto['hora_fin'] ?? '18:00:00', [18, 0, 0]);

        if (($hFin * 3600 + $mFin * 60 + $sFin) <= ($hIni * 3600 + $mIni * 60 + $sIni)) {
            [$hIni, $mIni, $sIni] = [8, 0, 0];
            [$hFin, $mFin, $sFin] = [18, 0, 0];
        }

        $tsInicio = $inicio->getTimestamp();
        $tsFin = $fin->getTimestamp();
        $dia = (clone $inicio)->setTime(0, 0, 0);
        $finDia = (clone $fin)->setTime(0, 0, 0);

        $totalSegundos = 0;
        $iter = 0;
        while ($dia <= $finDia && $iter < 1000) {
            $iter++;
            $dow = (int)$dia->format('N');
            if ($dow <= $diasLab) {
                $ventanaIni = (clone $dia)->setTime($hIni, $mIni, $sIni)->getTimestamp();
                $ventanaFin = (clone $dia)->setTime($hFin, $mFin, $sFin)->getTimestamp();

                $tramoIni = max($tsInicio, $ventanaIni);
                $tramoFin = min($tsFin, $ventanaFin);
                if ($tramoFin > $tramoIni) {
                    $totalSegundos += ($tramoFin - $tramoIni);
                }
            }
            $dia->modify('+1 day');
        }

        return intdiv($totalSegundos, 60);
    }

    private function parsearHora(string $hora, array $default): array
    {
        $partes = explode(':', trim($hora));
        if (count($partes) < 2) {
            return $default;
        }
        return [
            max(0, min(23, (int)$partes[0])),
            max(0, min(59, (int)$partes[1])),
            max(0, min(59, (int)($partes[2] ?? 0))),
        ];
    }

    private function avanzarASiguienteVentanaLaborable(
        DateTime $dt,
        int $diasLab,
        int $hIni,
        int $mIni,
        int $sIni,
        int $hFin,
        int $mFin,
        int $sFin
    ): DateTime {
        $cursor = clone $dt;
        for ($i = 0; $i < 14; $i++) {
            $dow = (int)$cursor->format('N');
            if ($dow > $diasLab) {
                $cursor->modify('+1 day')->setTime($hIni, $mIni, $sIni);
                continue;
            }

            $apertura = (clone $cursor)->setTime($hIni, $mIni, $sIni);
            $cierre = (clone $cursor)->setTime($hFin, $mFin, $sFin);

            if ($cursor < $apertura) {
                return $apertura;
            }
            if ($cursor >= $cierre) {
                $cursor->modify('+1 day')->setTime($hIni, $mIni, $sIni);
                continue;
            }

            return $cursor;
        }

        return $cursor;
    }

    public function obtenerContextoServicioOrden(int $idOrden, int $idTipoServicio): array
    {
        $sqlOrd = "SELECT o.id_orden,
                          IFNULL(o.id_sucursal, i.id_sucursal) AS id_sucursal,
                          o.id_inspeccion,
                          i.id_vehiculo,
                          v.id_marca,
                          IFNULL(m.nombre, '') AS marca_nombre,
                          CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', IFNULL(v.placa, ''), ']') AS vehiculo_desc,
                          IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente_nombre,
                          os.id_orden_servicio,
                          os.precio_estimado
                   FROM orden o
                   INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                   INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                   LEFT JOIN marca m ON v.id_marca = m.id_marca
                   INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                   INNER JOIN persona p ON c.id_persona = p.id_persona
                   LEFT JOIN orden_servicio os
                          ON os.id_orden = o.id_orden
                         AND os.id_tipo_servicio = ?
                         AND os.estado = 'activo'
                   WHERE o.id_orden = ? AND o.estado != 'eliminado'
                   LIMIT 1";
        $orden = $this->fetchOne($sqlOrd, "ii", [$idTipoServicio, $idOrden]);
        if (!$orden) {
            throw new Exception("Orden ORD-$idOrden no encontrada o inactiva.");
        }

        $sqlServ = "SELECT id_tipo_servicio, nombre, tiempo_estimado, IFNULL(precio, 0) AS precio,
                           GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados
                    FROM tipo_servicio
                    WHERE id_tipo_servicio = ?
                    LIMIT 1";
        $servicio = $this->fetchOne($sqlServ, "i", [$idTipoServicio]);
        if (!$servicio) {
            throw new Exception("Tipo de servicio #$idTipoServicio no encontrado.");
        }

        $horarioDepto = $this->obtenerHorarioDepartamento('Mecánica');

        $sqlEsp = "SELECT se.id_especialidad, esp.nombre, se.es_obligatoria, se.cantidad_mecanicos, se.es_indivisible
                   FROM servicio_especialidad se
                   INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
                   WHERE se.id_tipo_servicio = ? AND esp.estado = 'activo'";
        $rowsEsp = $this->fetchAll($sqlEsp, "i", [$idTipoServicio]);

        $obligatorias = [];
        $opcionales = [];
        $todas = [];
        $cantidadMecanicos = 1;
        $esIndivisible = false;

        foreach ($rowsEsp as $r) {
            $idEsp = (int)$r['id_especialidad'];
            $esObl = (int)$r['es_obligatoria'] === 1;
            $item = [
                'id_especialidad' => $idEsp,
                'nombre' => $r['nombre'],
                'es_obligatoria' => $esObl,
            ];
            $todas[$idEsp] = $item;
            if ($esObl) {
                $obligatorias[$idEsp] = $item;
            } else {
                $opcionales[$idEsp] = $item;
            }
            if ((int)$r['cantidad_mecanicos'] > $cantidadMecanicos) {
                $cantidadMecanicos = (int)$r['cantidad_mecanicos'];
            }
            if ((int)$r['es_indivisible'] === 1) {
                $esIndivisible = true;
            }
        }

        $precioServicio = $orden['precio_estimado'] !== null
            ? (float)$orden['precio_estimado']
            : (float)$servicio['precio'];

        $minutosEstimados = (int)$servicio['minutos_estimados'];
        $finEstimadoProyectado = $this->calcularFechaFinLaborable(new DateTime(), $minutosEstimados, $horarioDepto);

        return [
            'id_orden' => (int)$orden['id_orden'],
            'id_orden_servicio' => $orden['id_orden_servicio'] !== null ? (int)$orden['id_orden_servicio'] : null,
            'id_sucursal' => (int)($orden['id_sucursal'] ?: 1),
            'id_inspeccion' => (int)$orden['id_inspeccion'],
            'id_vehiculo' => (int)$orden['id_vehiculo'],
            'id_marca' => (int)($orden['id_marca'] ?? 0),
            'marca_nombre' => $orden['marca_nombre'],
            'vehiculo_desc' => trim($orden['vehiculo_desc']),
            'cliente_nombre' => trim($orden['cliente_nombre']),
            'id_tipo_servicio' => (int)$servicio['id_tipo_servicio'],
            'nombre_servicio' => $servicio['nombre'],
            'tiempo_estimado' => $servicio['tiempo_estimado'],
            'minutos_estimados' => $minutosEstimados,
            'fecha_fin_estimada_proyectada' => $finEstimadoProyectado->format('Y-m-d H:i:s'),
            'fecha_fin_estimada_proyectada_fmt' => $finEstimadoProyectado->format('d/m/Y h:i A'),
            'precio_servicio' => $precioServicio,
            'id_departamento_mecanica' => $horarioDepto['id_departamento'],
            'jornada_minutos' => (int)$horarioDepto['jornada_minutos'],
            'horario_departamento' => $horarioDepto,
            'especialidades_obligatorias' => $obligatorias,
            'especialidades_opcionales' => $opcionales,
            'especialidades_todas' => $todas,
            'tiene_obligatoria' => !empty($obligatorias),
            'cantidad_mecanicos' => max(1, $cantidadMecanicos),
            'es_indivisible' => $esIndivisible,
        ];
    }

    public function resolverDisponibilidadBahiaTarea(
        int $idSucursal,
        int $idOrden,
        int $idVehiculo,
        int $idTipoServicio,
        int $tiempoEstimadoMin,
        int $idTareaExcluir = 0,
        bool $forUpdate = false
    ): array {
        $lockClause = $forUpdate ? ' FOR UPDATE' : '';

        $rowsEspServ = $this->fetchAll(
            "SELECT se.id_especialidad, esp.nombre
             FROM servicio_especialidad se
             INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
             WHERE se.id_tipo_servicio = ? AND esp.estado = 'activo'",
            "i",
            [$idTipoServicio]
        );
        $tieneEspecialidades = !empty($rowsEspServ);
        $esMecanicaGeneral = false;
        foreach ($rowsEspServ as $re) {
            $norm = strtr(
                mb_strtolower(trim((string)$re['nombre']), 'UTF-8'),
                ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']
            );
            if ((int)$re['id_especialidad'] === 1 || $norm === 'mecanica general') {
                $esMecanicaGeneral = true;
                break;
            }
        }
        $priorizarExpress = ($esMecanicaGeneral && $tiempoEstimadoMin <= 45) ? 1 : 0;

        $sqlBahiaVehiculo = "SELECT b.id_bahia, b.descripcion, b.estado_bahia, b.id_sucursal, b.estado
                             FROM tarea t
                             INNER JOIN orden_servicio os ON os.id_orden_servicio = t.id_orden_servicio
                             INNER JOIN orden o ON o.id_orden = os.id_orden
                             LEFT JOIN inspeccion i ON i.id_inspeccion = o.id_inspeccion
                             INNER JOIN bahia b ON b.id_bahia = t.id_bahia
                             WHERE t.estado = 'activo'
                               AND t.id_bahia IS NOT NULL
                               AND t.id_tarea != ?
                               AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                               AND (
                                   (? > 0 AND i.id_vehiculo = ?)
                                   OR (? <= 0 AND o.id_orden = ?)
                               )
                             ORDER BY t.id_tarea ASC
                             LIMIT 1" . $lockClause;
        $bahiaVehiculo = $this->fetchOne(
            $sqlBahiaVehiculo,
            "iiiii",
            [$idTareaExcluir, $idVehiculo, $idVehiculo, $idVehiculo, $idOrden]
        );

        if ($bahiaVehiculo !== null) {
            $idBahiaActual = (int)$bahiaVehiculo['id_bahia'];
            if ($forUpdate) {
                $bahiaLockRow = $this->fetchOne(
                    "SELECT id_bahia, descripcion, estado_bahia, id_sucursal, estado
                     FROM bahia
                     WHERE id_bahia = ?
                     LIMIT 1
                     FOR UPDATE",
                    "i",
                    [$idBahiaActual]
                );
                if ($bahiaLockRow) {
                    $bahiaVehiculo = $bahiaLockRow;
                }
            }

            $bahiaOperativa = ((int)$bahiaVehiculo['id_sucursal'] === $idSucursal)
                && ($bahiaVehiculo['estado'] === 'activo')
                && ($bahiaVehiculo['estado_bahia'] !== 'Mantenimiento');

            $otroVehEnBahia = $this->fetchOne(
                "SELECT 1
                 FROM tarea t2
                 INNER JOIN orden_servicio os2 ON os2.id_orden_servicio = t2.id_orden_servicio
                 INNER JOIN orden o2 ON o2.id_orden = os2.id_orden
                 LEFT JOIN inspeccion i2 ON i2.id_inspeccion = o2.id_inspeccion
                 WHERE t2.estado = 'activo'
                   AND t2.id_tarea != ?
                   AND t2.id_bahia = ?
                   AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                   AND (
                       (? > 0 AND (i2.id_vehiculo IS NULL OR i2.id_vehiculo != ?))
                       OR (? <= 0 AND o2.id_orden != ?)
                   )
                 LIMIT 1" . $lockClause,
                "iiiiii",
                [$idTareaExcluir, $idBahiaActual, $idVehiculo, $idVehiculo, $idVehiculo, $idOrden]
            );

            $prioCompatible = null;
            if ($tieneEspecialidades) {
                $rowComp = $this->fetchOne(
                    "SELECT MIN(be.prioridad_uso) AS prioridad_uso
                     FROM bahia_especialidad be
                     INNER JOIN servicio_especialidad se ON se.id_especialidad = be.id_especialidad
                     WHERE be.id_bahia = ?
                       AND be.estado = 'activo'
                       AND se.id_tipo_servicio = ?",
                    "ii",
                    [$idBahiaActual, $idTipoServicio]
                );
                if ($rowComp && $rowComp['prioridad_uso'] !== null) {
                    $prioCompatible = (int)$rowComp['prioridad_uso'];
                }
            } else {
                $prioCompatible = 1;
            }

            if ($bahiaOperativa && $otroVehEnBahia === null && $prioCompatible !== null) {
                return [
                    'bahias' => [[
                        'id_bahia' => $idBahiaActual,
                        'descripcion' => $bahiaVehiculo['descripcion'],
                        'estado_bahia' => $bahiaVehiculo['estado_bahia'],
                        'prioridad_uso' => $prioCompatible,
                        'tipo_compatibilidad' => $prioCompatible === 1 ? 'Dedicada' : 'Compatible',
                        'reutilizada' => true,
                    ]],
                    'motivo_espera' => null,
                    'motivo_bloqueo' => null,
                    'bahia_actual_vehiculo' => $idBahiaActual,
                ];
            }

            return [
                'bahias' => [],
                'motivo_espera' => 'Vehiculo en Otra Bahia',
                'motivo_bloqueo' => "El vehículo ya ocupa {$bahiaVehiculo['descripcion']} y este servicio requiere una bahía diferente.",
                'bahia_actual_vehiculo' => $idBahiaActual,
            ];
        }

        if ($tieneEspecialidades) {
            $sqlLibres = "SELECT b.id_bahia,
                                 b.descripcion,
                                 b.estado_bahia,
                                 (SELECT MIN(be.prioridad_uso)
                                  FROM bahia_especialidad be
                                  INNER JOIN servicio_especialidad se ON se.id_especialidad = be.id_especialidad
                                  WHERE be.id_bahia = b.id_bahia
                                    AND be.estado = 'activo'
                                    AND se.id_tipo_servicio = ?) AS prioridad_uso
                          FROM bahia b
                          INNER JOIN departamento d ON b.id_departamento = d.id_departamento
                          WHERE b.id_sucursal = ?
                            AND b.estado = 'activo'
                            AND b.estado_bahia = 'Disponible'
                            AND d.nombre = 'Mecánica'
                            AND d.estado = 'activo'
                            AND EXISTS (
                                SELECT 1
                                FROM bahia_especialidad be2
                                INNER JOIN servicio_especialidad se2 ON se2.id_especialidad = be2.id_especialidad
                                WHERE be2.id_bahia = b.id_bahia
                                  AND be2.estado = 'activo'
                                  AND se2.id_tipo_servicio = ?
                            )
                            AND NOT EXISTS (
                                SELECT 1
                                FROM tarea t
                                INNER JOIN orden_servicio os ON os.id_orden_servicio = t.id_orden_servicio
                                INNER JOIN orden o ON o.id_orden = os.id_orden
                                LEFT JOIN inspeccion i ON i.id_inspeccion = o.id_inspeccion
                                WHERE t.id_bahia = b.id_bahia
                                  AND t.estado = 'activo'
                                  AND t.id_tarea != ?
                                  AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                                  AND (
                                      (? > 0 AND (i.id_vehiculo IS NULL OR i.id_vehiculo != ?))
                                      OR (? <= 0 AND o.id_orden != ?)
                                  )
                            )
                          ORDER BY
                              CASE WHEN ? = 1 AND (b.descripcion LIKE '%M6%' OR b.descripcion LIKE '%Express%') THEN 0 ELSE 1 END ASC,
                              prioridad_uso ASC,
                              b.id_bahia ASC" . $lockClause;
            $rowsLibres = $this->fetchAll(
                $sqlLibres,
                "iiiiiiiii",
                [
                    $idTipoServicio,
                    $idSucursal,
                    $idTipoServicio,
                    $idTareaExcluir,
                    $idVehiculo,
                    $idVehiculo,
                    $idVehiculo,
                    $idOrden,
                    $priorizarExpress,
                ]
            );
        } else {
            $sqlLibres = "SELECT b.id_bahia, b.descripcion, b.estado_bahia, 1 AS prioridad_uso
                          FROM bahia b
                          INNER JOIN departamento d ON b.id_departamento = d.id_departamento
                          WHERE b.id_sucursal = ?
                            AND b.estado = 'activo'
                            AND b.estado_bahia = 'Disponible'
                            AND d.nombre = 'Mecánica'
                            AND d.estado = 'activo'
                            AND NOT EXISTS (
                                SELECT 1
                                FROM tarea t
                                INNER JOIN orden_servicio os ON os.id_orden_servicio = t.id_orden_servicio
                                INNER JOIN orden o ON o.id_orden = os.id_orden
                                LEFT JOIN inspeccion i ON i.id_inspeccion = o.id_inspeccion
                                WHERE t.id_bahia = b.id_bahia
                                  AND t.estado = 'activo'
                                  AND t.id_tarea != ?
                                  AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                                  AND (
                                      (? > 0 AND (i.id_vehiculo IS NULL OR i.id_vehiculo != ?))
                                      OR (? <= 0 AND o.id_orden != ?)
                                  )
                            )
                          ORDER BY b.id_bahia ASC" . $lockClause;
            $rowsLibres = $this->fetchAll(
                $sqlLibres,
                "iiiiii",
                [$idSucursal, $idTareaExcluir, $idVehiculo, $idVehiculo, $idVehiculo, $idOrden]
            );
        }

        $bahias = [];
        foreach ($rowsLibres as $row) {
            $prio = (int)($row['prioridad_uso'] ?? 1);
            $bahias[] = [
                'id_bahia' => (int)$row['id_bahia'],
                'descripcion' => $row['descripcion'],
                'estado_bahia' => $row['estado_bahia'],
                'prioridad_uso' => $prio,
                'tipo_compatibilidad' => $prio === 1 ? 'Dedicada' : 'Compatible',
                'reutilizada' => false,
            ];
        }

        if (empty($bahias)) {
            return [
                'bahias' => [],
                'motivo_espera' => 'Sin Bahia Mecanica',
                'motivo_bloqueo' => 'No hay bahías compatibles libres para este servicio en la sucursal.',
                'bahia_actual_vehiculo' => null,
            ];
        }

        return [
            'bahias' => $bahias,
            'motivo_espera' => null,
            'motivo_bloqueo' => null,
            'bahia_actual_vehiculo' => null,
        ];
    }

    public function buscarBahiasDisponiblesMecanica(
        int $idSucursal,
        ?int $idOrdenActual = null,
        bool $forUpdate = false,
        int $idTipoServicio = 0,
        int $tiempoEstimadoMin = 30,
        int $idVehiculo = 0,
        int $idTareaExcluir = 0
    ): array {
        if ($idTipoServicio > 0 && $idOrdenActual !== null && $idOrdenActual > 0) {
            $res = $this->resolverDisponibilidadBahiaTarea(
                $idSucursal,
                $idOrdenActual,
                $idVehiculo,
                $idTipoServicio,
                $tiempoEstimadoMin,
                $idTareaExcluir,
                $forUpdate
            );
            return $res['bahias'];
        }

        $lockClause = $forUpdate ? ' FOR UPDATE' : '';
        $sqlLibres = "SELECT b.id_bahia, b.descripcion, b.estado_bahia
                      FROM bahia b
                      INNER JOIN departamento d ON b.id_departamento = d.id_departamento
                      WHERE b.id_sucursal = ?
                        AND b.estado = 'activo'
                        AND b.estado_bahia = 'Disponible'
                        AND d.nombre = 'Mecánica'
                        AND d.estado = 'activo'
                        AND NOT EXISTS (
                            SELECT 1
                            FROM tarea t
                            WHERE t.id_bahia = b.id_bahia
                              AND t.estado = 'activo'
                              AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                        )
                      ORDER BY b.id_bahia ASC" . $lockClause;
        $rowsLibres = $this->fetchAll($sqlLibres, "i", [$idSucursal]);
        $bahias = [];
        foreach ($rowsLibres as $row) {
            $bahias[] = [
                'id_bahia' => (int)$row['id_bahia'],
                'descripcion' => $row['descripcion'],
                'estado_bahia' => $row['estado_bahia'],
                'prioridad_uso' => 1,
                'tipo_compatibilidad' => 'Compatible',
                'reutilizada' => false,
            ];
        }
        return $bahias;
    }

    public function evaluarCandidatos(
        int $idOrden,
        int $idTipoServicio,
        ?int $idTareaExcluir = null,
        array $empleadosExcluidos = []
    ): array {
        $regla = $this->obtenerReglaActiva();
        $ctx = $this->obtenerContextoServicioOrden($idOrden, $idTipoServicio);
        $config = $this->obtenerConfiguracionTaller($ctx['id_sucursal']);
        $excluirId = $idTareaExcluir ?? 0;
        $dispBahia = $this->resolverDisponibilidadBahiaTarea(
            $ctx['id_sucursal'],
            $idOrden,
            $ctx['id_vehiculo'],
            $idTipoServicio,
            $ctx['minutos_estimados'],
            $excluirId,
            false
        );
        $bahias = $dispBahia['bahias'];
        $mapaExcluidos = array_fill_keys(array_map('intval', $empleadosExcluidos), true);

        $sqlBase = "SELECT e.id_empleado,
                           CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_completo,
                           pu.nombre AS puesto,
                           s.sueldo,
                           e.fecha_creacion,
                           MIN(es.fecha_inicio) AS fecha_inicio_sucursal
                    FROM empleado e
                    INNER JOIN persona p ON e.id_persona = p.id_persona
                    INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto
                        AND pu.estado = 'activo'
                        AND pu.nombre IN ('Mecanico', 'Tec. Mecanica')
                    INNER JOIN departamento d ON pu.id_departamento = d.id_departamento
                        AND d.nombre = 'Mecánica'
                        AND d.estado = 'activo'
                    INNER JOIN sueldo s ON e.id_sueldo = s.id_sueldo
                    INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
                    WHERE e.estado = 'activo'
                      AND es.id_sucursal = ?
                      AND es.estado = 'activo'
                      AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
                    GROUP BY e.id_empleado, p.nombre, p.apellido_p, pu.nombre, s.sueldo, e.fecha_creacion";
        $empleados = $this->fetchAll($sqlBase, "i", [$ctx['id_sucursal']]);

        $candidatos = [];
        $descartados = [];

        if ($excluirId > 0) {
            $rowsRech = $this->fetchAll(
                "SELECT id_empleado
                 FROM tarea_mecanico
                 WHERE id_tarea = ?
                   AND estado_participacion IN ('Rechazado', 'Timeout')",
                "i",
                [$excluirId]
            );
            foreach ($rowsRech as $rr) {
                $mapaExcluidos[(int)$rr['id_empleado']] = true;
            }
        }

        $descartadosPorEspecialidad = 0;
        $descartadosPorDisponibilidad = 0;

        foreach ($empleados as $emp) {
            $idEmp = (int)$emp['id_empleado'];
            if (isset($mapaExcluidos[$idEmp])) {
                $descartadosPorDisponibilidad++;
                $descartados[] = [
                    'id_empleado' => $idEmp,
                    'nombre_completo' => trim($emp['nombre_completo']),
                    'puesto' => $emp['puesto'],
                    'motivo' => 'Excluido por rechazo o vencimiento de confirmación',
                ];
                continue;
            }

            $filtro = $this->evaluarFiltroDuroEmpleado($idEmp, $ctx, $config, $excluirId);

            if (!$filtro['elegible']) {
                if (!empty($filtro['por_especialidad'])) {
                    $descartadosPorEspecialidad++;
                } else {
                    $descartadosPorDisponibilidad++;
                }
                $descartados[] = [
                    'id_empleado' => $idEmp,
                    'nombre_completo' => trim($emp['nombre_completo']),
                    'puesto' => $emp['puesto'],
                    'motivo' => $filtro['motivo'],
                ];
                continue;
            }

            $metricas = $this->calcularMetricasCandidato(
                $idEmp,
                $emp,
                $filtro['especialidades_empleado'],
                $filtro['especialidades_nombres'],
                $ctx,
                $regla
            );
            $candidatos[] = array_merge([
                'id_empleado' => $idEmp,
                'nombre_completo' => trim($emp['nombre_completo']),
                'puesto' => $emp['puesto'],
                'sueldo' => (float)$emp['sueldo'],
                'en_pausa_prolongada' => $filtro['en_pausa_prolongada'],
                'especialidades' => array_values($filtro['especialidades_nombres']),
            ], $metricas);
        }

        $tieneObligatoria = $ctx['tiene_obligatoria'];
        usort($candidatos, function (array $a, array $b) use ($tieneObligatoria): int {
            $diffScore = round($b['puntaje_calculado'], 2) <=> round($a['puntaje_calculado'], 2);
            if ($diffScore !== 0) {
                return $diffScore;
            }

            $diffInactivo = $b['segundos_inactivo'] <=> $a['segundos_inactivo'];
            if ($diffInactivo !== 0) {
                return $diffInactivo;
            }

            $diffSueldo = $tieneObligatoria
                ? ($b['sueldo'] <=> $a['sueldo'])
                : ($a['sueldo'] <=> $b['sueldo']);
            if ($diffSueldo !== 0) {
                return $diffSueldo;
            }

            return $a['id_empleado'] <=> $b['id_empleado'];
        });

        $cantRequerida = $ctx['cantidad_mecanicos'];
        $hayBahia = !empty($bahias);
        $cumpleCupo = $ctx['es_indivisible']
            ? (count($candidatos) >= $cantRequerida)
            : (count($candidatos) >= 1);
        $elegibleAsignar = $hayBahia && $cumpleCupo;

        $motivoBloqueo = null;
        $motivoEsperaCola = null;
        if (!$hayBahia) {
            $motivoBloqueo = $dispBahia['motivo_bloqueo'] ?? "No hay bahías compatibles disponibles para este servicio en la sucursal.";
            $motivoEsperaCola = $dispBahia['motivo_espera'] ?? 'Sin Bahia Mecanica';
        } elseif (!$cumpleCupo) {
            if ($ctx['tiene_obligatoria'] && $descartadosPorEspecialidad > 0 && $descartadosPorDisponibilidad === 0) {
                $motivoEsperaCola = 'Sin Especialista';
            } elseif ($ctx['tiene_obligatoria'] && !$this->existeEspecialistaEnSucursal($ctx['id_sucursal'], array_keys($ctx['especialidades_obligatorias']))) {
                $motivoEsperaCola = 'Sin Especialista';
            } else {
                $motivoEsperaCola = $ctx['tiene_obligatoria'] && $descartadosPorEspecialidad > 0
                    ? 'Sin Especialista'
                    : 'Sin Mecanico Disponible';
            }
            $motivoBloqueo = $ctx['es_indivisible']
                ? "El servicio es indivisible y requiere {$cantRequerida} mecánicos elegibles (disponibles: " . count($candidatos) . ")."
                : ($motivoEsperaCola === 'Sin Especialista'
                    ? "No hay especialista disponible con la especialidad obligatoria requerida."
                    : "Ningún mecánico de piso supera el filtro duro de disponibilidad.");
        }

        $topSeleccionar = $elegibleAsignar ? min($cantRequerida, count($candidatos)) : 0;
        foreach ($candidatos as $idx => &$cand) {
            $cand['posicion'] = $idx + 1;
            $cand['seleccionado'] = ($idx < $topSeleccionar);
            $cand['rol_sugerido'] = ($idx === 0) ? 'Principal' : 'Auxiliar';
        }
        unset($cand);

        return [
            'elegible_asignar' => $elegibleAsignar,
            'motivo_bloqueo' => $motivoBloqueo,
            'motivo_espera_cola' => $motivoEsperaCola,
            'regla' => $regla,
            'configuracion' => $config,
            'contexto' => $ctx,
            'bahia_sugerida' => $bahias[0] ?? null,
            'bahias_disponibles' => $bahias,
            'candidatos' => $candidatos,
            'descartados' => $descartados,
        ];
    }

    private function existeEspecialistaEnSucursal(int $idSucursal, array $idsEspObligatorias): bool
    {
        if (empty($idsEspObligatorias)) {
            return true;
        }
        $placeholders = implode(',', array_fill(0, count($idsEspObligatorias), '?'));
        $types = 'i' . str_repeat('i', count($idsEspObligatorias)) . 'i';
        $sql = "SELECT e.id_empleado
                FROM empleado e
                INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto
                    AND pu.estado = 'activo'
                    AND pu.nombre IN ('Mecanico', 'Tec. Mecanica')
                INNER JOIN departamento d ON pu.id_departamento = d.id_departamento
                    AND d.nombre = 'Mecánica'
                    AND d.estado = 'activo'
                INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
                    AND es.id_sucursal = ?
                    AND es.estado = 'activo'
                    AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
                INNER JOIN empleado_especialidad ee ON e.id_empleado = ee.id_empleado
                    AND ee.estado = 'activo'
                    AND ee.id_especialidad IN ($placeholders)
                WHERE e.estado = 'activo'
                GROUP BY e.id_empleado
                HAVING COUNT(DISTINCT ee.id_especialidad) >= ?
                LIMIT 1";
        $params = array_merge([$idSucursal], $idsEspObligatorias, [count($idsEspObligatorias)]);
        return $this->fetchOne($sql, $types, $params) !== null;
    }

    private function evaluarFiltroDuroEmpleado(
        int $idEmpleado,
        array $ctx,
        array $config,
        int $excluirTarea
    ): array {
        $sqlPerm = "SELECT 1
                    FROM permiso_empleado
                    WHERE id_empleado = ?
                      AND estado = 'activo'
                      AND (fecha_inicio IS NULL OR fecha_inicio <= CURDATE())
                      AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())
                    LIMIT 1";
        if ($this->fetchOne($sqlPerm, "i", [$idEmpleado]) !== null) {
            return ['elegible' => false, 'motivo' => 'Permiso activo en la fecha actual', 'por_especialidad' => false];
        }

        $sqlBloq = "SELECT t.estado_tarea, ts.nombre AS servicio
                    FROM tarea_mecanico tm
                    INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                    INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                    INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                    WHERE tm.id_empleado = ?
                      AND tm.estado = 'activo'
                      AND t.estado = 'activo'
                      AND t.id_tarea != ?
                      AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Listo_Reanudar')
                    LIMIT 1";
        $rowBloq = $this->fetchOne($sqlBloq, "ii", [$idEmpleado, $excluirTarea]);
        if ($rowBloq) {
            return [
                'elegible' => false,
                'motivo' => "Ocupado en estado {$rowBloq['estado_tarea']} ({$rowBloq['servicio']})",
                'por_especialidad' => false,
            ];
        }

        $sqlTiempoAbierto = "SELECT 1
                             FROM registro_tiempos rt
                             INNER JOIN tarea t ON rt.id_tarea = t.id_tarea
                             INNER JOIN tarea_mecanico tm ON t.id_tarea = tm.id_tarea
                             WHERE tm.id_empleado = ?
                               AND tm.estado = 'activo'
                               AND t.estado = 'activo'
                               AND t.id_tarea != ?
                               AND rt.estado = 'activo'
                               AND rt.hora_fin IS NULL
                             LIMIT 1";
        if ($this->fetchOne($sqlTiempoAbierto, "ii", [$idEmpleado, $excluirTarea]) !== null) {
            return [
                'elegible' => false,
                'motivo' => 'Posee un tramo de tiempo abierto (hora_fin IS NULL)',
                'por_especialidad' => false,
            ];
        }

        $sqlPausaProl = "SELECT t.id_tarea
                         FROM tarea_mecanico tm
                         INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                         WHERE tm.id_empleado = ?
                           AND tm.estado = 'activo'
                           AND t.estado = 'activo'
                           AND t.id_tarea != ?
                           AND t.estado_tarea = 'Pausado_Prolongada'
                         LIMIT 1";
        $enPausaProlongada = $this->fetchOne($sqlPausaProl, "ii", [$idEmpleado, $excluirTarea]) !== null;

        $topePausaProl = (int)$config['tope_min_pausa_prol'];
        if ($enPausaProlongada && $ctx['minutos_estimados'] > $topePausaProl) {
            return [
                'elegible' => false,
                'motivo' => "Liberado por pausa prolongada: servicio de {$ctx['minutos_estimados']} min excede tope de {$topePausaProl} min",
                'por_especialidad' => false,
            ];
        }

        $sqlEsp = "SELECT ee.id_especialidad, esp.nombre
                   FROM empleado_especialidad ee
                   INNER JOIN especialidad esp ON ee.id_especialidad = esp.id_especialidad
                   WHERE ee.id_empleado = ? AND ee.estado = 'activo' AND esp.estado = 'activo'";
        $rowsEsp = $this->fetchAll($sqlEsp, "i", [$idEmpleado]);

        $empEspIds = [];
        $empEspNombres = [];
        foreach ($rowsEsp as $r) {
            $idE = (int)$r['id_especialidad'];
            $empEspIds[$idE] = true;
            $empEspNombres[$idE] = $r['nombre'];
        }

        foreach ($ctx['especialidades_obligatorias'] as $idObl => $infoObl) {
            if (!isset($empEspIds[$idObl])) {
                return [
                    'elegible' => false,
                    'motivo' => "Falta especialidad obligatoria: {$infoObl['nombre']}",
                    'por_especialidad' => true,
                ];
            }
        }

        return [
            'elegible' => true,
            'en_pausa_prolongada' => $enPausaProlongada,
            'especialidades_empleado' => $empEspIds,
            'especialidades_nombres' => $empEspNombres,
            'por_especialidad' => false,
        ];
    }

    private function calcularMetricasCandidato(
        int $idEmp,
        array $empRow,
        array $empEspIds,
        array $empEspNombres,
        array $ctx,
        array $regla
    ): array {
        $mEspecialidad = $this->calcularMetricaEspecialidad($empEspIds, $empEspNombres, $ctx);
        $calidadInfo = $this->calcularMetricaCalidad($idEmp);
        $eficienciaInfo = $this->calcularMetricaEficiencia($idEmp);
        $equidadInfo = $this->calcularMetricaEquidad($idEmp, $ctx['jornada_minutos'], $ctx['horario_departamento']);
        $expServicioInfo = $this->calcularMetricaExpServicio($idEmp, $ctx['id_tipo_servicio']);
        $marcaInfo = $this->calcularMetricaMarcaVehiculo($idEmp, $ctx);
        $csatInfo = $this->calcularMetricaCsat($idEmp);
        $confiabilidadInfo = $this->calcularMetricaConfiabilidad($idEmp);
        $ajusteJornadaInfo = $this->calcularMetricaAjusteJornada(
            $ctx['minutos_estimados'],
            $eficienciaInfo['ratio'],
            $ctx['horario_departamento']
        );
        $constanciaInfo = $this->calcularMetricaConstancia(
            $idEmp,
            $ctx['id_sucursal'],
            $empRow['fecha_inicio_sucursal'] ?? null
        );
        $inactividadInfo = $this->obtenerInactividad($idEmp, $empRow['fecha_creacion']);

        $mCalidad = $calidadInfo['puntaje'];
        $mEficiencia = $eficienciaInfo['puntaje'];
        $mEquidad = $equidadInfo['puntaje'];
        $mExpServicio = $expServicioInfo['puntaje'];
        $mMarcaVeh = $marcaInfo['puntaje'];
        $mCsat = $csatInfo['puntaje'];
        $mConfiabilidad = $confiabilidadInfo['puntaje'];
        $mAjusteJornada = $ajusteJornadaInfo['puntaje'];
        $mConstancia = $constanciaInfo['puntaje'];

        $sumaPesos = $regla['w_especialidad']
                   + $regla['w_calidad']
                   + $regla['w_eficiencia']
                   + $regla['w_equidad']
                   + $regla['w_exp_servicio']
                   + $regla['w_marca_veh']
                   + $regla['w_csat']
                   + $regla['w_confiabilidad']
                   + $regla['w_ajuste_jornada']
                   + $regla['w_constancia'];
        if ($sumaPesos <= 0) {
            $sumaPesos = 1.0;
        }

        $puntajeTotal = (
            ($mEspecialidad * $regla['w_especialidad']) +
            ($mCalidad * $regla['w_calidad']) +
            ($mEficiencia * $regla['w_eficiencia']) +
            ($mEquidad * $regla['w_equidad']) +
            ($mExpServicio * $regla['w_exp_servicio']) +
            ($mMarcaVeh * $regla['w_marca_veh']) +
            ($mCsat * $regla['w_csat']) +
            ($mConfiabilidad * $regla['w_confiabilidad']) +
            ($mAjusteJornada * $regla['w_ajuste_jornada']) +
            ($mConstancia * $regla['w_constancia'])
        ) / $sumaPesos;

        return [
            'puntaje_calculado' => round($puntajeTotal, 2),
            'metricas' => [
                'Pe' => round($mEspecialidad, 2),
                'Pq' => round($mCalidad, 2),
                'Pt' => round($mEficiencia, 2),
                'Pb' => round($mEquidad, 2),
                'Pr' => round($mExpServicio, 2),
                'Pm' => round($mMarcaVeh, 2),
                'Ps' => round($mCsat, 2),
                'Pc' => round($mConfiabilidad, 2),
                'Ph' => round($mAjusteJornada, 2),
                'Pa' => round($mConstancia, 2),
                'especialidad' => round($mEspecialidad, 2),
                'calidad' => round($mCalidad, 2),
                'eficiencia' => round($mEficiencia, 2),
                'equidad' => round($mEquidad, 2),
                'experiencia_servicio' => round($mExpServicio, 2),
                'experiencia_marca' => round($mMarcaVeh, 2),
                'csat' => round($mCsat, 2),
                'confiabilidad' => round($mConfiabilidad, 2),
                'ajuste_jornada' => round($mAjusteJornada, 2),
                'constancia' => round($mConstancia, 2),
            ],
            'detalle_metricas' => [
                'reclamos_90d' => $calidadInfo['reclamos_90d'],
                'completados_90d' => $calidadInfo['completados_90d'],
                'ratio_eficiencia' => $eficienciaInfo['ratio'],
                'minutos_estimados_90d' => $eficienciaInfo['minutos_estimados_90d'],
                'minutos_reales_90d' => $eficienciaInfo['minutos_reales_90d'],
                'minutos_trabajados_hoy' => $equidadInfo['minutos_hoy'],
                'jornada_minutos' => $ctx['jornada_minutos'],
                'exitos_servicio_180d' => $expServicioInfo['exitos_180d'],
                'total_servicio_180d' => $expServicioInfo['total_180d'],
                'trabajos_marca' => $marcaInfo['trabajos_marca'],
                'atendio_vehiculo_antes' => $marcaInfo['atendio_vehiculo_antes'],
                'respuestas_csat' => $csatInfo['total_respuestas'],
                'confirmadas_90d' => $confiabilidadInfo['confirmadas_90d'],
                'rechazos_timeouts_90d' => $confiabilidadInfo['fallidas_90d'],
                'pausas_cortas_90d' => $confiabilidadInfo['pausas_cortas_90d'],
                'duracion_ajustada_min' => $ajusteJornadaInfo['duracion_ajustada_min'],
                'minutos_restantes_hoy' => $ajusteJornadaInfo['minutos_restantes_hoy'],
                'meses_antiguedad' => $constanciaInfo['meses_activos'],
                'dias_permiso_90d' => $constanciaInfo['dias_permiso_90d'],
            ],
            'segundos_inactivo' => $inactividadInfo['segundos'],
            'ultimo_cierre' => $inactividadInfo['ultimo_cierre'],
        ];
    }

    private function calcularMetricaEspecialidad(array $empEspIds, array $empEspNombres, array $ctx): float
    {
        $todas = $ctx['especialidades_todas'];
        $poseeMecanicaGeneral = false;
        foreach ($empEspNombres as $idE => $nombreEsp) {
            $norm = strtr(
                mb_strtolower(trim($nombreEsp), 'UTF-8'),
                ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']
            );
            if ($idE === 1 || $norm === 'mecanica general') {
                $poseeMecanicaGeneral = true;
                break;
            }
        }

        if (empty($todas)) {
            return $poseeMecanicaGeneral ? 75.0 : 0.0;
        }

        $coincidenciasExactas = 0;
        foreach ($todas as $idEsp => $_) {
            if (isset($empEspIds[$idEsp])) {
                $coincidenciasExactas++;
            }
        }

        if ($coincidenciasExactas === count($todas)) {
            return 100.0;
        }

        if ($coincidenciasExactas > 0 && !$ctx['tiene_obligatoria']) {
            return 100.0;
        }

        if (!$ctx['tiene_obligatoria'] && $poseeMecanicaGeneral) {
            return 75.0;
        }

        return 0.0;
    }

    private function calcularMetricaCalidad(int $idEmp): array
    {
        $sqlReclamos = "SELECT COUNT(DISTINCT rg.id_reclamo) AS reclamos
                        FROM reclamo_garantia rg
                        INNER JOIN orden_servicio os ON rg.id_item_afectado = os.id_orden_servicio
                        INNER JOIN tarea t ON t.id_orden_servicio = os.id_orden_servicio
                            AND t.estado_tarea = 'Completado'
                            AND t.estado = 'activo'
                        INNER JOIN tarea_mecanico tm ON tm.id_tarea = t.id_tarea
                            AND tm.estado = 'activo'
                            AND tm.estado_participacion = 'Completado'
                        WHERE tm.id_empleado = ?
                          AND rg.tipo_item = 'servicio'
                          AND rg.estado_reclamo = 'Aprobado'
                          AND rg.estado = 'activo'
                          AND rg.fecha_reclamo >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $rowR = $this->fetchOne($sqlReclamos, "i", [$idEmp]);
        $reclamos = (int)($rowR['reclamos'] ?? 0);

        $sqlComp = "SELECT COUNT(DISTINCT t.id_tarea) AS total
                    FROM tarea_mecanico tm
                    INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                    WHERE tm.id_empleado = ?
                      AND tm.estado = 'activo'
                      AND tm.estado_participacion = 'Completado'
                      AND t.estado = 'activo'
                      AND t.estado_tarea = 'Completado'
                      AND COALESCE(t.fecha_fin_real, t.fecha_asignacion) >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $rowC = $this->fetchOne($sqlComp, "i", [$idEmp]);
        $completados = (int)($rowC['total'] ?? 0);

        if ($completados === 0 && $reclamos === 0) {
            return ['puntaje' => 85.0, 'reclamos_90d' => 0, 'completados_90d' => 0];
        }

        if ($reclamos === 0) {
            return ['puntaje' => 100.0, 'reclamos_90d' => 0, 'completados_90d' => $completados];
        }

        $scoreConteo = max(0.0, 100.0 - ($reclamos * 35.0));
        $scoreTasa = $completados > 0
            ? max(0.0, (1.0 - ($reclamos / $completados)) * 100.0)
            : $scoreConteo;

        return [
            'puntaje' => min($scoreConteo, $scoreTasa),
            'reclamos_90d' => $reclamos,
            'completados_90d' => $completados,
        ];
    }

    private function calcularMetricaEficiencia(int $idEmp): array
    {
        $sql = "SELECT IFNULL(SUM(t.tiempo_estimado_min), 0) AS min_estimados,
                       IFNULL(SUM(t.tiempo_real_min), 0) AS min_reales
                FROM tarea_mecanico tm
                INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                WHERE tm.id_empleado = ?
                  AND tm.estado = 'activo'
                  AND tm.estado_participacion = 'Completado'
                  AND t.estado = 'activo'
                  AND t.estado_tarea = 'Completado'
                  AND t.tiempo_real_min > 0
                  AND COALESCE(t.fecha_fin_real, t.fecha_asignacion) >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $row = $this->fetchOne($sql, "i", [$idEmp]);

        $totalEstimado = (float)($row['min_estimados'] ?? 0);
        $totalReal = (float)($row['min_reales'] ?? 0);

        if ($totalReal <= 0) {
            return [
                'puntaje' => 80.0,
                'ratio' => null,
                'minutos_estimados_90d' => 0,
                'minutos_reales_90d' => 0,
            ];
        }

        $ratio = $totalEstimado / $totalReal;
        $puntaje = max(0.0, min(100.0, 100.0 * $ratio));

        return [
            'puntaje' => $puntaje,
            'ratio' => round($ratio, 3),
            'minutos_estimados_90d' => (int)$totalEstimado,
            'minutos_reales_90d' => (int)$totalReal,
        ];
    }

    private function calcularMetricaEquidad(int $idEmp, int $jornadaMinutos, array $horarioDepto): array
    {
        $sql = "SELECT rt.hora_inicio, IFNULL(rt.hora_fin, NOW()) AS hora_fin_ef
                FROM tarea_mecanico tm
                INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                INNER JOIN registro_tiempos rt ON t.id_tarea = rt.id_tarea
                WHERE tm.id_empleado = ?
                  AND tm.estado = 'activo'
                  AND t.estado = 'activo'
                  AND rt.estado = 'activo'
                  AND rt.hora_inicio IS NOT NULL
                  AND IFNULL(rt.hora_fin, NOW()) >= TIMESTAMP(CURDATE(), '00:00:00')
                  AND rt.hora_inicio <= TIMESTAMP(CURDATE(), '23:59:59')";
        $rows = $this->fetchAll($sql, "i", [$idEmp]);

        $inicioHoy = new DateTime('today 00:00:00');
        $finHoy = new DateTime('today 23:59:59');
        $minHoy = 0;

        foreach ($rows as $row) {
            $ini = new DateTime($row['hora_inicio']);
            $fin = new DateTime($row['hora_fin_ef']);
            if ($ini < $inicioHoy) {
                $ini = clone $inicioHoy;
            }
            if ($fin > $finHoy) {
                $fin = clone $finHoy;
            }
            $minHoy += $this->calcularMinutosLaborables($ini, $fin, $horarioDepto);
        }

        if ($minHoy <= 0) {
            return ['puntaje' => 100.0, 'minutos_hoy' => 0];
        }

        $jornada = max(60, $jornadaMinutos);
        $puntaje = max(0.0, min(100.0, (1.0 - ($minHoy / $jornada)) * 100.0));

        return [
            'puntaje' => $puntaje,
            'minutos_hoy' => $minHoy,
        ];
    }

    private function calcularMetricaExpServicio(int $idEmp, int $idTipoServicio): array
    {
        $sql = "SELECT COUNT(DISTINCT t.id_tarea) AS total_180d,
                       COUNT(DISTINCT CASE WHEN rg.id_reclamo IS NULL THEN t.id_tarea END) AS exitos_180d
                FROM tarea_mecanico tm
                INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                LEFT JOIN reclamo_garantia rg
                       ON rg.id_item_afectado = os.id_orden_servicio
                      AND rg.tipo_item = 'servicio'
                      AND rg.estado_reclamo = 'Aprobado'
                      AND rg.estado = 'activo'
                WHERE tm.id_empleado = ?
                  AND tm.estado = 'activo'
                  AND tm.estado_participacion = 'Completado'
                  AND t.estado = 'activo'
                  AND t.estado_tarea = 'Completado'
                  AND os.id_tipo_servicio = ?
                  AND COALESCE(t.fecha_fin_real, t.fecha_asignacion) >= DATE_SUB(NOW(), INTERVAL 180 DAY)";
        $row = $this->fetchOne($sql, "ii", [$idEmp, $idTipoServicio]);

        $total = (int)($row['total_180d'] ?? 0);
        $exitos = (int)($row['exitos_180d'] ?? 0);

        if ($total === 0) {
            return ['puntaje' => 50.0, 'exitos_180d' => 0, 'total_180d' => 0];
        }

        $puntaje = min(100.0, 40.0 + (12.0 * $exitos));
        return [
            'puntaje' => $puntaje,
            'exitos_180d' => $exitos,
            'total_180d' => $total,
        ];
    }

    private function calcularMetricaMarcaVehiculo(int $idEmp, array $ctx): array
    {
        $trabajosMarca = 0;
        if ($ctx['id_marca'] > 0) {
            $sqlMarca = "SELECT COUNT(DISTINCT t.id_tarea) AS total
                         FROM tarea_mecanico tm
                         INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                         INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                         INNER JOIN orden o ON os.id_orden = o.id_orden AND o.estado != 'eliminado'
                         INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                         INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                         WHERE tm.id_empleado = ?
                           AND tm.estado = 'activo'
                           AND tm.estado_participacion = 'Completado'
                           AND t.estado = 'activo'
                           AND t.estado_tarea = 'Completado'
                           AND v.id_marca = ?";
            $rowM = $this->fetchOne($sqlMarca, "ii", [$idEmp, $ctx['id_marca']]);
            $trabajosMarca = (int)($rowM['total'] ?? 0);
        }

        $sqlVeh = "SELECT 1
                   FROM tarea_mecanico tm
                   INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                   INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                   INNER JOIN orden o ON os.id_orden = o.id_orden AND o.estado != 'eliminado'
                   INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                   WHERE tm.id_empleado = ?
                     AND tm.estado = 'activo'
                     AND tm.estado_participacion = 'Completado'
                     AND t.estado = 'activo'
                     AND t.estado_tarea = 'Completado'
                     AND i.id_vehiculo = ?
                     AND o.id_orden != ?
                   LIMIT 1";
        $atendioAntes = $this->fetchOne($sqlVeh, "iii", [$idEmp, $ctx['id_vehiculo'], $ctx['id_orden']]) !== null;

        if ($trabajosMarca === 0 && !$atendioAntes) {
            return [
                'puntaje' => 50.0,
                'trabajos_marca' => 0,
                'atendio_vehiculo_antes' => false,
            ];
        }

        $baseMarca = min(85.0, 50.0 + ($trabajosMarca * 7.0));
        $bono = $atendioAntes ? 15.0 : 0.0;

        return [
            'puntaje' => min(100.0, $baseMarca + $bono),
            'trabajos_marca' => $trabajosMarca,
            'atendio_vehiculo_antes' => $atendioAntes,
        ];
    }

    private function calcularMetricaCsat(int $idEmp): array
    {
        $sql = "SELECT ep.tipo_respuesta, erd.valor_respuesta
                FROM encuesta_resultado_detalle erd
                INNER JOIN encuesta_pregunta ep ON erd.id_pregunta = ep.id_pregunta
                INNER JOIN encuesta_resultado_master erm ON erd.id_resultado_master = erm.id_resultado_master
                WHERE ep.tipo_respuesta IN ('Escala', 'Si/No')
                  AND erm.fecha_registro >= DATE_SUB(NOW(), INTERVAL 90 DAY)
                  AND EXISTS (
                      SELECT 1
                      FROM orden_servicio os
                      INNER JOIN tarea t ON os.id_orden_servicio = t.id_orden_servicio
                      INNER JOIN tarea_mecanico tm ON t.id_tarea = tm.id_tarea
                      WHERE os.id_orden = erm.id_orden
                        AND os.estado = 'activo'
                        AND t.estado = 'activo'
                        AND t.estado_tarea = 'Completado'
                        AND tm.estado = 'activo'
                        AND tm.estado_participacion = 'Completado'
                        AND tm.id_empleado = ?
                  )";
        $rows = $this->fetchAll($sql, "i", [$idEmp]);

        $valores = [];
        foreach ($rows as $row) {
            $raw = trim((string)($row['valor_respuesta'] ?? ''));
            if ($raw === '') {
                continue;
            }
            if ($row['tipo_respuesta'] === 'Escala' && is_numeric($raw)) {
                $num = (float)$raw;
                $norm = $num <= 5.0
                    ? (($num - 1.0) / 4.0) * 100.0
                    : ($num / 10.0) * 100.0;
                $valores[] = max(0.0, min(100.0, $norm));
            } elseif ($row['tipo_respuesta'] === 'Si/No') {
                $lower = mb_strtolower($raw, 'UTF-8');
                if (in_array($lower, ['si', 'sí', '1', 'true', 's'], true)) {
                    $valores[] = 100.0;
                } elseif (in_array($lower, ['no', '0', 'false', 'n'], true)) {
                    $valores[] = 0.0;
                }
            }
        }

        if (empty($valores)) {
            return ['puntaje' => 80.0, 'total_respuestas' => 0];
        }

        return [
            'puntaje' => array_sum($valores) / count($valores),
            'total_respuestas' => count($valores),
        ];
    }

    private function calcularMetricaConfiabilidad(int $idEmp): array
    {
        $sqlPart = "SELECT SUM(CASE WHEN tm.estado_participacion IN ('Confirmado', 'Completado') THEN 1 ELSE 0 END) AS confirmadas,
                           SUM(CASE WHEN tm.estado_participacion IN ('Rechazado', 'Timeout') THEN 1 ELSE 0 END) AS fallidas
                    FROM tarea_mecanico tm
                    WHERE tm.id_empleado = ?
                      AND tm.estado != 'eliminado'
                      AND COALESCE(tm.fecha_respuesta, tm.fecha_asignacion) >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $rowP = $this->fetchOne($sqlPart, "i", [$idEmp]);

        $confirmadas = (int)($rowP['confirmadas'] ?? 0);
        $fallidas = (int)($rowP['fallidas'] ?? 0);
        $totalEval = $confirmadas + $fallidas;

        $sqlPausas = "SELECT COUNT(rt.id_tiempo) AS pausas_cortas
                      FROM registro_tiempos rt
                      INNER JOIN tarea t ON rt.id_tarea = t.id_tarea
                      INNER JOIN tarea_mecanico tm ON t.id_tarea = tm.id_tarea
                      WHERE tm.id_empleado = ?
                        AND tm.estado = 'activo'
                        AND rt.estado = 'activo'
                        AND rt.tipo_pausa = 'Corta'
                        AND rt.fecha_creacion >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $rowC = $this->fetchOne($sqlPausas, "i", [$idEmp]);
        $pausasCortas = (int)($rowC['pausas_cortas'] ?? 0);

        $base = ($totalEval === 0)
            ? 85.0
            : (($confirmadas / $totalEval) * 100.0);

        $penalizacionPausas = min(25.0, $pausasCortas * 3.0);
        $puntaje = max(0.0, min(100.0, $base - $penalizacionPausas));

        return [
            'puntaje' => $puntaje,
            'confirmadas_90d' => $confirmadas,
            'fallidas_90d' => $fallidas,
            'pausas_cortas_90d' => $pausasCortas,
        ];
    }

    private function calcularMetricaAjusteJornada(
        int $minutosEstimados,
        ?float $ratioEficiencia,
        array $horarioDepto
    ): array {
        $ritmo = ($ratioEficiencia !== null && $ratioEficiencia > 0)
            ? max(0.4, min(2.0, $ratioEficiencia))
            : 1.0;
        $duracionAjustada = max(1.0, $minutosEstimados / $ritmo);

        $ahora = new DateTime();
        $diasLab = max(1, min(7, (int)($horarioDepto['dias_lab'] ?? 6)));
        [$hIni, $mIni, $sIni] = $this->parsearHora($horarioDepto['hora_ini'] ?? '08:00:00', [8, 0, 0]);
        [$hFin, $mFin, $sFin] = $this->parsearHora($horarioDepto['hora_fin'] ?? '18:00:00', [18, 0, 0]);

        $dow = (int)$ahora->format('N');
        $aperturaHoy = (clone $ahora)->setTime($hIni, $mIni, $sIni);
        $cierreHoy = (clone $ahora)->setTime($hFin, $mFin, $sFin);

        if ($dow > $diasLab || $ahora >= $cierreHoy) {
            return [
                'puntaje' => 100.0,
                'duracion_ajustada_min' => round($duracionAjustada, 1),
                'minutos_restantes_hoy' => 0,
            ];
        }

        $inicioEfectivo = $ahora < $aperturaHoy ? $aperturaHoy : $ahora;
        $minRestantesHoy = max(0.0, ($cierreHoy->getTimestamp() - $inicioEfectivo->getTimestamp()) / 60.0);

        if ($duracionAjustada <= $minRestantesHoy) {
            $puntaje = 100.0;
        } else {
            $puntaje = max(0.0, min(100.0, ($minRestantesHoy / $duracionAjustada) * 100.0));
        }

        return [
            'puntaje' => $puntaje,
            'duracion_ajustada_min' => round($duracionAjustada, 1),
            'minutos_restantes_hoy' => (int)round($minRestantesHoy),
        ];
    }

    private function calcularMetricaConstancia(int $idEmp, int $idSucursal, ?string $fechaInicioSuc): array
    {
        if (!$fechaInicioSuc) {
            $rowFI = $this->fetchOne(
                "SELECT MIN(fecha_inicio) AS fi
                 FROM empleado_sucursal
                 WHERE id_empleado = ? AND id_sucursal = ? AND estado = 'activo'",
                "ii",
                [$idEmp, $idSucursal]
            );
            $fechaInicioSuc = $rowFI['fi'] ?? null;
        }

        $mesesActivos = 0.0;
        if ($fechaInicioSuc) {
            $hoy = new DateTime('today');
            $inicio = new DateTime($fechaInicioSuc);
            if ($inicio <= $hoy) {
                $dias = (int)$inicio->diff($hoy)->days;
                $mesesActivos = round($dias / 30.4375, 2);
            }
        }

        $sqlPerm = "SELECT IFNULL(fecha_inicio, CURDATE()) AS fi,
                           IFNULL(fecha_fin, CURDATE()) AS ff
                    FROM permiso_empleado
                    WHERE id_empleado = ?
                      AND estado = 'activo'
                      AND IFNULL(fecha_fin, CURDATE()) >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
                      AND IFNULL(fecha_inicio, CURDATE()) <= CURDATE()";
        $rowsP = $this->fetchAll($sqlPerm, "i", [$idEmp]);

        $ventanaIni = new DateTime('today -90 days');
        $hoy = new DateTime('today');
        $diasPermiso = 0;

        foreach ($rowsP as $rp) {
            $iniP = new DateTime($rp['fi']);
            $finP = new DateTime($rp['ff']);
            if ($iniP < $ventanaIni) {
                $iniP = clone $ventanaIni;
            }
            if ($finP > $hoy) {
                $finP = clone $hoy;
            }
            if ($finP >= $iniP) {
                $diasPermiso += ((int)$iniP->diff($finP)->days + 1);
            }
        }

        $base = $fechaInicioSuc
            ? (70.0 + (min(24.0, $mesesActivos) / 24.0) * 30.0)
            : 70.0;
        $puntaje = max(0.0, min(100.0, $base - ($diasPermiso * 5.0)));

        return [
            'puntaje' => $puntaje,
            'meses_activos' => $mesesActivos,
            'dias_permiso_90d' => $diasPermiso,
        ];
    }

    private function obtenerInactividad(int $idEmp, string $fechaCreacionEmp): array
    {
        $sql = "SELECT MAX(COALESCE(rt.hora_fin, t.fecha_fin_real)) AS ultimo_cierre,
                       TIMESTAMPDIFF(SECOND, IFNULL(MAX(COALESCE(rt.hora_fin, t.fecha_fin_real)), ?), NOW()) AS segundos_inactivo
                FROM tarea_mecanico tm
                INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                LEFT JOIN registro_tiempos rt ON t.id_tarea = rt.id_tarea AND rt.estado = 'activo'
                WHERE tm.id_empleado = ?
                  AND tm.estado = 'activo'
                  AND (rt.hora_fin IS NOT NULL OR t.fecha_fin_real IS NOT NULL)";
        $row = $this->fetchOne($sql, "si", [$fechaCreacionEmp, $idEmp]);

        return [
            'ultimo_cierre' => $row['ultimo_cierre'] ?? null,
            'segundos' => max(0, (int)($row['segundos_inactivo'] ?? 0)),
        ];
    }

    public function asignarServicioAutomatico(
        int $idOrden,
        int $idTipoServicio,
        int $idUsuario,
        array $opciones = [],
        bool $transaccionPropia = false
    ): array {
        $prioridad = $opciones['prioridad'] ?? 'Normal';
        if (!in_array($prioridad, ['Baja', 'Normal', 'Alta', 'Urgente'], true)) {
            $prioridad = 'Normal';
        }
        $encolarSiNoDisponible = $opciones['encolar_si_no_disponible'] ?? true;
        $idBahiaForzada = isset($opciones['id_bahia']) && (int)$opciones['id_bahia'] > 0 ? (int)$opciones['id_bahia'] : null;
        $idPrecioForzado = isset($opciones['id_precio']) && (int)$opciones['id_precio'] > 0 ? (int)$opciones['id_precio'] : null;
        $empleadosExcluidos = is_array($opciones['empleados_excluidos'] ?? null) ? $opciones['empleados_excluidos'] : [];

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $idOrdenServicio = $this->asegurarOrdenServicio($idOrden, $idTipoServicio, true);
            $existente = $this->buscarTareaActivaOrdenServicio($idOrdenServicio, true);

            if ($existente && $existente['estado_tarea'] !== 'En Cola') {
                if (!$this->esReworkPermitido($idOrden, $existente['estado_tarea'])) {
                    if ($transaccionPropia) {
                        $this->db->commit();
                    }
                    return [
                        'asignado' => false,
                        'en_cola' => false,
                        'ya_asignado' => true,
                        'id_tarea' => (int)$existente['id_tarea'],
                        'motivo' => "El servicio ya posee una tarea en estado {$existente['estado_tarea']}.",
                    ];
                }
                $existente = null;
            }

            $idTareaEnCola = $existente ? (int)$existente['id_tarea'] : null;
            $eval = $this->evaluarCandidatos($idOrden, $idTipoServicio, $idTareaEnCola, $empleadosExcluidos);
            $regla = $eval['regla'];
            $config = $eval['configuracion'];
            $ctx = $eval['contexto'];

            $dispBahiaLock = $this->resolverDisponibilidadBahiaTarea(
                $ctx['id_sucursal'],
                $idOrden,
                $ctx['id_vehiculo'],
                $idTipoServicio,
                $ctx['minutos_estimados'],
                $idTareaEnCola ?? 0,
                true
            );
            $bahiasBloqueadas = $dispBahiaLock['bahias'];
            $bahiaElegida = null;
            if ($idBahiaForzada !== null) {
                foreach ($bahiasBloqueadas as $b) {
                    if ((int)$b['id_bahia'] === $idBahiaForzada) {
                        $bahiaElegida = $b;
                        break;
                    }
                }
            } else {
                $bahiaElegida = $bahiasBloqueadas[0] ?? null;
            }

            if ($bahiaElegida !== null) {
                $idBahiaCheck = (int)$bahiaElegida['id_bahia'];
                $bahiaRowLock = $this->fetchOne(
                    "SELECT id_bahia, estado_bahia
                     FROM bahia
                     WHERE id_bahia = ?
                       AND id_sucursal = ?
                       AND estado = 'activo'
                       AND estado_bahia != 'Mantenimiento'
                     LIMIT 1
                     FOR UPDATE",
                    "ii",
                    [$idBahiaCheck, $ctx['id_sucursal']]
                );
                $otroVehiculoOcupa = $this->fetchOne(
                    "SELECT 1
                     FROM tarea t2
                     INNER JOIN orden_servicio os2 ON os2.id_orden_servicio = t2.id_orden_servicio
                     INNER JOIN orden o2 ON o2.id_orden = os2.id_orden
                     LEFT JOIN inspeccion i2 ON i2.id_inspeccion = o2.id_inspeccion
                     WHERE t2.estado = 'activo'
                       AND t2.id_tarea != ?
                       AND t2.id_bahia = ?
                       AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                       AND (
                           (? > 0 AND (i2.id_vehiculo IS NULL OR i2.id_vehiculo != ?))
                           OR (? <= 0 AND o2.id_orden != ?)
                       )
                     LIMIT 1
                     FOR UPDATE",
                    "iiiiii",
                    [$idTareaEnCola ?? 0, $idBahiaCheck, $ctx['id_vehiculo'], $ctx['id_vehiculo'], $ctx['id_vehiculo'], $idOrden]
                );
                $mismoVehEnOtraBahia = $ctx['id_vehiculo'] > 0
                    ? $this->fetchOne(
                        "SELECT 1
                         FROM tarea t3
                         INNER JOIN orden_servicio os3 ON os3.id_orden_servicio = t3.id_orden_servicio
                         INNER JOIN orden o3 ON o3.id_orden = os3.id_orden
                         INNER JOIN inspeccion i3 ON i3.id_inspeccion = o3.id_inspeccion
                         WHERE t3.estado = 'activo'
                           AND t3.id_tarea != ?
                           AND i3.id_vehiculo = ?
                           AND t3.id_bahia IS NOT NULL
                           AND t3.id_bahia != ?
                           AND t3.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                         LIMIT 1
                         FOR UPDATE",
                        "iii",
                        [$idTareaEnCola ?? 0, $ctx['id_vehiculo'], $idBahiaCheck]
                    )
                    : null;

                if (!$bahiaRowLock || $otroVehiculoOcupa !== null || $mismoVehEnOtraBahia !== null) {
                    $bahiaElegida = null;
                    if ($mismoVehEnOtraBahia !== null) {
                        $dispBahiaLock['motivo_espera'] = 'Vehiculo en Otra Bahia';
                        $dispBahiaLock['motivo_bloqueo'] = 'El vehículo ya ocupa otra bahía activa y debe liberarla antes de usar una bahía distinta.';
                    } else {
                        $dispBahiaLock['motivo_espera'] = 'Sin Bahia Mecanica';
                        $dispBahiaLock['motivo_bloqueo'] = 'La bahía compatible fue ocupada concurrentemente por otro vehículo.';
                    }
                }
            }

            $seleccionados = array_values(array_filter($eval['candidatos'], fn(array $c): bool => !empty($c['seleccionado'])));
            if (empty($seleccionados) && $bahiaElegida !== null && !empty($eval['candidatos'])) {
                $cantReq = $ctx['cantidad_mecanicos'];
                $cumpleCupoLocal = $ctx['es_indivisible']
                    ? (count($eval['candidatos']) >= $cantReq)
                    : (count($eval['candidatos']) >= 1);
                if ($cumpleCupoLocal) {
                    $seleccionados = array_slice($eval['candidatos'], 0, min($cantReq, count($eval['candidatos'])));
                }
            }

            if (!empty($seleccionados) && $bahiaElegida !== null) {
                if (!$this->bloquearYValidarTecnicosSeleccionados($seleccionados, $idTareaEnCola ?? 0)) {
                    $eval = $this->evaluarCandidatos($idOrden, $idTipoServicio, $idTareaEnCola, $empleadosExcluidos);
                    $seleccionados = array_values(array_filter($eval['candidatos'], fn(array $c): bool => !empty($c['seleccionado'])));
                    if (!empty($seleccionados) && !$this->bloquearYValidarTecnicosSeleccionados($seleccionados, $idTareaEnCola ?? 0)) {
                        $seleccionados = [];
                    }
                }
            }

            if (!$bahiaElegida || empty($seleccionados)) {
                if (!$bahiaElegida) {
                    $motivoEspera = $dispBahiaLock['motivo_espera'] ?: 'Sin Bahia Mecanica';
                    $motivo = ($idBahiaForzada !== null && !empty($bahiasBloqueadas))
                        ? 'La bahía seleccionada no es compatible con la especialidad del servicio o no está disponible para este vehículo.'
                        : ($dispBahiaLock['motivo_bloqueo'] ?: ($eval['motivo_bloqueo'] ?? 'Sin bahía compatible disponible.'));
                } else {
                    $motivoEspera = ($eval['motivo_espera_cola'] && $eval['motivo_espera_cola'] !== 'Sin Bahia Mecanica' && $eval['motivo_espera_cola'] !== 'Vehiculo en Otra Bahia')
                        ? $eval['motivo_espera_cola']
                        : 'Sin Mecanico Disponible';
                    $motivo = $eval['motivo_bloqueo'] ?? 'Sin mecánicos disponibles.';
                }

                if ($encolarSiNoDisponible) {
                    $idTareaCola = $this->registrarEnCola(
                        $idOrdenServicio,
                        $ctx['id_sucursal'],
                        $ctx['minutos_estimados'],
                        $regla['id_regla'],
                        $prioridad,
                        $motivoEspera,
                        $idUsuario,
                        $idTareaEnCola
                    );
                    if ($transaccionPropia) {
                        $this->db->commit();
                    }
                    return [
                        'asignado' => false,
                        'en_cola' => true,
                        'id_tarea' => $idTareaCola,
                        'motivo_espera' => $motivoEspera,
                        'motivo' => $motivo,
                        'evaluacion' => $eval,
                    ];
                }

                if ($transaccionPropia) {
                    $this->db->commit();
                }
                return [
                    'asignado' => false,
                    'en_cola' => false,
                    'id_tarea' => $idTareaEnCola,
                    'motivo' => $motivo,
                    'evaluacion' => $eval,
                ];
            }

            $idBahia = (int)$bahiaElegida['id_bahia'];

            $puntajePromedio = round(
                array_sum(array_column($seleccionados, 'puntaje_calculado')) / count($seleccionados),
                2
            );
            $esTemporalPausa = 0;
            foreach ($seleccionados as $sel) {
                if (!empty($sel['en_pausa_prolongada'])) {
                    $esTemporalPausa = 1;
                    break;
                }
            }

            $minConfirmacion = max(1, (int)$config['min_confirmacion']);
            $idRegla = $regla['id_regla'];
            $minEstimados = max(1, (int)$ctx['minutos_estimados']);

            if ($idTareaEnCola !== null) {
                $sqlUpd = "UPDATE tarea
                           SET id_bahia = ?,
                               id_regla = ?,
                               estado_tarea = 'Pendiente',
                               modo_asignacion = 'Automatica',
                               motivo_anulacion = NULL,
                               puntaje_calculado = ?,
                               prioridad = ?,
                               es_temporal_pausa = ?,
                               fecha_asignacion = NOW(),
                               fecha_limite_confirmacion = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                               tiempo_estimado_min = ?,
                               estado = 'activo'
                           WHERE id_tarea = ?";
                $this->executeStatement(
                    $sqlUpd,
                    "iidsiiii",
                    [$idBahia, $idRegla, $puntajePromedio, $prioridad, $esTemporalPausa, $minConfirmacion, $minEstimados, $idTareaEnCola]
                );
                $idTarea = $idTareaEnCola;

                $this->executeStatement(
                    "DELETE FROM tarea_mecanico WHERE id_tarea = ? AND estado_participacion = 'Asignado'",
                    "i",
                    [$idTarea]
                );

                $this->executeStatement(
                    "UPDATE cola_trabajo SET estado_cola = 'Despachada', fecha_despacho = NOW() WHERE id_tarea = ? AND estado_cola = 'Esperando'",
                    "i",
                    [$idTarea]
                );
            } else {
                $sqlIns = "INSERT INTO tarea
                           (id_orden_servicio, id_bahia, id_regla, estado_tarea, modo_asignacion,
                            puntaje_calculado, prioridad, es_temporal_pausa, fecha_asignacion,
                            fecha_limite_confirmacion, tiempo_estimado_min, tiempo_real_min, estado, usuario_creacion)
                           VALUES (?, ?, ?, 'Pendiente', 'Automatica', ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? MINUTE), ?, 0, 'activo', ?)";
                $idTarea = $this->executeStatement(
                    $sqlIns,
                    "iiidsiiii",
                    [$idOrdenServicio, $idBahia, $idRegla, $puntajePromedio, $prioridad, $esTemporalPausa, $minConfirmacion, $minEstimados, $idUsuario]
                );
            }

            $sqlDet = "INSERT INTO tarea_mecanico
                       (id_tarea, id_empleado, rol_en_tarea, estado_participacion, fecha_asignacion, fecha_respuesta, estado)
                       VALUES (?, ?, ?, 'Asignado', NOW(), NULL, 'activo')
                       ON DUPLICATE KEY UPDATE
                           rol_en_tarea = VALUES(rol_en_tarea),
                           estado_participacion = 'Asignado',
                           fecha_asignacion = NOW(),
                           fecha_respuesta = NULL,
                           estado = 'activo'";
            $stmtDet = $this->db->prepare($sqlDet);
            try {
                foreach ($seleccionados as $idxSel => $sel) {
                    $idEmpSel = (int)$sel['id_empleado'];
                    $rol = ($idxSel === 0) ? 'Principal' : 'Auxiliar';
                    $stmtDet->bind_param("iis", $idTarea, $idEmpSel, $rol);
                    $stmtDet->execute();
                }
            } finally {
                $stmtDet->close();
            }

            $idPrecio = $idPrecioForzado ?? $this->resolverPrecioOrden($idOrden, $ctx['precio_servicio']);
            $this->vincularOrdenBahia($idOrden, $idBahia, $idPrecio, $idUsuario);

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'asignado' => true,
                'en_cola' => false,
                'id_tarea' => $idTarea,
                'id_bahia' => $idBahia,
                'bahia_descripcion' => $bahiaElegida['descripcion'],
                'puntaje_calculado' => $puntajePromedio,
                'es_temporal_pausa' => (bool)$esTemporalPausa,
                'tecnicos' => $seleccionados,
                'evaluacion' => $eval,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    private function bloquearYValidarTecnicosSeleccionados(array $seleccionados, int $idTareaExcluir): bool
    {
        $ids = array_map(fn(array $s): int => (int)$s['id_empleado'], $seleccionados);
        sort($ids);

        $sqlLockEmp = "SELECT id_empleado FROM empleado WHERE id_empleado = ? AND estado = 'activo' FOR UPDATE";
        $sqlReCheck = "SELECT 1
                       FROM tarea_mecanico tm
                       INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                       WHERE tm.id_empleado = ?
                         AND tm.estado = 'activo'
                         AND t.estado = 'activo'
                         AND t.id_tarea != ?
                         AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Listo_Reanudar')
                       LIMIT 1
                       FOR UPDATE";

        foreach ($ids as $idEmp) {
            if ($this->fetchOne($sqlLockEmp, "i", [$idEmp]) === null) {
                return false;
            }
            if ($this->fetchOne($sqlReCheck, "ii", [$idEmp, $idTareaExcluir]) !== null) {
                return false;
            }
        }

        return true;
    }

    public function asignarOrdenCompleta(
        int $idOrden,
        int $idUsuario,
        bool $encolarSiNoDisponible = true,
        bool $transaccionPropia = false
    ): array {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlServ = "SELECT id_orden_servicio, id_tipo_servicio
                        FROM orden_servicio
                        WHERE id_orden = ? AND estado = 'activo'
                        ORDER BY id_orden_servicio ASC";
            $servicios = $this->fetchAll($sqlServ, "i", [$idOrden]);

            $asignados = 0;
            $enCola = 0;
            $detalles = [];

            foreach ($servicios as $s) {
                $idTipo = (int)$s['id_tipo_servicio'];
                $res = $this->asignarServicioAutomatico(
                    $idOrden,
                    $idTipo,
                    $idUsuario,
                    ['encolar_si_no_disponible' => $encolarSiNoDisponible],
                    false
                );
                if (!empty($res['asignado'])) {
                    $asignados++;
                } elseif (!empty($res['en_cola'])) {
                    $enCola++;
                }
                $detalles[] = $res;
            }

            if ($asignados > 0) {
                $this->asegurarEstadoEnReparacion($idOrden, $idUsuario);
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'total_servicios' => count($servicios),
                'asignados' => $asignados,
                'en_cola' => $enCola,
                'detalles' => $detalles,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function procesarColaSucursal(int $idSucursal, int $idUsuario, bool $transaccionPropia = false): array
    {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlLockCola = "SELECT ct.id_cola, ct.id_tarea, ct.prioridad, os.id_orden, os.id_tipo_servicio
                            FROM cola_trabajo ct
                            INNER JOIN tarea t ON ct.id_tarea = t.id_tarea
                            INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                            INNER JOIN orden o ON os.id_orden = o.id_orden
                            WHERE ct.id_sucursal = ?
                              AND ct.estado_cola = 'Esperando'
                              AND t.estado = 'activo'
                              AND t.estado_tarea = 'En Cola'
                              AND os.estado = 'activo'
                              AND o.estado = 'activo'
                            ORDER BY FIELD(ct.prioridad, 'Urgente', 'Alta', 'Normal', 'Baja'),
                                     ct.fecha_ingreso ASC,
                                     ct.id_cola ASC
                            FOR UPDATE";
            $enColaRows = $this->fetchAll($sqlLockCola, "i", [$idSucursal]);

            $asignados = [];
            $procesados = [];

            foreach ($enColaRows as $item) {
                $res = $this->asignarServicioAutomatico(
                    (int)$item['id_orden'],
                    (int)$item['id_tipo_servicio'],
                    $idUsuario,
                    [
                        'prioridad' => $item['prioridad'] ?: 'Normal',
                        'encolar_si_no_disponible' => true,
                    ],
                    false
                );
                if (!empty($res['asignado'])) {
                    $this->asegurarEstadoEnReparacion((int)$item['id_orden'], $idUsuario);
                    $asignados[] = $res;
                }
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return $asignados;
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function listarServiciosPendientesAuto(int $idSucursal): array
    {
        $sql = "SELECT o.id_orden,
                       os.id_orden_servicio,
                       os.id_tipo_servicio,
                       ts.nombre AS nombre_servicio,
                       ts.tiempo_estimado,
                       GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(ts.tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados,
                       IFNULL(os.precio_estimado, ts.precio) AS precio,
                       CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', IFNULL(v.placa, ''), ']') AS vehiculo,
                       IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente,
                       t_cola.id_tarea AS id_tarea_cola,
                       IFNULL(ct.prioridad, IFNULL(t_cola.prioridad, 'Normal')) AS prioridad,
                       ct.motivo_espera,
                       (SELECT e.nombre
                        FROM orden_estado oe
                        INNER JOIN estado e ON oe.id_estado = e.id_estado
                        WHERE oe.id_orden = o.id_orden
                        ORDER BY oe.sec_orden_estado DESC
                        LIMIT 1) AS estado_orden
                FROM orden o
                INNER JOIN orden_servicio os ON o.id_orden = os.id_orden AND os.estado = 'activo'
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                LEFT JOIN marca m ON v.id_marca = m.id_marca
                INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                INNER JOIN persona p ON c.id_persona = p.id_persona
                LEFT JOIN tarea t_cola
                       ON t_cola.id_orden_servicio = os.id_orden_servicio
                      AND t_cola.estado = 'activo'
                      AND t_cola.estado_tarea = 'En Cola'
                LEFT JOIN cola_trabajo ct
                       ON ct.id_tarea = t_cola.id_tarea
                      AND ct.estado_cola = 'Esperando'
                WHERE o.id_sucursal = ?
                  AND o.estado = 'activo'
                  AND NOT EXISTS (
                      SELECT 1
                      FROM tarea t2
                      WHERE t2.id_orden_servicio = os.id_orden_servicio
                        AND t2.estado = 'activo'
                        AND t2.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar', 'Completado')
                  )
                HAVING IFNULL(estado_orden, '') NOT IN ('Control Calidad', 'Listo', 'Entregado')
                ORDER BY FIELD(IFNULL(ct.prioridad, IFNULL(t_cola.prioridad, 'Normal')), 'Urgente', 'Alta', 'Normal', 'Baja'),
                         IFNULL(ct.fecha_ingreso, o.fecha_creacion) ASC,
                         o.id_orden ASC,
                         os.id_orden_servicio ASC";
        return $this->fetchAll($sql, "i", [$idSucursal]);
    }

    public function iniciarTarea(
        int $idTarea,
        int $idUsuario,
        bool $esAdmin = true,
        bool $transaccionPropia = true
    ): array {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlInfo = "SELECT t.id_tarea, t.id_bahia, t.estado_tarea, t.tiempo_estimado_min, t.tiempo_real_min,
                               os.id_orden, o.id_sucursal
                        FROM tarea t
                        INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                        INNER JOIN orden o ON os.id_orden = o.id_orden
                        WHERE t.id_tarea = ? AND t.estado = 'activo'
                        LIMIT 1
                        FOR UPDATE";
            $info = $this->fetchOne($sqlInfo, "i", [$idTarea]);

            if (!$info) {
                throw new Exception("La tarea indicada no existe o no está activa.");
            }
            if ($info['estado_tarea'] !== 'Pendiente') {
                throw new Exception("Solo se pueden confirmar e iniciar servicios en estado 'Pendiente'.");
            }

            if (!$esAdmin) {
                $tieneAcceso = $this->fetchOne(
                    "SELECT 1
                     FROM tarea_mecanico tm
                     INNER JOIN empleado_usuario eu ON tm.id_empleado = eu.id_empleado AND eu.estado = 'activo'
                     WHERE tm.id_tarea = ?
                       AND tm.estado = 'activo'
                       AND eu.id_usuario = ?
                     LIMIT 1",
                    "ii",
                    [$idTarea, $idUsuario]
                );
                if (!$tieneAcceso) {
                    throw new Exception("Acceso denegado: Solo el personal administrativo o el mecánico asignado puede confirmar e iniciar este servicio.");
                }
            }

            $oc = $this->fetchOne(
                "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS mecanico, ts.nombre AS servicio
                 FROM tarea_mecanico tm
                 INNER JOIN tarea_mecanico tm2 ON tm.id_empleado = tm2.id_empleado AND tm2.estado = 'activo'
                 INNER JOIN tarea t2 ON tm2.id_tarea = t2.id_tarea AND t2.estado = 'activo'
                 INNER JOIN orden_servicio os2 ON t2.id_orden_servicio = os2.id_orden_servicio
                 INNER JOIN tipo_servicio ts ON os2.id_tipo_servicio = ts.id_tipo_servicio
                 INNER JOIN empleado e ON tm.id_empleado = e.id_empleado
                 INNER JOIN persona p ON e.id_persona = p.id_persona
                 WHERE tm.id_tarea = ?
                   AND tm.estado = 'activo'
                   AND t2.id_tarea != ?
                   AND (
                       t2.estado_tarea IN ('En Curso', 'Pausado_Corta')
                       OR EXISTS (
                           SELECT 1 FROM registro_tiempos rt
                           WHERE rt.id_tarea = t2.id_tarea AND rt.estado = 'activo' AND rt.hora_fin IS NULL
                       )
                   )
                 LIMIT 1",
                "ii",
                [$idTarea, $idTarea]
            );
            if ($oc) {
                throw new Exception("El mecánico {$oc['mecanico']} ya tiene en curso '{$oc['servicio']}'.");
            }

            $ahora = new DateTime();
            $ahoraStr = $ahora->format('Y-m-d H:i:s');
            $horarioDepto = $this->obtenerHorarioDepartamento('Mecánica');
            $minRestantes = max(1, (int)$info['tiempo_estimado_min'] - (int)$info['tiempo_real_min']);
            $fechaFinEstimada = $this->calcularFechaFinLaborable($ahora, $minRestantes, $horarioDepto)->format('Y-m-d H:i:s');

            $this->executeStatement(
                "INSERT INTO registro_tiempos (id_tarea, hora_inicio, tipo_pausa, estado, usuario_creacion)
                 VALUES (?, ?, 'Ninguna', 'activo', ?)",
                "isi",
                [$idTarea, $ahoraStr, $idUsuario]
            );

            $this->executeStatement(
                "UPDATE tarea
                 SET estado_tarea = 'En Curso',
                     fecha_limite_confirmacion = NULL,
                     fecha_inicio_real = COALESCE(fecha_inicio_real, ?),
                     fecha_fin_estimada = ?
                 WHERE id_tarea = ?",
                "ssi",
                [$ahoraStr, $fechaFinEstimada, $idTarea]
            );

            $this->executeStatement(
                "UPDATE tarea_mecanico
                 SET estado_participacion = 'Confirmado',
                     fecha_respuesta = COALESCE(fecha_respuesta, ?)
                 WHERE id_tarea = ? AND estado = 'activo'",
                "si",
                [$ahoraStr, $idTarea]
            );

            if (!empty($info['id_bahia'])) {
                $this->executeStatement(
                    "UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?",
                    "i",
                    [(int)$info['id_bahia']]
                );
            }

            $idOrden = (int)$info['id_orden'];
            $rowsMaq = $this->fetchAll(
                "SELECT id_maquinaria FROM orden_maquinaria WHERE id_orden = ? AND estado = 'activo'",
                "i",
                [$idOrden]
            );
            if (!empty($rowsMaq)) {
                $stmtUM = $this->db->prepare("UPDATE maquinaria SET estado_maquina = 'Ocupada' WHERE id_maquinaria = ?");
                try {
                    foreach ($rowsMaq as $rowM) {
                        if (!empty($rowM['id_maquinaria'])) {
                            $idM = (int)$rowM['id_maquinaria'];
                            $stmtUM->bind_param("i", $idM);
                            $stmtUM->execute();
                        }
                    }
                } finally {
                    $stmtUM->close();
                }
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_tarea' => $idTarea,
                'estado_tarea' => 'En Curso',
                'fecha_inicio_real' => $ahoraStr,
                'fecha_fin_estimada' => $fechaFinEstimada,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function pausarAsignacion(
        int $idTarea,
        string $tipoPausa,
        string $motivoPausa,
        ?int $idArticuloEspera,
        int $idUsuario,
        bool $transaccionPropia = true
    ): array {
        $motivoLimpio = mb_substr(trim($motivoPausa), 0, 150, 'UTF-8');
        if ($motivoLimpio === '') {
            throw new Exception("Debe especificar el motivo de la pausa.");
        }

        $motivoNormalizado = strtr(
            mb_strtolower($motivoLimpio, 'UTF-8'),
            ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']
        );
        if (preg_match('/cotiz|presupuest/iu', $motivoNormalizado)) {
            throw new Exception("No se puede pausar un trabajo por cotización; las cotizaciones son previas a la orden de servicio.");
        }

        if (!in_array($tipoPausa, ['Corta', 'Prolongada'], true)) {
            throw new Exception("Tipo de pausa inválido.");
        }

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlInfo = "SELECT t.id_tarea, t.estado_tarea, t.es_temporal_pausa, t.id_bahia,
                               os.id_orden, o.id_sucursal
                        FROM tarea t
                        INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                        INNER JOIN orden o ON os.id_orden = o.id_orden
                        WHERE t.id_tarea = ? AND t.estado = 'activo'
                        LIMIT 1
                        FOR UPDATE";
            $info = $this->fetchOne($sqlInfo, "i", [$idTarea]);

            if (!$info) {
                throw new Exception("La tarea indicada no existe o no está activa.");
            }
            if ($info['estado_tarea'] !== 'En Curso') {
                throw new Exception("Solo se pueden pausar tareas en estado 'En Curso'.");
            }
            if ($tipoPausa === 'Prolongada' && (int)$info['es_temporal_pausa'] === 1) {
                throw new Exception("Un trabajo temporal asumido durante una pausa prolongada no puede entrar en otra pausa prolongada.");
            }

            $idArticulo = ($tipoPausa === 'Prolongada' && $idArticuloEspera !== null && $idArticuloEspera > 0)
                ? $idArticuloEspera
                : null;

            if ($idArticulo !== null) {
                $artEx = $this->fetchOne("SELECT 1 FROM repuesto_articulo WHERE id_articulo = ? LIMIT 1", "i", [$idArticulo]);
                if (!$artEx) {
                    throw new Exception("El artículo en espera seleccionado no existe.");
                }
            }

            $ahora = new DateTime();
            $ahoraStr = $ahora->format('Y-m-d H:i:s');
            $horarioDepto = $this->obtenerHorarioDepartamento('Mecánica');

            $tramosAbiertos = $this->fetchAll(
                "SELECT id_tiempo, hora_inicio
                 FROM registro_tiempos
                 WHERE id_tarea = ? AND estado = 'activo' AND hora_fin IS NULL
                 FOR UPDATE",
                "i",
                [$idTarea]
            );

            if (!empty($tramosAbiertos)) {
                $stmtUpdRT = $this->db->prepare(
                    "UPDATE registro_tiempos
                     SET hora_fin = ?,
                         minutos_efectivos = ?,
                         tipo_pausa = ?,
                         motivo_pausa = ?,
                         id_articulo_espera = ?
                     WHERE id_tiempo = ?"
                );
                try {
                    foreach ($tramosAbiertos as $tramo) {
                        $minEf = $tramo['hora_inicio']
                            ? $this->calcularMinutosLaborables(new DateTime($tramo['hora_inicio']), $ahora, $horarioDepto)
                            : 0;
                        $idTiempo = (int)$tramo['id_tiempo'];
                        $stmtUpdRT->bind_param("sissii", $ahoraStr, $minEf, $tipoPausa, $motivoLimpio, $idArticulo, $idTiempo);
                        $stmtUpdRT->execute();
                    }
                } finally {
                    $stmtUpdRT->close();
                }
            } else {
                $this->executeStatement(
                    "INSERT INTO registro_tiempos
                     (id_tarea, hora_inicio, hora_fin, minutos_efectivos, tipo_pausa, motivo_pausa, id_articulo_espera, estado, usuario_creacion)
                     VALUES (?, ?, ?, 0, ?, ?, ?, 'activo', ?)",
                    "issssii",
                    [$idTarea, $ahoraStr, $ahoraStr, $tipoPausa, $motivoLimpio, $idArticulo, $idUsuario]
                );
            }

            $tiempoRealAcum = $this->recalcularTiempoRealTarea($idTarea);
            $nuevoEstado = $tipoPausa === 'Corta' ? 'Pausado_Corta' : 'Pausado_Prolongada';
            $this->executeStatement(
                "UPDATE tarea SET estado_tarea = ?, tiempo_real_min = ? WHERE id_tarea = ?",
                "sii",
                [$nuevoEstado, $tiempoRealAcum, $idTarea]
            );

            if (!empty($info['id_bahia'])) {
                $this->executeStatement(
                    "UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?",
                    "i",
                    [(int)$info['id_bahia']]
                );
            }

            $autoAsignadosCola = [];
            if ($tipoPausa === 'Prolongada' && !empty($info['id_sucursal'])) {
                $autoAsignadosCola = $this->procesarColaSucursal((int)$info['id_sucursal'], $idUsuario, false);
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_tarea' => $idTarea,
                'estado_tarea' => $nuevoEstado,
                'tiempo_real_min' => $tiempoRealAcum,
                'id_articulo_espera' => $idArticulo,
                'cola_despachada' => count($autoAsignadosCola),
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function procesarLlegadaRepuestos(int $idSucursal, array $idsArticulos, bool $transaccionPropia = false): array
    {
        $idsLimpios = array_values(array_unique(array_filter(array_map('intval', $idsArticulos), fn(int $id): bool => $id > 0)));
        if (empty($idsLimpios) || $idSucursal <= 0) {
            return [];
        }

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $placeholders = implode(',', array_fill(0, count($idsLimpios), '?'));
            $types = 'i' . str_repeat('i', count($idsLimpios));

            $sql = "SELECT DISTINCT t.id_tarea, os.id_orden, rt.id_articulo_espera
                    FROM tarea t
                    INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio AND os.estado = 'activo'
                    INNER JOIN orden o ON os.id_orden = o.id_orden AND o.estado = 'activo'
                    INNER JOIN registro_tiempos rt ON rt.id_tiempo = (
                        SELECT MAX(rt2.id_tiempo)
                        FROM registro_tiempos rt2
                        WHERE rt2.id_tarea = t.id_tarea
                          AND rt2.estado = 'activo'
                          AND rt2.tipo_pausa = 'Prolongada'
                    )
                    WHERE t.estado = 'activo'
                      AND t.estado_tarea = 'Pausado_Prolongada'
                      AND o.id_sucursal = ?
                      AND rt.id_articulo_espera IN ($placeholders)
                    FOR UPDATE";
            $params = array_merge([$idSucursal], $idsLimpios);
            $pendientes = $this->fetchAll($sql, $types, $params);

            $promovidas = [];
            if (!empty($pendientes)) {
                $stmtUpd = $this->db->prepare(
                    "UPDATE tarea
                     SET estado_tarea = 'Listo_Reanudar', prioridad = 'Urgente'
                     WHERE id_tarea = ?"
                );
                try {
                    foreach ($pendientes as $p) {
                        $idTar = (int)$p['id_tarea'];
                        $stmtUpd->bind_param("i", $idTar);
                        $stmtUpd->execute();
                        $promovidas[] = [
                            'id_tarea' => $idTar,
                            'id_orden' => (int)$p['id_orden'],
                            'id_articulo_espera' => (int)$p['id_articulo_espera'],
                        ];
                    }
                } finally {
                    $stmtUpd->close();
                }
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return $promovidas;
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function marcarListoReanudar(int $idTarea, bool $transaccionPropia = true): array
    {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $row = $this->fetchOne(
                "SELECT estado_tarea FROM tarea WHERE id_tarea = ? AND estado = 'activo' LIMIT 1 FOR UPDATE",
                "i",
                [$idTarea]
            );

            if (!$row || $row['estado_tarea'] !== 'Pausado_Prolongada') {
                throw new Exception("Solo una tarea en 'Pausado_Prolongada' puede marcarse como 'Listo_Reanudar'.");
            }

            $this->executeStatement(
                "UPDATE tarea SET estado_tarea = 'Listo_Reanudar', prioridad = 'Urgente' WHERE id_tarea = ?",
                "i",
                [$idTarea]
            );

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_tarea' => $idTarea,
                'estado_tarea' => 'Listo_Reanudar',
                'prioridad' => 'Urgente',
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function reanudarAsignacion(int $idTarea, int $idUsuario, bool $transaccionPropia = true): array
    {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sql = "SELECT t.id_tarea, t.estado_tarea, t.id_bahia, t.tiempo_estimado_min, t.tiempo_real_min,
                           os.id_orden
                    FROM tarea t
                    INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                    WHERE t.id_tarea = ? AND t.estado = 'activo'
                    LIMIT 1
                    FOR UPDATE";
            $info = $this->fetchOne($sql, "i", [$idTarea]);

            if (!$info) {
                throw new Exception("La tarea indicada no existe.");
            }
            if (!in_array($info['estado_tarea'], ['Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar'], true)) {
                throw new Exception("La tarea no se encuentra en un estado pausado o listo para reanudar.");
            }

            $sqlOcupado = "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS mecanico, ts.nombre AS servicio
                           FROM tarea_mecanico tm
                           INNER JOIN tarea_mecanico tm_otro ON tm.id_empleado = tm_otro.id_empleado AND tm_otro.estado = 'activo'
                           INNER JOIN tarea t_otro ON tm_otro.id_tarea = t_otro.id_tarea AND t_otro.estado = 'activo'
                           INNER JOIN orden_servicio os_otro ON t_otro.id_orden_servicio = os_otro.id_orden_servicio
                           INNER JOIN tipo_servicio ts ON os_otro.id_tipo_servicio = ts.id_tipo_servicio
                           INNER JOIN empleado e ON tm.id_empleado = e.id_empleado
                           INNER JOIN persona p ON e.id_persona = p.id_persona
                           WHERE tm.id_tarea = ?
                             AND tm.estado = 'activo'
                             AND t_otro.id_tarea != ?
                             AND (
                                 t_otro.estado_tarea IN ('En Curso', 'Pausado_Corta')
                                 OR EXISTS (
                                     SELECT 1 FROM registro_tiempos rt
                                     WHERE rt.id_tarea = t_otro.id_tarea
                                       AND rt.estado = 'activo'
                                       AND rt.hora_fin IS NULL
                                 )
                             )
                           LIMIT 1";
            $rowOc = $this->fetchOne($sqlOcupado, "ii", [$idTarea, $idTarea]);
            if ($rowOc) {
                throw new Exception("El técnico {$rowOc['mecanico']} aún tiene en curso '{$rowOc['servicio']}'. Debe concluirlo antes de reanudar.");
            }

            $ahora = new DateTime();
            $ahoraStr = $ahora->format('Y-m-d H:i:s');
            $horarioDepto = $this->obtenerHorarioDepartamento('Mecánica');
            $minutosRestantes = max(0, (int)$info['tiempo_estimado_min'] - (int)$info['tiempo_real_min']);
            $nuevaFechaFinEst = $this->calcularFechaFinLaborable($ahora, $minutosRestantes, $horarioDepto)->format('Y-m-d H:i:s');

            $this->executeStatement(
                "INSERT INTO registro_tiempos (id_tarea, hora_inicio, tipo_pausa, estado, usuario_creacion)
                 VALUES (?, ?, 'Ninguna', 'activo', ?)",
                "isi",
                [$idTarea, $ahoraStr, $idUsuario]
            );

            $this->executeStatement(
                "UPDATE tarea SET estado_tarea = 'En Curso', fecha_fin_estimada = ? WHERE id_tarea = ?",
                "si",
                [$nuevaFechaFinEst, $idTarea]
            );

            if (!empty($info['id_bahia'])) {
                $this->executeStatement(
                    "UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?",
                    "i",
                    [(int)$info['id_bahia']]
                );
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_tarea' => $idTarea,
                'estado_tarea' => 'En Curso',
                'fecha_fin_estimada' => $nuevaFechaFinEst,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function finalizarTarea(
        int $idTarea,
        string $notasHallazgos,
        int $idSucursal,
        int $idUsuario,
        bool $forzarCalidad = false,
        bool $transaccionPropia = true
    ): array {
        $notas = mb_substr(trim($notasHallazgos), 0, 150, 'UTF-8');

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlInfo = "SELECT t.id_tarea, t.id_bahia, t.estado_tarea, os.id_orden, o.id_sucursal
                        FROM tarea t
                        INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                        INNER JOIN orden o ON os.id_orden = o.id_orden
                        WHERE t.id_tarea = ? AND t.estado = 'activo'
                        LIMIT 1
                        FOR UPDATE";
            $info = $this->fetchOne($sqlInfo, "i", [$idTarea]);

            if (!$info) {
                throw new Exception("La tarea indicada no existe o no está activa.");
            }

            $rowsMecs = $this->fetchAll(
                "SELECT id_empleado FROM tarea_mecanico WHERE id_tarea = ? AND estado = 'activo'",
                "i",
                [$idTarea]
            );
            $idsEmpleados = array_map(fn(array $rm): int => (int)$rm['id_empleado'], $rowsMecs);

            $ahora = new DateTime();
            $ahoraStr = $ahora->format('Y-m-d H:i:s');
            $horarioDepto = $this->obtenerHorarioDepartamento('Mecánica');

            $tramosAbiertos = $this->fetchAll(
                "SELECT id_tiempo, hora_inicio
                 FROM registro_tiempos
                 WHERE id_tarea = ? AND estado = 'activo' AND hora_fin IS NULL
                 FOR UPDATE",
                "i",
                [$idTarea]
            );

            if (!empty($tramosAbiertos)) {
                $stmtUpdRT = $this->db->prepare(
                    "UPDATE registro_tiempos
                     SET hora_fin = ?, minutos_efectivos = ?, notas_hallazgos = ?
                     WHERE id_tiempo = ?"
                );
                try {
                    foreach ($tramosAbiertos as $tramo) {
                        $minEf = $tramo['hora_inicio']
                            ? $this->calcularMinutosLaborables(new DateTime($tramo['hora_inicio']), $ahora, $horarioDepto)
                            : 0;
                        $idTiempo = (int)$tramo['id_tiempo'];
                        $stmtUpdRT->bind_param("sisi", $ahoraStr, $minEf, $notas, $idTiempo);
                        $stmtUpdRT->execute();
                    }
                } finally {
                    $stmtUpdRT->close();
                }
            } elseif ($notas !== '') {
                $this->executeStatement(
                    "UPDATE registro_tiempos
                     SET notas_hallazgos = ?
                     WHERE id_tarea = ? AND estado = 'activo'
                     ORDER BY id_tiempo DESC
                     LIMIT 1",
                    "si",
                    [$notas, $idTarea]
                );
            }

            $tiempoRealTotal = $this->recalcularTiempoRealTarea($idTarea);

            $this->executeStatement(
                "UPDATE tarea
                 SET estado_tarea = 'Completado',
                     fecha_fin_real = ?,
                     tiempo_real_min = ?
                 WHERE id_tarea = ?",
                "sii",
                [$ahoraStr, $tiempoRealTotal, $idTarea]
            );

            $this->executeStatement(
                "UPDATE tarea_mecanico
                 SET estado_participacion = 'Completado',
                     fecha_respuesta = COALESCE(fecha_respuesta, ?)
                 WHERE id_tarea = ? AND estado = 'activo'",
                "si",
                [$ahoraStr, $idTarea]
            );

            $idOrden = (int)$info['id_orden'];
            $idBahia = !empty($info['id_bahia']) ? (int)$info['id_bahia'] : 0;

            if ($idBahia > 0) {
                $this->liberarBahiaSiSinTareasActivas($idBahia);
            }

            $rowAct = $this->fetchOne(
                "SELECT COUNT(*) AS act
                 FROM tarea t
                 INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                 WHERE os.id_orden = ?
                   AND os.estado = 'activo'
                   AND t.estado = 'activo'
                   AND t.estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')",
                "i",
                [$idOrden]
            );
            $activosOrden = (int)($rowAct['act'] ?? 0);

            if ($activosOrden === 0) {
                $rowsMaq = $this->fetchAll(
                    "SELECT id_maquinaria FROM orden_maquinaria WHERE id_orden = ?",
                    "i",
                    [$idOrden]
                );
                if (!empty($rowsMaq)) {
                    $stmtUM = $this->db->prepare("UPDATE maquinaria SET estado_maquina = 'Activo' WHERE id_maquinaria = ?");
                    try {
                        foreach ($rowsMaq as $rowM) {
                            if (!empty($rowM['id_maquinaria'])) {
                                $idM = (int)$rowM['id_maquinaria'];
                                $stmtUM->bind_param("i", $idM);
                                $stmtUM->execute();
                            }
                        }
                    } finally {
                        $stmtUM->close();
                    }
                }
            }

            $rowTotS = $this->fetchOne(
                "SELECT COUNT(*) AS total FROM orden_servicio WHERE id_orden = ? AND estado = 'activo'",
                "i",
                [$idOrden]
            );
            $totalS = (int)($rowTotS['total'] ?? 0);

            $rowCompS = $this->fetchOne(
                "SELECT COUNT(DISTINCT os.id_orden_servicio) AS comp
                 FROM orden_servicio os
                 INNER JOIN tarea t ON os.id_orden_servicio = t.id_orden_servicio
                 WHERE os.id_orden = ?
                   AND os.estado = 'activo'
                   AND t.estado != 'eliminado'
                   AND t.estado_tarea = 'Completado'",
                "i",
                [$idOrden]
            );
            $compS = (int)($rowCompS['comp'] ?? 0);

            $rowPendS = $this->fetchOne(
                "SELECT COUNT(*) AS pend
                 FROM tarea t
                 INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                 WHERE os.id_orden = ?
                   AND os.estado = 'activo'
                   AND t.estado != 'eliminado'
                   AND t.estado_tarea IN ('En Cola', 'Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')",
                "i",
                [$idOrden]
            );
            $pendS = (int)($rowPendS['pend'] ?? 0);

            if (($forzarCalidad && $pendS === 0) || ($pendS === 0 && $compS >= $totalS && $totalS > 0)) {
                $rowMS = $this->fetchOne(
                    "SELECT IFNULL(SUM(precio_estimado * IFNULL(cantidad, 1)), 0) AS t FROM orden_servicio WHERE id_orden = ? AND estado = 'activo'",
                    "i",
                    [$idOrden]
                );
                $montoS = (float)($rowMS['t'] ?? 0);

                $rowMR = $this->fetchOne(
                    "SELECT IFNULL(SUM(cantidad * precio_base), 0) AS t FROM orden_repuesto WHERE id_orden = ? AND estado = 'activo'",
                    "i",
                    [$idOrden]
                );
                $montoR = (float)($rowMR['t'] ?? 0);

                $montoTotal = $montoS + $montoR;
                $this->executeStatement("UPDATE orden SET monto_total = ? WHERE id_orden = ?", "di", [$montoTotal, $idOrden]);

                $rowCC = $this->fetchOne("SELECT id_estado FROM estado WHERE nombre = 'Control Calidad' LIMIT 1");
                if ($rowCC) {
                    $this->executeStatement(
                        "INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES (?, ?, ?)",
                        "iii",
                        [$idOrden, (int)$rowCC['id_estado'], $idUsuario]
                    );
                }
            }

            $idSucursalEfectiva = !empty($info['id_sucursal']) ? (int)$info['id_sucursal'] : $idSucursal;
            $reanudacionesUrgentes = $this->obtenerReanudacionesPendientesEmpleados($idsEmpleados);
            $colaAsignada = $idSucursalEfectiva > 0
                ? $this->procesarColaSucursal($idSucursalEfectiva, $idUsuario, false)
                : [];

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_tarea' => $idTarea,
                'id_orden' => $idOrden,
                'tiempo_real_min' => $tiempoRealTotal,
                'reanudaciones_urgentes' => $reanudacionesUrgentes,
                'cola_asignada' => $colaAsignada,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function rechazarAsignacion(
        int $idTarea,
        ?int $idEmpleadoRechaza,
        int $idUsuario,
        bool $transaccionPropia = true,
        bool $esTimeout = false
    ): array {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlInfo = "SELECT t.id_tarea, t.id_orden_servicio, t.id_bahia, t.estado_tarea, t.prioridad,
                               os.id_orden, os.id_tipo_servicio, o.id_sucursal
                        FROM tarea t
                        INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                        INNER JOIN orden o ON os.id_orden = o.id_orden
                        WHERE t.id_tarea = ? AND t.estado = 'activo'
                        LIMIT 1
                        FOR UPDATE";
            $info = $this->fetchOne($sqlInfo, "i", [$idTarea]);

            if (!$info) {
                throw new Exception("La tarea indicada no existe.");
            }
            if ($info['estado_tarea'] !== 'Pendiente') {
                throw new Exception("Solo se pueden rechazar o reasignar tareas en estado 'Pendiente'.");
            }

            $estadoPart = $esTimeout ? 'Timeout' : 'Rechazado';

            if ($idEmpleadoRechaza !== null && $idEmpleadoRechaza > 0 && !$esTimeout) {
                $this->executeStatement(
                    "UPDATE tarea_mecanico
                     SET estado_participacion = ?, fecha_respuesta = NOW(), estado = 'inactivo'
                     WHERE id_tarea = ? AND id_empleado = ?",
                    "sii",
                    [$estadoPart, $idTarea, $idEmpleadoRechaza]
                );

                $this->executeStatement(
                    "DELETE FROM tarea_mecanico
                     WHERE id_tarea = ? AND id_empleado != ? AND estado_participacion = 'Asignado'",
                    "ii",
                    [$idTarea, $idEmpleadoRechaza]
                );
            } else {
                $this->executeStatement(
                    "UPDATE tarea_mecanico
                     SET estado_participacion = ?, fecha_respuesta = NOW(), estado = 'inactivo'
                     WHERE id_tarea = ? AND estado = 'activo'",
                    "si",
                    [$estadoPart, $idTarea]
                );
            }

            $rowsExcl = $this->fetchAll(
                "SELECT DISTINCT id_empleado
                 FROM tarea_mecanico
                 WHERE id_tarea = ?
                   AND estado_participacion IN ('Rechazado', 'Timeout')",
                "i",
                [$idTarea]
            );
            $excluidos = array_map(fn(array $re): int => (int)$re['id_empleado'], $rowsExcl);
            if ($idEmpleadoRechaza !== null && $idEmpleadoRechaza > 0 && !in_array($idEmpleadoRechaza, $excluidos, true)) {
                $excluidos[] = $idEmpleadoRechaza;
            }

            $idBahiaAnterior = !empty($info['id_bahia']) ? (int)$info['id_bahia'] : 0;

            $this->executeStatement(
                "UPDATE tarea
                 SET id_bahia = NULL,
                     estado_tarea = 'En Cola',
                     puntaje_calculado = NULL,
                     es_temporal_pausa = 0,
                     fecha_limite_confirmacion = NULL
                 WHERE id_tarea = ?",
                "i",
                [$idTarea]
            );

            $bahiaLiberada = false;
            if ($idBahiaAnterior > 0) {
                $bahiaLiberada = $this->liberarBahiaSiSinTareasActivas($idBahiaAnterior);
            }

            $resReasig = $this->asignarServicioAutomatico(
                (int)$info['id_orden'],
                (int)$info['id_tipo_servicio'],
                $idUsuario,
                [
                    'prioridad' => $info['prioridad'] ?: 'Normal',
                    'encolar_si_no_disponible' => true,
                    'empleados_excluidos' => $excluidos,
                ],
                false
            );

            if ($bahiaLiberada && empty($resReasig['asignado']) && !empty($info['id_sucursal'])) {
                $this->procesarColaSucursal((int)$info['id_sucursal'], $idUsuario, false);
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'reasignado' => !empty($resReasig['asignado']),
                'en_cola' => !empty($resReasig['en_cola']),
                'id_tarea' => $idTarea,
                'excluidos' => $excluidos,
                'resultado' => $resReasig,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function verificarTimeoutsSucursal(int $idSucursal, int $idUsuario, bool $transaccionPropia = true): array
    {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sql = "SELECT t.id_tarea, os.id_orden
                    FROM tarea t
                    INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio AND os.estado = 'activo'
                    INNER JOIN orden o ON os.id_orden = o.id_orden AND o.estado = 'activo'
                    WHERE t.estado = 'activo'
                      AND t.estado_tarea = 'Pendiente'
                      AND t.fecha_limite_confirmacion IS NOT NULL
                      AND t.fecha_limite_confirmacion < NOW()
                      AND o.id_sucursal = ?
                    ORDER BY t.fecha_limite_confirmacion ASC
                    FOR UPDATE";
            $vencidas = $this->fetchAll($sql, "i", [$idSucursal]);

            $reasignadas = 0;
            $enCola = 0;
            $detalles = [];

            foreach ($vencidas as $v) {
                $res = $this->rechazarAsignacion((int)$v['id_tarea'], null, $idUsuario, false, true);
                if ($res['reasignado']) {
                    $reasignadas++;
                } elseif ($res['en_cola']) {
                    $enCola++;
                }
                $detalles[] = $res;
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'vencidas' => count($vencidas),
                'reasignadas' => $reasignadas,
                'en_cola' => $enCola,
                'detalles' => $detalles,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function obtenerReanudacionesPendientesEmpleados(array $idsEmpleados): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsEmpleados), fn(int $id): bool => $id > 0)));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));

        $sql = "SELECT t.id_tarea,
                       os.id_orden,
                       ts.nombre AS servicio,
                       t.prioridad,
                       CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS mecanico
                FROM tarea_mecanico tm
                INNER JOIN tarea t ON tm.id_tarea = t.id_tarea
                INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio AND os.estado = 'activo'
                INNER JOIN tipo_servicio ts ON os.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN empleado e ON tm.id_empleado = e.id_empleado
                INNER JOIN persona p ON e.id_persona = p.id_persona
                WHERE tm.id_empleado IN ($placeholders)
                  AND tm.estado = 'activo'
                  AND t.estado = 'activo'
                  AND t.estado_tarea = 'Listo_Reanudar'
                ORDER BY t.id_tarea ASC";
        return $this->fetchAll($sql, $types, $ids);
    }

    public function validarEspecialidadesManual(int $idTipoServicio, array $idsEmpleados): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsEmpleados), fn(int $id): bool => $id > 0)));

        $sqlReq = "SELECT se.id_especialidad, esp.nombre, se.es_obligatoria, se.cantidad_mecanicos, se.es_indivisible
                   FROM servicio_especialidad se
                   INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
                   WHERE se.id_tipo_servicio = ? AND esp.estado = 'activo'";
        $rowsReq = $this->fetchAll($sqlReq, "i", [$idTipoServicio]);

        $obligatorias = [];
        foreach ($rowsReq as $r) {
            if ((int)$r['es_obligatoria'] === 1) {
                $obligatorias[(int)$r['id_especialidad']] = $r['nombre'];
            }
        }

        if (empty($obligatorias) || empty($ids)) {
            return [
                'cumple' => true,
                'obligatorias' => $obligatorias,
                'incumplimientos' => [],
            ];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));

        $sqlEmp = "SELECT e.id_empleado, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_completo
                   FROM empleado e
                   INNER JOIN persona p ON e.id_persona = p.id_persona
                   WHERE e.id_empleado IN ($placeholders)";
        $rowsEmp = $this->fetchAll($sqlEmp, $types, $ids);

        $nombresEmp = [];
        foreach ($rowsEmp as $row) {
            $nombresEmp[(int)$row['id_empleado']] = trim($row['nombre_completo']);
        }

        $sqlEsp = "SELECT ee.id_empleado, ee.id_especialidad
                   FROM empleado_especialidad ee
                   INNER JOIN especialidad esp ON ee.id_especialidad = esp.id_especialidad
                   WHERE ee.id_empleado IN ($placeholders)
                     AND ee.estado = 'activo'
                     AND esp.estado = 'activo'";
        $rowsEsp = $this->fetchAll($sqlEsp, $types, $ids);

        $mapaEspEmp = [];
        foreach ($rowsEsp as $row) {
            $mapaEspEmp[(int)$row['id_empleado']][(int)$row['id_especialidad']] = true;
        }

        $incumplimientos = [];
        foreach ($ids as $idEmp) {
            $faltantes = [];
            foreach ($obligatorias as $idEspObl => $nomEspObl) {
                if (empty($mapaEspEmp[$idEmp][$idEspObl])) {
                    $faltantes[] = $nomEspObl;
                }
            }
            if (!empty($faltantes)) {
                $incumplimientos[] = [
                    'id_empleado' => $idEmp,
                    'nombre_completo' => $nombresEmp[$idEmp] ?? "Empleado #$idEmp",
                    'faltantes' => $faltantes,
                ];
            }
        }

        return [
            'cumple' => empty($incumplimientos),
            'obligatorias' => $obligatorias,
            'incumplimientos' => $incumplimientos,
        ];
    }

    public function cancelarTarea(
        int $idTarea,
        int $idUsuario,
        ?int $idSucursalFallback = null,
        bool $transaccionPropia = true
    ): array {
        if ($idTarea <= 0) {
            throw new Exception("Tarea inválida.");
        }

        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $info = $this->fetchOne(
                "SELECT t.id_tarea, t.id_bahia, t.estado_tarea, os.id_orden, o.id_sucursal
                 FROM tarea t
                 INNER JOIN orden_servicio os ON t.id_orden_servicio = os.id_orden_servicio
                 INNER JOIN orden o ON os.id_orden = o.id_orden
                 WHERE t.id_tarea = ?
                 LIMIT 1
                 FOR UPDATE",
                "i",
                [$idTarea]
            );
            if (!$info) {
                throw new Exception("La tarea indicada no existe.");
            }

            $idBahia = !empty($info['id_bahia']) ? (int)$info['id_bahia'] : 0;
            $idSucursalEfectiva = !empty($info['id_sucursal'])
                ? (int)$info['id_sucursal']
                : (int)($idSucursalFallback ?? 0);

            $ahora = new DateTime();
            $ahoraStr = $ahora->format('Y-m-d H:i:s');
            $horarioDepto = $this->obtenerHorarioDepartamento('Mecánica');
            $tramosAbiertos = $this->fetchAll(
                "SELECT id_tiempo, hora_inicio
                 FROM registro_tiempos
                 WHERE id_tarea = ? AND estado = 'activo' AND hora_fin IS NULL
                 FOR UPDATE",
                "i",
                [$idTarea]
            );
            if (!empty($tramosAbiertos)) {
                $stmtUpdRT = $this->db->prepare(
                    "UPDATE registro_tiempos SET hora_fin = ?, minutos_efectivos = ? WHERE id_tiempo = ?"
                );
                try {
                    foreach ($tramosAbiertos as $tramo) {
                        $minEf = $tramo['hora_inicio']
                            ? $this->calcularMinutosLaborables(new DateTime($tramo['hora_inicio']), $ahora, $horarioDepto)
                            : 0;
                        $idTiempo = (int)$tramo['id_tiempo'];
                        $stmtUpdRT->bind_param("sii", $ahoraStr, $minEf, $idTiempo);
                        $stmtUpdRT->execute();
                    }
                } finally {
                    $stmtUpdRT->close();
                }
            }

            $this->executeStatement(
                "UPDATE tarea SET estado = 'eliminado', estado_tarea = 'Cancelado', id_bahia = NULL WHERE id_tarea = ?",
                "i",
                [$idTarea]
            );
            $this->executeStatement(
                "UPDATE tarea_mecanico SET estado = 'inactivo' WHERE id_tarea = ? AND estado = 'activo'",
                "i",
                [$idTarea]
            );
            $this->executeStatement(
                "UPDATE cola_trabajo SET estado_cola = 'Cancelada' WHERE id_tarea = ? AND estado_cola = 'Esperando'",
                "i",
                [$idTarea]
            );

            $bahiaLiberada = false;
            if ($idBahia > 0) {
                $bahiaLiberada = $this->liberarBahiaSiSinTareasActivas($idBahia);
            }

            $colaAsignada = $idSucursalEfectiva > 0
                ? $this->procesarColaSucursal($idSucursalEfectiva, $idUsuario, false)
                : [];

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_tarea' => $idTarea,
                'id_bahia' => $idBahia,
                'bahia_liberada' => $bahiaLiberada,
                'cola_asignada' => $colaAsignada,
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function liberarBahiaSiSinTareasActivas(int $idBahia): bool
    {
        if ($idBahia <= 0) {
            return false;
        }
        $this->fetchOne(
            "SELECT id_bahia FROM bahia WHERE id_bahia = ? LIMIT 1 FOR UPDATE",
            "i",
            [$idBahia]
        );
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS act
             FROM tarea
             WHERE id_bahia = ?
               AND estado = 'activo'
               AND estado_tarea IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')",
            "i",
            [$idBahia]
        );
        $activas = (int)($row['act'] ?? 0);

        if ($activas === 0) {
            $this->executeStatement(
                "UPDATE bahia SET estado_bahia = 'Disponible' WHERE id_bahia = ? AND estado_bahia != 'Mantenimiento'",
                "i",
                [$idBahia]
            );
            return true;
        }

        $this->executeStatement(
            "UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ? AND estado_bahia != 'Mantenimiento'",
            "i",
            [$idBahia]
        );
        return false;
    }

    private function recalcularTiempoRealTarea(int $idTarea): int
    {
        $row = $this->fetchOne(
            "SELECT IFNULL(SUM(IFNULL(minutos_efectivos, 0)), 0) AS total_min
             FROM registro_tiempos
             WHERE id_tarea = ? AND estado = 'activo' AND hora_fin IS NOT NULL",
            "i",
            [$idTarea]
        );
        return max(0, (int)($row['total_min'] ?? 0));
    }

    private function asegurarOrdenServicio(int $idOrden, int $idTipoServicio, bool $forUpdate = false): int
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $row = $this->fetchOne(
            "SELECT id_orden_servicio
             FROM orden_servicio
             WHERE id_orden = ? AND id_tipo_servicio = ? AND estado != 'eliminado'
             LIMIT 1" . $lock,
            "ii",
            [$idOrden, $idTipoServicio]
        );
        if ($row) {
            $idOS = (int)$row['id_orden_servicio'];
            $this->executeStatement("UPDATE orden_servicio SET estado = 'activo' WHERE id_orden_servicio = ?", "i", [$idOS]);
            return $idOS;
        }

        $rowPrecio = $this->fetchOne(
            "SELECT IFNULL(precio, 0) AS precio FROM tipo_servicio WHERE id_tipo_servicio = ? LIMIT 1",
            "i",
            [$idTipoServicio]
        );
        $precio = (float)($rowPrecio['precio'] ?? 0);

        return $this->executeStatement(
            "INSERT INTO orden_servicio (id_orden, id_tipo_servicio, cantidad, precio_estimado, estado)
             VALUES (?, ?, 1, ?, 'activo')",
            "iid",
            [$idOrden, $idTipoServicio, $precio]
        );
    }

    private function buscarTareaActivaOrdenServicio(int $idOrdenServicio, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT id_tarea, estado_tarea
                FROM tarea
                WHERE id_orden_servicio = ?
                  AND estado = 'activo'
                  AND estado_tarea != 'Cancelado'
                ORDER BY id_tarea DESC
                LIMIT 1" . $lock;
        return $this->fetchOne($sql, "i", [$idOrdenServicio]);
    }

    private function esReworkPermitido(int $idOrden, string $estadoTarea): bool
    {
        if ($estadoTarea !== 'Completado') {
            return false;
        }

        $rowCC = $this->fetchOne(
            "SELECT COUNT(*) AS cc
             FROM orden_estado oe
             INNER JOIN estado e ON oe.id_estado = e.id_estado
             WHERE oe.id_orden = ? AND e.nombre = 'Control Calidad'",
            "i",
            [$idOrden]
        );
        $pasoCC = (int)($rowCC['cc'] ?? 0) > 0;
        if (!$pasoCC) {
            return false;
        }

        $rowEst = $this->fetchOne(
            "SELECT e.nombre
             FROM orden_estado oe
             INNER JOIN estado e ON oe.id_estado = e.id_estado
             WHERE oe.id_orden = ?
             ORDER BY oe.sec_orden_estado DESC
             LIMIT 1",
            "i",
            [$idOrden]
        );
        $estActual = $rowEst['nombre'] ?? '';

        return in_array($estActual, ['Reparación', 'Diagnóstico', 'En Proceso'], true);
    }

    private function registrarEnCola(
        int $idOrdenServicio,
        int $idSucursal,
        int $minutosEstimados,
        ?int $idRegla,
        string $prioridad,
        string $motivoEspera,
        int $idUsuario,
        ?int $idTareaExistente = null
    ): int {
        $motivosValidos = [
            'Sin Mecanico Disponible',
            'Sin Especialista',
            'Sin Bahia Mecanica',
            'Vehiculo en Otra Bahia',
            'Espera Repuesto',
            'Espera Servicio Externo',
        ];
        if (!in_array($motivoEspera, $motivosValidos, true)) {
            $motivoEspera = 'Sin Mecanico Disponible';
        }

        $minEst = max(1, $minutosEstimados);

        if ($idTareaExistente !== null && $idTareaExistente > 0) {
            $idTarea = $idTareaExistente;
            $this->executeStatement(
                "UPDATE tarea
                 SET id_bahia = NULL,
                     id_regla = ?,
                     estado_tarea = 'En Cola',
                     prioridad = ?
                 WHERE id_tarea = ?",
                "isi",
                [$idRegla, $prioridad, $idTarea]
            );
        } else {
            $sqlIns = "INSERT INTO tarea
                       (id_orden_servicio, id_bahia, id_regla, estado_tarea, modo_asignacion,
                        prioridad, es_temporal_pausa, fecha_asignacion, tiempo_estimado_min,
                        tiempo_real_min, estado, usuario_creacion)
                       VALUES (?, NULL, ?, 'En Cola', 'Automatica', ?, 0, NOW(), ?, 0, 'activo', ?)";
            $idTarea = $this->executeStatement(
                $sqlIns,
                "iisii",
                [$idOrdenServicio, $idRegla, $prioridad, $minEst, $idUsuario]
            );
        }

        $rowCola = $this->fetchOne(
            "SELECT id_cola
             FROM cola_trabajo
             WHERE id_tarea = ? AND estado_cola = 'Esperando'
             LIMIT 1
             FOR UPDATE",
            "i",
            [$idTarea]
        );
        if ($rowCola) {
            $idCola = (int)$rowCola['id_cola'];
            $this->executeStatement(
                "UPDATE cola_trabajo SET prioridad = ?, motivo_espera = ? WHERE id_cola = ?",
                "ssi",
                [$prioridad, $motivoEspera, $idCola]
            );
        } else {
            $this->executeStatement(
                "INSERT INTO cola_trabajo
                 (id_tarea, id_sucursal, prioridad, motivo_espera, fecha_ingreso, estado_cola)
                 VALUES (?, ?, ?, ?, NOW(), 'Esperando')",
                "iiss",
                [$idTarea, $idSucursal, $prioridad, $motivoEspera]
            );
        }

        return $idTarea;
    }

    private function resolverPrecioOrden(int $idOrden, float $precioServicio): ?int
    {
        $rowEx = $this->fetchOne(
            "SELECT id_precio FROM taller WHERE id_orden = ? AND estado = 'activo' AND id_precio IS NOT NULL LIMIT 1",
            "i",
            [$idOrden]
        );
        if ($rowEx) {
            return (int)$rowEx['id_precio'];
        }

        $rowP = $this->fetchOne(
            "SELECT id_precio FROM precio WHERE estado = 'activo' ORDER BY ABS(monto - ?) ASC, id_precio ASC LIMIT 1",
            "d",
            [$precioServicio]
        );
        if ($rowP) {
            return (int)$rowP['id_precio'];
        }

        return null;
    }

    private function vincularOrdenBahia(int $idOrden, int $idBahia, ?int $idPrecio, int $idUsuario): void
    {
        $row = $this->fetchOne(
            "SELECT id_taller FROM taller WHERE id_orden = ? AND estado = 'activo' LIMIT 1",
            "i",
            [$idOrden]
        );

        if ($row) {
            $this->executeStatement(
                "UPDATE taller SET id_bahia = ?, id_precio = COALESCE(?, id_precio) WHERE id_taller = ?",
                "iii",
                [$idBahia, $idPrecio, (int)$row['id_taller']]
            );
        } else {
            $this->executeStatement(
                "INSERT INTO taller (id_orden, id_bahia, id_precio, estado, usuario_creacion)
                 VALUES (?, ?, ?, 'activo', ?)",
                "iiii",
                [$idOrden, $idBahia, $idPrecio, $idUsuario]
            );
        }

        $this->executeStatement("UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?", "i", [$idBahia]);
    }

    private function asegurarEstadoEnReparacion(int $idOrden, int $idUsuario): void
    {
        $rowAct = $this->fetchOne(
            "SELECT e.nombre
             FROM orden_estado oe
             INNER JOIN estado e ON oe.id_estado = e.id_estado
             WHERE oe.id_orden = ?
             ORDER BY oe.sec_orden_estado DESC
             LIMIT 1",
            "i",
            [$idOrden]
        );
        $actual = $rowAct['nombre'] ?? '';

        if (in_array($actual, ['Reparación', 'En Reparación', 'Control Calidad', 'Listo', 'Entregado'], true)) {
            return;
        }

        $rowEst = $this->fetchOne("SELECT id_estado FROM estado WHERE nombre = 'Reparación' LIMIT 1");
        if ($rowEst) {
            $this->executeStatement(
                "INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES (?, ?, ?)",
                "iii",
                [$idOrden, (int)$rowEst['id_estado'], $idUsuario]
            );
        }
    }
}
