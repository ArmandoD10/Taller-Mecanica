<?php
include("../../controller/conexion.php");
require_once("../../controller/log_auditoria.php");

header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$id_usuario_sesion = (int)($_SESSION['id_usuario'] ?? 0);
$id_nivel_sesion = (int)($_SESSION['id_nivel'] ?? 0);

if ($id_usuario_sesion <= 0 || $id_nivel_sesion !== 1 || !verificarUsuarioAdminActivo($conexion, $id_usuario_sesion)) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Acceso restringido: Esta configuración requiere sesión activa con rol de Administrador.',
        'data' => null,
    ]);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'cargar_todo':
        cargar_todo($conexion, $id_usuario_sesion);
        break;
    case 'guardar_regla_scoring':
        guardar_regla_scoring($conexion, $id_usuario_sesion);
        break;
    case 'guardar_config_taller':
        guardar_config_taller($conexion, $id_usuario_sesion);
        break;
    case 'guardar_bahia_especialidad':
        guardar_bahia_especialidad($conexion, $id_usuario_sesion);
        break;
    case 'guardar_servicio_especialidad':
        guardar_servicio_especialidad($conexion, $id_usuario_sesion);
        break;
    default:
        echo json_encode([
            'success' => false,
            'message' => 'Acción no válida.',
            'data' => null,
        ]);
        break;
}

function cfgFetchAll(mysqli $conexion, string $sql, string $types = '', array $params = []): array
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

function cfgFetchOne(mysqli $conexion, string $sql, string $types = '', array $params = []): ?array
{
    $rows = cfgFetchAll($conexion, $sql, $types, $params);
    return $rows[0] ?? null;
}

function cfgExec(mysqli $conexion, string $sql, string $types = '', array $params = []): int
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

function verificarUsuarioAdminActivo(mysqli $conexion, int $idUsuario): bool
{
    $row = cfgFetchOne(
        $conexion,
        "SELECT id_usuario FROM usuario WHERE id_usuario = ? AND id_nivel = 1 AND estado = 'activo' LIMIT 1",
        "i",
        [$idUsuario]
    );
    return $row !== null;
}

function obtenerPayloadEntrada(): array
{
    if (!empty($_POST)) {
        return $_POST;
    }
    $raw = file_get_contents("php://input");
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return [];
}

function resolverSucursalSolicitada(mysqli $conexion, int $idUsuario): int
{
    $solicitada = (int)($_GET['id_sucursal'] ?? $_POST['id_sucursal'] ?? 0);
    if ($solicitada > 0) {
        $ok = cfgFetchOne(
            $conexion,
            "SELECT id_sucursal FROM sucursal WHERE id_sucursal = ? AND estado = 'activo' LIMIT 1",
            "i",
            [$solicitada]
        );
        if ($ok) {
            return (int)$ok['id_sucursal'];
        }
    }

    $sucSesion = (int)($_SESSION['id_sucursal'] ?? 0);
    if ($sucSesion > 0) {
        $okSes = cfgFetchOne(
            $conexion,
            "SELECT id_sucursal FROM sucursal WHERE id_sucursal = ? AND estado = 'activo' LIMIT 1",
            "i",
            [$sucSesion]
        );
        if ($okSes) {
            return (int)$okSes['id_sucursal'];
        }
    }

    $empSuc = cfgFetchOne(
        $conexion,
        "SELECT es.id_sucursal
         FROM empleado_usuario eu
         INNER JOIN empleado_sucursal es ON eu.id_empleado = es.id_empleado
         INNER JOIN sucursal s ON es.id_sucursal = s.id_sucursal
         WHERE eu.id_usuario = ?
           AND eu.estado = 'activo'
           AND es.estado = 'activo'
           AND s.estado = 'activo'
           AND (es.fecha_fin IS NULL OR es.fecha_fin >= CURDATE())
         LIMIT 1",
        "i",
        [$idUsuario]
    );
    if ($empSuc) {
        return (int)$empSuc['id_sucursal'];
    }

    $primera = cfgFetchOne($conexion, "SELECT id_sucursal FROM sucursal WHERE estado = 'activo' ORDER BY id_sucursal ASC LIMIT 1");
    return $primera ? (int)$primera['id_sucursal'] : 1;
}

function formatearFilaRegla(array $row): array
{
    $campos = [
        'w_especialidad',
        'w_calidad',
        'w_eficiencia',
        'w_equidad',
        'w_exp_servicio',
        'w_marca_veh',
        'w_csat',
        'w_confiabilidad',
        'w_ajuste_jornada',
        'w_constancia',
    ];

    $pesosDec = [];
    $pesosPct = [];
    foreach ($campos as $c) {
        $dec = round((float)($row[$c] ?? 0), 2);
        $pesosDec[$c] = $dec;
        $pesosPct[$c] = round($dec * 100, 2);
    }

    return array_merge([
        'id_regla' => isset($row['id_regla']) ? (int)$row['id_regla'] : null,
        'estado' => $row['estado'] ?? 'activo',
        'fecha_creacion' => $row['fecha_creacion'] ?? null,
        'fecha_creacion_fmt' => $row['fecha_creacion_fmt'] ?? null,
        'usuario_creacion' => isset($row['usuario_creacion']) ? (int)$row['usuario_creacion'] : null,
        'usuario_nombre' => $row['usuario_nombre'] ?? null,
        'pesos_porcentaje' => $pesosPct,
    ], $pesosDec);
}

function cargar_todo(mysqli $conexion, int $idUsuario): void
{
    try {
        $idSucursal = resolverSucursalSolicitada($conexion, $idUsuario);

        $sucursales = cfgFetchAll(
            $conexion,
            "SELECT id_sucursal, nombre FROM sucursal WHERE estado = 'activo' ORDER BY id_sucursal ASC"
        );
        foreach ($sucursales as &$s) {
            $s['id_sucursal'] = (int)$s['id_sucursal'];
        }
        unset($s);

        $rowReglaActiva = cfgFetchOne(
            $conexion,
            "SELECT r.*,
                    DATE_FORMAT(r.fecha_creacion, '%d/%m/%Y %h:%i %p') AS fecha_creacion_fmt,
                    IFNULL(u.username, CONCAT('Usuario #', r.usuario_creacion)) AS usuario_nombre
             FROM regla_scoring r
             LEFT JOIN usuario u ON r.usuario_creacion = u.id_usuario
             WHERE r.estado = 'activo'
             ORDER BY r.id_regla DESC
             LIMIT 1"
        );

        if ($rowReglaActiva) {
            $reglaActiva = formatearFilaRegla($rowReglaActiva);
        } else {
            $reglaActiva = formatearFilaRegla([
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
                'estado' => 'activo',
            ]);
        }

        $idReglaExcluir = (int)($reglaActiva['id_regla'] ?? 0);
        $rowsHist = cfgFetchAll(
            $conexion,
            "SELECT r.*,
                    DATE_FORMAT(r.fecha_creacion, '%d/%m/%Y %h:%i %p') AS fecha_creacion_fmt,
                    IFNULL(u.username, CONCAT('Usuario #', r.usuario_creacion)) AS usuario_nombre
             FROM regla_scoring r
             LEFT JOIN usuario u ON r.usuario_creacion = u.id_usuario
             WHERE r.estado != 'eliminado'
               AND r.id_regla != ?
             ORDER BY r.id_regla DESC
             LIMIT 5",
            "i",
            [$idReglaExcluir]
        );
        $historialReglas = array_map('formatearFilaRegla', $rowsHist);

        $rowConfig = cfgFetchOne(
            $conexion,
            "SELECT c.id_config,
                    c.id_sucursal,
                    c.tiempo_estimado_inspeccion_min,
                    c.tope_min_pausa_prol,
                    c.min_confirmacion,
                    c.estado,
                    DATE_FORMAT(c.fecha_actualizacion, '%d/%m/%Y %h:%i %p') AS fecha_actualizacion_fmt,
                    IFNULL(u.username, CONCAT('Usuario #', c.usuario_actualizacion)) AS usuario_nombre
             FROM configuracion_taller c
             LEFT JOIN usuario u ON c.usuario_actualizacion = u.id_usuario
             WHERE c.id_sucursal = ? AND c.estado != 'eliminado'
             LIMIT 1",
            "i",
            [$idSucursal]
        );

        $configTaller = $rowConfig ? [
            'id_config' => (int)$rowConfig['id_config'],
            'id_sucursal' => (int)$rowConfig['id_sucursal'],
            'tiempo_estimado_inspeccion_min' => (int)$rowConfig['tiempo_estimado_inspeccion_min'],
            'tope_min_pausa_prol' => (int)$rowConfig['tope_min_pausa_prol'],
            'min_confirmacion' => (int)$rowConfig['min_confirmacion'],
            'fecha_actualizacion_fmt' => $rowConfig['fecha_actualizacion_fmt'],
            'usuario_nombre' => $rowConfig['usuario_nombre'],
        ] : [
            'id_config' => null,
            'id_sucursal' => $idSucursal,
            'tiempo_estimado_inspeccion_min' => 45,
            'tope_min_pausa_prol' => 60,
            'min_confirmacion' => 15,
            'fecha_actualizacion_fmt' => null,
            'usuario_nombre' => null,
        ];

        $rowDepto = cfgFetchOne(
            $conexion,
            "SELECT id_departamento,
                    nombre,
                    dias_lab,
                    IFNULL(hora_ini, '08:00:00') AS hora_ini,
                    IFNULL(hora_fin, '18:00:00') AS hora_fin,
                    TIME_FORMAT(IFNULL(hora_ini, '08:00:00'), '%H:%i') AS hora_ini_fmt,
                    TIME_FORMAT(IFNULL(hora_fin, '18:00:00'), '%H:%i') AS hora_fin_fmt,
                    GREATEST(60, ROUND(TIME_TO_SEC(TIMEDIFF(IFNULL(hora_fin, '18:00:00'), IFNULL(hora_ini, '08:00:00'))) / 60)) AS jornada_minutos
             FROM departamento
             WHERE (id_departamento = 6 OR nombre = 'Mecánica')
               AND estado = 'activo'
             ORDER BY (id_departamento = 6) DESC
             LIMIT 1"
        );

        $horarioMecanica = $rowDepto ? [
            'id_departamento' => (int)$rowDepto['id_departamento'],
            'nombre' => $rowDepto['nombre'],
            'dias_lab' => (int)$rowDepto['dias_lab'],
            'hora_ini' => $rowDepto['hora_ini'],
            'hora_fin' => $rowDepto['hora_fin'],
            'hora_ini_fmt' => $rowDepto['hora_ini_fmt'],
            'hora_fin_fmt' => $rowDepto['hora_fin_fmt'],
            'jornada_minutos' => (int)$rowDepto['jornada_minutos'],
        ] : [
            'id_departamento' => 6,
            'nombre' => 'Mecánica',
            'dias_lab' => 6,
            'hora_ini' => '08:00:00',
            'hora_fin' => '18:00:00',
            'hora_ini_fmt' => '08:00',
            'hora_fin_fmt' => '18:00',
            'jornada_minutos' => 600,
        ];

        $bahiasRows = cfgFetchAll(
            $conexion,
            "SELECT b.id_bahia,
                    b.id_sucursal,
                    b.id_departamento,
                    b.descripcion,
                    IFNULL(b.estado_bahia, 'Disponible') AS estado_bahia
             FROM bahia b
             WHERE b.id_sucursal = ?
               AND b.id_departamento = 6
               AND b.estado = 'activo'
             ORDER BY b.id_bahia ASC",
            "i",
            [$idSucursal]
        );

        $rowsBahiaEsp = cfgFetchAll(
            $conexion,
            "SELECT be.id_bahia,
                    be.id_especialidad,
                    esp.nombre,
                    be.prioridad_uso
             FROM bahia_especialidad be
             INNER JOIN bahia b ON be.id_bahia = b.id_bahia
             INNER JOIN especialidad esp ON be.id_especialidad = esp.id_especialidad
             WHERE b.id_sucursal = ?
               AND b.id_departamento = 6
               AND b.estado = 'activo'
               AND be.estado = 'activo'
               AND esp.estado = 'activo'
             ORDER BY be.prioridad_uso ASC, esp.nombre ASC",
            "i",
            [$idSucursal]
        );

        $mapaBahiaEsp = [];
        foreach ($rowsBahiaEsp as $rbe) {
            $idB = (int)$rbe['id_bahia'];
            $prio = (int)$rbe['prioridad_uso'];
            $mapaBahiaEsp[$idB][] = [
                'id_especialidad' => (int)$rbe['id_especialidad'],
                'nombre' => $rbe['nombre'],
                'prioridad_uso' => $prio,
                'tipo_prioridad' => $prio === 1 ? 'Dedicada' : 'Compatible',
            ];
        }

        foreach ($bahiasRows as &$bRow) {
            $idB = (int)$bRow['id_bahia'];
            $bRow['id_bahia'] = $idB;
            $bRow['id_sucursal'] = (int)$bRow['id_sucursal'];
            $bRow['id_departamento'] = (int)$bRow['id_departamento'];
            $bRow['especialidades'] = $mapaBahiaEsp[$idB] ?? [];
        }
        unset($bRow);

        $serviciosRows = cfgFetchAll(
            $conexion,
            "SELECT ts.id_tipo_servicio,
                    ts.nombre,
                    ts.descripcion,
                    ts.tiempo_estimado,
                    TIME_FORMAT(ts.tiempo_estimado, '%H:%i') AS tiempo_estimado_fmt,
                    GREATEST(1, CEIL(TIME_TO_SEC(IFNULL(ts.tiempo_estimado, '00:30:00')) / 60)) AS minutos_estimados,
                    IFNULL(ts.precio, 0) AS precio
             FROM tipo_servicio ts
             WHERE ts.estado = 'activo'
             ORDER BY ts.id_tipo_servicio ASC"
        );

        $rowsServEsp = cfgFetchAll(
            $conexion,
            "SELECT se.id_tipo_servicio,
                    se.id_especialidad,
                    esp.nombre AS especialidad_nombre,
                    se.es_obligatoria,
                    se.cantidad_mecanicos,
                    se.es_indivisible
             FROM servicio_especialidad se
             INNER JOIN especialidad esp ON se.id_especialidad = esp.id_especialidad
             WHERE esp.estado = 'activo'
             ORDER BY se.es_obligatoria DESC, se.id_especialidad ASC"
        );

        $mapaServEsp = [];
        foreach ($rowsServEsp as $rse) {
            $idTS = (int)$rse['id_tipo_servicio'];
            if (!isset($mapaServEsp[$idTS])) {
                $mapaServEsp[$idTS] = [
                    'id_especialidad' => (int)$rse['id_especialidad'],
                    'especialidad_nombre' => $rse['especialidad_nombre'],
                    'es_obligatoria' => (int)$rse['es_obligatoria'],
                    'cantidad_mecanicos' => max(1, (int)$rse['cantidad_mecanicos']),
                    'es_indivisible' => (int)$rse['es_indivisible'],
                ];
            }
        }

        foreach ($serviciosRows as &$sRow) {
            $idTS = (int)$sRow['id_tipo_servicio'];
            $sRow['id_tipo_servicio'] = $idTS;
            $sRow['minutos_estimados'] = (int)$sRow['minutos_estimados'];
            $sRow['precio'] = (float)$sRow['precio'];
            $cfgSE = $mapaServEsp[$idTS] ?? null;
            $sRow['id_especialidad'] = $cfgSE ? $cfgSE['id_especialidad'] : null;
            $sRow['especialidad_nombre'] = $cfgSE ? $cfgSE['especialidad_nombre'] : null;
            $sRow['es_obligatoria'] = $cfgSE ? $cfgSE['es_obligatoria'] : 0;
            $sRow['cantidad_mecanicos'] = $cfgSE ? $cfgSE['cantidad_mecanicos'] : 1;
            $sRow['es_indivisible'] = $cfgSE ? $cfgSE['es_indivisible'] : 0;
        }
        unset($sRow);

        $especialidades = cfgFetchAll(
            $conexion,
            "SELECT id_especialidad, nombre, descripcion
             FROM especialidad
             WHERE estado = 'activo'
             ORDER BY id_especialidad ASC"
        );
        foreach ($especialidades as &$esp) {
            $esp['id_especialidad'] = (int)$esp['id_especialidad'];
        }
        unset($esp);

        echo json_encode([
            'success' => true,
            'message' => 'Configuración cargada correctamente.',
            'data' => [
                'id_sucursal_actual' => $idSucursal,
                'sucursales' => $sucursales,
                'regla_activa' => $reglaActiva,
                'historial_reglas' => $historialReglas,
                'configuracion_taller' => $configTaller,
                'horario_mecanica' => $horarioMecanica,
                'bahias' => $bahiasRows,
                'servicios' => $serviciosRows,
                'especialidades' => $especialidades,
            ],
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'data' => null,
        ]);
    }
}

function guardar_regla_scoring(mysqli $conexion, int $idUsuario): void
{
    $input = obtenerPayloadEntrada();
    $campos = [
        'w_especialidad',
        'w_calidad',
        'w_eficiencia',
        'w_equidad',
        'w_exp_servicio',
        'w_marca_veh',
        'w_csat',
        'w_confiabilidad',
        'w_ajuste_jornada',
        'w_constancia',
    ];

    $valoresCrudos = [];
    foreach ($campos as $campo) {
        if (!isset($input[$campo]) || $input[$campo] === '' || !is_numeric($input[$campo])) {
            echo json_encode([
                'success' => false,
                'message' => "El peso '{$campo}' es obligatorio y debe ser numérico.",
                'data' => null,
            ]);
            return;
        }
        $val = (float)$input[$campo];
        if ($val < 0) {
            echo json_encode([
                'success' => false,
                'message' => "Ningún peso puede ser negativo ({$campo}).",
                'data' => null,
            ]);
            return;
        }
        $valoresCrudos[$campo] = $val;
    }

    $formato = strtolower(trim((string)($input['formato'] ?? '')));
    $sumaCruda = array_sum($valoresCrudos);
    $algunoMayorAUno = false;
    foreach ($valoresCrudos as $v) {
        if ($v > 1.000001) {
            $algunoMayorAUno = true;
            break;
        }
    }

    $esPorcentaje = ($formato === 'porcentaje') || ($formato !== 'decimal' && ($sumaCruda > 1.5 || $algunoMayorAUno));

    $centesimas = [];
    $pesosDecStr = [];
    foreach ($campos as $campo) {
        $pctExacto = $esPorcentaje ? $valoresCrudos[$campo] : ($valoresCrudos[$campo] * 100.0);
        if (abs($pctExacto - round($pctExacto)) > 0.0001) {
            echo json_encode([
                'success' => false,
                'message' => "Cada peso debe expresarse con precisión máxima de 1% (0.01 en DECIMAL(4,2)). Revise '{$campo}'.",
                'data' => null,
            ]);
            return;
        }
        $cent = (int)round($pctExacto);
        if ($cent < 0 || $cent > 100) {
            echo json_encode([
                'success' => false,
                'message' => "Cada peso debe estar entre 0% y 100% ({$campo}).",
                'data' => null,
            ]);
            return;
        }
        $centesimas[$campo] = $cent;
        $pesosDecStr[$campo] = number_format($cent / 100, 2, '.', '');
    }

    $sumaCentesimas = array_sum($centesimas);
    if ($sumaCentesimas !== 100) {
        $sumaPctFmt = number_format($sumaCentesimas, 2, '.', '');
        $sumaDecFmt = number_format($sumaCentesimas / 100, 2, '.', '');
        echo json_encode([
            'success' => false,
            'message' => "La suma exacta de los 10 pesos debe ser 100% (1.00). Suma recibida: {$sumaPctFmt}% ({$sumaDecFmt}).",
            'data' => ['suma_porcentaje' => (float)$sumaPctFmt, 'suma_decimal' => (float)$sumaDecFmt],
        ]);
        return;
    }

    $conexion->begin_transaction();
    try {
        $previa = cfgFetchOne(
            $conexion,
            "SELECT * FROM regla_scoring WHERE estado = 'activo' ORDER BY id_regla DESC LIMIT 1 FOR UPDATE"
        );

        cfgExec($conexion, "UPDATE regla_scoring SET estado = 'inactivo' WHERE estado = 'activo'");

        $sqlIns = "INSERT INTO regla_scoring
                   (w_especialidad, w_calidad, w_eficiencia, w_equidad, w_exp_servicio,
                    w_marca_veh, w_csat, w_confiabilidad, w_ajuste_jornada, w_constancia,
                    estado, usuario_creacion)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'activo', ?)";
        $nuevoId = cfgExec(
            $conexion,
            $sqlIns,
            "ssssssssssi",
            [
                $pesosDecStr['w_especialidad'],
                $pesosDecStr['w_calidad'],
                $pesosDecStr['w_eficiencia'],
                $pesosDecStr['w_equidad'],
                $pesosDecStr['w_exp_servicio'],
                $pesosDecStr['w_marca_veh'],
                $pesosDecStr['w_csat'],
                $pesosDecStr['w_confiabilidad'],
                $pesosDecStr['w_ajuste_jornada'],
                $pesosDecStr['w_constancia'],
                $idUsuario,
            ]
        );

        $resumenPrevio = $previa
            ? sprintf(
                "Regla #%d: %s/%s/%s/%s/%s/%s/%s/%s/%s/%s",
                (int)$previa['id_regla'],
                $previa['w_especialidad'],
                $previa['w_calidad'],
                $previa['w_eficiencia'],
                $previa['w_equidad'],
                $previa['w_exp_servicio'],
                $previa['w_marca_veh'],
                $previa['w_csat'],
                $previa['w_confiabilidad'],
                $previa['w_ajuste_jornada'],
                $previa['w_constancia']
            )
            : null;

        $resumenNuevo = sprintf(
            "Regla #%d: %s",
            $nuevoId,
            implode('/', $pesosDecStr)
        );

        registrarAuditoria(
            $conexion,
            'regla_scoring',
            $nuevoId,
            'INSERT',
            'pesos_scoring',
            $resumenPrevio,
            $resumenNuevo,
            $idUsuario
        );

        $nuevaFila = cfgFetchOne(
            $conexion,
            "SELECT r.*,
                    DATE_FORMAT(r.fecha_creacion, '%d/%m/%Y %h:%i %p') AS fecha_creacion_fmt,
                    IFNULL(u.username, CONCAT('Usuario #', r.usuario_creacion)) AS usuario_nombre
             FROM regla_scoring r
             LEFT JOIN usuario u ON r.usuario_creacion = u.id_usuario
             WHERE r.id_regla = ?
             LIMIT 1",
            "i",
            [$nuevoId]
        );

        $conexion->commit();

        echo json_encode([
            'success' => true,
            'message' => "Nueva regla de scoring (#{$nuevoId}) activada correctamente. La regla previa quedó archivada para trazabilidad histórica.",
            'data' => $nuevaFila ? formatearFilaRegla($nuevaFila) : ['id_regla' => $nuevoId],
        ]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode([
            'success' => false,
            'message' => 'Error al guardar la regla de scoring: ' . $e->getMessage(),
            'data' => null,
        ]);
    }
}

function guardar_config_taller(mysqli $conexion, int $idUsuario): void
{
    $input = obtenerPayloadEntrada();
    $idSucursal = (int)($input['id_sucursal'] ?? 0);
    $tiempoInsp = (int)($input['tiempo_estimado_inspeccion_min'] ?? 0);
    $topePausa = (int)($input['tope_min_pausa_prol'] ?? 0);
    $minConf = (int)($input['min_confirmacion'] ?? 0);

    if ($idSucursal <= 0) {
        echo json_encode(['success' => false, 'message' => 'Debe seleccionar una sucursal válida.', 'data' => null]);
        return;
    }
    if ($tiempoInsp <= 0 || $topePausa <= 0 || $minConf <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Todos los parámetros de tiempo (inspección, tope pausa prolongada y confirmación) deben ser mayores a 0 minutos.',
            'data' => null,
        ]);
        return;
    }

    $sucRow = cfgFetchOne(
        $conexion,
        "SELECT id_sucursal, nombre FROM sucursal WHERE id_sucursal = ? AND estado = 'activo' LIMIT 1",
        "i",
        [$idSucursal]
    );
    if (!$sucRow) {
        echo json_encode(['success' => false, 'message' => 'La sucursal indicada no existe o no está activa.', 'data' => null]);
        return;
    }

    $conexion->begin_transaction();
    try {
        $prev = cfgFetchOne(
            $conexion,
            "SELECT * FROM configuracion_taller WHERE id_sucursal = ? LIMIT 1 FOR UPDATE",
            "i",
            [$idSucursal]
        );

        cfgExec(
            $conexion,
            "INSERT INTO configuracion_taller
                (id_sucursal, tiempo_estimado_inspeccion_min, tope_min_pausa_prol, min_confirmacion, estado, usuario_actualizacion)
             VALUES (?, ?, ?, ?, 'activo', ?)
             ON DUPLICATE KEY UPDATE
                tiempo_estimado_inspeccion_min = VALUES(tiempo_estimado_inspeccion_min),
                tope_min_pausa_prol = VALUES(tope_min_pausa_prol),
                min_confirmacion = VALUES(min_confirmacion),
                estado = 'activo',
                usuario_actualizacion = VALUES(usuario_actualizacion)",
            "iiiii",
            [$idSucursal, $tiempoInsp, $topePausa, $minConf, $idUsuario]
        );

        $actual = cfgFetchOne(
            $conexion,
            "SELECT c.id_config,
                    c.id_sucursal,
                    c.tiempo_estimado_inspeccion_min,
                    c.tope_min_pausa_prol,
                    c.min_confirmacion,
                    DATE_FORMAT(c.fecha_actualizacion, '%d/%m/%Y %h:%i %p') AS fecha_actualizacion_fmt,
                    IFNULL(u.username, CONCAT('Usuario #', c.usuario_actualizacion)) AS usuario_nombre
             FROM configuracion_taller c
             LEFT JOIN usuario u ON c.usuario_actualizacion = u.id_usuario
             WHERE c.id_sucursal = ?
             LIMIT 1",
            "i",
            [$idSucursal]
        );

        $idCfg = (int)($actual['id_config'] ?? 0);
        if ($idCfg > 0) {
            $valAnt = $prev
                ? "insp={$prev['tiempo_estimado_inspeccion_min']},pausa={$prev['tope_min_pausa_prol']},conf={$prev['min_confirmacion']}"
                : null;
            $valNuevo = "insp={$tiempoInsp},pausa={$topePausa},conf={$minConf}";
            registrarAuditoria(
                $conexion,
                'configuracion_taller',
                $idCfg,
                $prev ? 'UPDATE' : 'INSERT',
                'parametros_taller',
                $valAnt,
                $valNuevo,
                $idUsuario
            );
        }

        $conexion->commit();

        echo json_encode([
            'success' => true,
            'message' => "Parámetros operativos actualizados para {$sucRow['nombre']}.",
            'data' => $actual,
        ]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode([
            'success' => false,
            'message' => 'Error al guardar la configuración de sucursal: ' . $e->getMessage(),
            'data' => null,
        ]);
    }
}

function guardar_bahia_especialidad(mysqli $conexion, int $idUsuario): void
{
    $input = obtenerPayloadEntrada();
    $idBahia = (int)($input['id_bahia'] ?? 0);
    $rawEsp = $input['especialidades'] ?? [];

    if (is_string($rawEsp)) {
        $decoded = json_decode($rawEsp, true);
        if (is_array($decoded)) {
            $rawEsp = $decoded;
        }
    }

    if ($idBahia <= 0 || !is_array($rawEsp)) {
        echo json_encode([
            'success' => false,
            'message' => 'Datos inválidos para configurar la bahía.',
            'data' => null,
        ]);
        return;
    }

    $mapaLimpias = [];
    foreach ($rawEsp as $item) {
        if (!is_array($item)) {
            continue;
        }
        $idEsp = (int)($item['id_especialidad'] ?? 0);
        $prio = (int)($item['prioridad_uso'] ?? 1);
        if ($idEsp <= 0) {
            continue;
        }
        if (!in_array($prio, [1, 2], true)) {
            echo json_encode([
                'success' => false,
                'message' => "Prioridad de uso inválida ({$prio}). Use 1 (Dedicada) o 2 (Compatible).",
                'data' => null,
            ]);
            return;
        }
        $mapaLimpias[$idEsp] = $prio;
    }

    if (empty($mapaLimpias)) {
        echo json_encode([
            'success' => false,
            'message' => 'Toda bahía mecánica debe conservar al menos 1 especialidad activa asignada.',
            'data' => null,
        ]);
        return;
    }

    $idsEsp = array_keys($mapaLimpias);
    $placeholders = implode(',', array_fill(0, count($idsEsp), '?'));
    $typesEsp = str_repeat('i', count($idsEsp));
    $rowsValidas = cfgFetchAll(
        $conexion,
        "SELECT id_especialidad FROM especialidad WHERE estado = 'activo' AND id_especialidad IN ($placeholders)",
        $typesEsp,
        $idsEsp
    );
    if (count($rowsValidas) !== count($idsEsp)) {
        echo json_encode([
            'success' => false,
            'message' => 'Una o más especialidades seleccionadas no existen o están inactivas.',
            'data' => null,
        ]);
        return;
    }

    $conexion->begin_transaction();
    try {
        $bahiaRow = cfgFetchOne(
            $conexion,
            "SELECT b.id_bahia, b.descripcion, b.id_sucursal
             FROM bahia b
             INNER JOIN departamento d ON b.id_departamento = d.id_departamento
             WHERE b.id_bahia = ?
               AND b.estado = 'activo'
               AND (b.id_departamento = 6 OR d.nombre = 'Mecánica')
               AND d.estado = 'activo'
             LIMIT 1
             FOR UPDATE",
            "i",
            [$idBahia]
        );

        if (!$bahiaRow) {
            throw new Exception('La bahía seleccionada no pertenece al departamento de Mecánica o no está activa.');
        }

        $prevRows = cfgFetchAll(
            $conexion,
            "SELECT id_especialidad, prioridad_uso FROM bahia_especialidad WHERE id_bahia = ? AND estado = 'activo' ORDER BY id_especialidad ASC",
            "i",
            [$idBahia]
        );

        $sqlDel = "DELETE FROM bahia_especialidad WHERE id_bahia = ? AND id_especialidad NOT IN ($placeholders)";
        cfgExec($conexion, $sqlDel, 'i' . $typesEsp, array_merge([$idBahia], $idsEsp));

        $stmtUpsert = $conexion->prepare(
            "INSERT INTO bahia_especialidad (id_bahia, id_especialidad, prioridad_uso, estado)
             VALUES (?, ?, ?, 'activo')
             ON DUPLICATE KEY UPDATE prioridad_uso = VALUES(prioridad_uso), estado = 'activo'"
        );
        try {
            foreach ($mapaLimpias as $idEsp => $prio) {
                $stmtUpsert->bind_param("iii", $idBahia, $idEsp, $prio);
                $stmtUpsert->execute();
            }
        } finally {
            $stmtUpsert->close();
        }

        $antTxt = empty($prevRows)
            ? null
            : implode(',', array_map(fn(array $r): string => "{$r['id_especialidad']}:P{$r['prioridad_uso']}", $prevRows));
        $nueTxtParts = [];
        foreach ($mapaLimpias as $idEsp => $prio) {
            $nueTxtParts[] = "{$idEsp}:P{$prio}";
        }
        registrarAuditoria(
            $conexion,
            'bahia_especialidad',
            $idBahia,
            'UPDATE',
            'especialidades_bahia',
            $antTxt,
            implode(',', $nueTxtParts),
            $idUsuario
        );

        $actualizadas = cfgFetchAll(
            $conexion,
            "SELECT be.id_especialidad, esp.nombre, be.prioridad_uso
             FROM bahia_especialidad be
             INNER JOIN especialidad esp ON be.id_especialidad = esp.id_especialidad
             WHERE be.id_bahia = ? AND be.estado = 'activo' AND esp.estado = 'activo'
             ORDER BY be.prioridad_uso ASC, esp.nombre ASC",
            "i",
            [$idBahia]
        );
        foreach ($actualizadas as &$a) {
            $a['id_especialidad'] = (int)$a['id_especialidad'];
            $a['prioridad_uso'] = (int)$a['prioridad_uso'];
            $a['tipo_prioridad'] = $a['prioridad_uso'] === 1 ? 'Dedicada' : 'Compatible';
        }
        unset($a);

        $conexion->commit();

        echo json_encode([
            'success' => true,
            'message' => "Especialidades de {$bahiaRow['descripcion']} actualizadas correctamente.",
            'data' => [
                'id_bahia' => $idBahia,
                'especialidades' => $actualizadas,
            ],
        ]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'data' => null,
        ]);
    }
}

function guardar_servicio_especialidad(mysqli $conexion, int $idUsuario): void
{
    $input = obtenerPayloadEntrada();
    $idTipoServicio = (int)($input['id_tipo_servicio'] ?? 0);
    $idEspecialidad = (int)($input['id_especialidad'] ?? 0);
    $esObligatoria = ((int)($input['es_obligatoria'] ?? 0) === 1) ? 1 : 0;
    $cantidadMecanicos = (int)($input['cantidad_mecanicos'] ?? 1);
    $esIndivisible = ((int)($input['es_indivisible'] ?? 0) === 1) ? 1 : 0;

    if ($idTipoServicio <= 0 || $idEspecialidad <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Debe indicar el servicio y la especialidad requerida.',
            'data' => null,
        ]);
        return;
    }

    if ($cantidadMecanicos < 1) {
        echo json_encode([
            'success' => false,
            'message' => 'La cantidad de mecánicos debe ser mayor o igual a 1.',
            'data' => null,
        ]);
        return;
    }

    $espRow = cfgFetchOne(
        $conexion,
        "SELECT id_especialidad, nombre FROM especialidad WHERE id_especialidad = ? AND estado = 'activo' LIMIT 1",
        "i",
        [$idEspecialidad]
    );
    if (!$espRow) {
        echo json_encode([
            'success' => false,
            'message' => 'La especialidad seleccionada no existe o está inactiva.',
            'data' => null,
        ]);
        return;
    }

    $conexion->begin_transaction();
    try {
        $servRow = cfgFetchOne(
            $conexion,
            "SELECT id_tipo_servicio, nombre FROM tipo_servicio WHERE id_tipo_servicio = ? AND estado = 'activo' LIMIT 1 FOR UPDATE",
            "i",
            [$idTipoServicio]
        );
        if (!$servRow) {
            throw new Exception('El tipo de servicio seleccionado no existe o está inactivo.');
        }

        $prevRow = cfgFetchOne(
            $conexion,
            "SELECT id_especialidad, es_obligatoria, cantidad_mecanicos, es_indivisible
             FROM servicio_especialidad
             WHERE id_tipo_servicio = ?
             LIMIT 1
             FOR UPDATE",
            "i",
            [$idTipoServicio]
        );

        cfgExec(
            $conexion,
            "DELETE FROM servicio_especialidad WHERE id_tipo_servicio = ? AND id_especialidad != ?",
            "ii",
            [$idTipoServicio, $idEspecialidad]
        );

        cfgExec(
            $conexion,
            "INSERT INTO servicio_especialidad
                (id_tipo_servicio, id_especialidad, es_obligatoria, cantidad_mecanicos, es_indivisible)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                es_obligatoria = VALUES(es_obligatoria),
                cantidad_mecanicos = VALUES(cantidad_mecanicos),
                es_indivisible = VALUES(es_indivisible)",
            "iiiii",
            [$idTipoServicio, $idEspecialidad, $esObligatoria, $cantidadMecanicos, $esIndivisible]
        );

        $antTxt = $prevRow
            ? "esp={$prevRow['id_especialidad']},obl={$prevRow['es_obligatoria']},mec={$prevRow['cantidad_mecanicos']},ind={$prevRow['es_indivisible']}"
            : null;
        $nueTxt = "esp={$idEspecialidad},obl={$esObligatoria},mec={$cantidadMecanicos},ind={$esIndivisible}";

        registrarAuditoria(
            $conexion,
            'servicio_especialidad',
            $idTipoServicio,
            $prevRow ? 'UPDATE' : 'INSERT',
            'regla_servicio',
            $antTxt,
            $nueTxt,
            $idUsuario
        );

        $conexion->commit();

        echo json_encode([
            'success' => true,
            'message' => "Regla técnica actualizada para el servicio '{$servRow['nombre']}'.",
            'data' => [
                'id_tipo_servicio' => $idTipoServicio,
                'id_especialidad' => $idEspecialidad,
                'especialidad_nombre' => $espRow['nombre'],
                'es_obligatoria' => $esObligatoria,
                'cantidad_mecanicos' => $cantidadMecanicos,
                'es_indivisible' => $esIndivisible,
            ],
        ]);
    } catch (Throwable $e) {
        $conexion->rollback();
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
            'data' => null,
        ]);
    }
}
