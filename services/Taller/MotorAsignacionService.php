<?php

class MotorAsignacionService
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    public function obtenerReglaActiva(): array
    {
        $sql = "SELECT id_regla, w_especialidad, w_calidad, w_eficiencia, w_equidad, w_marca_veh, w_csat,
                       tope_min_pausa_prol, min_confirmacion
                FROM regla_scoring
                WHERE estado = 'activo'
                ORDER BY id_regla DESC
                LIMIT 1";
        $res = $this->db->query($sql);
        if ($res && $row = $res->fetch_assoc()) {
            return [
                'id_regla' => (int)$row['id_regla'],
                'w_especialidad' => (float)$row['w_especialidad'],
                'w_calidad' => (float)$row['w_calidad'],
                'w_eficiencia' => (float)$row['w_eficiencia'],
                'w_equidad' => (float)$row['w_equidad'],
                'w_marca_veh' => (float)$row['w_marca_veh'],
                'w_csat' => (float)$row['w_csat'],
                'tope_min_pausa_prol' => (int)$row['tope_min_pausa_prol'],
                'min_confirmacion' => (int)$row['min_confirmacion'],
            ];
        }

        return [
            'id_regla' => null,
            'w_especialidad' => 0.30,
            'w_calidad' => 0.20,
            'w_eficiencia' => 0.15,
            'w_equidad' => 0.15,
            'w_marca_veh' => 0.10,
            'w_csat' => 0.10,
            'tope_min_pausa_prol' => 60,
            'min_confirmacion' => 15,
        ];
    }

    public function obtenerContextoServicioOrden(int $idOrden, int $idTipoServicio): array
    {
        $sqlOrd = "SELECT o.id_orden,
                          IFNULL(o.id_sucursal, i.id_sucursal) AS id_sucursal,
                          o.id_inspeccion,
                          i.id_empleado AS id_inspector,
                          i.id_vehiculo,
                          v.id_marca,
                          IFNULL(m.nombre, '') AS marca_nombre,
                          CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', IFNULL(v.placa, ''), ']') AS vehiculo_desc,
                          IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente_nombre
                   FROM orden o
                   INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                   INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                   LEFT JOIN marca m ON v.id_marca = m.id_marca
                   INNER JOIN cliente c ON v.id_cliente = c.id_cliente
                   INNER JOIN persona p ON c.id_persona = p.id_persona
                   WHERE o.id_orden = ? AND o.estado != 'eliminado'
                   LIMIT 1";
        $stmtOrd = $this->db->prepare($sqlOrd);
        $stmtOrd->bind_param("i", $idOrden);
        $stmtOrd->execute();
        $orden = $stmtOrd->get_result()->fetch_assoc();
        if (!$orden) {
            throw new Exception("Orden ORD-$idOrden no encontrada o inactiva.");
        }

        $sqlServ = "SELECT id_tipo_servicio, nombre, tiempo_estimado, IFNULL(precio, 0) AS precio,
                           GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados
                    FROM tipo_servicio
                    WHERE id_tipo_servicio = ?
                    LIMIT 1";
        $stmtServ = $this->db->prepare($sqlServ);
        $stmtServ->bind_param("i", $idTipoServicio);
        $stmtServ->execute();
        $servicio = $stmtServ->get_result()->fetch_assoc();
        if (!$servicio) {
            throw new Exception("Tipo de servicio #$idTipoServicio no encontrado.");
        }

        $sqlDep = "SELECT id_departamento,
                          GREATEST(60, TIMESTAMPDIFF(MINUTE, IFNULL(hora_ini, '08:00:00'), IFNULL(hora_fin, '18:00:00'))) AS jornada_minutos
                   FROM departamento
                   WHERE nombre = 'Mecánica' AND estado = 'activo'
                   LIMIT 1";
        $resDep = $this->db->query($sqlDep);
        $dep = ($resDep && $resDep->num_rows > 0) ? $resDep->fetch_assoc() : ['id_departamento' => null, 'jornada_minutos' => 600];

        $sqlEsp = "SELECT se.id_especialidad, esp.nombre, se.es_obligatoria, se.cantidad_mecanicos, se.es_indivisible
                   FROM servicio_especialidad se
                   INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
                   WHERE se.id_tipo_servicio = ? AND esp.estado = 'activo'";
        $stmtEsp = $this->db->prepare($sqlEsp);
        $stmtEsp->bind_param("i", $idTipoServicio);
        $stmtEsp->execute();
        $rowsEsp = $stmtEsp->get_result()->fetch_all(MYSQLI_ASSOC);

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

        return [
            'id_orden' => (int)$orden['id_orden'],
            'id_sucursal' => (int)($orden['id_sucursal'] ?: 1),
            'id_inspeccion' => (int)$orden['id_inspeccion'],
            'id_inspector' => (int)($orden['id_inspector'] ?? 0),
            'id_vehiculo' => (int)$orden['id_vehiculo'],
            'id_marca' => (int)($orden['id_marca'] ?? 0),
            'marca_nombre' => $orden['marca_nombre'],
            'vehiculo_desc' => trim($orden['vehiculo_desc']),
            'cliente_nombre' => trim($orden['cliente_nombre']),
            'id_tipo_servicio' => (int)$servicio['id_tipo_servicio'],
            'nombre_servicio' => $servicio['nombre'],
            'tiempo_estimado' => $servicio['tiempo_estimado'],
            'minutos_estimados' => (int)$servicio['minutos_estimados'],
            'precio_servicio' => (float)$servicio['precio'],
            'id_departamento_mecanica' => $dep['id_departamento'] ? (int)$dep['id_departamento'] : null,
            'jornada_minutos' => (int)$dep['jornada_minutos'],
            'especialidades_obligatorias' => $obligatorias,
            'especialidades_opcionales' => $opcionales,
            'especialidades_todas' => $todas,
            'tiene_obligatoria' => !empty($obligatorias),
            'cantidad_mecanicos' => max(1, $cantidadMecanicos),
            'es_indivisible' => $esIndivisible,
        ];
    }

    public function buscarBahiasDisponiblesMecanica(int $idSucursal, ?int $idOrdenActual = null): array
    {
        $bahias = [];

        if ($idOrdenActual !== null && $idOrdenActual > 0) {
            $sqlPropia = "SELECT b.id_bahia, b.descripcion, b.estado_bahia, 1 AS reutilizada
                          FROM taller t
                          INNER JOIN bahia b ON t.id_bahia = b.id_bahia
                          INNER JOIN departamento d ON b.id_departamento = d.id_departamento
                          WHERE t.id_orden = ?
                            AND t.estado = 'activo'
                            AND b.id_sucursal = ?
                            AND b.estado = 'activo'
                            AND b.estado_bahia != 'Mantenimiento'
                            AND d.nombre = 'Mecánica'
                            AND d.estado = 'activo'
                            AND (
                                b.estado_bahia = 'Disponible'
                                OR EXISTS (
                                    SELECT 1
                                    FROM asignacion_orden ao0
                                    INNER JOIN asignacion_personal ap0 ON ao0.id_asignacion = ap0.id_asignacion
                                    WHERE ao0.id_orden = t.id_orden
                                      AND ao0.estado = 'activo'
                                      AND ap0.estado = 'activo'
                                      AND ap0.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                                )
                            )
                            AND NOT EXISTS (
                                SELECT 1
                                FROM taller t2
                                INNER JOIN asignacion_orden ao2 ON t2.id_orden = ao2.id_orden AND ao2.estado = 'activo'
                                INNER JOIN asignacion_personal ap2 ON ao2.id_asignacion = ap2.id_asignacion AND ap2.estado = 'activo'
                                WHERE t2.id_bahia = b.id_bahia
                                  AND t2.id_orden != ?
                                  AND t2.estado = 'activo'
                                  AND ap2.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                            )
                          LIMIT 1";
            $stmtP = $this->db->prepare($sqlPropia);
            $stmtP->bind_param("iii", $idOrdenActual, $idSucursal, $idOrdenActual);
            $stmtP->execute();
            if ($propia = $stmtP->get_result()->fetch_assoc()) {
                $propia['id_bahia'] = (int)$propia['id_bahia'];
                $propia['reutilizada'] = true;
                $bahias[$propia['id_bahia']] = $propia;
            }
        }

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
                            FROM taller t
                            INNER JOIN asignacion_orden ao ON t.id_orden = ao.id_orden AND ao.estado = 'activo'
                            INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion AND ap.estado = 'activo'
                            WHERE t.id_bahia = b.id_bahia
                              AND t.estado = 'activo'
                              AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')
                        )
                      ORDER BY b.id_bahia ASC";
        $stmtL = $this->db->prepare($sqlLibres);
        $stmtL->bind_param("i", $idSucursal);
        $stmtL->execute();
        $resL = $stmtL->get_result();
        while ($row = $resL->fetch_assoc()) {
            $idB = (int)$row['id_bahia'];
            if (!isset($bahias[$idB])) {
                $bahias[$idB] = [
                    'id_bahia' => $idB,
                    'descripcion' => $row['descripcion'],
                    'estado_bahia' => $row['estado_bahia'],
                    'reutilizada' => false,
                ];
            }
        }

        return array_values($bahias);
    }

    public function evaluarCandidatos(
        int $idOrden,
        int $idTipoServicio,
        ?int $idAsignacionExcluir = null,
        array $empleadosExcluidos = []
    ): array {
        $regla = $this->obtenerReglaActiva();
        $ctx = $this->obtenerContextoServicioOrden($idOrden, $idTipoServicio);
        $bahias = $this->buscarBahiasDisponiblesMecanica($ctx['id_sucursal'], $idOrden);
        $mapaExcluidos = array_fill_keys(array_map('intval', $empleadosExcluidos), true);

        $sqlBase = "SELECT e.id_empleado,
                           CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS nombre_completo,
                           pu.nombre AS puesto,
                           s.sueldo,
                           e.fecha_creacion
                    FROM empleado e
                    INNER JOIN persona p ON e.id_persona = p.id_persona
                    INNER JOIN puesto pu ON e.id_puesto = pu.id_puesto AND pu.estado = 'activo'
                    INNER JOIN departamento d ON pu.id_departamento = d.id_departamento AND d.nombre = 'Mecánica' AND d.estado = 'activo'
                    INNER JOIN sueldo s ON e.id_sueldo = s.id_sueldo
                    INNER JOIN empleado_sucursal es ON e.id_empleado = es.id_empleado
                    WHERE e.estado = 'activo'
                      AND es.id_sucursal = ?
                      AND es.estado = 'activo'
                      AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
                    GROUP BY e.id_empleado, p.nombre, p.apellido_p, pu.nombre, s.sueldo, e.fecha_creacion";
        $stmtBase = $this->db->prepare($sqlBase);
        $stmtBase->bind_param("i", $ctx['id_sucursal']);
        $stmtBase->execute();
        $empleados = $stmtBase->get_result()->fetch_all(MYSQLI_ASSOC);

        $candidatos = [];
        $descartados = [];
        $excluirId = $idAsignacionExcluir ?? 0;

        if ($excluirId > 0) {
            $stmtRech = $this->db->prepare("SELECT id_empleado FROM detalle_asignacion_p WHERE id_asignacion = ? AND estado = 'inactivo'");
            $stmtRech->bind_param("i", $excluirId);
            $stmtRech->execute();
            $resRech = $stmtRech->get_result();
            while ($rr = $resRech->fetch_assoc()) {
                $mapaExcluidos[(int)$rr['id_empleado']] = true;
            }
        }

        foreach ($empleados as $emp) {
            $idEmp = (int)$emp['id_empleado'];
            if (isset($mapaExcluidos[$idEmp])) {
                $descartados[] = [
                    'id_empleado' => $idEmp,
                    'nombre_completo' => trim($emp['nombre_completo']),
                    'puesto' => $emp['puesto'],
                    'motivo' => 'Excluido por rechazo o vencimiento de confirmación',
                ];
                continue;
            }

            $filtro = $this->evaluarFiltroDuroEmpleado($idEmp, $ctx, $regla, $excluirId);

            if (!$filtro['elegible']) {
                $descartados[] = [
                    'id_empleado' => $idEmp,
                    'nombre_completo' => trim($emp['nombre_completo']),
                    'puesto' => $emp['puesto'],
                    'motivo' => $filtro['motivo'],
                ];
                continue;
            }

            $metricas = $this->calcularMetricasCandidato($idEmp, $emp, $filtro['especialidades_empleado'], $ctx, $regla);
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
        if (!$hayBahia) {
            $motivoBloqueo = "No hay bahías disponibles del departamento Mecánica en esta sucursal.";
        } elseif (!$cumpleCupo) {
            $motivoBloqueo = $ctx['es_indivisible']
                ? "El servicio es indivisible y requiere {$cantRequerida} mecánicos elegibles (disponibles: " . count($candidatos) . ")."
                : "Ningún mecánico de Mecánica supera el filtro duro de disponibilidad o especialidad.";
        }

        $topSeleccionar = $elegibleAsignar ? min($cantRequerida, count($candidatos)) : 0;
        foreach ($candidatos as $idx => &$cand) {
            $cand['posicion'] = $idx + 1;
            $cand['seleccionado'] = ($idx < $topSeleccionar);
        }
        unset($cand);

        return [
            'elegible_asignar' => $elegibleAsignar,
            'motivo_bloqueo' => $motivoBloqueo,
            'regla' => $regla,
            'contexto' => $ctx,
            'bahia_sugerida' => $bahias[0] ?? null,
            'bahias_disponibles' => $bahias,
            'candidatos' => $candidatos,
            'descartados' => $descartados,
        ];
    }

    private function evaluarFiltroDuroEmpleado(int $idEmpleado, array $ctx, array $regla, int $excluirAsignacion): array
    {
        $sqlPerm = "SELECT 1
                    FROM permiso_empleado
                    WHERE id_empleado = ?
                      AND estado = 'activo'
                      AND (fecha_inicio IS NULL OR fecha_inicio <= CURDATE())
                      AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())
                    LIMIT 1";
        $stmtPerm = $this->db->prepare($sqlPerm);
        $stmtPerm->bind_param("i", $idEmpleado);
        $stmtPerm->execute();
        if ($stmtPerm->get_result()->num_rows > 0) {
            return ['elegible' => false, 'motivo' => 'Permiso activo en la fecha actual'];
        }

        $sqlBloq = "SELECT ap.estado_asignacion, ts.nombre AS servicio
                    FROM detalle_asignacion_p dap
                    INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                    INNER JOIN tipo_servicio ts ON ap.id_tipo_servicio = ts.id_tipo_servicio
                    WHERE dap.id_empleado = ?
                      AND dap.estado = 'activo'
                      AND ap.estado = 'activo'
                      AND ap.id_asignacion != ?
                      AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Listo_Reanudar')
                    LIMIT 1";
        $stmtBloq = $this->db->prepare($sqlBloq);
        $stmtBloq->bind_param("ii", $idEmpleado, $excluirAsignacion);
        $stmtBloq->execute();
        if ($rowBloq = $stmtBloq->get_result()->fetch_assoc()) {
            return [
                'elegible' => false,
                'motivo' => "Ocupado en estado {$rowBloq['estado_asignacion']} ({$rowBloq['servicio']})",
            ];
        }

        $sqlTiempoAbierto = "SELECT 1
                             FROM registro_tiempos rt
                             INNER JOIN asignacion_personal ap ON rt.id_asignacion = ap.id_asignacion
                             INNER JOIN detalle_asignacion_p dap ON ap.id_asignacion = dap.id_asignacion
                             WHERE dap.id_empleado = ?
                               AND dap.estado = 'activo'
                               AND ap.estado = 'activo'
                               AND ap.id_asignacion != ?
                               AND rt.estado = 'activo'
                               AND rt.hora_fin IS NULL
                             LIMIT 1";
        $stmtTA = $this->db->prepare($sqlTiempoAbierto);
        $stmtTA->bind_param("ii", $idEmpleado, $excluirAsignacion);
        $stmtTA->execute();
        if ($stmtTA->get_result()->num_rows > 0) {
            return ['elegible' => false, 'motivo' => 'Posee un tramo de tiempo abierto (hora_fin IS NULL)'];
        }

        $sqlPausaProl = "SELECT ap.id_asignacion
                         FROM detalle_asignacion_p dap
                         INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                         WHERE dap.id_empleado = ?
                           AND dap.estado = 'activo'
                           AND ap.estado = 'activo'
                           AND ap.id_asignacion != ?
                           AND ap.estado_asignacion = 'Pausado_Prolongada'
                         LIMIT 1";
        $stmtPP = $this->db->prepare($sqlPausaProl);
        $stmtPP->bind_param("ii", $idEmpleado, $excluirAsignacion);
        $stmtPP->execute();
        $enPausaProlongada = $stmtPP->get_result()->num_rows > 0;

        if ($enPausaProlongada && $ctx['minutos_estimados'] > (int)$regla['tope_min_pausa_prol']) {
            return [
                'elegible' => false,
                'motivo' => "Liberado por pausa prolongada: servicio de {$ctx['minutos_estimados']} min excede tope de {$regla['tope_min_pausa_prol']} min",
            ];
        }

        $sqlEsp = "SELECT ee.id_especialidad, esp.nombre
                   FROM empleado_especialidad ee
                   INNER JOIN especialidad esp ON ee.id_especialidad = esp.id_especialidad
                   WHERE ee.id_empleado = ? AND ee.estado = 'activo' AND esp.estado = 'activo'";
        $stmtEsp = $this->db->prepare($sqlEsp);
        $stmtEsp->bind_param("i", $idEmpleado);
        $stmtEsp->execute();
        $resEsp = $stmtEsp->get_result();

        $empEspIds = [];
        $empEspNombres = [];
        while ($r = $resEsp->fetch_assoc()) {
            $idE = (int)$r['id_especialidad'];
            $empEspIds[$idE] = true;
            $empEspNombres[$idE] = $r['nombre'];
        }

        foreach ($ctx['especialidades_obligatorias'] as $idObl => $infoObl) {
            if (!isset($empEspIds[$idObl])) {
                return [
                    'elegible' => false,
                    'motivo' => "Falta especialidad obligatoria: {$infoObl['nombre']}",
                ];
            }
        }

        return [
            'elegible' => true,
            'en_pausa_prolongada' => $enPausaProlongada,
            'especialidades_empleado' => $empEspIds,
            'especialidades_nombres' => $empEspNombres,
        ];
    }

    private function calcularMetricasCandidato(int $idEmp, array $empRow, array $empEspIds, array $ctx, array $regla): array
    {
        $mEspecialidad = $this->calcularMetricaEspecialidad($empEspIds, $ctx);
        $calidadInfo = $this->calcularMetricaCalidad($idEmp);
        $eficienciaInfo = $this->calcularMetricaEficiencia($idEmp);
        $equidadInfo = $this->calcularMetricaEquidad($idEmp, $ctx['jornada_minutos']);
        $experienciaInfo = $this->calcularMetricaExperiencia($idEmp, $ctx);
        $csatInfo = $this->calcularMetricaCsat($idEmp);
        $inactividadInfo = $this->obtenerInactividad($idEmp, $empRow['fecha_creacion']);

        $mCalidad = $calidadInfo['puntaje'];
        $mEficiencia = $eficienciaInfo['puntaje'];
        $mEquidad = $equidadInfo['puntaje'];
        $mExperiencia = $experienciaInfo['puntaje'];
        $mCsat = $csatInfo['puntaje'];

        $sumaPesos = $regla['w_especialidad'] + $regla['w_calidad'] + $regla['w_eficiencia']
                   + $regla['w_equidad'] + $regla['w_marca_veh'] + $regla['w_csat'];
        if ($sumaPesos <= 0) {
            $sumaPesos = 1.0;
        }

        $puntajeTotal = (
            ($mEspecialidad * $regla['w_especialidad']) +
            ($mCalidad * $regla['w_calidad']) +
            ($mEficiencia * $regla['w_eficiencia']) +
            ($mEquidad * $regla['w_equidad']) +
            ($mExperiencia * $regla['w_marca_veh']) +
            ($mCsat * $regla['w_csat'])
        ) / $sumaPesos;

        return [
            'puntaje_calculado' => round($puntajeTotal, 2),
            'metricas' => [
                'Pe' => round($mEspecialidad, 2),
                'Pq' => round($mCalidad, 2),
                'Pt' => round($mEficiencia, 2),
                'Pb' => round($mEquidad, 2),
                'Pm' => round($mExperiencia, 2),
                'Ps' => round($mCsat, 2),
                'especialidad' => round($mEspecialidad, 2),
                'calidad' => round($mCalidad, 2),
                'eficiencia' => round($mEficiencia, 2),
                'equidad' => round($mEquidad, 2),
                'experiencia_marca' => round($mExperiencia, 2),
                'csat' => round($mCsat, 2),
            ],
            'detalle_metricas' => [
                'reclamos_90d' => $calidadInfo['reclamos_90d'],
                'completados_90d' => $calidadInfo['completados_90d'],
                'ratio_eficiencia' => $eficienciaInfo['ratio'],
                'minutos_trabajados_hoy' => $equidadInfo['minutos_hoy'],
                'jornada_minutos' => $ctx['jornada_minutos'],
                'trabajos_marca' => $experienciaInfo['trabajos_marca'],
                'fue_inspector' => $experienciaInfo['fue_inspector'],
                'atendio_vehiculo_antes' => $experienciaInfo['atendio_vehiculo_antes'],
                'respuestas_csat' => $csatInfo['total_respuestas'],
            ],
            'segundos_inactivo' => $inactividadInfo['segundos'],
            'ultimo_cierre' => $inactividadInfo['ultimo_cierre'],
        ];
    }

    private function calcularMetricaEspecialidad(array $empEspIds, array $ctx): float
    {
        $todas = $ctx['especialidades_todas'];
        if (empty($todas)) {
            return 100.0;
        }

        $obl = $ctx['especialidades_obligatorias'];
        $opt = $ctx['especialidades_opcionales'];

        if (!empty($obl) && !empty($opt)) {
            $matchOpt = 0;
            foreach ($opt as $idOpt => $_) {
                if (isset($empEspIds[$idOpt])) {
                    $matchOpt++;
                }
            }
            return 70.0 + (($matchOpt / count($opt)) * 30.0);
        }

        $match = 0;
        foreach ($todas as $idEsp => $_) {
            if (isset($empEspIds[$idEsp])) {
                $match++;
            }
        }

        return ($match / count($todas)) * 100.0;
    }

    private function calcularMetricaCalidad(int $idEmp): array
    {
        $sqlReclamos = "SELECT COUNT(DISTINCT rg.id_reclamo) AS reclamos
                        FROM reclamo_garantia rg
                        INNER JOIN orden_servicio os ON rg.id_item_afectado = os.sec_serv
                        INNER JOIN asignacion_orden ao ON os.id_orden = ao.id_orden AND ao.estado = 'activo'
                        INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                            AND ap.id_tipo_servicio = os.id_tipo_servicio
                            AND ap.estado_asignacion = 'Completado'
                            AND ap.estado = 'activo'
                        INNER JOIN detalle_asignacion_p dap ON ap.id_asignacion = dap.id_asignacion
                            AND dap.estado = 'activo'
                        WHERE dap.id_empleado = ?
                          AND rg.tipo_item = 'servicio'
                          AND rg.estado_reclamo = 'Aprobado'
                          AND rg.estado = 'activo'
                          AND rg.fecha_reclamo >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $stmtR = $this->db->prepare($sqlReclamos);
        $stmtR->bind_param("i", $idEmp);
        $stmtR->execute();
        $reclamos = (int)($stmtR->get_result()->fetch_assoc()['reclamos'] ?? 0);

        $sqlComp = "SELECT COUNT(DISTINCT ap.id_asignacion) AS total
                    FROM detalle_asignacion_p dap
                    INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                    LEFT JOIN registro_tiempos rt ON ap.id_asignacion = rt.id_asignacion AND rt.estado = 'activo'
                    WHERE dap.id_empleado = ?
                      AND dap.estado = 'activo'
                      AND ap.estado = 'activo'
                      AND ap.estado_asignacion = 'Completado'
                      AND IFNULL(rt.hora_fin, ap.fecha_asignacion) >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $stmtC = $this->db->prepare($sqlComp);
        $stmtC->bind_param("i", $idEmp);
        $stmtC->execute();
        $completados = (int)($stmtC->get_result()->fetch_assoc()['total'] ?? 0);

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
        $sql = "SELECT ap.id_asignacion,
                       GREATEST(60, TIME_TO_SEC(IFNULL(ts.tiempo_estimado, '00:30:00'))) AS seg_estimados,
                       SUM(GREATEST(1, TIMESTAMPDIFF(SECOND, rt.hora_inicio, rt.hora_fin))) AS seg_reales
                FROM detalle_asignacion_p dap
                INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                INNER JOIN tipo_servicio ts ON ap.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN registro_tiempos rt ON ap.id_asignacion = rt.id_asignacion
                WHERE dap.id_empleado = ?
                  AND dap.estado = 'activo'
                  AND ap.estado = 'activo'
                  AND ap.estado_asignacion = 'Completado'
                  AND rt.estado = 'activo'
                  AND rt.hora_inicio IS NOT NULL
                  AND rt.hora_fin IS NOT NULL
                GROUP BY ap.id_asignacion, ts.tiempo_estimado
                HAVING MAX(rt.hora_fin) >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("i", $idEmp);
        $stmt->execute();
        $res = $stmt->get_result();

        $totalEstimado = 0.0;
        $totalReal = 0.0;
        while ($row = $res->fetch_assoc()) {
            $totalEstimado += (float)$row['seg_estimados'];
            $totalReal += (float)$row['seg_reales'];
        }

        if ($totalReal <= 0) {
            return ['puntaje' => 75.0, 'ratio' => null];
        }

        $ratio = $totalEstimado / $totalReal;
        if ($ratio >= 1.0) {
            $puntaje = min(100.0, 85.0 + (($ratio - 1.0) / 0.25) * 15.0);
        } else {
            $puntaje = max(0.0, $ratio * 85.0);
        }

        return ['puntaje' => $puntaje, 'ratio' => round($ratio, 2)];
    }

    private function calcularMetricaEquidad(int $idEmp, int $jornadaMinutos): array
    {
        $sql = "SELECT IFNULL(SUM(
                    GREATEST(0, TIMESTAMPDIFF(
                        SECOND,
                        GREATEST(rt.hora_inicio, TIMESTAMP(CURDATE(), '00:00:00')),
                        IFNULL(rt.hora_fin, NOW())
                    ))
                ), 0) AS seg_hoy
                FROM detalle_asignacion_p dap
                INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                INNER JOIN registro_tiempos rt ON ap.id_asignacion = rt.id_asignacion
                WHERE dap.id_empleado = ?
                  AND dap.estado = 'activo'
                  AND ap.estado = 'activo'
                  AND rt.estado = 'activo'
                  AND rt.hora_inicio IS NOT NULL
                  AND IFNULL(rt.hora_fin, NOW()) >= TIMESTAMP(CURDATE(), '00:00:00')";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("i", $idEmp);
        $stmt->execute();
        $segHoy = (float)($stmt->get_result()->fetch_assoc()['seg_hoy'] ?? 0);
        $minHoy = $segHoy / 60.0;

        $jornada = max(60, $jornadaMinutos);
        $puntaje = max(0.0, min(100.0, (1.0 - ($minHoy / $jornada)) * 100.0));

        return [
            'puntaje' => $puntaje,
            'minutos_hoy' => round($minHoy, 1),
        ];
    }

    private function calcularMetricaExperiencia(int $idEmp, array $ctx): array
    {
        $trabajosMarca = 0;
        if ($ctx['id_marca'] > 0) {
            $sqlMarca = "SELECT COUNT(DISTINCT ap.id_asignacion) AS total
                         FROM detalle_asignacion_p dap
                         INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                         INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                         INNER JOIN orden o ON ao.id_orden = o.id_orden AND o.estado != 'eliminado'
                         INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                         INNER JOIN vehiculo v ON i.id_vehiculo = v.sec_vehiculo
                         WHERE dap.id_empleado = ?
                           AND dap.estado = 'activo'
                           AND ap.estado = 'activo'
                           AND ap.estado_asignacion = 'Completado'
                           AND v.id_marca = ?";
            $stmtM = $this->db->prepare($sqlMarca);
            $stmtM->bind_param("ii", $idEmp, $ctx['id_marca']);
            $stmtM->execute();
            $trabajosMarca = (int)($stmtM->get_result()->fetch_assoc()['total'] ?? 0);
        }

        $fueInspector = ($ctx['id_inspector'] > 0 && $idEmp === $ctx['id_inspector']);

        $sqlVeh = "SELECT 1
                   FROM detalle_asignacion_p dap
                   INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                   INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                   INNER JOIN orden o ON ao.id_orden = o.id_orden AND o.estado != 'eliminado'
                   INNER JOIN inspeccion i ON o.id_inspeccion = i.id_inspeccion
                   WHERE dap.id_empleado = ?
                     AND dap.estado = 'activo'
                     AND ap.estado = 'activo'
                     AND ap.estado_asignacion = 'Completado'
                     AND i.id_vehiculo = ?
                     AND o.id_orden != ?
                   LIMIT 1";
        $stmtV = $this->db->prepare($sqlVeh);
        $stmtV->bind_param("iii", $idEmp, $ctx['id_vehiculo'], $ctx['id_orden']);
        $stmtV->execute();
        $atendioAntes = $stmtV->get_result()->num_rows > 0;

        $baseMarca = min(85.0, $trabajosMarca * 17.0);
        $bono = ($fueInspector || $atendioAntes) ? 15.0 : 0.0;

        return [
            'puntaje' => min(100.0, $baseMarca + $bono),
            'trabajos_marca' => $trabajosMarca,
            'fue_inspector' => $fueInspector,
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
                  AND EXISTS (
                      SELECT 1
                      FROM asignacion_orden ao
                      INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                      INNER JOIN detalle_asignacion_p dap ON ap.id_asignacion = dap.id_asignacion
                      WHERE ao.id_orden = erm.id_orden
                        AND ao.estado = 'activo'
                        AND ap.estado = 'activo'
                        AND ap.estado_asignacion = 'Completado'
                        AND dap.estado = 'activo'
                        AND dap.id_empleado = ?
                  )";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("i", $idEmp);
        $stmt->execute();
        $res = $stmt->get_result();

        $valores = [];
        while ($row = $res->fetch_assoc()) {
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
            return ['puntaje' => 75.0, 'total_respuestas' => 0];
        }

        return [
            'puntaje' => array_sum($valores) / count($valores),
            'total_respuestas' => count($valores),
        ];
    }

    private function obtenerInactividad(int $idEmp, string $fechaCreacionEmp): array
    {
        $sql = "SELECT MAX(rt.hora_fin) AS ultimo_cierre,
                       TIMESTAMPDIFF(SECOND, IFNULL(MAX(rt.hora_fin), ?), NOW()) AS segundos_inactivo
                FROM detalle_asignacion_p dap
                INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                INNER JOIN registro_tiempos rt ON ap.id_asignacion = rt.id_asignacion
                WHERE dap.id_empleado = ?
                  AND dap.estado = 'activo'
                  AND rt.estado = 'activo'
                  AND rt.hora_fin IS NOT NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("si", $fechaCreacionEmp, $idEmp);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();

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
            $existente = $this->buscarAsignacionActivaServicio($idOrden, $idTipoServicio);
            if ($existente && $existente['estado_asignacion'] !== 'En Cola') {
                if (!$this->esReworkPermitido($idOrden, $existente['estado_asignacion'])) {
                    if ($transaccionPropia) {
                        $this->db->commit();
                    }
                    return [
                        'asignado' => false,
                        'en_cola' => false,
                        'ya_asignado' => true,
                        'id_asignacion' => (int)$existente['id_asignacion'],
                        'motivo' => "El servicio ya posee una asignación en estado {$existente['estado_asignacion']}.",
                    ];
                }
                $existente = null;
            }

            $idAsigEnCola = $existente ? (int)$existente['id_asignacion'] : null;
            $eval = $this->evaluarCandidatos($idOrden, $idTipoServicio, $idAsigEnCola, $empleadosExcluidos);
            $regla = $eval['regla'];
            $ctx = $eval['contexto'];

            $bahiaElegida = null;
            if ($idBahiaForzada !== null) {
                foreach ($eval['bahias_disponibles'] as $b) {
                    if ((int)$b['id_bahia'] === $idBahiaForzada) {
                        $bahiaElegida = $b;
                        break;
                    }
                }
            } else {
                $bahiaElegida = $eval['bahia_sugerida'];
            }

            if (!$eval['elegible_asignar'] || !$bahiaElegida) {
                $motivo = !$bahiaElegida && $idBahiaForzada !== null
                    ? 'La bahía seleccionada no pertenece a Mecánica o no está disponible.'
                    : ($eval['motivo_bloqueo'] ?? 'Sin recursos disponibles.');

                if ($encolarSiNoDisponible) {
                    $idCola = $this->registrarEnCola($idOrden, $idTipoServicio, $regla['id_regla'], $prioridad, $idUsuario, $idAsigEnCola);
                    if ($transaccionPropia) {
                        $this->db->commit();
                    }
                    return [
                        'asignado' => false,
                        'en_cola' => true,
                        'id_asignacion' => $idCola,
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
                    'id_asignacion' => $idAsigEnCola,
                    'motivo' => $motivo,
                    'evaluacion' => $eval,
                ];
            }

            $seleccionados = array_values(array_filter($eval['candidatos'], fn(array $c): bool => !empty($c['seleccionado'])));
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

            $minConfirmacion = max(1, (int)$regla['min_confirmacion']);
            $idRegla = $regla['id_regla'];

            if ($idAsigEnCola !== null) {
                $sqlUpd = "UPDATE asignacion_personal
                           SET id_empleado = NULL,
                               id_regla = ?,
                               fecha_asignacion = NOW(),
                               hora_asignacion = CURTIME(),
                               estado_asignacion = 'Pendiente',
                               modo_asignacion = 'Automatica',
                               motivo_anulacion = NULL,
                               puntaje_calculado = ?,
                               prioridad = ?,
                               es_temporal_pausa = ?,
                               fecha_limite_confirmacion = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                               estado = 'activo'
                           WHERE id_asignacion = ?";
                $stmtUpd = $this->db->prepare($sqlUpd);
                $stmtUpd->bind_param("idsiii", $idRegla, $puntajePromedio, $prioridad, $esTemporalPausa, $minConfirmacion, $idAsigEnCola);
                $stmtUpd->execute();
                $idAsignacion = $idAsigEnCola;

                $stmtClean = $this->db->prepare("DELETE FROM detalle_asignacion_p WHERE id_asignacion = ?");
                $stmtClean->bind_param("i", $idAsignacion);
                $stmtClean->execute();
            } else {
                $sqlIns = "INSERT INTO asignacion_personal
                           (id_empleado, id_tipo_servicio, id_regla, fecha_asignacion, hora_asignacion,
                            estado_asignacion, modo_asignacion, puntaje_calculado, prioridad,
                            es_temporal_pausa, fecha_limite_confirmacion, estado, usuario_creacion)
                           VALUES (NULL, ?, ?, NOW(), CURTIME(), 'Pendiente', 'Automatica', ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), 'activo', ?)";
                $stmtIns = $this->db->prepare($sqlIns);
                $stmtIns->bind_param("iidsiii", $idTipoServicio, $idRegla, $puntajePromedio, $prioridad, $esTemporalPausa, $minConfirmacion, $idUsuario);
                $stmtIns->execute();
                $idAsignacion = (int)$stmtIns->insert_id;

                $stmtAO = $this->db->prepare("INSERT INTO asignacion_orden (id_orden, id_asignacion, estado) VALUES (?, ?, 'activo')");
                $stmtAO->bind_param("ii", $idOrden, $idAsignacion);
                $stmtAO->execute();
            }

            $stmtDet = $this->db->prepare("INSERT INTO detalle_asignacion_p (id_asignacion, id_empleado, estado) VALUES (?, ?, 'activo')");
            foreach ($seleccionados as $sel) {
                $idEmpSel = (int)$sel['id_empleado'];
                $stmtDet->bind_param("ii", $idAsignacion, $idEmpSel);
                $stmtDet->execute();
            }

            $idBahia = (int)$bahiaElegida['id_bahia'];
            $idPrecio = $idPrecioForzado ?? $this->resolverPrecioOrden($idOrden, $ctx['precio_servicio']);
            $this->vincularOrdenBahia($idOrden, $idBahia, $idPrecio, $idUsuario);

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'asignado' => true,
                'en_cola' => false,
                'id_asignacion' => $idAsignacion,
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
            $sqlServ = "SELECT id_tipo_servicio
                        FROM orden_servicio
                        WHERE id_orden = ? AND estado = 'activo'
                        ORDER BY sec_serv ASC";
            $stmt = $this->db->prepare($sqlServ);
            $stmt->bind_param("i", $idOrden);
            $stmt->execute();
            $servicios = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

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
            $pendientes = $this->listarServiciosPendientesAuto($idSucursal);
            $asignados = [];

            foreach ($pendientes as $item) {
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
                       os.id_tipo_servicio,
                       ts.nombre AS nombre_servicio,
                       ts.tiempo_estimado,
                       GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(ts.tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados,
                       ts.precio,
                       CONCAT(IFNULL(m.nombre, ''), ' ', IFNULL(v.modelo, ''), ' [', IFNULL(v.placa, ''), ']') AS vehiculo,
                       IF(p.tipo_persona = 'Juridica', p.nombre, CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, ''))) AS cliente,
                       ap_cola.id_asignacion AS id_asignacion_cola,
                       IFNULL(ap_cola.prioridad, 'Normal') AS prioridad,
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
                LEFT JOIN (
                    SELECT ao.id_orden, ap.id_tipo_servicio, ap.id_asignacion, ap.prioridad
                    FROM asignacion_orden ao
                    INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                    WHERE ao.estado = 'activo'
                      AND ap.estado = 'activo'
                      AND ap.estado_asignacion = 'En Cola'
                ) ap_cola ON ap_cola.id_orden = o.id_orden AND ap_cola.id_tipo_servicio = os.id_tipo_servicio
                WHERE o.id_sucursal = ?
                  AND o.estado = 'activo'
                  AND NOT EXISTS (
                      SELECT 1
                      FROM asignacion_orden ao2
                      INNER JOIN asignacion_personal ap2 ON ao2.id_asignacion = ap2.id_asignacion
                      WHERE ao2.id_orden = o.id_orden
                        AND ao2.estado = 'activo'
                        AND ap2.id_tipo_servicio = os.id_tipo_servicio
                        AND ap2.estado = 'activo'
                        AND ap2.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar', 'Completado')
                  )
                HAVING IFNULL(estado_orden, '') NOT IN ('Control Calidad', 'Listo', 'Entregado')
                ORDER BY FIELD(IFNULL(ap_cola.prioridad, 'Normal'), 'Urgente', 'Alta', 'Normal', 'Baja'),
                         o.id_orden ASC,
                         os.sec_serv ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("i", $idSucursal);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public function pausarAsignacion(
        int $idAsignacion,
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
            $sqlInfo = "SELECT ap.id_asignacion, ap.estado_asignacion, ap.es_temporal_pausa,
                               ao.id_orden, o.id_sucursal, t.id_bahia
                        FROM asignacion_personal ap
                        INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                        INNER JOIN orden o ON ao.id_orden = o.id_orden
                        LEFT JOIN taller t ON o.id_orden = t.id_orden AND t.estado = 'activo'
                        WHERE ap.id_asignacion = ? AND ap.estado = 'activo'
                        LIMIT 1";
            $stmtInfo = $this->db->prepare($sqlInfo);
            $stmtInfo->bind_param("i", $idAsignacion);
            $stmtInfo->execute();
            $info = $stmtInfo->get_result()->fetch_assoc();

            if (!$info) {
                throw new Exception("La asignación indicada no existe o no está activa.");
            }
            if ($info['estado_asignacion'] !== 'En Curso') {
                throw new Exception("Solo se pueden pausar asignaciones en estado 'En Curso'.");
            }
            if ($tipoPausa === 'Prolongada' && (int)$info['es_temporal_pausa'] === 1) {
                throw new Exception("Un trabajo temporal asumido durante una pausa prolongada no puede entrar en otra pausa prolongada.");
            }

            $idArticulo = ($tipoPausa === 'Prolongada' && $idArticuloEspera !== null && $idArticuloEspera > 0)
                ? $idArticuloEspera
                : null;

            if ($idArticulo !== null) {
                $stmtArt = $this->db->prepare("SELECT 1 FROM repuesto_articulo WHERE id_articulo = ? LIMIT 1");
                $stmtArt->bind_param("i", $idArticulo);
                $stmtArt->execute();
                if ($stmtArt->get_result()->num_rows === 0) {
                    throw new Exception("El artículo en espera seleccionado no existe.");
                }
            }

            $sqlUpdRT = "UPDATE registro_tiempos
                         SET hora_fin = NOW(),
                             tipo_pausa = ?,
                             motivo_pausa = ?,
                             id_articulo_espera = ?
                         WHERE id_asignacion = ?
                           AND estado = 'activo'
                           AND hora_fin IS NULL";
            $stmtRT = $this->db->prepare($sqlUpdRT);
            $stmtRT->bind_param("ssii", $tipoPausa, $motivoLimpio, $idArticulo, $idAsignacion);
            $stmtRT->execute();

            if ($stmtRT->affected_rows === 0) {
                $sqlInsRT = "INSERT INTO registro_tiempos
                             (id_asignacion, hora_inicio, hora_fin, tipo_pausa, motivo_pausa, id_articulo_espera, estado, usuario_creacion)
                             VALUES (?, NOW(), NOW(), ?, ?, ?, 'activo', ?)";
                $stmtInsRT = $this->db->prepare($sqlInsRT);
                $stmtInsRT->bind_param("issii", $idAsignacion, $tipoPausa, $motivoLimpio, $idArticulo, $idUsuario);
                $stmtInsRT->execute();
            }

            $nuevoEstado = $tipoPausa === 'Corta' ? 'Pausado_Corta' : 'Pausado_Prolongada';
            $stmtUpdAP = $this->db->prepare("UPDATE asignacion_personal SET estado_asignacion = ? WHERE id_asignacion = ?");
            $stmtUpdAP->bind_param("si", $nuevoEstado, $idAsignacion);
            $stmtUpdAP->execute();

            if (!empty($info['id_bahia'])) {
                $idBahia = (int)$info['id_bahia'];
                $stmtB = $this->db->prepare("UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?");
                $stmtB->bind_param("i", $idBahia);
                $stmtB->execute();
            }

            $autoAsignadosCola = [];
            if ($tipoPausa === 'Prolongada' && !empty($info['id_sucursal'])) {
                $autoAsignadosCola = $this->procesarColaSucursal((int)$info['id_sucursal'], $idUsuario, false);
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_asignacion' => $idAsignacion,
                'estado_asignacion' => $nuevoEstado,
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

            $sql = "SELECT DISTINCT ap.id_asignacion, ao.id_orden, rt.id_articulo_espera
                    FROM asignacion_personal ap
                    INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                    INNER JOIN orden o ON ao.id_orden = o.id_orden AND o.estado = 'activo'
                    INNER JOIN registro_tiempos rt ON rt.id_tiempo = (
                        SELECT MAX(rt2.id_tiempo)
                        FROM registro_tiempos rt2
                        WHERE rt2.id_asignacion = ap.id_asignacion
                          AND rt2.estado = 'activo'
                          AND rt2.tipo_pausa = 'Prolongada'
                    )
                    WHERE ap.estado = 'activo'
                      AND ap.estado_asignacion = 'Pausado_Prolongada'
                      AND o.id_sucursal = ?
                      AND rt.id_articulo_espera IN ($placeholders)";
            $stmt = $this->db->prepare($sql);
            $params = array_merge([$idSucursal], $idsLimpios);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $pendientes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            $promovidas = [];
            if (!empty($pendientes)) {
                $stmtUpd = $this->db->prepare(
                    "UPDATE asignacion_personal
                     SET estado_asignacion = 'Listo_Reanudar', prioridad = 'Urgente'
                     WHERE id_asignacion = ?"
                );
                foreach ($pendientes as $p) {
                    $idAsig = (int)$p['id_asignacion'];
                    $stmtUpd->bind_param("i", $idAsig);
                    $stmtUpd->execute();
                    $promovidas[] = [
                        'id_asignacion' => $idAsig,
                        'id_orden' => (int)$p['id_orden'],
                        'id_articulo_espera' => (int)$p['id_articulo_espera'],
                    ];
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

    public function marcarListoReanudar(int $idAsignacion, bool $transaccionPropia = true): array
    {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT estado_asignacion FROM asignacion_personal WHERE id_asignacion = ? AND estado = 'activo' LIMIT 1"
            );
            $stmt->bind_param("i", $idAsignacion);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if (!$row || $row['estado_asignacion'] !== 'Pausado_Prolongada') {
                throw new Exception("Solo una asignación en 'Pausado_Prolongada' puede marcarse como 'Listo_Reanudar'.");
            }

            $stmtUpd = $this->db->prepare(
                "UPDATE asignacion_personal
                 SET estado_asignacion = 'Listo_Reanudar', prioridad = 'Urgente'
                 WHERE id_asignacion = ?"
            );
            $stmtUpd->bind_param("i", $idAsignacion);
            $stmtUpd->execute();

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_asignacion' => $idAsignacion,
                'estado_asignacion' => 'Listo_Reanudar',
                'prioridad' => 'Urgente',
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function reanudarAsignacion(int $idAsignacion, int $idUsuario, bool $transaccionPropia = true): array
    {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sql = "SELECT ap.id_asignacion, ap.estado_asignacion, ao.id_orden, t.id_bahia
                    FROM asignacion_personal ap
                    INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                    LEFT JOIN taller t ON ao.id_orden = t.id_orden AND t.estado = 'activo'
                    WHERE ap.id_asignacion = ? AND ap.estado = 'activo'
                    LIMIT 1";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param("i", $idAsignacion);
            $stmt->execute();
            $info = $stmt->get_result()->fetch_assoc();

            if (!$info) {
                throw new Exception("La asignación indicada no existe.");
            }
            if (!in_array($info['estado_asignacion'], ['Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar'], true)) {
                throw new Exception("La asignación no se encuentra en un estado pausado o listo para reanudar.");
            }

            $sqlOcupado = "SELECT CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS mecanico, ts.nombre AS servicio
                           FROM detalle_asignacion_p dap
                           INNER JOIN detalle_asignacion_p dap_otro ON dap.id_empleado = dap_otro.id_empleado AND dap_otro.estado = 'activo'
                           INNER JOIN asignacion_personal ap_otro ON dap_otro.id_asignacion = ap_otro.id_asignacion AND ap_otro.estado = 'activo'
                           INNER JOIN tipo_servicio ts ON ap_otro.id_tipo_servicio = ts.id_tipo_servicio
                           INNER JOIN empleado e ON dap.id_empleado = e.id_empleado
                           INNER JOIN persona p ON e.id_persona = p.id_persona
                           WHERE dap.id_asignacion = ?
                             AND dap.estado = 'activo'
                             AND ap_otro.id_asignacion != ?
                             AND (
                                 ap_otro.estado_asignacion IN ('En Curso', 'Pausado_Corta')
                                 OR EXISTS (
                                     SELECT 1 FROM registro_tiempos rt
                                     WHERE rt.id_asignacion = ap_otro.id_asignacion
                                       AND rt.estado = 'activo'
                                       AND rt.hora_fin IS NULL
                                 )
                             )
                           LIMIT 1";
            $stmtOc = $this->db->prepare($sqlOcupado);
            $stmtOc->bind_param("ii", $idAsignacion, $idAsignacion);
            $stmtOc->execute();
            if ($rowOc = $stmtOc->get_result()->fetch_assoc()) {
                throw new Exception("El técnico {$rowOc['mecanico']} aún tiene en curso '{$rowOc['servicio']}'. Debe concluirlo antes de reanudar.");
            }

            $stmtInsRT = $this->db->prepare(
                "INSERT INTO registro_tiempos (id_asignacion, hora_inicio, tipo_pausa, estado, usuario_creacion)
                 VALUES (?, NOW(), 'Ninguna', 'activo', ?)"
            );
            $stmtInsRT->bind_param("ii", $idAsignacion, $idUsuario);
            $stmtInsRT->execute();

            $stmtUpdAP = $this->db->prepare("UPDATE asignacion_personal SET estado_asignacion = 'En Curso' WHERE id_asignacion = ?");
            $stmtUpdAP->bind_param("i", $idAsignacion);
            $stmtUpdAP->execute();

            if (!empty($info['id_bahia'])) {
                $idBahia = (int)$info['id_bahia'];
                $stmtB = $this->db->prepare("UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?");
                $stmtB->bind_param("i", $idBahia);
                $stmtB->execute();
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'id_asignacion' => $idAsignacion,
                'estado_asignacion' => 'En Curso',
            ];
        } catch (Throwable $e) {
            if ($transaccionPropia) {
                $this->db->rollback();
            }
            throw $e;
        }
    }

    public function rechazarAsignacion(
        int $idAsignacion,
        ?int $idEmpleadoRechaza,
        int $idUsuario,
        bool $transaccionPropia = true
    ): array {
        if ($transaccionPropia) {
            $this->db->begin_transaction();
        }

        try {
            $sqlInfo = "SELECT ap.id_asignacion, ap.id_tipo_servicio, ap.estado_asignacion, ap.prioridad,
                               ao.id_orden, t.id_bahia
                        FROM asignacion_personal ap
                        INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                        LEFT JOIN taller t ON ao.id_orden = t.id_orden AND t.estado = 'activo'
                        WHERE ap.id_asignacion = ? AND ap.estado = 'activo'
                        LIMIT 1";
            $stmtInfo = $this->db->prepare($sqlInfo);
            $stmtInfo->bind_param("i", $idAsignacion);
            $stmtInfo->execute();
            $info = $stmtInfo->get_result()->fetch_assoc();

            if (!$info) {
                throw new Exception("La asignación indicada no existe.");
            }
            if ($info['estado_asignacion'] !== 'Pendiente') {
                throw new Exception("Solo se pueden rechazar o reasignar asignaciones en estado 'Pendiente'.");
            }

            $stmtMecs = $this->db->prepare("SELECT id_empleado FROM detalle_asignacion_p WHERE id_asignacion = ? AND estado != 'eliminado'");
            $stmtMecs->bind_param("i", $idAsignacion);
            $stmtMecs->execute();
            $resMecs = $stmtMecs->get_result();

            $excluidos = [];
            while ($r = $resMecs->fetch_assoc()) {
                $excluidos[] = (int)$r['id_empleado'];
            }
            if ($idEmpleadoRechaza !== null && $idEmpleadoRechaza > 0 && !in_array($idEmpleadoRechaza, $excluidos, true)) {
                $excluidos[] = $idEmpleadoRechaza;
            }

            $stmtInact = $this->db->prepare("UPDATE detalle_asignacion_p SET estado = 'inactivo' WHERE id_asignacion = ? AND estado = 'activo'");
            $stmtInact->bind_param("i", $idAsignacion);
            $stmtInact->execute();

            $stmtCola = $this->db->prepare(
                "UPDATE asignacion_personal
                 SET estado_asignacion = 'En Cola',
                     puntaje_calculado = NULL,
                     es_temporal_pausa = 0,
                     fecha_limite_confirmacion = NULL
                 WHERE id_asignacion = ?"
            );
            $stmtCola->bind_param("i", $idAsignacion);
            $stmtCola->execute();

            $idOrden = (int)$info['id_orden'];
            if (!empty($info['id_bahia'])) {
                $stmtOtros = $this->db->prepare(
                    "SELECT COUNT(*) AS activos
                     FROM asignacion_orden ao
                     INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                     WHERE ao.id_orden = ?
                       AND ao.estado = 'activo'
                       AND ap.estado = 'activo'
                       AND ap.id_asignacion != ?
                       AND ap.estado_asignacion IN ('Pendiente', 'En Curso', 'Pausado_Corta', 'Pausado_Prolongada', 'Listo_Reanudar')"
                );
                $stmtOtros->bind_param("ii", $idOrden, $idAsignacion);
                $stmtOtros->execute();
                $activosRestantes = (int)($stmtOtros->get_result()->fetch_assoc()['activos'] ?? 0);
                if ($activosRestantes === 0) {
                    $idBahia = (int)$info['id_bahia'];
                    $stmtLib = $this->db->prepare("UPDATE bahia SET estado_bahia = 'Disponible' WHERE id_bahia = ?");
                    $stmtLib->bind_param("i", $idBahia);
                    $stmtLib->execute();
                }
            }

            $stmtPrevInact = $this->db->prepare("SELECT DISTINCT id_empleado FROM detalle_asignacion_p WHERE id_asignacion = ? AND estado = 'inactivo'");
            $stmtPrevInact->bind_param("i", $idAsignacion);
            $stmtPrevInact->execute();
            $resPrev = $stmtPrevInact->get_result();
            while ($rp = $resPrev->fetch_assoc()) {
                $idP = (int)$rp['id_empleado'];
                if (!in_array($idP, $excluidos, true)) {
                    $excluidos[] = $idP;
                }
            }

            $resReasig = $this->asignarServicioAutomatico(
                $idOrden,
                (int)$info['id_tipo_servicio'],
                $idUsuario,
                [
                    'prioridad' => $info['prioridad'] ?: 'Normal',
                    'encolar_si_no_disponible' => true,
                    'empleados_excluidos' => $excluidos,
                ],
                false
            );

            if (empty($resReasig['asignado'])) {
                foreach ($excluidos as $idEx) {
                    $stmtKeep = $this->db->prepare("INSERT INTO detalle_asignacion_p (id_asignacion, id_empleado, estado) VALUES (?, ?, 'inactivo')");
                    $stmtKeep->bind_param("ii", $idAsignacion, $idEx);
                    $stmtKeep->execute();
                }
                $stmtCleanDup = $this->db->prepare(
                    "DELETE d1 FROM detalle_asignacion_p d1
                     INNER JOIN detalle_asignacion_p d2
                       ON d1.id_asignacion = d2.id_asignacion
                      AND d1.id_empleado = d2.id_empleado
                      AND d1.estado = 'inactivo'
                      AND d2.estado = 'inactivo'
                      AND d1.sec_detalle > d2.sec_detalle
                     WHERE d1.id_asignacion = ?"
                );
                $stmtCleanDup->bind_param("i", $idAsignacion);
                $stmtCleanDup->execute();
            } else {
                foreach ($excluidos as $idEx) {
                    $stmtHist = $this->db->prepare("INSERT INTO detalle_asignacion_p (id_asignacion, id_empleado, estado) VALUES (?, ?, 'inactivo')");
                    $stmtHist->bind_param("ii", $idAsignacion, $idEx);
                    $stmtHist->execute();
                }
            }

            if ($transaccionPropia) {
                $this->db->commit();
            }

            return [
                'reasignado' => !empty($resReasig['asignado']),
                'en_cola' => !empty($resReasig['en_cola']),
                'id_asignacion' => $idAsignacion,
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
            $sql = "SELECT ap.id_asignacion, ao.id_orden
                    FROM asignacion_personal ap
                    INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                    INNER JOIN orden o ON ao.id_orden = o.id_orden AND o.estado = 'activo'
                    WHERE ap.estado = 'activo'
                      AND ap.estado_asignacion = 'Pendiente'
                      AND ap.fecha_limite_confirmacion IS NOT NULL
                      AND ap.fecha_limite_confirmacion < NOW()
                      AND o.id_sucursal = ?
                    ORDER BY ap.fecha_limite_confirmacion ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->bind_param("i", $idSucursal);
            $stmt->execute();
            $vencidas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            $reasignadas = 0;
            $enCola = 0;
            $detalles = [];

            foreach ($vencidas as $v) {
                $res = $this->rechazarAsignacion((int)$v['id_asignacion'], null, $idUsuario, false);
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

        $sql = "SELECT ap.id_asignacion,
                       ao.id_orden,
                       ts.nombre AS servicio,
                       ap.prioridad,
                       CONCAT(p.nombre, ' ', IFNULL(p.apellido_p, '')) AS mecanico
                FROM detalle_asignacion_p dap
                INNER JOIN asignacion_personal ap ON dap.id_asignacion = ap.id_asignacion
                INNER JOIN asignacion_orden ao ON ap.id_asignacion = ao.id_asignacion AND ao.estado = 'activo'
                INNER JOIN tipo_servicio ts ON ap.id_tipo_servicio = ts.id_tipo_servicio
                INNER JOIN empleado e ON dap.id_empleado = e.id_empleado
                INNER JOIN persona p ON e.id_persona = p.id_persona
                WHERE dap.id_empleado IN ($placeholders)
                  AND dap.estado = 'activo'
                  AND ap.estado = 'activo'
                  AND ap.estado_asignacion = 'Listo_Reanudar'
                ORDER BY ap.id_asignacion ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    public function validarEspecialidadesManual(int $idTipoServicio, array $idsEmpleados): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsEmpleados), fn(int $id): bool => $id > 0)));

        $sqlReq = "SELECT se.id_especialidad, esp.nombre, se.es_obligatoria, se.cantidad_mecanicos, se.es_indivisible
                   FROM servicio_especialidad se
                   INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
                   WHERE se.id_tipo_servicio = ? AND esp.estado = 'activo'";
        $stmtReq = $this->db->prepare($sqlReq);
        $stmtReq->bind_param("i", $idTipoServicio);
        $stmtReq->execute();
        $rowsReq = $stmtReq->get_result()->fetch_all(MYSQLI_ASSOC);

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
        $stmtEmp = $this->db->prepare($sqlEmp);
        $stmtEmp->bind_param($types, ...$ids);
        $stmtEmp->execute();
        $resEmp = $stmtEmp->get_result();

        $nombresEmp = [];
        while ($row = $resEmp->fetch_assoc()) {
            $nombresEmp[(int)$row['id_empleado']] = trim($row['nombre_completo']);
        }

        $sqlEsp = "SELECT ee.id_empleado, ee.id_especialidad
                   FROM empleado_especialidad ee
                   INNER JOIN especialidad esp ON ee.id_especialidad = esp.id_especialidad
                   WHERE ee.id_empleado IN ($placeholders)
                     AND ee.estado = 'activo'
                     AND esp.estado = 'activo'";
        $stmtEsp = $this->db->prepare($sqlEsp);
        $stmtEsp->bind_param($types, ...$ids);
        $stmtEsp->execute();
        $resEsp = $stmtEsp->get_result();

        $mapaEspEmp = [];
        while ($row = $resEsp->fetch_assoc()) {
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

    private function buscarAsignacionActivaServicio(int $idOrden, int $idTipoServicio): ?array
    {
        $sql = "SELECT ap.id_asignacion, ap.estado_asignacion
                FROM asignacion_orden ao
                INNER JOIN asignacion_personal ap ON ao.id_asignacion = ap.id_asignacion
                WHERE ao.id_orden = ?
                  AND ao.estado = 'activo'
                  AND ap.id_tipo_servicio = ?
                  AND ap.estado = 'activo'
                  AND ap.estado_asignacion != 'Cancelado'
                ORDER BY ap.id_asignacion DESC
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bind_param("ii", $idOrden, $idTipoServicio);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ?: null;
    }

    private function esReworkPermitido(int $idOrden, string $estadoAsignacion): bool
    {
        if ($estadoAsignacion !== 'Completado') {
            return false;
        }

        $stmtCC = $this->db->prepare(
            "SELECT COUNT(*) AS cc
             FROM orden_estado oe
             INNER JOIN estado e ON oe.id_estado = e.id_estado
             WHERE oe.id_orden = ? AND e.nombre = 'Control Calidad'"
        );
        $stmtCC->bind_param("i", $idOrden);
        $stmtCC->execute();
        $pasoCC = (int)($stmtCC->get_result()->fetch_assoc()['cc'] ?? 0) > 0;
        if (!$pasoCC) {
            return false;
        }

        $stmtEst = $this->db->prepare(
            "SELECT e.nombre
             FROM orden_estado oe
             INNER JOIN estado e ON oe.id_estado = e.id_estado
             WHERE oe.id_orden = ?
             ORDER BY oe.sec_orden_estado DESC
             LIMIT 1"
        );
        $stmtEst->bind_param("i", $idOrden);
        $stmtEst->execute();
        $estActual = $stmtEst->get_result()->fetch_assoc()['nombre'] ?? '';

        return in_array($estActual, ['Reparación', 'Diagnóstico', 'En Proceso'], true);
    }

    private function registrarEnCola(
        int $idOrden,
        int $idTipoServicio,
        ?int $idRegla,
        string $prioridad,
        int $idUsuario,
        ?int $idAsigExistente = null
    ): int {
        if ($idAsigExistente !== null) {
            return $idAsigExistente;
        }

        $sqlIns = "INSERT INTO asignacion_personal
                   (id_empleado, id_tipo_servicio, id_regla, fecha_asignacion, hora_asignacion,
                    estado_asignacion, modo_asignacion, prioridad, es_temporal_pausa, estado, usuario_creacion)
                   VALUES (NULL, ?, ?, NOW(), CURTIME(), 'En Cola', 'Automatica', ?, 0, 'activo', ?)";
        $stmtIns = $this->db->prepare($sqlIns);
        $stmtIns->bind_param("iisi", $idTipoServicio, $idRegla, $prioridad, $idUsuario);
        $stmtIns->execute();
        $idAsig = (int)$stmtIns->insert_id;

        $stmtAO = $this->db->prepare("INSERT INTO asignacion_orden (id_orden, id_asignacion, estado) VALUES (?, ?, 'activo')");
        $stmtAO->bind_param("ii", $idOrden, $idAsig);
        $stmtAO->execute();

        return $idAsig;
    }

    private function resolverPrecioOrden(int $idOrden, float $precioServicio): ?int
    {
        $stmtEx = $this->db->prepare("SELECT id_precio FROM taller WHERE id_orden = ? AND estado = 'activo' AND id_precio IS NOT NULL LIMIT 1");
        $stmtEx->bind_param("i", $idOrden);
        $stmtEx->execute();
        if ($rowEx = $stmtEx->get_result()->fetch_assoc()) {
            return (int)$rowEx['id_precio'];
        }

        $stmtP = $this->db->prepare(
            "SELECT id_precio FROM precio WHERE estado = 'activo' ORDER BY ABS(monto - ?) ASC, id_precio ASC LIMIT 1"
        );
        $stmtP->bind_param("d", $precioServicio);
        $stmtP->execute();
        if ($rowP = $stmtP->get_result()->fetch_assoc()) {
            return (int)$rowP['id_precio'];
        }

        return null;
    }

    private function vincularOrdenBahia(int $idOrden, int $idBahia, ?int $idPrecio, int $idUsuario): void
    {
        $stmtCheck = $this->db->prepare("SELECT id_taller FROM taller WHERE id_orden = ? AND estado = 'activo' LIMIT 1");
        $stmtCheck->bind_param("i", $idOrden);
        $stmtCheck->execute();

        if ($row = $stmtCheck->get_result()->fetch_assoc()) {
            $idTaller = (int)$row['id_taller'];
            $stmtUpd = $this->db->prepare("UPDATE taller SET id_bahia = ?, id_precio = COALESCE(?, id_precio) WHERE id_taller = ?");
            $stmtUpd->bind_param("iii", $idBahia, $idPrecio, $idTaller);
            $stmtUpd->execute();
        } else {
            $stmtIns = $this->db->prepare(
                "INSERT INTO taller (id_orden, id_bahia, id_precio, estado, usuario_creacion)
                 VALUES (?, ?, ?, 'activo', ?)"
            );
            $stmtIns->bind_param("iiii", $idOrden, $idBahia, $idPrecio, $idUsuario);
            $stmtIns->execute();
        }

        $stmtB = $this->db->prepare("UPDATE bahia SET estado_bahia = 'Ocupada' WHERE id_bahia = ?");
        $stmtB->bind_param("i", $idBahia);
        $stmtB->execute();
    }

    private function asegurarEstadoEnReparacion(int $idOrden, int $idUsuario): void
    {
        $stmtAct = $this->db->prepare(
            "SELECT e.nombre
             FROM orden_estado oe
             INNER JOIN estado e ON oe.id_estado = e.id_estado
             WHERE oe.id_orden = ?
             ORDER BY oe.sec_orden_estado DESC
             LIMIT 1"
        );
        $stmtAct->bind_param("i", $idOrden);
        $stmtAct->execute();
        $actual = $stmtAct->get_result()->fetch_assoc()['nombre'] ?? '';

        if (in_array($actual, ['Reparación', 'En Reparación', 'Control Calidad', 'Listo', 'Entregado'], true)) {
            return;
        }

        $resEst = $this->db->query("SELECT id_estado FROM estado WHERE nombre = 'Reparación' LIMIT 1");
        if ($resEst && $rowEst = $resEst->fetch_assoc()) {
            $idEstado = (int)$rowEst['id_estado'];
            $stmtIns = $this->db->prepare("INSERT INTO orden_estado (id_orden, id_estado, usuario_creacion) VALUES (?, ?, ?)");
            $stmtIns->bind_param("iii", $idOrden, $idEstado, $idUsuario);
            $stmtIns->execute();
        }
    }
}
