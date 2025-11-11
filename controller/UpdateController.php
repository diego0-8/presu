<?php
require_once 'config.php';
require_once 'models/Historial.php';

class UpdateController {
    private $historial_model;

    public function __construct() {
        $this->historial_model = new Historial();
    }

    public function checkUpdates($lastUpdate, $currentTab, $userId) {
        try {
            $updates = [];
            $hasUpdates = false;
            $currentTime = date('Y-m-d H:i:s');

            // Verificar si hay nuevas actividades en el historial
            if ($lastUpdate) {
                $lastUpdateTime = date('Y-m-d H:i:s', $lastUpdate / 1000); // Convertir de timestamp JS a MySQL
                $newActivities = $this->historial_model->getActivitiesSince($lastUpdateTime);
                
                if (!empty($newActivities)) {
                    $hasUpdates = true;
                    
                    // Obtener rol del usuario para filtrar actualizaciones relevantes
                    $userRole = $this->getUserRole($userId);
                    
                    // Categorizar actividades por tipo
                    foreach ($newActivities as $activity) {
                        $updateType = $this->categorizeActivity($activity['tipo_actividad']);
                        
                        // Filtrar actualizaciones según el rol del usuario
                        if ($this->isUpdateRelevantForRole($updateType, $userRole, $activity)) {
                            $updates[] = [
                                'type' => $updateType,
                                'data' => [
                                    'id' => $activity['id'],
                                    'tipo_actividad' => $activity['tipo_actividad'],
                                    'descripcion' => $activity['descripcion'],
                                    'fecha_actividad' => $activity['fecha_actividad'],
                                    'estado' => $activity['estado'],
                                    'usuario_nombre' => $activity['usuario_nombre'] ?? 'Sistema',
                                    'base_nombre' => $activity['base_nombre'] ?? null,
                                    'usuario_id' => $activity['usuario_id'] ?? null
                                ]
                            ];
                        }
                    }
                }
            }

            return [
                'success' => true,
                'has_updates' => $hasUpdates,
                'updates' => $updates,
                'timestamp' => $currentTime,
                'current_tab' => $currentTab,
                'user_role' => $this->getUserRole($userId)
            ];

        } catch (Exception $e) {
            error_log("UpdateController: Error checking updates: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error checking updates: ' . $e->getMessage(),
                'has_updates' => false,
                'updates' => []
            ];
        }
    }

    private function categorizeActivity($tipoActividad) {
        switch ($tipoActividad) {
            case 'carga_csv':
            case 'crear_base':
            case 'eliminar_base':
                return 'bases';
                
            case 'acceso_base':
            case 'liberar_acceso_base':
                return 'asesores';
                
            case 'asignacion_tarea':
            case 'completar_tarea':
                return 'tareas';
                
            case 'limpiar_historial':
            default:
                return 'historial';
        }
    }

    public function getLastActivityTimestamp() {
        try {
            $query = "SELECT MAX(fecha_actividad) as last_activity FROM historial_actividades";
            $stmt = getDBConnection()->prepare($query);
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result['last_activity'] ? strtotime($result['last_activity']) * 1000 : time() * 1000;
        } catch (Exception $e) {
            error_log("UpdateController: Error getting last activity timestamp: " . $e->getMessage());
            return time() * 1000;
        }
    }

    private function getUserRole($userId) {
        try {
            if (!$userId) return 'guest';
            
            $query = "SELECT rol FROM usuarios WHERE cedula = ?";
            $stmt = getDBConnection()->prepare($query);
            $stmt->execute([$userId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result ? $result['rol'] : 'guest';
        } catch (Exception $e) {
            error_log("UpdateController: Error getting user role: " . $e->getMessage());
            return 'guest';
        }
    }

    private function isUpdateRelevantForRole($updateType, $userRole, $activity) {
        // Administrador ve todo
        if ($userRole === 'administrador') {
            return true;
        }
        
        // Coordinador ve todo excepto actividades específicas de asesores
        if ($userRole === 'coordinador') {
            return true;
        }
        
        // Asesor solo ve actividades relacionadas con él
        if ($userRole === 'asesor') {
            // Verificar si la actividad es del asesor actual
            $currentUserId = $_SESSION['usuario_id'] ?? null;
            
            // Si es una actividad del asesor actual, mostrarla
            if ($activity['usuario_id'] == $currentUserId) {
                return true;
            }
            
            // Si es una tarea asignada al asesor, mostrarla
            if ($updateType === 'tareas' && $this->isTaskAssignedToUser($activity, $currentUserId)) {
                return true;
            }
            
            // Si es una base a la que tiene acceso, mostrarla
            if ($updateType === 'bases' && $this->hasAccessToBase($activity, $currentUserId)) {
                return true;
            }
            
            return false;
        }
        
        return false;
    }

    private function isTaskAssignedToUser($activity, $userId) {
        // Verificar si la actividad es una tarea asignada al usuario
        if ($activity['tipo_actividad'] === 'asignacion_tarea' || $activity['tipo_actividad'] === 'completar_tarea') {
            // Aquí podrías verificar en la tabla de asignaciones si la tarea es del usuario
            // Por simplicidad, asumimos que si el usuario_id coincide, es relevante
            return $activity['usuario_id'] == $userId;
        }
        return false;
    }

    private function hasAccessToBase($activity, $userId) {
        // Verificar si el usuario tiene acceso a la base mencionada en la actividad
        try {
            if (!$activity['base_id']) return false;
            
            $query = "SELECT COUNT(*) as count FROM asignaciones_base 
                     WHERE asesor_cedula = ? AND base_id = ? AND estado = 'activa'";
            $stmt = getDBConnection()->prepare($query);
            $stmt->execute([$userId, $activity['base_id']]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return $result['count'] > 0;
        } catch (Exception $e) {
            error_log("UpdateController: Error checking base access: " . $e->getMessage());
            return false;
        }
    }
}
?>
