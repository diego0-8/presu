<?php
require_once 'config.php';

/**
 * Modelo de Titular
 * Reemplaza al modelo Cliente
 * Maneja todas las operaciones relacionadas con los titulares
 */
class Titular {
    private $conn;
    private $table_name = "titular";

    public function __construct() {
        $this->conn = getDBConnection();
    }

    /**
     * Crear un nuevo titular
     * @param array $data Datos del titular
     * @return array Resultado de la operación
     */
    public function crear($data) {
        try {
            $query = "INSERT INTO " . $this->table_name . " 
                     (base_id, id_titular, nombre_titular, telefono1_titular, 
                      id_codeudor1, nombre_codeudor1, telefono_codeudor1, estado) 
                     VALUES (:base_id, :id_titular, :nombre_titular, :telefono1_titular, 
                             :id_codeudor1, :nombre_codeudor1, :telefono_codeudor1, :estado)";

            $stmt = $this->conn->prepare($query);
            $base_id = $data['base_id'];
            $id_titular = $data['id_titular'];
            $nombre_titular = $data['nombre_titular'];
            $telefono1_titular = $data['telefono1_titular'] ?? null;
            $id_codeudor1 = $data['id_codeudor1'] ?? null;
            $nombre_codeudor1 = $data['nombre_codeudor1'] ?? null;
            $telefono_codeudor1 = $data['telefono_codeudor1'] ?? null;
            $estado = $data['estado'] ?? 'activo';
            
            $stmt->bindParam(':base_id', $base_id);
            $stmt->bindParam(':id_titular', $id_titular);
            $stmt->bindParam(':nombre_titular', $nombre_titular);
            $stmt->bindParam(':telefono1_titular', $telefono1_titular);
            $stmt->bindParam(':id_codeudor1', $id_codeudor1);
            $stmt->bindParam(':nombre_codeudor1', $nombre_codeudor1);
            $stmt->bindParam(':telefono_codeudor1', $telefono_codeudor1);
            $stmt->bindParam(':estado', $estado);

            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Titular creado exitosamente',
                    'id' => $this->conn->lastInsertId()
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Error al crear titular'
                ];
            }
        } catch (PDOException $e) {
            return [
                'success' => false,
                'message' => 'Error de base de datos: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtener titular por id_titular (identificación)
     * @param string $id_titular
     * @return array|false
     */
    public function obtenerPorIdTitular($id_titular) {
        try {
            $query = "SELECT * FROM " . $this->table_name . " WHERE id_titular = :id_titular";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id_titular', $id_titular);
            $stmt->execute();
            
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener titular: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener titular por ID
     * @param int $id
     * @return array|false
     */
    public function obtenerPorId($id) {
        try {
            $query = "SELECT * FROM " . $this->table_name . " WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener titular: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener todos los titulares
     * @return array
     */
    public function obtenerTodos() {
        try {
            $query = "SELECT * FROM " . $this->table_name . " ORDER BY fecha_creacion DESC";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener titulares: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener estadísticas de titulares
     * @return array
     */
    public function obtenerEstadisticas() {
        try {
            // Obtener total de titulares
            $query_total = "SELECT COUNT(*) as total FROM " . $this->table_name;
            $stmt_total = $this->conn->prepare($query_total);
            $stmt_total->execute();
            $total_titulares = $stmt_total->fetch(PDO::FETCH_ASSOC)['total'];
            
            // Obtener titulares gestionados (con al menos una gestión)
            $query_gestionados = "SELECT COUNT(DISTINCT titular_id) as total FROM gestiones WHERE titular_id IS NOT NULL";
            $stmt_gestionados = $this->conn->prepare($query_gestionados);
            $stmt_gestionados->execute();
            $titulares_gestionados = $stmt_gestionados->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
            
            // Calcular pendientes
            $titulares_pendientes = $total_titulares - $titulares_gestionados;
            
            // Obtener titulares nuevos (últimos 30 días)
            $query_nuevos = "SELECT COUNT(*) as total FROM " . $this->table_name . " 
                            WHERE fecha_creacion >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            $stmt_nuevos = $this->conn->prepare($query_nuevos);
            $stmt_nuevos->execute();
            $titulares_nuevos = $stmt_nuevos->fetch(PDO::FETCH_ASSOC)['total'];
            
            return [
                'total_clientes' => $total_titulares,
                'clientes_activos' => $total_titulares,
                'clientes_inactivos' => 0,
                'clientes_gestionados' => $titulares_gestionados,
                'clientes_pendientes' => $titulares_pendientes,
                'clientes_nuevos' => $titulares_nuevos
            ];
        } catch (PDOException $e) {
            error_log("Error al obtener estadísticas: " . $e->getMessage());
            return [
                'total_clientes' => 0,
                'clientes_activos' => 0,
                'clientes_inactivos' => 0,
                'clientes_gestionados' => 0,
                'clientes_pendientes' => 0,
                'clientes_nuevos' => 0
            ];
        }
    }

    /**
     * Validar número de teléfono
     * @param string $telefono
     * @return bool
     */
    private function validarTelefono($telefono) {
        $telefono = trim($telefono);
        if ($telefono === '0' || empty($telefono)) {
            return false;
        }
        $digitos = preg_replace('/[^0-9]/', '', $telefono);
        return strlen($digitos) > 4;
    }

    /**
     * Procesar y limpiar datos del CSV
     * @param array $row Fila del CSV
     * @return array Datos procesados
     */
    public function procesarDatosCSV($row) {
        // Mapeo de campos del CSV a la nueva estructura de titular
        // Según las imágenes: ID TITULAR, NOMBRE TITULAR, TELEFONO 1 TITULAR, ID CODEUDOR 1, NOMBRE CODEUDOR 1, TELEFONO CODEUDOR 1
        // Buscar en múltiples variantes de nombres de columnas (con espacios, con guiones bajos, mayúsculas/minúsculas)
        $id_titular = trim($row['ID TITULAR'] ?? $row['ID_TITULAR'] ?? $row['id_titular'] ?? $row['Id Titular'] ?? $row['IDENTIFICACION'] ?? $row['identificacion'] ?? '');
        $nombre_titular = trim($row['NOMBRE TITULAR'] ?? $row['NOMBRE_TITULAR'] ?? $row['nombre_titular'] ?? $row['Nombre Titular'] ?? $row['NOMBRE CONTRATANTE'] ?? $row['nombre_contratante'] ?? '');
        $telefono1 = trim($row['TELEFONO 1 TITULAR'] ?? $row['TELEFONO1_TITULAR'] ?? $row['telefono1_titular'] ?? $row['Telefono 1 Titular'] ?? $row['TEL1'] ?? $row['tel1'] ?? '');
        $id_codeudor = trim($row['ID CODEUDOR 1'] ?? $row['ID_CODEUDOR1'] ?? $row['id_codeudor1'] ?? $row['Id Codeudor 1'] ?? '');
        $nombre_codeudor = trim($row['NOMBRE CODEUDOR 1'] ?? $row['NOMBRE_CODEUDOR1'] ?? $row['nombre_codeudor1'] ?? $row['Nombre Codeudor 1'] ?? '');
        $telefono_codeudor = trim($row['TELEFONO CODEUDOR 1'] ?? $row['TELEFONO_CODEUDOR1'] ?? $row['telefono_codeudor1'] ?? $row['Telefono Codeudor 1'] ?? '');
        
        $data = [
            'id_titular' => $id_titular,
            'nombre_titular' => $nombre_titular,
            'telefono1_titular' => $this->validarTelefono($telefono1) ? $telefono1 : null,
            'id_codeudor1' => $id_codeudor ?: null,
            'nombre_codeudor1' => $nombre_codeudor ?: null,
            'telefono_codeudor1' => $this->validarTelefono($telefono_codeudor) ? $telefono_codeudor : null,
            'estado' => 'activo'
        ];

        return $data;
    }

    /**
     * Actualizar titular
     * @param int $id
     * @param array $datos
     * @return array
     */
    public function actualizar($id, $datos) {
        try {
            $updates = [];
            $params = [];

            if (isset($datos['nombre_titular'])) {
                $updates[] = "nombre_titular = ?";
                $params[] = $datos['nombre_titular'];
            }
            if (isset($datos['telefono1_titular'])) {
                $updates[] = "telefono1_titular = ?";
                $params[] = $datos['telefono1_titular'];
            }
            if (isset($datos['id_codeudor1'])) {
                $updates[] = "id_codeudor1 = ?";
                $params[] = $datos['id_codeudor1'];
            }
            if (isset($datos['nombre_codeudor1'])) {
                $updates[] = "nombre_codeudor1 = ?";
                $params[] = $datos['nombre_codeudor1'];
            }
            if (isset($datos['telefono_codeudor1'])) {
                $updates[] = "telefono_codeudor1 = ?";
                $params[] = $datos['telefono_codeudor1'];
            }
            if (isset($datos['estado'])) {
                $updates[] = "estado = ?";
                $params[] = $datos['estado'];
            }

            if (empty($updates)) {
                return ['success' => false, 'message' => 'No hay datos para actualizar'];
            }

            $params[] = $id;
            $query = "UPDATE " . $this->table_name . " SET " . implode(", ", $updates) . " WHERE id = ?";
            $stmt = $this->conn->prepare($query);
            
            if ($stmt->execute($params)) {
                return ['success' => true, 'message' => 'Titular actualizado exitosamente'];
            } else {
                return ['success' => false, 'message' => 'Error al actualizar titular'];
            }
        } catch (PDOException $e) {
            return ['success' => false, 'message' => 'Error de base de datos: ' . $e->getMessage()];
        }
    }
}
?>

