<?php
require_once 'config.php';
require_once 'models/Usuario.php';
require_once 'models/Asignacion.php';
require_once 'models/Titular.php';
require_once 'models/Factura.php';

class AsesorController {
    private $usuario_model;
    private $asignacion_model;
    private $titular_model;
    private $factura_model;

    public function __construct() {
        $this->usuario_model = new Usuario();
        $this->asignacion_model = new Asignacion();
        $this->titular_model = new Titular();
        $this->factura_model = new Factura();
    }

    /**
     * Obtener estadísticas del asesor
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerEstadisticas($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Estadísticas básicas
            $stats = [
                'clientes_asignados' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'tareas_completadas' => 0,
                'llamadas_realizadas' => 0,
                'contactos_exitosos' => 0,
                'promesas_pago' => 0,
                'valor_recuperado' => 0,
                'meta_mensual' => 0,
                'puntualidad' => 0
            ];

            // 1. Obtener titulares asignados por TAREAS PENDIENTES (no por acceso a bases)
            // El JSON contiene cédulas (id_titular), extraerlas y buscar por id_titular
            $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                          AND aa.estado != 'completada'";
            $stmt_tareas = $conn->prepare($sql_tareas);
            $stmt_tareas->execute([$asesor_cedula]);
            $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
            
            // Extraer todas las cédulas únicas de las tareas
            $cedulas_asignadas = [];
            foreach ($tareas as $tarea) {
                $clientes_json = json_decode($tarea['clientes_asignados'], true);
                $clientes_ids = $clientes_json['clientes'] ?? [];
                foreach ($clientes_ids as $cedula) {
                    if (!in_array($cedula, $cedulas_asignadas)) {
                        $cedulas_asignadas[] = $cedula;
                    }
                }
            }
            
            // Contar titulares únicos con esas cédulas
            if (!empty($cedulas_asignadas)) {
                $placeholders = implode(',', array_fill(0, count($cedulas_asignadas), '?'));
                $query_tareas_titulares = "SELECT COUNT(DISTINCT t.id) as total_titulares
                                        FROM titular t
                                        WHERE t.id_titular IN ($placeholders)
                                        AND t.estado = 'activo'";
                $stmt_tareas_titulares = $conn->prepare($query_tareas_titulares);
                $stmt_tareas_titulares->execute($cedulas_asignadas);
                $result_tareas_titulares = $stmt_tareas_titulares->fetch(PDO::FETCH_ASSOC);
                $stats['clientes_asignados'] = $result_tareas_titulares['total_titulares'] ?? 0;
            } else {
                $stats['clientes_asignados'] = 0;
            }

            // 2. Obtener tareas completadas (REAL)
            $query_tareas_completadas = "SELECT COUNT(*) as total_tareas 
                                       FROM asignaciones_asesores aa
                                       WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) AND aa.estado = 'completada'";
            $stmt_tareas_completadas = $conn->prepare($query_tareas_completadas);
            $stmt_tareas_completadas->execute([$asesor_cedula]);
            $result_tareas_completadas = $stmt_tareas_completadas->fetch(PDO::FETCH_ASSOC);
            $stats['tareas_completadas'] = $result_tareas_completadas['total_tareas'] ?? 0;

            // 3. Obtener llamadas realizadas (REAL) - usando canal_contacto
            $query_llamadas = "SELECT COUNT(*) as total_llamadas 
                             FROM gestiones g
                             WHERE g.asesor_cedula = ? AND g.canal_contacto = 'llamada'";
            $stmt_llamadas = $conn->prepare($query_llamadas);
            $stmt_llamadas->execute([$asesor_cedula]);
            $result_llamadas = $stmt_llamadas->fetch(PDO::FETCH_ASSOC);
            $stats['llamadas_realizadas'] = $result_llamadas['total_llamadas'] ?? 0;

            // 4. Obtener contactos exitosos (REAL) - usando nivel1_tipo = '1' (contactado)
            $query_contactos = "SELECT COUNT(*) as total_contactos 
                              FROM gestiones g
                              WHERE g.asesor_cedula = ? AND g.nivel1_tipo = '1'";
            $stmt_contactos = $conn->prepare($query_contactos);
            $stmt_contactos->execute([$asesor_cedula]);
            $result_contactos = $stmt_contactos->fetch(PDO::FETCH_ASSOC);
            $stats['contactos_exitosos'] = $result_contactos['total_contactos'] ?? 0;

            // 5. Obtener promesas de pago (REAL) - usando nivel2_clasificacion que contenga 'promesa'
            $query_promesas = "SELECT COUNT(*) as total_promesas 
                             FROM gestiones g
                             WHERE g.asesor_cedula = ? AND g.nivel2_clasificacion LIKE '%promesa%'";
            $stmt_promesas = $conn->prepare($query_promesas);
            $stmt_promesas->execute([$asesor_cedula]);
            $result_promesas = $stmt_promesas->fetch(PDO::FETCH_ASSOC);
            $stats['promesas_pago'] = $result_promesas['total_promesas'] ?? 0;

            // 6. Obtener clientes gestionados (REAL) - titulares únicos con al menos una gestión
            $query_gestionados = "SELECT COUNT(DISTINCT g.titular_id) as total_gestionados 
                                 FROM gestiones g
                                 WHERE g.asesor_cedula = ? AND g.titular_id IS NOT NULL";
            $stmt_gestionados = $conn->prepare($query_gestionados);
            $stmt_gestionados->execute([$asesor_cedula]);
            $result_gestionados = $stmt_gestionados->fetch(PDO::FETCH_ASSOC);
            $stats['clientes_gestionados'] = $result_gestionados['total_gestionados'] ?? 0;

            // 7. Obtener valor recuperado (REAL) - sumar total_cartera de facturas gestionadas
            $query_valor = "SELECT COALESCE(SUM(f.total_cartera), 0) as total_recuperado
                           FROM gestiones g
                           INNER JOIN titular t ON g.titular_id = t.id
                           LEFT JOIN factura f ON t.id = f.id_titular
                           WHERE g.asesor_cedula = ? 
                           AND g.nivel1_tipo = '1'";
            $stmt_valor = $conn->prepare($query_valor);
            $stmt_valor->execute([$asesor_cedula]);
            $result_valor = $stmt_valor->fetch(PDO::FETCH_ASSOC);
            $stats['valor_recuperado'] = $result_valor['total_recuperado'] ?? 0;

            // 8. Calcular clientes pendientes
            $stats['clientes_pendientes'] = max(0, $stats['clientes_asignados'] - $stats['clientes_gestionados']);

            // 9. Meta mensual (configuración fija)
            $stats['meta_mensual'] = 3000000;

            // 10. Calcular puntualidad (REAL) - basado en sesiones de trabajo completas
            // Verificar si la tabla existe antes de consultarla
            try {
                $query_check_table = "SHOW TABLES LIKE 'sesiones_trabajo'";
                $stmt_check = $conn->prepare($query_check_table);
                $stmt_check->execute();
                $table_exists = $stmt_check->fetch(PDO::FETCH_ASSOC);
                
                if ($table_exists) {
                    $query_puntualidad = "SELECT 
                                           COUNT(*) as total_sesiones,
                                           SUM(CASE WHEN TIMESTAMPDIFF(MINUTE, hora_inicio, hora_fin) >= 480 THEN 1 ELSE 0 END) as sesiones_completas
                                        FROM sesiones_trabajo
                                        WHERE asesor_cedula = ? 
                                        AND DATE(fecha) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                    $stmt_puntualidad = $conn->prepare($query_puntualidad);
                    $stmt_puntualidad->execute([$asesor_cedula]);
                    $result_puntualidad = $stmt_puntualidad->fetch(PDO::FETCH_ASSOC);
                    $total_sesiones = $result_puntualidad['total_sesiones'] ?? 0;
                    $sesiones_completas = $result_puntualidad['sesiones_completas'] ?? 0;
                    $stats['puntualidad'] = $total_sesiones > 0 ? round(($sesiones_completas / $total_sesiones) * 100, 1) : 0;
                } else {
                    $stats['puntualidad'] = 0;
                }
            } catch (Exception $e) {
                // Si hay error, establecer puntualidad en 0
                error_log("Error al calcular puntualidad: " . $e->getMessage());
                $stats['puntualidad'] = 0;
            }

            return $stats;

        } catch (Exception $e) {
            error_log("Error al obtener estadísticas del asesor: " . $e->getMessage());
            return [
                'clientes_asignados' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'tareas_completadas' => 0,
                'llamadas_realizadas' => 0,
                'contactos_exitosos' => 0,
                'promesas_pago' => 0,
                'valor_recuperado' => 0,
                'meta_mensual' => 0,
                'puntualidad' => 0
            ];
        }
    }

    /**
     * Obtener titulares asignados al asesor por TAREAS (no por acceso a bases)
     * @param string $asesor_cedula
     * @param string $tipo_acceso
     * @param array $filtros
     * @return array
     */
    public function obtenerClientes($asesor_cedula, $tipo_acceso = 'todos', $filtros = []) {
        try {
            $conn = getDBConnection();
            
            if ($tipo_acceso === 'solo_tareas') {
                // Obtener todas las tareas activas del asesor
                $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                              WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                              AND aa.estado != 'completada'";
                $stmt_tareas = $conn->prepare($sql_tareas);
                $stmt_tareas->execute([$asesor_cedula]);
                $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
                
                // Extraer todas las cédulas únicas de las tareas
                $cedulas_asignadas = [];
                foreach ($tareas as $tarea) {
                    $clientes_json = json_decode($tarea['clientes_asignados'], true);
                    $clientes_ids = $clientes_json['clientes'] ?? [];
                    foreach ($clientes_ids as $cedula) {
                        if (!in_array($cedula, $cedulas_asignadas)) {
                            $cedulas_asignadas[] = $cedula;
                        }
                    }
                }
                
                // Si no hay cédulas asignadas, retornar array vacío
                if (empty($cedulas_asignadas)) {
                    return [];
                }
                
                // Construir condiciones de filtrado
                $filtros_where = [];
                $filtros_params = [];
                
                // Filtro por estado de gestión
                if (isset($filtros['gestionado']) && $filtros['gestionado'] !== '') {
                    if ($filtros['gestionado'] === 'gestionado') {
                        $filtros_where[] = "EXISTS (SELECT 1 FROM gestiones g WHERE g.titular_id = t.id AND g.asesor_cedula = ?)";
                        $filtros_params[] = $asesor_cedula;
                    } elseif ($filtros['gestionado'] === 'no_gestionado') {
                        $filtros_where[] = "NOT EXISTS (SELECT 1 FROM gestiones g WHERE g.titular_id = t.id AND g.asesor_cedula = ?)";
                        $filtros_params[] = $asesor_cedula;
                    }
                }
                
                // Filtro por estado de contacto
                if (isset($filtros['contactado']) && $filtros['contactado'] !== '') {
                    if ($filtros['contactado'] === 'contactado') {
                        $filtros_where[] = "EXISTS (SELECT 1 FROM gestiones g WHERE g.titular_id = t.id AND g.asesor_cedula = ? AND g.nivel1_tipo = '1')";
                        $filtros_params[] = $asesor_cedula;
                    } elseif ($filtros['contactado'] === 'no_contactado') {
                        $filtros_where[] = "NOT EXISTS (SELECT 1 FROM gestiones g WHERE g.titular_id = t.id AND g.asesor_cedula = ? AND g.nivel1_tipo = '1')";
                        $filtros_params[] = $asesor_cedula;
                    }
                }
                
                // Filtro por fecha de gestión
                if (isset($filtros['fecha']) && $filtros['fecha'] !== '') {
                    $filtros_where[] = "EXISTS (SELECT 1 FROM gestiones g WHERE g.titular_id = t.id AND g.asesor_cedula = ? AND DATE(g.fecha_creacion) = ?)";
                    $filtros_params[] = $asesor_cedula;
                    $filtros_params[] = $filtros['fecha'];
                }
                
                $where_clause = '';
                if (!empty($filtros_where)) {
                    $where_clause = ' AND ' . implode(' AND ', $filtros_where);
                }
                
                // Buscar titulares por sus cédulas (id_titular) usando IN
                // Esto es más eficiente y evita problemas de collation
                $placeholders = implode(',', array_fill(0, count($cedulas_asignadas), '?'));
                $query = "SELECT t.id as ID_CLIENTE,
                               t.id_titular as IDENTIFICACION,
                               t.nombre_titular as `NOMBRE CONTRATANTE`,
                               t.telefono1_titular as `TEL 1`,
                               t.telefono_codeudor1 as `TEL 2`,
                               NULL as `TEL 3`,
                               NULL as `TEL 4`,
                               NULL as `EMAIL CONTRATANTE`,
                               t.fecha_creacion as `FECHA CREACION`,
                               t.fecha_actualizacion as `FECHA ACTUALIZACION`,
                               t.estado as ESTADO,
                               MAX(f.total_cartera) as `TOTAL CARTERA`,
                               NULL as fecha_tarea
                        FROM titular t
                        LEFT JOIN factura f ON t.id = f.id_titular
                        WHERE t.id_titular IN ($placeholders)
                        AND t.estado = 'activo'
                        {$where_clause}
                        GROUP BY t.id, t.id_titular, t.nombre_titular, t.telefono1_titular, 
                                t.telefono_codeudor1, t.fecha_creacion, t.fecha_actualizacion, t.estado
                        ORDER BY t.nombre_titular";
                
                $stmt = $conn->prepare($query);
                $params = array_merge($cedulas_asignadas, $filtros_params);
                $stmt->execute($params);
                
                $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                // Agregar fecha_tarea a cada resultado
                foreach ($resultados as &$resultado) {
                    $cedula = $resultado['IDENTIFICACION'];
                    // Buscar la fecha de asignación más reciente para este titular
                    $sql_fecha = "SELECT MAX(aa.fecha_asignacion) as fecha_tarea
                                 FROM asignaciones_asesores aa
                                 WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                 AND aa.estado != 'completada'
                                 AND JSON_CONTAINS(aa.clientes_asignados, ?, '$.clientes')";
                    $stmt_fecha = $conn->prepare($sql_fecha);
                    $cedula_json = json_encode($cedula);
                    $stmt_fecha->execute([$asesor_cedula, $cedula_json]);
                    $fecha_result = $stmt_fecha->fetch(PDO::FETCH_ASSOC);
                    $resultado['fecha_tarea'] = $fecha_result['fecha_tarea'] ?? null;
                }
                unset($resultado); // Liberar referencia
                
                return $resultados;
            }
            
            return [];
        } catch (Exception $e) {
            error_log("Error al obtener titulares del asesor: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener tareas asignadas al asesor
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerTareas($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener tareas pendientes de la base de datos (no completadas)
            $query = "SELECT aa.id, 
                            aa.estado,
                            aa.fecha_asignacion,
                            aa.fecha_completada,
                            aa.clientes_asignados,
                            u.nombre_completo as coordinador_nombre
                     FROM asignaciones_asesores aa
                     LEFT JOIN usuarios u ON CAST(aa.coordinador_cedula AS CHAR) = CAST(u.cedula AS CHAR)
                     WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                     AND aa.estado != 'completada'
                     ORDER BY aa.fecha_asignacion DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error al obtener tareas del asesor: " . $e->getMessage());
        return [];
        }
    }

    /**
     * Buscar titular por criterios
     * @param string $asesor_cedula
     * @param string $criterio
     * @param string $termino
     * @return array
     */
    public function buscarCliente($asesor_cedula, $criterio, $termino) {
        try {
            $conn = getDBConnection();
            
            $where_clause = "";
            $params = [$asesor_cedula];
            
            // Auto-detectar el tipo de búsqueda si es 'auto'
            if ($criterio === 'auto') {
                $criterio = $this->detectarTipoBusqueda($termino);
            }
            
            switch($criterio) {
                case 'nombre':
                    $where_clause = "AND t.nombre_titular LIKE ?";
                    $params[] = "%{$termino}%";
                    break;
                case 'identificacion':
                    if (ctype_digit($termino)) {
                        if (strlen($termino) == 9) {
                            $where_clause = "AND (t.id_titular = ? OR t.id_titular = ? OR t.id_titular = ?)";
                            $params[] = $termino;
                            $params[] = '0' . $termino;
                            $params[] = $termino . '0';
                        } elseif (strlen($termino) == 10 && substr($termino, 0, 1) === '0') {
                            $where_clause = "AND (t.id_titular = ? OR t.id_titular = ?)";
                            $params[] = $termino;
                            $params[] = substr($termino, 1);
                        } else {
                            $where_clause = "AND t.id_titular = ?";
                            $params[] = $termino;
                        }
                    } else {
                        $where_clause = "AND t.id_titular = ?";
                        $params[] = $termino;
                    }
                    break;
                case 'telefono':
                    $where_clause = "AND (t.telefono1_titular LIKE ? OR t.telefono_codeudor1 LIKE ?)";
                    $params[] = "%{$termino}%";
                    $params[] = "%{$termino}%";
                    break;
                case 'mixto':
                    if (ctype_digit($termino)) {
                        $where_clause = "AND (t.id_titular = ? OR t.nombre_titular LIKE ? OR t.telefono1_titular LIKE ? OR t.telefono_codeudor1 LIKE ?)";
                        $params[] = $termino;
                        $params[] = "%{$termino}%";
                        $params[] = "%{$termino}%";
                        $params[] = "%{$termino}%";
                    } else {
                        $where_clause = "AND (t.nombre_titular LIKE ? OR t.id_titular = ? OR t.telefono1_titular LIKE ? OR t.telefono_codeudor1 LIKE ?)";
                        $params[] = "%{$termino}%";
                        $params[] = $termino;
                        $params[] = "%{$termino}%";
                        $params[] = "%{$termino}%";
                    }
                break;
            }
            
            $query = "SELECT DISTINCT t.id as ID_CLIENTE,
                            t.id_titular as IDENTIFICACION,
                            t.nombre_titular as `NOMBRE CONTRATANTE`,
                            t.telefono1_titular as `TEL 1`,
                            t.telefono_codeudor1 as `TEL 2`,
                            NULL as `TEL 3`,
                            NULL as `TEL 4`,
                            NULL as `EMAIL CONTRATANTE`,
                            t.fecha_creacion as `FECHA CREACION`,
                            t.fecha_actualizacion as `FECHA ACTUALIZACION`,
                            t.estado as ESTADO,
                            f.total_cartera as `TOTAL CARTERA`,
                            ab.fecha_asignacion as fecha_acceso
                     FROM titular t
                     INNER JOIN asignaciones_base ab ON t.base_id = ab.base_id
                     LEFT JOIN factura f ON t.id = f.id_titular
                     WHERE CAST(ab.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                     AND ab.estado = 'activa'
                     {$where_clause}
                     ORDER BY t.nombre_titular";
            
            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Error al buscar titular: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Detectar automáticamente el tipo de búsqueda basado en el término
     * @param string $termino
     * @return string
     */
    private function detectarTipoBusqueda($termino) {
        $termino = trim($termino);
        
        // Si es solo números, analizar la longitud y el primer dígito
        if (preg_match('/^\d+$/', $termino)) {
            $longitud = strlen($termino);
            $primerDigito = substr($termino, 0, 1);
            
            // Si tiene 10 dígitos, diferenciar entre cédula y teléfono
            if ($longitud == 10) {
                // Los teléfonos móviles en Colombia generalmente comienzan con 3
                if ($primerDigito === '3') {
                    return 'telefono';
                }
                // Las cédulas pueden comenzar con otros dígitos (1, 2, 4, 5, 6, 7, 8, 9)
                else {
                    return 'identificacion';
                }
            }
            // Si tiene 7-12 dígitos (pero no 10), probablemente es cédula
            elseif ($longitud >= 7 && $longitud <= 12) {
                return 'identificacion';
            }
            // Si tiene menos de 7 dígitos, buscar en todos los campos numéricos
            else {
                return 'mixto';
            }
        }
        
        // Si contiene letras, buscar en nombre y otros campos
        if (preg_match('/[a-zA-Z]/', $termino)) {
            return 'mixto';
        }
        
        // Por defecto, búsqueda mixta
        return 'mixto';
    }

    /**
     * Registrar nueva gestión
     * @param string $asesor_cedula
     * @param string $cliente_id
     * @param string $tipo_gestion
     * @param string $resultado
     * @return array
     */
    public function registrarGestion($asesor_cedula, $cliente_id, $tipo_gestion, $resultado) {
        try {
            // Por ahora simular el guardado
            // En el futuro se puede implementar una tabla de gestiones
            return [
                'success' => true,
                'message' => 'Gestión registrada correctamente',
                'gestion_id' => rand(1000, 9999)
            ];

        } catch (Exception $e) {
            error_log("Error al registrar gestión: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al registrar la gestión: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Generar reporte del asesor
     * @param string $asesor_cedula
     * @param string $tipo_reporte
     * @param string $fecha_desde
     * @param string $fecha_hasta
     * @return array
     */
    public function generarReporte($asesor_cedula, $tipo_reporte, $fecha_desde, $fecha_hasta) {
        try {
            // Por ahora simular la generación del reporte
            $reporte = [
                'tipo' => $tipo_reporte,
                'periodo' => "{$fecha_desde} a {$fecha_hasta}",
                'resumen' => [
                    'clientes_contactados' => rand(20, 50),
                    'llamadas_realizadas' => rand(100, 200),
                    'gestiones_exitosas' => rand(15, 40),
                    'valor_recuperado' => rand(500000, 2000000)
                ],
                'archivo' => "reporte_{$tipo_reporte}_{$asesor_cedula}_" . date('YmdHis') . ".pdf"
            ];

            return [
                'success' => true,
                'message' => 'Reporte generado correctamente',
                'reporte' => $reporte
            ];

        } catch (Exception $e) {
            error_log("Error al generar reporte: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al generar el reporte: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener datos completos de un titular específico
     * @param string $cliente_id (ahora es id del titular)
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerDatosCliente($cliente_id, $asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Verificar si el titular existe
            $sql_titular = "SELECT * FROM titular WHERE id = ?";
            $stmt_titular = $conn->prepare($sql_titular);
            $stmt_titular->execute([$cliente_id]);
            $titular = $stmt_titular->fetch(PDO::FETCH_ASSOC);
            
            if (!$titular) {
                return [
                    'success' => false,
                    'message' => 'Titular no encontrado'
                ];
            }
            
            // Verificar acceso del asesor - buscar por id_titular (cedula) en las tareas
            $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE aa.asesor_cedula = ? 
                          AND aa.estado != 'completada'";
            
            $stmt_tareas = $conn->prepare($sql_tareas);
            $stmt_tareas->execute([$asesor_cedula]);
            $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            $id_titular_cedula = $titular['id_titular']; // Cédula del titular
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    // Las tareas tienen cédulas (id_titular), no IDs numéricos
                    if (in_array($id_titular_cedula, $clientes_data['clientes'])) {
                        $tiene_acceso_tarea = true;
                        break;
                    }
                }
            }
            
            // Verificar acceso por base
            $sql_base = "SELECT 1 FROM asignaciones_base ab
                        INNER JOIN titular t ON t.base_id = ab.base_id
                        WHERE t.id = ? AND ab.asesor_cedula = ?";
            
            $stmt_base = $conn->prepare($sql_base);
            $stmt_base->execute([$cliente_id, $asesor_cedula]);
            $tiene_acceso_base = $stmt_base->fetch();
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este titular'
                ];
            }
            
            // Obtener ciudad de la primera factura si existe
            $sql_ciudad = "SELECT ciudad_estacion FROM factura WHERE id_titular = ? LIMIT 1";
            $stmt_ciudad = $conn->prepare($sql_ciudad);
            $stmt_ciudad->execute([$cliente_id]);
            $factura_ciudad = $stmt_ciudad->fetch(PDO::FETCH_ASSOC);
            $ciudad = $factura_ciudad['ciudad_estacion'] ?? null;
            
            // Formatear datos del titular con información del codeudor
            $datos_titular = [
                'nombre' => $titular['nombre_titular'] ?? 'N/A',
                'identificacion' => $titular['id_titular'] ?? 'N/A',
                'email' => null, // No hay email en titular
                'ciudad' => $ciudad ?? 'N/A',
                'telefonos' => array_values(array_filter([
                    ['numero' => $titular['telefono1_titular'] ?? '', 'tipo' => 'Principal'],
                    ['numero' => $titular['telefono_codeudor1'] ?? '', 'tipo' => 'Codeudor']
                ], function($tel) { return !empty($tel['numero']) && $tel['numero'] !== '0'; })),
                // Información del codeudor
                'codeudor' => [
                    'id_codeudor' => $titular['id_codeudor1'] ?? null,
                    'nombre_codeudor' => $titular['nombre_codeudor1'] ?? null,
                    'telefono_codeudor' => $titular['telefono_codeudor1'] ?? null
                ]
            ];
            
            return [
                'success' => true,
                'cliente' => $datos_titular
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener datos del titular: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener datos de las facturas de un titular
     * @param string $cliente_id (id del titular)
     * @return array
     */
    public function obtenerDatosContrato($cliente_id) {
        try {
            $conn = getDBConnection();
            
            // Obtener facturas del titular
            $facturas = $this->factura_model->obtenerPorIdTitular($cliente_id);
            
            if (empty($facturas)) {
                return [
                    'success' => false,
                    'message' => 'No se encontraron facturas para este titular'
                ];
            }
            
            // Retornar todas las facturas
            return [
                'success' => true,
                'contrato' => $facturas[0], // Compatibilidad con código anterior
                'facturas' => $facturas
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener datos de la factura: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener facturas de un titular (para el endpoint)
     * @param string $cliente_id (id del titular)
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerContratosCliente($cliente_id, $asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Verificar acceso del asesor
            $sql_titular = "SELECT id_titular FROM titular WHERE id = ?";
            $stmt_titular = $conn->prepare($sql_titular);
            $stmt_titular->execute([$cliente_id]);
            $titular = $stmt_titular->fetch(PDO::FETCH_ASSOC);
            
            if (!$titular) {
                return [
                    'success' => false,
                    'message' => 'Titular no encontrado'
                ];
            }
            
            // Verificar acceso por tareas
            $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE aa.asesor_cedula = ? 
                          AND aa.estado != 'completada'";
            
            $stmt_tareas = $conn->prepare($sql_tareas);
            $stmt_tareas->execute([$asesor_cedula]);
            $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            $id_titular_cedula = $titular['id_titular'];
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    if (in_array($id_titular_cedula, $clientes_data['clientes'])) {
                        $tiene_acceso_tarea = true;
                        break;
                    }
                }
            }
            
            // Verificar acceso por base
            $sql_base = "SELECT 1 FROM asignaciones_base ab
                        INNER JOIN titular t ON t.base_id = ab.base_id
                        WHERE t.id = ? AND ab.asesor_cedula = ?";
            
            $stmt_base = $conn->prepare($sql_base);
            $stmt_base->execute([$cliente_id, $asesor_cedula]);
            $tiene_acceso_base = $stmt_base->fetch();
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este titular'
                ];
            }
            
            // Obtener facturas del titular
            $facturas = $this->factura_model->obtenerPorIdTitular($cliente_id);
            
            // Formatear facturas para la vista
            $facturas_formateadas = [];
            foreach ($facturas as $factura) {
                $facturas_formateadas[] = [
                    'NUM_FACTURA' => $factura['num_factura'] ?? 'N/A',
                    'DIAS_MORA' => $factura['dias_mora'] ?? 0,
                    'RANGO EDAD' => $factura['rango_edad'] ?? 'N/A',
                    'TOTAL CARTERA' => $factura['total_cartera'] ?? 0,
                    'ESTADO_ACTUAL' => $factura['estado_actual'] ?? 'N/A',
                    'CIUDAD_ESTACION' => $factura['ciudad_estacion'] ?? 'N/A',
                    'id' => $factura['id'] ?? null
                ];
            }
            
            return [
                'success' => true,
                'contratos' => $facturas_formateadas,
                'facturas' => $facturas_formateadas
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener facturas: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener historial de gestiones de un cliente
     * @param string $cliente_id
     * @return array
     */
    public function obtenerHistorialCliente($cliente_id) {
        try {
            $conn = getDBConnection();
            
            // Por ahora retornar datos simulados
            // En el futuro se implementaría una tabla de historial
            $historial = [
                [
                    'fecha' => '2024-01-20 14:30:00',
                    'tipo' => 'Llamada',
                    'resultado' => 'Contactado',
                    'comentario' => 'Cliente confirmó pago para el 25/01/2024. Muy colaborativo.',
                    'asesor' => 'Fernanda Cortez'
                ],
                [
                    'fecha' => '2024-01-18 10:15:00',
                    'tipo' => 'Email',
                    'resultado' => 'Enviado',
                    'comentario' => 'Recordatorio de pago enviado por email',
                    'asesor' => 'Fernanda Cortez'
                ],
                [
                    'fecha' => '2024-01-15 09:00:00',
                    'tipo' => 'SMS',
                    'resultado' => 'Enviado',
                    'comentario' => 'Mensaje de recordatorio de pago',
                    'asesor' => 'Fernanda Cortez'
                ]
            ];
            
            return [
                'success' => true,
                'historial' => $historial
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener historial: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Actualizar información del titular (teléfonos, nombre, etc.)
     */
    public function actualizarInformacionCliente($cliente_id, $asesor_cedula, $datos) {
        try {
            $conn = getDBConnection();
            
            // Verificar acceso
            $sql_verificar = "SELECT * FROM titular WHERE id = ?";
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$cliente_id]);
            $titular = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$titular) {
                return [
                    'success' => false,
                    'message' => 'Titular no encontrado'
                ];
            }
            
            // Verificar acceso (mismo código que obtenerDatosCliente)
            $sql_acceso = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE aa.asesor_cedula = ? AND aa.estado != 'completada'";
            
            $stmt_acceso = $conn->prepare($sql_acceso);
            $stmt_acceso->execute([$asesor_cedula]);
            $tareas = $stmt_acceso->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    if (in_array($cliente_id, $clientes_data['clientes'])) {
                        $tiene_acceso_tarea = true;
                        break;
                    }
                }
            }
            
            $sql_base = "SELECT 1 FROM asignaciones_base ab
                        INNER JOIN titular t ON t.id = ?
                        WHERE ab.asesor_cedula = ?";
            
            $stmt_base = $conn->prepare($sql_base);
            $stmt_base->execute([$cliente_id, $asesor_cedula]);
            $tiene_acceso_base = $stmt_base->fetch();
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este titular'
                ];
            }
            
            // Preparar datos para actualizar
            $datos_actualizacion = [];
            if (isset($datos['nombre'])) {
                $datos_actualizacion['nombre_titular'] = $datos['nombre'];
            }
            if (isset($datos['telefonos']) && is_array($datos['telefonos'])) {
                foreach ($datos['telefonos'] as $index => $telefono) {
                    if ($index == 0) {
                        $datos_actualizacion['telefono1_titular'] = $telefono['numero'] ?? null;
                    } elseif ($index == 1) {
                        $datos_actualizacion['telefono_codeudor1'] = $telefono['numero'] ?? null;
                    }
                }
            }
            
            // Actualizar usando el modelo
            $resultado = $this->titular_model->actualizar($cliente_id, $datos_actualizacion);
            
            return $resultado;
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al actualizar información: ' . $e->getMessage()
            ];
        }
        try {
            $conn = getDBConnection();
            
            // Verificar acceso del asesor al cliente
            $sql_verificar = "SELECT * FROM titular WHERE id = ?";
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$cliente_id]);
            $cliente = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$cliente) {
                return [
                    'success' => false,
                    'message' => 'Cliente no encontrado'
                ];
            }
            
            // Verificar que el asesor tiene acceso (mismo código que obtenerDatosCliente)
            $sql_acceso = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                          WHERE aa.asesor_cedula = ? AND aa.estado != 'completada'";
            
            $stmt_acceso = $conn->prepare($sql_acceso);
            $stmt_acceso->execute([$asesor_cedula]);
            $tareas = $stmt_acceso->fetchAll(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            foreach ($tareas as $tarea) {
                $clientes_json = $tarea['clientes_asignados'];
                $clientes_data = json_decode($clientes_json, true);
                
                if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                    if (in_array($cliente_id, $clientes_data['clientes'])) {
                        $tiene_acceso_tarea = true;
                        break;
                    }
                }
            }
            
            $sql_base = "SELECT 1 FROM asignaciones_base ab
                        INNER JOIN titular t ON t.id = ?
                        WHERE ab.asesor_cedula = ?";
            
            $stmt_base = $conn->prepare($sql_base);
            $stmt_base->execute([$cliente_id, $asesor_cedula]);
            $tiene_acceso_base = $stmt_base->fetch();
            
            if (!$tiene_acceso_tarea && !$tiene_acceso_base) {
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este cliente'
                ];
            }
            
            // Actualizar información del cliente (todos los campos son opcionales)
            $updates = [];
            $params = [];
            $necesita_update = false;
            
            // Email: solo actualizar si se proporciona
            if (isset($datos['email']) && $datos['email'] !== null && $datos['email'] !== '') {
                $updates[] = "`EMAIL CONTRATANTE` = ?";
                $params[] = $datos['email'];
                $necesita_update = true;
            }
            
            // Dirección: No existe en la tabla clientes, se ignora
            // La columna DIRECCION no existe en la tabla clientes
            // if (isset($datos['direccion']) && $datos['direccion'] !== null && $datos['direccion'] !== '') {
            //     $updates[] = "`DIRECCION` = ?";
            //     $params[] = $datos['direccion'];
            //     $necesita_update = true;
            // }
            
            // Ciudad: solo actualizar si se proporciona
            if (isset($datos['ciudad']) && $datos['ciudad'] !== null && $datos['ciudad'] !== '') {
                $updates[] = "`CIUDAD` = ?";
                $params[] = $datos['ciudad'];
                $necesita_update = true;
            }
            
            // Si hay actualizaciones de estos campos, ejecutarlas
            if ($necesita_update && count($updates) > 0) {
                $params[] = $cliente_id;
                $sql_update = "UPDATE clientes SET " . implode(", ", $updates) . " WHERE id = ?";
                $stmt_update = $conn->prepare($sql_update);
                $stmt_update->execute($params);
            }
            
            // Actualizar teléfonos si se proporcionaron
            if (isset($datos['telefonos']) && is_array($datos['telefonos']) && count($datos['telefonos']) > 0) {
                // Obtener teléfonos actuales
                $telefonos_actuales = [
                    $cliente['TEL 1'] ?? '',
                    $cliente['TEL 2'] ?? '',
                    $cliente['TEL 3'] ?? '',
                    $cliente['TEL 4'] ?? ''
                ];
                
                // Encontrar la primera posición vacía o usar la última
                $posicion_vacia = -1;
                for ($i = 0; $i < 4; $i++) {
                    if (empty($telefonos_actuales[$i])) {
                        $posicion_vacia = $i;
                        break;
                    }
                }
                
                if ($posicion_vacia == -1) {
                    $posicion_vacia = 3; // Usar TEL4 si todos están ocupados
                }
                
                // Actualizar teléfonos nuevos
                foreach ($datos['telefonos'] as $index => $telefono) {
                    $columna = "TEL " . ($posicion_vacia + 1);
                    if ($posicion_vacia < 4) {
                        $sql_tel = "UPDATE clientes SET `$columna` = ? WHERE id = ?";
                        $stmt_tel = $conn->prepare($sql_tel);
                        $stmt_tel->execute([$telefono['numero'], $cliente_id]);
                        $posicion_vacia++;
                    }
                }
            }
            
            return [
                'success' => true,
                'message' => 'Información actualizada correctamente'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al actualizar información: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Guardar gestión del cliente
     */
    public function guardarGestion($asesor_cedula, $cliente_id, $datos) {
        try {
            require_once 'models/Gestion.php';
            
            error_log("AsesorController::guardarGestion - Cliente ID: {$cliente_id}, Asesor: {$asesor_cedula}");
            
            // Verificar acceso del asesor al titular
            $sql_verificar = "SELECT * FROM titular WHERE id = ?";
            $conn = getDBConnection();
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$cliente_id]);
            $cliente = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$cliente) {
                error_log("AsesorController::guardarGestion - Titular no encontrado: {$cliente_id}");
                return [
                    'success' => false,
                    'message' => 'Titular no encontrado'
                ];
            }
            
            // Verificar acceso usando múltiples métodos (misma lógica que obtenerHistorialGestiones)
            // 1. Verificar acceso por asignaciones_base (acceso directo a la base)
            $sql_base = "SELECT 1 FROM asignaciones_base ab
                        INNER JOIN titular t ON t.base_id = ab.base_id
                        WHERE ab.asesor_cedula = ? AND t.id = ?";
            
            $stmt_base = $conn->prepare($sql_base);
            $stmt_base->execute([$asesor_cedula, $cliente_id]);
            $tiene_acceso_base = $stmt_base->fetch();
            
            // 2. Verificar acceso por asignaciones (tabla nueva - asesor asignado a coordinador)
            $sql_asignacion = "SELECT 1 FROM asignaciones a
                             WHERE a.asesor_cedula = ? AND a.estado = 'activa'
                             LIMIT 1";
            $stmt_asignacion = $conn->prepare($sql_asignacion);
            $stmt_asignacion->execute([$asesor_cedula]);
            $tiene_asignacion = $stmt_asignacion->fetch();
            
            // 3. Verificar acceso por tareas (asignaciones_asesores) - para compatibilidad
            // IMPORTANTE: Las tareas almacenan id_titular (cedulas), no los IDs numéricos
            $sql_titular_cedula = "SELECT id_titular FROM titular WHERE id = ?";
            $stmt_titular_cedula = $conn->prepare($sql_titular_cedula);
            $stmt_titular_cedula->execute([$cliente_id]);
            $titular_data = $stmt_titular_cedula->fetch(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            if ($titular_data && isset($titular_data['id_titular'])) {
                $id_titular_cedula = $titular_data['id_titular'];
                
                $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                              WHERE aa.asesor_cedula = ? AND aa.estado != 'completada'";
                
                $stmt_tareas = $conn->prepare($sql_tareas);
                $stmt_tareas->execute([$asesor_cedula]);
                $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($tareas as $tarea) {
                    $clientes_json = $tarea['clientes_asignados'];
                    $clientes_data = json_decode($clientes_json, true);
                    
                    if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                        // Las tareas contienen cédulas (id_titular), no IDs numéricos
                        if (in_array($id_titular_cedula, $clientes_data['clientes'])) {
                            $tiene_acceso_tarea = true;
                            break;
                        }
                    }
                }
            }
            
            error_log("AsesorController::guardarGestion - Acceso por base: " . ($tiene_acceso_base ? 'SÍ' : 'NO'));
            error_log("AsesorController::guardarGestion - Tiene asignación activa: " . ($tiene_asignacion ? 'SÍ' : 'NO'));
            error_log("AsesorController::guardarGestion - Acceso por tarea: " . ($tiene_acceso_tarea ? 'SÍ' : 'NO'));
            
            if (!$tiene_acceso_base && !$tiene_asignacion && !$tiene_acceso_tarea) {
                error_log("AsesorController::guardarGestion - SIN ACCESO al cliente {$cliente_id} para asesor {$asesor_cedula}");
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este cliente'
                ];
            }
            
            // Preparar datos para la gestión
            // Convertir contrato_id a factura_id si viene como string (número de factura)
            // Si viene como número, asumimos que es el ID de la factura
            $factura_id = null;
            if (isset($datos['contrato_id']) && $datos['contrato_id']) {
                // Si es numérico, es el ID de la factura
                if (is_numeric($datos['contrato_id'])) {
                    $factura_id = (int)$datos['contrato_id'];
                } else {
                    // Si no es numérico, podría ser el número de factura, buscar por num_factura
                    $sql_factura = "SELECT id FROM factura WHERE num_factura = ? AND id_titular = ? LIMIT 1";
                    $stmt_factura = $conn->prepare($sql_factura);
                    $stmt_factura->execute([$datos['contrato_id'], $cliente_id]);
                    $factura = $stmt_factura->fetch(PDO::FETCH_ASSOC);
                    if ($factura) {
                        $factura_id = $factura['id'];
                    }
                }
            }
            
            $datosGestion = [
                'asesor_cedula' => $asesor_cedula,
                'cliente_id' => $cliente_id,
                'canal_contacto' => $datos['canal_contacto'] ?? null,
                'factura_id' => $factura_id, // Usar factura_id directamente
                'nivel1_tipo' => $datos['nivel1_tipo'] ?? null,
                'nivel2_clasificacion' => $datos['nivel2_clasificacion'] ?? null,
                'nivel3_detalle' => $datos['nivel3_detalle'] ?? null,
                'observaciones' => $datos['observaciones'] ?? null,
                'llamada_telefonica' => isset($datos['canales']['llamada']) && $datos['canales']['llamada'] ? 'si' : 'no',
                'whatsapp' => isset($datos['canales']['whatsapp']) && $datos['canales']['whatsapp'] ? 'si' : 'no',
                'correo_electronico' => isset($datos['canales']['email']) && $datos['canales']['email'] ? 'si' : 'no',
                'sms' => isset($datos['canales']['sms']) && $datos['canales']['sms'] ? 'si' : 'no',
                'correo_fisico' => isset($datos['canales']['correo']) && $datos['canales']['correo'] ? 'si' : 'no',
                'mensajeria_aplicacion' => isset($datos['canales']['mensajeria']) && $datos['canales']['mensajeria'] ? 'si' : 'no',
                'duracion_segundos' => $datos['duracion_segundos'] ?? 0
            ];
            
            error_log("AsesorController::guardarGestion - Datos preparados: " . json_encode($datosGestion));
            
            // Guardar gestión
            $resultado = Gestion::crear($datosGestion);
            
            return $resultado;
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al guardar gestión: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener resumen de tareas del asesor
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerResumenTareas($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener todas las tareas activas del asesor sin JOIN con titular para evitar duplicados
            $query = "SELECT 
                        aa.id as tarea_id,
                        aa.fecha_asignacion,
                        aa.estado,
                        aa.clientes_asignados,
                        aa.base_id,
                        bc.nombre as base_nombre,
                        u.nombre_completo as coordinador_nombre,
                        aa.coordinador_cedula
                      FROM asignaciones_asesores aa
                      LEFT JOIN bases_clientes bc ON aa.base_id = bc.id
                      LEFT JOIN usuarios u ON aa.coordinador_cedula = u.cedula
                      WHERE CAST(aa.asesor_cedula AS CHAR) = CAST(? AS CHAR) 
                      AND aa.estado != 'completada'
                      ORDER BY aa.fecha_asignacion DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula]);
            $tareas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Agrupar tareas por base_id y consolidar estadísticas
            $resumen_por_base = [];
            
            foreach ($tareas as $tarea) {
                $base_id = $tarea['base_id'] ?? 'sin_base';
                $base_nombre = $tarea['base_nombre'] ?? 'Sin nombre';
                
                // Si no existe esta base en el resumen, inicializarla
                if (!isset($resumen_por_base[$base_id])) {
                    $resumen_por_base[$base_id] = [
                        'base_id' => $base_id,
                        'base_nombre' => $base_nombre,
                        'coordinador_nombre' => $tarea['coordinador_nombre'] ?? 'Desconocido',
                        'todos_clientes_ids' => [], // Para evitar duplicados - usar array asociativo para mejor rendimiento
                        'tareas_ids' => [],
                        'fecha_primera_asignacion' => null,
                        'fecha_ultima_asignacion' => null
                    ];
                }
                
                // Parsear clientes asignados del JSON
                $clientes_asignados = json_decode($tarea['clientes_asignados'], true);
                $clientes_ids = $clientes_asignados['clientes'] ?? [];
                
                // Acumular IDs únicos de clientes (cédulas) usando array asociativo para evitar duplicados
                foreach ($clientes_ids as $cliente_id) {
                    // Usar la cédula como clave para garantizar unicidad
                    $resumen_por_base[$base_id]['todos_clientes_ids'][$cliente_id] = true;
                }
                
                $resumen_por_base[$base_id]['tareas_ids'][] = $tarea['tarea_id'];
                
                // Actualizar fechas
                $fecha_asignacion = $tarea['fecha_asignacion'];
                if ($resumen_por_base[$base_id]['fecha_primera_asignacion'] === null || 
                    $fecha_asignacion < $resumen_por_base[$base_id]['fecha_primera_asignacion']) {
                    $resumen_por_base[$base_id]['fecha_primera_asignacion'] = $fecha_asignacion;
                }
                if ($resumen_por_base[$base_id]['fecha_ultima_asignacion'] === null || 
                    $fecha_asignacion > $resumen_por_base[$base_id]['fecha_ultima_asignacion']) {
                    $resumen_por_base[$base_id]['fecha_ultima_asignacion'] = $fecha_asignacion;
                }
            }
            
            // Calcular estadísticas consolidadas por base (sin duplicados)
            $resumen_tareas = [];
            foreach ($resumen_por_base as $base_id => $resumen) {
                // Convertir array asociativo a array indexado para obtener las cédulas únicas
                $clientes_ids = array_keys($resumen['todos_clientes_ids']);
                
                // IMPORTANTE: Validar que las cédulas correspondan SOLO a titulares (id_titular), no a codeudores
                // Filtrar solo las cédulas que existen como id_titular en la tabla titular
                if (!empty($clientes_ids)) {
                    $placeholders = implode(',', array_fill(0, count($clientes_ids), '?'));
                    $query_validar = "SELECT DISTINCT id_titular 
                                     FROM titular 
                                     WHERE id_titular IN ($placeholders)";
                    $stmt_validar = $conn->prepare($query_validar);
                    $stmt_validar->execute($clientes_ids);
                    $cedulas_validas = $stmt_validar->fetchAll(PDO::FETCH_COLUMN);
                    
                    // Solo contar las cédulas que son realmente id_titular (no codeudores)
                    $clientes_ids = $cedulas_validas;
                }
                
                $total_asignados = count($clientes_ids);
                
                // Calcular clientes gestionados únicos para esta base
                // Los clientes_ids son cédulas (id_titular), necesitamos buscar por id_titular
                if (!empty($clientes_ids)) {
                    // Convertir cédulas a placeholders para la consulta
                    $placeholders = implode(',', array_fill(0, count($clientes_ids), '?'));
                    $query_gestionados = "SELECT COUNT(DISTINCT t.id) as total_gestionados
                                         FROM titular t
                                         INNER JOIN gestiones g ON t.id = g.titular_id
                                         WHERE g.asesor_cedula = ? 
                                         AND t.id_titular IN ($placeholders)";
                    $params_gestionados = array_merge([$asesor_cedula], $clientes_ids);
                    $stmt_gestionados = $conn->prepare($query_gestionados);
                    $stmt_gestionados->execute($params_gestionados);
                    $result_gestionados = $stmt_gestionados->fetch(PDO::FETCH_ASSOC);
                    $clientes_gestionados = $result_gestionados['total_gestionados'] ?? 0;
                    
                    $query_contactados = "SELECT COUNT(DISTINCT t.id) as total_contactados
                                         FROM titular t
                                         INNER JOIN gestiones g ON t.id = g.titular_id
                                         WHERE g.asesor_cedula = ? 
                                         AND t.id_titular IN ($placeholders)
                                         AND g.nivel1_tipo = '1'";
                    $params_contactados = array_merge([$asesor_cedula], $clientes_ids);
                    $stmt_contactados = $conn->prepare($query_contactados);
                    $stmt_contactados->execute($params_contactados);
                    $result_contactados = $stmt_contactados->fetch(PDO::FETCH_ASSOC);
                    $clientes_contactados = $result_contactados['total_contactados'] ?? 0;
                } else {
                    $clientes_gestionados = 0;
                    $clientes_contactados = 0;
                }
                
                $clientes_pendientes = max(0, $total_asignados - $clientes_gestionados);
                $porcentaje_progreso = $total_asignados > 0 
                    ? round(($clientes_gestionados / $total_asignados) * 100, 1) 
                    : 0;
                
                $resumen_tareas[] = [
                    'base_id' => $resumen['base_id'],
                    'base_nombre' => $resumen['base_nombre'],
                    'coordinador_nombre' => $resumen['coordinador_nombre'],
                    'tarea_id' => !empty($resumen['tareas_ids']) ? $resumen['tareas_ids'][0] : null,
                    'fecha_asignacion' => $resumen['fecha_ultima_asignacion'],
                    'total_clientes_asignados' => $total_asignados,
                    'clientes_gestionados' => $clientes_gestionados,
                    'clientes_contactados' => $clientes_contactados,
                    'clientes_pendientes' => $clientes_pendientes,
                    'porcentaje_progreso' => $porcentaje_progreso
                ];
            }
            
            // Ordenar por fecha de asignación más reciente
            usort($resumen_tareas, function($a, $b) {
                return strtotime($b['fecha_asignacion']) - strtotime($a['fecha_asignacion']);
            });
            
            return $resumen_tareas;
            
        } catch (Exception $e) {
            error_log("Error al obtener resumen de tareas: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener historial de gestiones de un cliente
     */
    public function obtenerHistorialGestiones($cliente_id, $asesor_cedula) {
        try {
            require_once 'models/Gestion.php';
            
            error_log("AsesorController::obtenerHistorialGestiones - Cliente ID: {$cliente_id}, Asesor: {$asesor_cedula}");
            
            // Verificar que el titular existe
            $sql_verificar = "SELECT id FROM titular WHERE id = ?";
            $conn = getDBConnection();
            $stmt_verificar = $conn->prepare($sql_verificar);
            $stmt_verificar->execute([$cliente_id]);
            $cliente = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$cliente) {
                error_log("AsesorController::obtenerHistorialGestiones - Titular no encontrado: {$cliente_id}");
                return [
                    'success' => false,
                    'message' => 'Titular no encontrado',
                    'gestiones' => []
                ];
            }
            
            // SIMPLIFICAR: Si el asesor tiene gestiones guardadas para este titular, tiene acceso
            // Esto es más simple y confiable que verificar todas las tablas de asignaciones
            $sql_tiene_gestiones = "SELECT COUNT(*) as total FROM gestiones 
                                   WHERE titular_id = ? AND asesor_cedula = ?";
            $stmt_gestiones = $conn->prepare($sql_tiene_gestiones);
            $stmt_gestiones->execute([$cliente_id, $asesor_cedula]);
            $tiene_gestiones_propias = $stmt_gestiones->fetch(PDO::FETCH_ASSOC)['total'] > 0;
            
            // También verificar acceso por asignaciones_base (acceso directo a la base)
            $sql_base = "SELECT 1 FROM asignaciones_base ab
                        INNER JOIN titular t ON t.base_id = ab.base_id
                        WHERE ab.asesor_cedula = ? AND t.id = ?";
            
            $stmt_base = $conn->prepare($sql_base);
            $stmt_base->execute([$asesor_cedula, $cliente_id]);
            $tiene_acceso_base = $stmt_base->fetch();
            
            // Verificar acceso por asignaciones (tabla nueva)
            $sql_asignacion = "SELECT 1 FROM asignaciones a
                             WHERE a.asesor_cedula = ? AND a.estado = 'activa'
                             LIMIT 1";
            $stmt_asignacion = $conn->prepare($sql_asignacion);
            $stmt_asignacion->execute([$asesor_cedula]);
            $tiene_asignacion = $stmt_asignacion->fetch();
            
            // También verificar acceso por tareas (asignaciones_asesores) - para compatibilidad
            // IMPORTANTE: Las tareas almacenan id_titular (cedulas), no los IDs numéricos
            $sql_titular_cedula_hist = "SELECT id_titular FROM titular WHERE id = ?";
            $stmt_titular_cedula_hist = $conn->prepare($sql_titular_cedula_hist);
            $stmt_titular_cedula_hist->execute([$cliente_id]);
            $titular_data_hist = $stmt_titular_cedula_hist->fetch(PDO::FETCH_ASSOC);
            
            $tiene_acceso_tarea = false;
            if ($titular_data_hist && isset($titular_data_hist['id_titular'])) {
                $id_titular_cedula_hist = $titular_data_hist['id_titular'];
                
                $sql_tareas = "SELECT clientes_asignados FROM asignaciones_asesores aa 
                              WHERE aa.asesor_cedula = ? AND aa.estado != 'completada'";
                
                $stmt_tareas = $conn->prepare($sql_tareas);
                $stmt_tareas->execute([$asesor_cedula]);
                $tareas = $stmt_tareas->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($tareas as $tarea) {
                    $clientes_json = $tarea['clientes_asignados'];
                    $clientes_data = json_decode($clientes_json, true);
                    
                    if (isset($clientes_data['clientes']) && is_array($clientes_data['clientes'])) {
                        // Las tareas contienen cédulas (id_titular), no IDs numéricos
                        if (in_array($id_titular_cedula_hist, $clientes_data['clientes'])) {
                            $tiene_acceso_tarea = true;
                            break;
                        }
                    }
                }
            }
            
            error_log("AsesorController::obtenerHistorialGestiones - Tiene gestiones propias: " . ($tiene_gestiones_propias ? 'SÍ' : 'NO'));
            error_log("AsesorController::obtenerHistorialGestiones - Acceso por base: " . ($tiene_acceso_base ? 'SÍ' : 'NO'));
            error_log("AsesorController::obtenerHistorialGestiones - Tiene asignación activa: " . ($tiene_asignacion ? 'SÍ' : 'NO'));
            error_log("AsesorController::obtenerHistorialGestiones - Acceso por tarea: " . ($tiene_acceso_tarea ? 'SÍ' : 'NO'));
            
            // Si tiene gestiones propias, acceso por base, asignación activa o tarea, tiene acceso
            if (!$tiene_gestiones_propias && !$tiene_acceso_base && !$tiene_asignacion && !$tiene_acceso_tarea) {
                error_log("AsesorController::obtenerHistorialGestiones - SIN ACCESO al cliente {$cliente_id}");
                return [
                    'success' => false,
                    'message' => 'No tiene acceso a este cliente',
                    'gestiones' => []
                ];
            }
            
            // Obtener TODAS las gestiones del cliente (no solo del asesor actual)
            // Esto permite que cualquier asesor que tenga acceso vea el historial completo
            $gestiones = Gestion::obtenerHistorial($cliente_id);
            
            error_log("AsesorController::obtenerHistorialGestiones - Gestiones encontradas: " . count($gestiones));
            
            return [
                'success' => true,
                'gestiones' => $gestiones
            ];
            
        } catch (Exception $e) {
            error_log("AsesorController::obtenerHistorialGestiones - Error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
            return [
                'success' => false,
                'message' => 'Error al obtener historial: ' . $e->getMessage(),
                'gestiones' => []
            ];
        }
    }
    
    /**
     * Obtener bases de clientes a las que tiene acceso el asesor
     */
    public function obtenerBasesAcceso($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener solo las bases de clientes con acceso activo
            $sql = "SELECT 
                        bc.id as base_id,
                        bc.nombre as nombre_base,
                        bc.fecha_creacion,
                        COUNT(DISTINCT t.id) as total_clientes,
                        ab.estado as estado_acceso
                    FROM bases_clientes bc
                    LEFT JOIN titular t ON t.base_id = bc.id
                    INNER JOIN asignaciones_base ab ON bc.id = ab.base_id
                    WHERE ab.asesor_cedula = ? 
                        AND ab.estado = 'activa'
                    GROUP BY bc.id, bc.nombre, bc.fecha_creacion, ab.estado
                    ORDER BY bc.nombre";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute([$asesor_cedula]);
            $bases = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Log para debugging
            error_log("AsesorController::obtenerBasesAcceso - Asesor: {$asesor_cedula}, Bases encontradas: " . count($bases));
            
            return [
                'success' => true,
                'bases' => $bases
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener bases: ' . $e->getMessage(),
                'bases' => []
            ];
        }
    }

    /**
     * Obtener el siguiente titular pendiente de gestionar
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerSiguienteCliente($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener el siguiente titular no gestionado de las tareas del asesor
            $query = "SELECT 
                        t.id as ID_CLIENTE,
                        t.id_titular as IDENTIFICACION,
                        t.nombre_titular as `NOMBRE CONTRATANTE`,
                        t.telefono1_titular as `TEL 1`,
                        t.telefono_codeudor1 as `TEL 2`,
                        NULL as `TEL 3`,
                        NULL as `TEL 4`,
                        NULL as `EMAIL CONTRATANTE`,
                        NULL as CIUDAD,
                        aa.id as tarea_id,
                        bc.nombre as base_nombre
                      FROM asignaciones_asesores aa
                      INNER JOIN bases_clientes bc ON aa.base_id = bc.id
                      INNER JOIN titular t ON FIND_IN_SET(t.id, REPLACE(REPLACE(REPLACE(aa.clientes_asignados, '{\"clientes\":[', ''), ']}', ''), '\"', ''))
                      LEFT JOIN gestiones g ON t.id = g.titular_id AND g.asesor_cedula = ?
                      WHERE aa.asesor_cedula = ? 
                        AND aa.estado != 'completada'
                        AND g.titular_id IS NULL
                      ORDER BY aa.fecha_asignacion ASC, t.id ASC
                      LIMIT 1";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula, $asesor_cedula]);
            $titular = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($titular) {
                return [
                    'success' => true,
                    'cliente' => $titular,
                    'message' => 'Titular encontrado'
                ];
            } else {
                return [
                    'success' => false,
                    'cliente' => null,
                    'message' => 'No hay titulares pendientes por gestionar'
                ];
            }
            
        } catch (Exception $e) {
            error_log("Error al obtener siguiente titular: " . $e->getMessage());
            return [
                'success' => false,
                'cliente' => null,
                'message' => 'Error al obtener siguiente titular'
            ];
        }
        try {
            $conn = getDBConnection();
            
            // Obtener el siguiente titular no gestionado de las tareas del asesor
            $query = "SELECT 
                        t.id as ID_CLIENTE,
                        t.id_titular as IDENTIFICACION,
                        t.nombre_titular as `NOMBRE CONTRATANTE`,
                        t.telefono1 as `TEL 1`,
                        t.telefono2 as `TEL 2`,
                        t.telefono3 as `TEL 3`,
                        t.telefono4 as `TEL 4`,
                        t.email as `EMAIL CONTRATANTE`,
                        t.ciudad as CIUDAD,
                        aa.id as tarea_id,
                        bc.nombre as base_nombre
                      FROM asignaciones_asesores aa
                      INNER JOIN bases_clientes bc ON aa.base_id = bc.id
                      INNER JOIN titular t ON FIND_IN_SET(t.id, REPLACE(REPLACE(REPLACE(aa.clientes_asignados, '{\"clientes\":[', ''), ']}', ''), '\"', ''))
                      LEFT JOIN gestiones g ON t.id = g.titular_id AND g.asesor_cedula = ?
                      WHERE aa.asesor_cedula = ? 
                        AND aa.estado != 'completada'
                        AND g.titular_id IS NULL
                      ORDER BY aa.fecha_asignacion ASC, t.id ASC
                      LIMIT 1";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$asesor_cedula, $asesor_cedula]);
            $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($cliente) {
                return [
                    'success' => true,
                    'cliente' => $cliente,
                    'message' => 'Cliente encontrado'
                ];
            } else {
                return [
                    'success' => false,
                    'cliente' => null,
                    'message' => 'No hay clientes pendientes por gestionar'
                ];
            }
            
        } catch (Exception $e) {
            error_log("Error al obtener siguiente cliente: " . $e->getMessage());
            return [
                'success' => false,
                'cliente' => null,
                'message' => 'Error al obtener siguiente cliente'
            ];
        }
    }
}
?>