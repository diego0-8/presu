<?php
require_once 'config.php';
require_once 'models/BaseCliente.php';
require_once 'models/Historial.php';

class BaseDatosController {
    private $base_model;
    private $historial_model;

    public function __construct() {
        $this->base_model = new BaseCliente();
        $this->historial_model = new Historial();
    }

    /**
     * Obtener todas las bases de datos (resumen de cargas)
     * @return array
     */
    public function obtenerBases() {
        try {
            $bases = $this->base_model->obtenerTodas();
            
            return [
                'success' => true,
                'bases' => $bases,
                'total' => count($bases)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener bases: ' . $e->getMessage(),
                'bases' => [],
                'total' => 0
            ];
        }
    }

    /**
     * Obtener historial de actividades
     * @return array
     */
    public function obtenerHistorial() {
        try {
            $historial_data = $this->historial_model->obtenerHistorial();
            
            return $historial_data;
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener historial: ' . $e->getMessage(),
                'historial' => [],
                'total' => 0
            ];
        }
    }

    /**
     * Obtener estadísticas generales
     * @return array
     */
    public function obtenerEstadisticas() {
        try {
            $conn = getDBConnection();
            
            // Obtener estadísticas de bases usando titulares
            $query_bases = "SELECT 
                            COUNT(DISTINCT bc.id) as total_bases,
                            COUNT(t.id) as total_clientes,
                            COUNT(DISTINCT t.base_id) as bases_activas
                          FROM bases_clientes bc
                          LEFT JOIN titular t ON bc.id = t.base_id";
            
            $stmt = $conn->prepare($query_bases);
            $stmt->execute();
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Obtener estadísticas de facturas
            $query_facturas = "SELECT COUNT(*) as total_contratos FROM factura";
            $stmt_facturas = $conn->prepare($query_facturas);
            $stmt_facturas->execute();
            $facturas_stats = $stmt_facturas->fetch(PDO::FETCH_ASSOC);
            
            return [
                'success' => true,
                'total_bases' => $stats['total_bases'] ?? 0,
                'total_clientes' => $stats['total_clientes'] ?? 0,
                'bases_activas' => $stats['bases_activas'] ?? 0,
                'total_contratos' => $facturas_stats['total_contratos'] ?? 0
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener estadísticas: ' . $e->getMessage(),
                'total_bases' => 0,
                'total_clientes' => 0,
                'bases_activas' => 0,
                'total_contratos' => 0
            ];
        }
    }

    /**
     * Obtener detalles de una base específica
     * @param string $fecha_carga
     * @return array
     */
    public function obtenerDetallesBase($fecha_carga) {
        try {
            $conn = getDBConnection();
            
            $query = "SELECT 
                        c.*,
                        COUNT(ct.`CONTRATO`) as total_contratos,
                        SUM(ct.`TOTAL CARTERA`) as cartera_total
                      FROM clientes c
                      LEFT JOIN contratos ct ON c.id = ct.`ID_CLIENTE`
                      WHERE DATE(c.`FECHA CREACION`) = :fecha_carga
                      GROUP BY c.id
                      ORDER BY c.`FECHA CREACION` DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':base_id', $fecha_carga); // $fecha_carga ahora es $base_id
            $stmt->execute();
            $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            return [
                'success' => true,
                'clientes' => $clientes,
                'total' => count($clientes)
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al obtener detalles: ' . $e->getMessage(),
                'clientes' => [],
                'total' => 0
            ];
        }
    }

    /**
     * Limpiar historial de actividades
     * @return array
     */
    public function limpiarHistorial() {
        try {
            $conn = getDBConnection();
            
            // Limpiar la tabla historial_actividades
            $query = "DELETE FROM historial_actividades WHERE 1=1";
            $stmt = $conn->prepare($query);
            $stmt->execute();
            
            $filasEliminadas = $stmt->rowCount();
            
            return [
                'success' => true,
                'message' => "Historial limpiado exitosamente. Se eliminaron {$filasEliminadas} actividades del historial.",
                'registros_eliminados' => $filasEliminadas
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al limpiar historial: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Eliminar una base de clientes
     * @param int $base_id
     * @return array
     */
    public function eliminarBase($base_id) {
        try {
            $conn = getDBConnection();
            
            // Iniciar transacción
            $conn->beginTransaction();
            
            // Obtener información de la base antes de eliminar
            $query_base = "SELECT nombre FROM bases_clientes WHERE id = ?";
            $stmt_base = $conn->prepare($query_base);
            $stmt_base->execute([$base_id]);
            $base = $stmt_base->fetch(PDO::FETCH_ASSOC);
            
            if (!$base) {
                return [
                    'success' => false,
                    'message' => 'La base de datos no existe'
                ];
            }
            
            $base_nombre = $base['nombre'];
            
            // Eliminar asignaciones de asesores a esta base
            $query_asignaciones = "DELETE FROM asignaciones_base WHERE base_id = ?";
            $stmt_asignaciones = $conn->prepare($query_asignaciones);
            $stmt_asignaciones->execute([$base_id]);
            
            // Tablas clientes y contratos eliminadas - ya no se eliminan
            
            // Eliminar la base
            $query_eliminar = "DELETE FROM bases_clientes WHERE id = ?";
            $stmt_eliminar = $conn->prepare($query_eliminar);
            $stmt_eliminar->execute([$base_id]);
            
            // Confirmar transacción
            $conn->commit();
            
            // Registrar en historial
            $this->registrarHistorialActividad('eliminar_base', 
                "Base '{$base_nombre}' eliminada completamente", 
                $base_nombre, 
                null, 
                'exitoso',
                json_encode([
                    'base_id' => $base_id,
                    'base_nombre' => $base_nombre,
                    'fecha_eliminacion' => date('Y-m-d H:i:s')
                ])
            );
            
            return [
                'success' => true,
                'message' => "Base '{$base_nombre}' eliminada exitosamente"
            ];
            
        } catch (Exception $e) {
            // Revertir transacción en caso de error
            if ($conn->inTransaction()) {
                $conn->rollback();
            }
            
            error_log("Error al eliminar base: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al eliminar base: ' . $e->getMessage()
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
     * Exportar historial a CSV
     * @return array
     */
    public function exportarHistorial() {
        try {
            $conn = getDBConnection();
            
            // Obtener historial para exportar
            $historial = $this->obtenerHistorial();
            
            if (!$historial['success']) {
                return $historial;
            }
            
            // Crear contenido CSV
            $csv_content = "Actividad,Archivo/Tarea,Fecha,Estado,Detalles\n";
            
            foreach ($historial['historial'] as $actividad) {
                $csv_content .= sprintf(
                    '"%s","%s","%s","%s","%s"' . "\n",
                    $actividad['actividad'],
                    $actividad['archivo_tarea'],
                    $actividad['fecha'],
                    $actividad['estado'],
                    $actividad['detalles']
                );
            }
            
            return [
                'success' => true,
                'csv_content' => $csv_content,
                'total_registros' => count($historial['historial'])
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Error al exportar historial: ' . $e->getMessage()
            ];
        }
    }
}
?>
