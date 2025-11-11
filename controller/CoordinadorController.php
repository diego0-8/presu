<?php
require_once 'config.php';
require_once 'models/Usuario.php';
require_once 'models/Asignacion.php';
require_once 'models/AsignacionAsesor.php';

/**
 * Controlador de Coordinador
 * Maneja todas las operaciones específicas del rol coordinador
 */
class CoordinadorController {
    private $usuario_model;
    private $asignacion_model;
    private $asignacion_asesor_model;

    public function __construct() {
        $this->usuario_model = new Usuario();
        $this->asignacion_model = new Asignacion();
        $this->asignacion_asesor_model = new AsignacionAsesor();
    }

    /**
     * Obtener estadísticas del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerEstadisticas($coordinador_cedula) {
        try {
            // Obtener asesores asignados
            $asesores = $this->asignacion_model->obtenerAsesoresPorCoordinador($coordinador_cedula);
            
            // Obtener estadísticas de titulares y facturas
            require_once 'models/Titular.php';
            require_once 'models/Factura.php';
            $titular_model = new Titular();
            $factura_model = new Factura();
            $clientes_stats = $titular_model->obtenerEstadisticas();
            $contratos_stats = $factura_model->obtenerEstadisticas();
            
            // Obtener número de bases de clientes (por fecha de creación)
            $bases_clientes = $this->obtenerNumeroBases();
            
            // Obtener estadísticas de tareas
            $tareas_stats = $this->obtenerEstadisticasTareas($coordinador_cedula);
            
            // Calcular eficiencia
            $total_clientes = $clientes_stats['total_clientes'] ?? 0;
            $clientes_gestionados = $clientes_stats['clientes_gestionados'] ?? 0;
            $eficiencia = $total_clientes > 0 ? round(($clientes_gestionados / $total_clientes) * 100, 1) : 0;
            
            return [
                'asesores_asignados' => count($asesores),
                'asesores_activos' => count(array_filter($asesores, function($a) { return $a['estado'] === 'activo'; })),
                'bases_clientes' => $bases_clientes,
                'tareas_realizadas' => $tareas_stats['tareas_completadas'] ?? 0,
                'total_clientes' => $total_clientes,
                'clientes_gestionados' => $clientes_gestionados,
                'clientes_pendientes' => $clientes_stats['clientes_pendientes'] ?? 0,
                'tareas_pendientes' => $tareas_stats['tareas_pendientes'] ?? 0,
                'clientes_nuevos' => $clientes_stats['clientes_nuevos'] ?? 0,
                'tareas_en_progreso' => $tareas_stats['tareas_pendientes'] ?? 0,
                'total_contratos' => $contratos_stats['total_contratos'] ?? 0,
                'total_cartera' => $contratos_stats['total_cartera'] ?? 0,
                'eficiencia' => $eficiencia
            ];
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas del coordinador: " . $e->getMessage());
            return [
                'asesores_asignados' => 0,
                'asesores_activos' => 0,
                'bases_clientes' => 0,
                'tareas_realizadas' => 0,
                'total_clientes' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'tareas_pendientes' => 0,
                'clientes_nuevos' => 0,
                'tareas_en_progreso' => 0,
                'total_contratos' => 0,
                'total_cartera' => '0,00'
            ];
        }
    }

    /**
     * Obtener número de bases de clientes (por fecha de creación)
     * @return int
     */
    private function obtenerNumeroBases() {
        try {
            $conn = getDBConnection();
            $query = "SELECT COUNT(*) as total_bases FROM bases_clientes";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result['total_bases'] ?? 0;
        } catch (Exception $e) {
            error_log("Error al obtener número de bases: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Obtener estadísticas de bases de clientes
     * @return array
     */
    public function obtenerEstadisticasBases() {
        try {
            $conn = getDBConnection();
            
            // Contar total de bases
            $query = "SELECT COUNT(*) as total_bases FROM bases_clientes";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            $total_bases = $stmt->fetch(PDO::FETCH_ASSOC)['total_bases'] ?? 0;
            
            // Contar total de titulares
            $query_titulares = "SELECT COUNT(*) as total_clientes FROM titular";
            $stmt_titulares = $conn->prepare($query_titulares);
            $stmt_titulares->execute();
            $total_clientes = $stmt_titulares->fetch(PDO::FETCH_ASSOC)['total_clientes'] ?? 0;
            
            // Contar bases activas (bases con titulares)
            $query_bases_activas = "SELECT COUNT(DISTINCT t.base_id) as bases_activas FROM titular t";
            $stmt_bases_activas = $conn->prepare($query_bases_activas);
            $stmt_bases_activas->execute();
            $bases_activas = $stmt_bases_activas->fetch(PDO::FETCH_ASSOC)['bases_activas'] ?? 0;
            
            return [
                'success' => true,
                'total_bases' => $total_bases,
                'total_clientes' => $total_clientes,
                'bases_activas' => $bases_activas
            ];
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de bases: " . $e->getMessage());
            return [
                'success' => false,
                'total_bases' => 0,
                'total_clientes' => 0,
                'bases_activas' => 0
            ];
        }
    }

    /**
     * Obtener clientes no asignados por tareas específicas
     * @param string $base_id
     * @return array
     */
    public function obtenerClientesNoAsignados($base_id) {
        try {
            $conn = getDBConnection();
            
            // Obtener todos los titulares de la base
            $query_total = "SELECT COUNT(*) as total FROM titular WHERE base_id = ?";
            $stmt_total = $conn->prepare($query_total);
            $stmt_total->execute([$base_id]);
            $total_titulares = $stmt_total->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
            
            // Obtener titulares ya asignados por tareas específicas
            $query_asignados = "SELECT COUNT(DISTINCT t.id) as asignados
                               FROM titular t
                               INNER JOIN asignaciones_asesores aa ON FIND_IN_SET(t.id, REPLACE(REPLACE(REPLACE(aa.clientes_asignados, '{\"clientes\":[', ''), ']}', ''), '\"', ''))
                               WHERE t.base_id = ? AND aa.estado != 'completada'";
            
            $stmt_asignados = $conn->prepare($query_asignados);
            $stmt_asignados->execute([$base_id]);
            $titulares_asignados = $stmt_asignados->fetch(PDO::FETCH_ASSOC)['asignados'] ?? 0;
            
            // Calcular titulares no asignados
            $titulares_no_asignados = $total_titulares - $titulares_asignados;
            
            return [
                'success' => true,
                'total_clientes' => $total_titulares,
                'clientes_asignados' => $titulares_asignados,
                'clientes_no_asignados' => $titulares_no_asignados
            ];
            
        } catch (Exception $e) {
            error_log("Error al obtener titulares no asignados: " . $e->getMessage());
            return [
                'success' => false,
                'total_clientes' => 0,
                'clientes_asignados' => 0,
                'clientes_no_asignados' => 0
            ];
        }
    }

    /**
     * Obtener asesores asignados al coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerAsesores($coordinador_cedula) {
        return $this->asignacion_model->obtenerAsesoresPorCoordinador($coordinador_cedula);
    }

    /**
     * Obtener clientes del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerClientes($coordinador_cedula) {
        try {
            return $this->cliente_model->obtenerTodos();
        } catch (Exception $e) {
            error_log("Error al obtener clientes: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener tareas del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerTareas($coordinador_cedula) {
        try {
            return $this->asignacion_asesor_model->obtenerPorCoordinador($coordinador_cedula);
        } catch (Exception $e) {
            error_log("Error al obtener tareas del coordinador: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener bases de clientes del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerBasesClientes($coordinador_cedula) {
        // Tabla de bases de clientes no existe aún
        return [];
    }

    /**
     * Asignar cliente a un asesor
     * @param array $datos_asignacion
     * @return array
     */
    public function asignarCliente($datos_asignacion) {
        // Validar datos requeridos
        $campos_requeridos = ['cliente_id', 'asesor_cedula', 'coordinador_cedula'];
        foreach ($campos_requeridos as $campo) {
            if (empty($datos_asignacion[$campo])) {
                return ['success' => false, 'message' => "El campo {$campo} es requerido"];
            }
        }

        // Verificar que el asesor esté asignado al coordinador
        $asesores = $this->asignacion_model->obtenerAsesoresPorCoordinador($datos_asignacion['coordinador_cedula']);
        $asesor_valido = false;
        foreach ($asesores as $asesor) {
            if ($asesor['cedula'] === $datos_asignacion['asesor_cedula']) {
                $asesor_valido = true;
                break;
            }
        }

        if (!$asesor_valido) {
            return ['success' => false, 'message' => 'El asesor no está asignado a este coordinador'];
        }

        // Asignar cliente (implementar según la lógica de negocio)
        // Por ahora retornamos éxito
        return ['success' => true, 'message' => 'Cliente asignado exitosamente'];
    }


    /**
     * Generar reporte del coordinador
     * @param string $coordinador_cedula
     * @param string $tipo_reporte
     * @return array
     */
    public function generarReporte($coordinador_cedula, $tipo_reporte = 'general') {
        $estadisticas = $this->obtenerEstadisticas($coordinador_cedula);
        $asesores = $this->obtenerAsesores($coordinador_cedula);
        
        return [
            'success' => true,
            'data' => [
                'estadisticas' => $estadisticas,
                'asesores' => $asesores,
                'fecha_generacion' => date('Y-m-d H:i:s'),
                'tipo_reporte' => $tipo_reporte
            ]
        ];
    }

    /**
     * Guardar asignaciones de asesores a una base de datos
     * @param string $baseId ID de la base de datos
     * @param array $asesorIds Array de IDs de asesores
     * @return array
     */
    public function guardarAsignacionesBase($baseId, $asesorIds) {
        try {
            $conn = getDBConnection();
            
            // Iniciar transacción
            $conn->beginTransaction();
            
            // NO eliminar asignaciones existentes, solo agregar las nuevas
            // Verificar cuáles ya tienen acceso
            $query_existentes = "SELECT asesor_cedula FROM asignaciones_base WHERE base_id = ? AND estado = 'activa'";
            $stmt_existentes = $conn->prepare($query_existentes);
            $stmt_existentes->execute([$baseId]);
            $existentes = $stmt_existentes->fetchAll(PDO::FETCH_COLUMN);
            
            // Insertar solo los asesores que NO tienen acceso
            $insertQuery = "INSERT INTO asignaciones_base (base_id, asesor_cedula, fecha_asignacion, estado) 
                           VALUES (?, ?, NOW(), 'activa')";
            $insertStmt = $conn->prepare($insertQuery);
            
            $asignacionesGuardadas = 0;
            $asesoresNombres = [];
            
            foreach ($asesorIds as $asesorId) {
                // Solo insertar si no tiene acceso
                if (!in_array($asesorId, $existentes)) {
                    if ($insertStmt->execute([$baseId, $asesorId])) {
                        $asignacionesGuardadas++;
                        
                        // Obtener nombre del asesor para el historial
                        $query_asesor = "SELECT nombre_completo FROM usuarios WHERE cedula = ?";
                        $stmt_asesor = $conn->prepare($query_asesor);
                        $stmt_asesor->execute([$asesorId]);
                        $asesor = $stmt_asesor->fetch(PDO::FETCH_ASSOC);
                        if ($asesor) {
                            $asesoresNombres[] = $asesor['nombre_completo'];
                        }
                    }
                }
            }
            
            // Obtener nombre de la base para el historial
            $query_base = "SELECT nombre FROM bases_clientes WHERE id = ?";
            $stmt_base = $conn->prepare($query_base);
            $stmt_base->execute([$baseId]);
            $base = $stmt_base->fetch(PDO::FETCH_ASSOC);
            $baseNombre = $base ? $base['nombre'] : "Base ID: {$baseId}";
            
            // Confirmar transacción
            $conn->commit();
            
            // Registrar en historial
            $this->registrarHistorialActividad('acceso_base', 
                "Acceso otorgado a {$asignacionesGuardadas} asesores para la base '{$baseNombre}'", 
                $baseNombre, 
                $baseId, 
                'exitoso',
                json_encode([
                    'asesores_asignados' => $asesoresNombres,
                    'total_asesores' => $asignacionesGuardadas
                ])
            );
            
            return [
                'success' => true,
                'message' => "Se otorgó acceso completo a {$asignacionesGuardadas} asesores para la base de clientes exitosamente.",
                'asignaciones_guardadas' => $asignacionesGuardadas
            ];
            
        } catch (Exception $e) {
            // Revertir transacción en caso de error
            if ($conn->inTransaction()) {
                $conn->rollback();
            }
            
            error_log("Error al guardar asignaciones de base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al otorgar acceso a la base de clientes: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener asesores que tienen acceso a una base específica
     * Solo asesores asignados activamente al coordinador
     */
    public function obtenerAsesoresConAccesoBase($base_id) {
        try {
            $conn = getDBConnection();
            
            // Obtener cédula del coordinador actual desde sesión
            $coordinador_cedula = $_SESSION['usuario_id'] ?? '';
            
            if (empty($coordinador_cedula)) {
                return [
                    'success' => false,
                    'message' => 'No se pudo identificar al coordinador',
                    'asesores' => []
                ];
            }
            
            // Obtener solo asesores asignados ACTIVAMENTE al coordinador que tienen acceso a la base
            $query = "SELECT DISTINCT u.cedula, u.nombre_completo, u.usuario, u.estado,
                             ab.fecha_asignacion as fecha_acceso_base, ab.estado as asignacion_estado
                      FROM usuarios u
                      INNER JOIN asignaciones a ON u.cedula = a.asesor_cedula
                      INNER JOIN asignaciones_base ab ON u.cedula = ab.asesor_cedula
                      WHERE a.coordinador_cedula = ?
                        AND a.estado = 'activa'
                        AND ab.base_id = ?
                        AND ab.estado = 'activa'
                        AND u.rol = 'asesor'
                      ORDER BY u.nombre_completo";
            
            error_log("CoordinadorController: Obteniendo asesores con acceso a base ID: $base_id para coordinador: $coordinador_cedula");
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$coordinador_cedula, $base_id]);
            $asesores = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            error_log("CoordinadorController: Asesores encontrados: " . count($asesores));
            
            return [
                'success' => true,
                'asesores' => $asesores
            ];
        } catch (Exception $e) {
            error_log("Error al obtener asesores con acceso a base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener asesores: ' . $e->getMessage(),
                'asesores' => []
            ];
        }
    }
    
    /**
     * Obtener asesores SIN acceso a una base específica
     * Solo asesores asignados activamente al coordinador
     * @param string $base_id
     * @return array
     */
    public function obtenerAsesoresSinAccesoBase($base_id) {
        try {
            $conn = getDBConnection();
            
            // Obtener cédula del coordinador actual desde sesión
            $coordinador_cedula = $_SESSION['usuario_id'] ?? '';
            
            if (empty($coordinador_cedula)) {
                return [
                    'success' => false,
                    'message' => 'No se pudo identificar al coordinador',
                    'asesores' => []
                ];
            }
            
            // Obtener todos los asesores asignados ACTIVAMENTE al coordinador que NO tienen acceso a la base
            // Usar la tabla asignaciones (no asignaciones_asesores) con estado 'activa'
            $query = "SELECT DISTINCT u.cedula, u.nombre_completo, u.usuario, u.estado
                      FROM usuarios u
                      INNER JOIN asignaciones a ON u.cedula = a.asesor_cedula
                      LEFT JOIN asignaciones_base ab ON u.cedula = ab.asesor_cedula AND ab.base_id = ? AND ab.estado = 'activa'
                      WHERE a.coordinador_cedula = ?
                        AND a.estado = 'activa'
                        AND u.rol = 'asesor'
                        AND u.estado = 'activo'
                        AND ab.id IS NULL
                      ORDER BY u.nombre_completo";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$base_id, $coordinador_cedula]);
            $asesores = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            error_log("CoordinadorController: Asesores sin acceso encontrados para coordinador $coordinador_cedula: " . count($asesores));
            
            return [
                'success' => true,
                'asesores' => $asesores
            ];
        } catch (Exception $e) {
            error_log("Error al obtener asesores sin acceso a base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener asesores: ' . $e->getMessage(),
                'asesores' => []
            ];
        }
    }

    /**
     * Crear una nueva tarea para un asesor
     * @param array $datos_tarea
     * @return array
     */
    public function crearTarea($datos_tarea) {
        try {
            // Validar que el asesor esté asignado al coordinador
            $asesores = $this->asignacion_model->obtenerAsesoresPorCoordinador($datos_tarea['coordinador_cedula']);
            $asesor_valido = false;
            $asesor_nombre = '';
            
            foreach ($asesores as $asesor) {
                if ($asesor['cedula'] === $datos_tarea['asesor_cedula']) {
                    $asesor_valido = true;
                    $asesor_nombre = $asesor['nombre_completo'];
                    break;
                }
            }

            if (!$asesor_valido) {
                return [
                    'success' => false,
                    'message' => 'El asesor no está asignado a este coordinador'
                ];
            }

            $resultado = $this->asignacion_asesor_model->crear($datos_tarea);
            
            // Si la tarea se creó exitosamente, registrar en historial
            if ($resultado['success']) {
                $clientes_asignados = json_decode($datos_tarea['clientes_asignados'], true);
                $total_clientes = isset($clientes_asignados['clientes']) ? count($clientes_asignados['clientes']) : 0;
                
                $this->registrarHistorialActividad('asignacion_tarea', 
                    "Tarea asignada a {$asesor_nombre} con {$total_clientes} clientes", 
                    'Tarea de Asignación', 
                    null, 
                    'exitoso',
                    json_encode([
                        'asesor_cedula' => $datos_tarea['asesor_cedula'],
                        'asesor_nombre' => $asesor_nombre,
                        'total_clientes' => $total_clientes,
                        'estado' => $datos_tarea['estado']
                    ])
                );
            }
            
            return $resultado;

        } catch (Exception $e) {
            error_log("Error al crear tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al crear tarea: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Actualizar una tarea existente
     * @param int $tarea_id
     * @param array $datos_actualizacion
     * @return array
     */
    public function actualizarTarea($tarea_id, $datos_actualizacion) {
        try {
            return $this->asignacion_asesor_model->actualizar($tarea_id, $datos_actualizacion);
        } catch (Exception $e) {
            error_log("Error al actualizar tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al actualizar tarea: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Eliminar una tarea
     * @param int $tarea_id
     * @return array
     */
    public function eliminarTarea($tarea_id) {
        try {
            return $this->asignacion_asesor_model->eliminar($tarea_id);
        } catch (Exception $e) {
            error_log("Error al eliminar tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al eliminar tarea: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Cambiar estado de una tarea
     * @param int $tarea_id
     * @param string $nuevo_estado
     * @param string $resultado Opcional
     * @return array
     */
    public function cambiarEstadoTarea($tarea_id, $nuevo_estado, $resultado = null) {
        try {
            return $this->asignacion_asesor_model->cambiarEstado($tarea_id, $nuevo_estado, $resultado);
        } catch (Exception $e) {
            error_log("Error al cambiar estado de tarea: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al cambiar estado: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener estadísticas de tareas del coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerEstadisticasTareas($coordinador_cedula) {
        try {
            return $this->asignacion_asesor_model->obtenerEstadisticas($coordinador_cedula);
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de tareas: " . $e->getMessage());
            return [
                'total_tareas' => 0,
                'tareas_pendientes' => 0,
                'tareas_en_progreso' => 0,
                'tareas_completadas' => 0,
                'tareas_canceladas' => 0,
                'tareas_pausadas' => 0,
                'tareas_vencidas' => 0,
                'tareas_por_vencer' => 0,
                'tiempo_promedio_minutos' => 0,
                'valor_total_logrado' => 0,
                'valor_total_objetivo' => 0
            ];
        }
    }

    /**
     * Obtener una tarea específica por ID
     * @param int $tarea_id
     * @return array|null
     */
    public function obtenerTareaPorId($tarea_id) {
        try {
            return $this->asignacion_asesor_model->obtenerPorId($tarea_id);
        } catch (Exception $e) {
            error_log("Error al obtener tarea por ID: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Liberar acceso de un asesor a una base de clientes
     * @param string $asesor_cedula
     * @param string $base_id
     * @return array
     */
    public function liberarAccesoBase($asesor_cedula, $base_id) {
        try {
            $conn = getDBConnection();
            
            // Verificar que el asesor tenga acceso a la base
            $query_verificar = "SELECT id FROM asignaciones_base 
                              WHERE asesor_cedula = ? AND base_id = ? AND estado = 'activa'";
            $stmt_verificar = $conn->prepare($query_verificar);
            $stmt_verificar->execute([$asesor_cedula, $base_id]);
            $asignacion = $stmt_verificar->fetch(PDO::FETCH_ASSOC);
            
            if (!$asignacion) {
                return [
                    'success' => false,
                    'message' => 'El asesor no tiene acceso activo a esta base'
                ];
            }
            
            // Cambiar estado de la asignación a 'inactiva'
            $query_liberar = "UPDATE asignaciones_base 
                             SET estado = 'inactiva', 
                                 fecha_actualizacion = NOW() 
                             WHERE asesor_cedula = ? AND base_id = ? AND estado = 'activa'";
            $stmt_liberar = $conn->prepare($query_liberar);
            $resultado = $stmt_liberar->execute([$asesor_cedula, $base_id]);
            
            if ($resultado && $stmt_liberar->rowCount() > 0) {
                // Obtener nombre del asesor para el mensaje
                $query_asesor = "SELECT nombre_completo FROM usuarios WHERE cedula = ?";
                $stmt_asesor = $conn->prepare($query_asesor);
                $stmt_asesor->execute([$asesor_cedula]);
                $asesor = $stmt_asesor->fetch(PDO::FETCH_ASSOC);
                $nombre_asesor = $asesor['nombre_completo'] ?? 'Asesor';
                
                // Obtener nombre de la base para el historial
                $query_base = "SELECT nombre FROM bases_clientes WHERE id = ?";
                $stmt_base = $conn->prepare($query_base);
                $stmt_base->execute([$base_id]);
                $base = $stmt_base->fetch(PDO::FETCH_ASSOC);
                $baseNombre = $base ? $base['nombre'] : "Base ID: {$base_id}";
                
                // Registrar en historial
                $this->registrarHistorialActividad('liberar_acceso_base', 
                    "Acceso liberado para {$nombre_asesor} de la base '{$baseNombre}'", 
                    $baseNombre, 
                    $base_id, 
                    'exitoso',
                    json_encode([
                        'asesor_cedula' => $asesor_cedula,
                        'asesor_nombre' => $nombre_asesor
                    ])
                );
                
                return [
                    'success' => true,
                    'message' => "Acceso de {$nombre_asesor} liberado exitosamente de la base de clientes"
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'No se pudo liberar el acceso del asesor'
                ];
            }
            
        } catch (Exception $e) {
            error_log("Error al liberar acceso de asesor a base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error de base de datos: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener todas las tareas asignadas por el coordinador
     * @param string $coordinador_cedula
     * @return array
     */
    public function obtenerTareasCoordinador($coordinador_cedula) {
        try {
            return $this->asignacion_asesor_model->obtenerPorCoordinador($coordinador_cedula);
        } catch (Exception $e) {
            error_log("Error al obtener tareas del coordinador: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error de base de datos: ' . $e->getMessage(),
                'asignaciones' => []
            ];
        }
    }
    
    /**
     * Completar una asignación de tarea
     */
    public function completarAsignacion($asignacion_id) {
        try {
            // Obtener información de la asignación antes de completarla
            $asignacion_info = $this->asignacion_asesor_model->obtenerPorId($asignacion_id);
            
            $resultado = $this->asignacion_asesor_model->completar($asignacion_id);
            
            // Si se completó exitosamente, registrar en historial
            if ($resultado['success'] && $asignacion_info['success']) {
                $asignacion = $asignacion_info['asignacion'];
                
                // Obtener nombre del asesor
                $query_asesor = "SELECT nombre_completo FROM usuarios WHERE cedula = ?";
                $stmt_asesor = getDBConnection()->prepare($query_asesor);
                $stmt_asesor->execute([$asignacion['asesor_cedula']]);
                $asesor = $stmt_asesor->fetch(PDO::FETCH_ASSOC);
                $asesor_nombre = $asesor ? $asesor['nombre_completo'] : 'Asesor';
                
                $this->registrarHistorialActividad('completar_tarea', 
                    "Tarea completada por {$asesor_nombre}", 
                    'Tarea Completada', 
                    null, 
                    'exitoso',
                    json_encode([
                        'asignacion_id' => $asignacion_id,
                        'asesor_cedula' => $asignacion['asesor_cedula'],
                        'asesor_nombre' => $asesor_nombre,
                        'fecha_completada' => date('Y-m-d H:i:s')
                    ])
                );
            }
            
            return $resultado;
        } catch (Exception $e) {
            error_log("Error al completar asignación: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error de base de datos: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Registrar actividad en el historial
     * @param string $tipo_actividad
     * @param string $descripcion
     * @param string $archivo_tarea
     * @param int $base_id
     * @param string $estado
     * @param string $detalles
     */
    private function registrarHistorialActividad($tipo_actividad, $descripcion, $archivo_tarea = '', $base_id = null, $estado = 'exitoso', $detalles = '') {
        try {
            require_once 'models/Historial.php';
            $historial_model = new Historial();
            
            $historial_data = [
                'tipo_actividad' => $tipo_actividad,
                'descripcion' => $descripcion,
                'archivo_tarea' => $archivo_tarea,
                'usuario_id' => $_SESSION['usuario_id'] ?? 'sistema',
                'base_id' => $base_id,
                'estado' => $estado,
                'detalles' => $detalles
            ];
            
            $historial_model->registrar($historial_data);
        } catch (Exception $e) {
            error_log("Error al registrar historial: " . $e->getMessage());
        }
    }

    /**
     * Obtener detalles completos de un asesor asignado al coordinador
     * @param string $asesor_cedula
     * @return array
     */
    public function obtenerDetallesAsesor($asesor_cedula) {
        try {
            $conn = getDBConnection();
            
            // Obtener datos del asesor
            $stmt = $conn->prepare("SELECT * FROM usuarios WHERE cedula = ?");
            $stmt->execute([$asesor_cedula]);
            $asesor = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$asesor) {
                return ['success' => false, 'message' => 'Asesor no encontrado'];
            }
            
            // Obtener titulares asignados
            $stmt = $conn->prepare("SELECT COUNT(DISTINCT t.id) as total 
                                   FROM asignaciones_base ab
                                   INNER JOIN titular t ON t.base_id = ab.base_id
                                   WHERE ab.asesor_cedula = ? AND ab.estado = 'activa'");
            $stmt->execute([$asesor_cedula]);
            $clientes_asignados = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
            
            // Obtener clientes gestionados
            $stmt = $conn->prepare("SELECT COUNT(DISTINCT titular_id) as total FROM gestiones WHERE asesor_cedula = ? AND titular_id IS NOT NULL");
            $stmt->execute([$asesor_cedula]);
            $clientes_gestionados = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
            
            // Obtener gestiones recientes (últimas 20) con información del titular
            $stmt = $conn->prepare("SELECT g.*, t.nombre_titular as cliente_nombre, t.id_titular as cliente_identificacion
                                   FROM gestiones g
                                   LEFT JOIN titular t ON t.id = g.titular_id
                                   WHERE CAST(g.asesor_cedula AS CHAR) = CAST(? AS CHAR)
                                   ORDER BY g.fecha_creacion DESC 
                                   LIMIT 20");
            $stmt->execute([$asesor_cedula]);
            $gestiones = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Preparar gestión con información del titular
            foreach ($gestiones as &$gestion) {
                $gestion['cliente_info'] = [
                    'nombre' => $gestion['cliente_nombre'] ?? null,
                    'identificacion' => $gestion['cliente_identificacion'] ?? null
                ];
                unset($gestion['cliente_nombre']);
                unset($gestion['cliente_identificacion']);
            }
            
            return [
                'success' => true,
                'asesor' => [
                    'cedula' => $asesor['cedula'],
                    'nombre_completo' => $asesor['nombre_completo'],
                    'usuario' => $asesor['usuario'],
                    'estado' => $asesor['estado'],
                    'clientes_asignados' => $clientes_asignados,
                    'clientes_gestionados' => $clientes_gestionados,
                    'ultima_actividad' => isset($asesor['fecha_actualizacion']) ? date('d/m/Y H:i', strtotime($asesor['fecha_actualizacion'])) : 'N/A'
                ],
                'gestiones' => $gestiones
            ];
        } catch (Exception $e) {
            error_log("Error al obtener detalles del asesor: " . $e->getMessage());
            return ['success' => false, 'message' => 'Error al obtener detalles: ' . $e->getMessage()];
        }
    }
    
    /**
     * Generar reporte CSV de gestiones
     * @param string $fecha_inicio
     * @param string $fecha_fin
     * @return void
     */
    public function generarReporteGestiones($fecha_inicio, $fecha_fin) {
        try {
            // Limpiar cualquier output previo y desactivar buffering
            while (ob_get_level()) {
                ob_end_clean();
            }
            
            $conn = getDBConnection();
            
            // Query para obtener gestiones con todos los datos requeridos
            // Actualizado para usar titular y factura en lugar de clientes y contratos
            $query = "SELECT DISTINCT 
                        g.fecha_creacion as fecha_hora,
                        u.nombre_completo as asesor,
                        'Cédula' as tipo_identificacion,
                        t.id_titular as identificacion,
                        t.nombre_titular as nombre_cliente,
                        f.num_factura as numero_contrato,
                        f.total_cartera as saldo_contrato,
                        f.dias_mora as dias_mora,
                        CASE 
                            WHEN g.nivel1_tipo = '1' OR g.nivel1_tipo = 'CONTACTADO' OR g.nivel1_tipo LIKE '%CONTACTO EXITOSO%' THEN 'Contactado'
                            WHEN g.nivel1_tipo = '2' OR g.nivel1_tipo = 'NO CONTACTADO' OR g.nivel1_tipo LIKE '%SIN CONTACTO%' THEN 'No Contactado'
                            WHEN g.nivel2_clasificacion = 'CONTACTO EXITOSO' THEN 'Contactado'
                            WHEN g.nivel2_clasificacion = 'SIN CONTACTO' THEN 'No Contactado'
                            ELSE 'No Contactado'
                        END as contactado,
                        CONCAT(
                            COALESCE(niveles.nivel1_texto, ''),
                            COALESCE(CONCAT(' > ', niveles.nivel3_texto), '')
                        ) as resultado_tipificacion,
                        g.observaciones,
                        g.duracion_segundos,
                        SEC_TO_TIME(g.duracion_segundos) as duracion_formato
                    FROM gestiones g
                    INNER JOIN usuarios u ON g.asesor_cedula = u.cedula
                    LEFT JOIN titular t ON g.titular_id = t.id
                    LEFT JOIN factura f ON g.factura_id = f.id
                    LEFT JOIN (
                        SELECT 
                            id,
                            CASE 
                                WHEN nivel1_tipo = '1' OR nivel1_tipo = 'CONTACTADO' THEN 'CONTACTADO'
                                WHEN nivel1_tipo = '2' OR nivel1_tipo = 'NO CONTACTADO' THEN 'NO CONTACTADO'
                                WHEN nivel1_tipo = 'GESTIÓN TELEFÓNICA' THEN 'GESTIÓN TELEFÓNICA'
                                WHEN nivel1_tipo = 'GESTIÓN DIGITAL' THEN 'GESTIÓN DIGITAL'
                                ELSE COALESCE(nivel1_tipo, 'No tipificado')
                            END as nivel1_texto,
                            CASE nivel2_clasificacion
                                WHEN '1.1' THEN 'Con intención de pago'
                                WHEN '1.2' THEN 'Sin intención de pago'
                                WHEN '1.3' THEN 'Requiere más información'
                                WHEN '2.1' THEN 'Número incorrecto'
                                WHEN '2.2' THEN 'No contestó'
                                WHEN '2.3' THEN 'Ocupado'
                                ELSE COALESCE(nivel2_clasificacion, '')
                            END as nivel2_texto,
                            CASE nivel3_detalle
                                WHEN '1.1.1' THEN 'Acuerdo de pago establecido'
                                WHEN '1.1.2' THEN 'Compromiso de pago'
                                WHEN '1.2.1' THEN 'Rechazo directo'
                                ELSE COALESCE(nivel3_detalle, '')
                            END as nivel3_texto
                        FROM gestiones
                    ) niveles ON g.id = niveles.id
                    WHERE DATE(g.fecha_creacion) BETWEEN ? AND ?
                    ORDER BY g.fecha_creacion DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$fecha_inicio, $fecha_fin]);
            $gestiones = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Generar nombre del archivo
            $nombre_archivo = 'reporte_gestiones_' . date('Y-m-d_His') . '.csv';
            
            // Configurar headers para descarga ANTES de cualquier output
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            
            // Abrir salida para CSV
            $output = fopen('php://output', 'w');
            
            // Escribir BOM UTF-8 para Excel (sin espacios ni saltos de línea antes)
            // El BOM debe ser lo primero después de abrir el stream
            fwrite($output, pack('C*', 0xEF, 0xBB, 0xBF));
            
            // Encabezados del CSV con codificación correcta
            $encabezados = [
                'Fecha y Hora',
                'Asesor',
                'Tipo de Documento',
                'Número de Documento',
                'Nombre del Titular',
                'Número de Factura',
                'Saldo de la Factura',
                'Días en Mora',
                'Contactado/No Contactado',
                'Resultado de Tipificación',
                'Observaciones',
                'Duración (seg)',
                'Duración'
            ];
            // Usar punto y coma como delimitador para Excel en español
            fputcsv($output, $encabezados, ';', '"', '\\');
            
            // Datos
            foreach ($gestiones as $gestion) {
                // Formatear saldo del contrato
                $saldo = 0;
                if (isset($gestion['saldo_contrato']) && !empty($gestion['saldo_contrato'])) {
                    $saldo = number_format((float)$gestion['saldo_contrato'], 2, '.', '');
                }
                
                // Formatear días en mora
                $dias_mora = 0;
                if (isset($gestion['dias_mora']) && !empty($gestion['dias_mora'])) {
                    $dias_mora = (int)$gestion['dias_mora'];
                }
                
                // Formatear duración
                $duracion_seg = $gestion['duracion_segundos'] ?? 0;
                $duracion_formato = $gestion['duracion_formato'] ?? '00:00:00';
                
                // Limpiar y codificar correctamente los datos
                $fila = [
                    date('Y-m-d H:i:s', strtotime($gestion['fecha_hora'])),
                    mb_convert_encoding($gestion['asesor'] ?? '', 'UTF-8', 'UTF-8'),
                    mb_convert_encoding($gestion['tipo_identificacion'] ?? '', 'UTF-8', 'UTF-8'),
                    $gestion['identificacion'] ?? '',
                    mb_convert_encoding($gestion['nombre_cliente'] ?? '', 'UTF-8', 'UTF-8'),
                    $gestion['numero_contrato'] ?? '',
                    $saldo,
                    $dias_mora,
                    mb_convert_encoding($gestion['contactado'] ?? 'No Contactado', 'UTF-8', 'UTF-8'),
                    mb_convert_encoding($gestion['resultado_tipificacion'] ?? '', 'UTF-8', 'UTF-8'),
                    mb_convert_encoding($gestion['observaciones'] ?? '', 'UTF-8', 'UTF-8'),
                    $duracion_seg,
                    $duracion_formato
                ];
                
                // Usar punto y coma como delimitador para Excel en español
                fputcsv($output, $fila, ';', '"', '\\');
            }
            
            fclose($output);
            exit();
            
        } catch (Exception $e) {
            error_log("Error al generar reporte: " . $e->getMessage());
            if (!headers_sent()) {
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo "Error al generar reporte: " . $e->getMessage();
            exit();
        }
    }
    
    /**
     * Generar reporte CSV de TMO (Tiempos de Operación)
     * @param string $fecha_inicio
     * @param string $fecha_fin
     * @return void
     */
    public function generarReporteTMO($fecha_inicio, $fecha_fin) {
        try {
            // Limpiar cualquier output previo y desactivar buffering
            while (ob_get_level()) {
                ob_end_clean();
            }
            
            $conn = getDBConnection();
            
            // Verificar si existe la tabla de pausas
            $tabla_existe = false;
            try {
                $stmt_check = $conn->query("SHOW TABLES LIKE 'pausas'");
                $tabla_existe = $stmt_check->rowCount() > 0;
            } catch (Exception $e) {
                $tabla_existe = false;
            }
            
            // Query para obtener tiempos con pausas individuales
            if ($tabla_existe) {
                $query = "SELECT 
                            t.fecha,
                            TIME(t.hora_inicio_sesion) as hora_inicio_sesion,
                            TIME(t.hora_fin_sesion) as hora_fin_sesion,
                            u.nombre_completo as asesor,
                            CASE 
                                WHEN t.estado = 'activa' OR t.estado = 'pausada' THEN
                                    SEC_TO_TIME(TIMESTAMPDIFF(SECOND, CONCAT(t.fecha, ' ', t.hora_inicio_sesion), NOW()))
                                ELSE SEC_TO_TIME(t.tiempo_total_sesion)
                            END as tiempo_sesion,
                            TIME(p.hora_inicio) as hora_pausa,
                            CASE 
                                WHEN p.tipo_pausa = 'break' THEN 'Break'
                                WHEN p.tipo_pausa = 'almuerzo' THEN 'Almuerzo'
                                WHEN p.tipo_pausa = 'bano' THEN 'Baño'
                                WHEN p.tipo_pausa = 'mantenimiento' THEN 'Mantenimiento'
                                WHEN p.tipo_pausa = 'pausa_activa' THEN 'Pausa Activa'
                                WHEN p.tipo_pausa = 'personal' THEN 'Actividad Extra'
                                ELSE 'Sin pausa'
                            END as motivo,
                            p.duracion_segundos as tiempo_duracion_segundos,
                            SEC_TO_TIME(p.duracion_segundos) as tiempo_duracion_formato
                        FROM tiempos t
                        INNER JOIN usuarios u ON t.asesor_cedula = u.cedula
                        LEFT JOIN pausas p ON t.id = p.sesion_id
                        WHERE DATE(t.fecha) BETWEEN ? AND ?
                        ORDER BY t.fecha DESC, t.hora_inicio_sesion DESC, p.hora_inicio";
            } else {
                // Si no existe la tabla de pausas, crear reporte simplificado
                $query = "SELECT 
                            t.fecha,
                            TIME(t.hora_inicio_sesion) as hora_inicio_sesion,
                            TIME(t.hora_fin_sesion) as hora_fin_sesion,
                            u.nombre_completo as asesor,
                            t.tiempo_total_sesion as tiempo_sesion_segundos,
                            SEC_TO_TIME(t.tiempo_total_sesion) as tiempo_sesion_formato,
                            CASE 
                                WHEN t.tipo_pausa = 'break' THEN 'Break'
                                WHEN t.tipo_pausa = 'almuerzo' THEN 'Almuerzo'
                                WHEN t.tipo_pausa = 'bano' THEN 'Baño'
                                WHEN t.tipo_pausa = 'mantenimiento' THEN 'Mantenimiento'
                                WHEN t.tipo_pausa = 'pausa_activa' THEN 'Pausa Activa'
                                WHEN t.tipo_pausa = 'actividad_extra' THEN 'Actividad Extra'
                                ELSE 'Sin pausa'
                            END as motivo,
                            0 as tiempo_duracion_segundos,
                            '00:00:00' as tiempo_duracion_formato
                        FROM tiempos t
                        INNER JOIN usuarios u ON t.asesor_cedula = u.cedula
                        WHERE DATE(t.fecha) BETWEEN ? AND ?
                        ORDER BY t.fecha DESC, t.hora_inicio_sesion DESC";
            }
            
            $stmt = $conn->prepare($query);
            $stmt->execute([$fecha_inicio, $fecha_fin]);
            $tiempos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Generar nombre del archivo
            $nombre_archivo = 'reporte_tmo_' . date('Y-m-d_His') . '.csv';
            
            // Configurar headers para descarga ANTES de cualquier output
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $nombre_archivo . '"');
            header('Pragma: no-cache');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            
            // Abrir salida para CSV
            $output = fopen('php://output', 'w');
            
            // Escribir BOM UTF-8 para Excel (sin espacios ni saltos de línea antes)
            // El BOM debe ser lo primero después de abrir el stream
            fwrite($output, pack('C*', 0xEF, 0xBB, 0xBF));
            
            // Encabezados del CSV con codificación correcta
            $encabezados = [
                'Fecha',
                'Hora Inicio Sesión',
                'Hora Fin Sesión',
                'Asesor',
                'Tiempo Sesión',
                'Hora',
                'Motivo',
                'Tiempo (seg)',
                'Tiempo'
            ];
            // Usar punto y coma como delimitador para Excel en español
            fputcsv($output, $encabezados, ';', '"', '\\');
            
            // Datos
            foreach ($tiempos as $tiempo) {
                // Limpiar y codificar correctamente los datos
                $fila = [
                    $tiempo['fecha'] ?? '',
                    $tiempo['hora_inicio_sesion'] ?? '',
                    $tiempo['hora_fin_sesion'] ?? '',
                    mb_convert_encoding($tiempo['asesor'] ?? '', 'UTF-8', 'UTF-8'),
                    $tiempo['tiempo_sesion'] ?? ($tiempo['tiempo_sesion_formato'] ?? '00:00:00'),
                    $tiempo['hora_pausa'] ?? '',
                    mb_convert_encoding($tiempo['motivo'] ?? 'Sin pausa', 'UTF-8', 'UTF-8'),
                    $tiempo['tiempo_duracion_segundos'] ?? 0,
                    $tiempo['tiempo_duracion_formato'] ?? '00:00:00'
                ];
                
                // Usar punto y coma como delimitador para Excel en español
                fputcsv($output, $fila, ';', '"', '\\');
            }
            
            fclose($output);
            exit();
            
        } catch (Exception $e) {
            error_log("Error al generar reporte TMO: " . $e->getMessage());
            if (!headers_sent()) {
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo "Error al generar reporte TMO: " . $e->getMessage();
            exit();
        }
    }
}
?>
