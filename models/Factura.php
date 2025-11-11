<?php
require_once 'config.php';

/**
 * Modelo de Factura
 * Reemplaza al modelo Contrato
 * Maneja todas las operaciones relacionadas con las facturas
 */
class Factura {
    private $conn;
    private $table_name = "factura";

    public function __construct() {
        $this->conn = getDBConnection();
    }

    /**
     * Crear un nuevo factura
     * @param array $data Datos de la factura
     * @return array Resultado de la operación
     */
    public function crear($data) {
        try {
            $query = "INSERT INTO " . $this->table_name . " 
                     (base_id, num_factura, id_titular, dias_mora, rango_edad, 
                      total_cartera, estado_actual, ciudad_estacion, estado) 
                     VALUES (:base_id, :num_factura, :id_titular, :dias_mora, :rango_edad, 
                             :total_cartera, :estado_actual, :ciudad_estacion, :estado)";

            $stmt = $this->conn->prepare($query);
            $base_id = $data['base_id'];
            $num_factura = $data['num_factura'];
            $id_titular = $data['id_titular'];
            $dias_mora = $data['dias_mora'] ?? 0;
            $rango_edad = $data['rango_edad'] ?? '0-30';
            $total_cartera = $data['total_cartera'] ?? 0;
            $estado_actual = $data['estado_actual'] ?? null;
            $ciudad_estacion = $data['ciudad_estacion'] ?? null;
            $estado = $data['estado'] ?? 'activo';
            
            $stmt->bindParam(':base_id', $base_id);
            $stmt->bindParam(':num_factura', $num_factura);
            $stmt->bindParam(':id_titular', $id_titular);
            $stmt->bindParam(':dias_mora', $dias_mora);
            $stmt->bindParam(':rango_edad', $rango_edad);
            $stmt->bindParam(':total_cartera', $total_cartera);
            $stmt->bindParam(':estado_actual', $estado_actual);
            $stmt->bindParam(':ciudad_estacion', $ciudad_estacion);
            $stmt->bindParam(':estado', $estado);

            if ($stmt->execute()) {
                return [
                    'success' => true,
                    'message' => 'Factura creada exitosamente'
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Error al crear factura'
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
     * Obtener factura por número
     * @param string $num_factura
     * @return array|false
     */
    public function obtenerPorNumFactura($num_factura) {
        try {
            $query = "SELECT * FROM " . $this->table_name . " WHERE num_factura = :num_factura";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':num_factura', $num_factura);
            $stmt->execute();
            
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener factura: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener facturas por id_titular
     * @param int $id_titular
     * @return array
     */
    public function obtenerPorIdTitular($id_titular) {
        try {
            $query = "SELECT f.*, t.nombre_titular, t.id_titular as identificacion_titular
                     FROM " . $this->table_name . " f
                     INNER JOIN titular t ON f.id_titular = t.id
                     WHERE f.id_titular = :id_titular
                     ORDER BY f.fecha_creacion DESC";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id_titular', $id_titular);
            $stmt->execute();
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener facturas: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener todas las facturas
     * @return array
     */
    public function obtenerTodas() {
        try {
            $query = "SELECT f.*, t.nombre_titular, t.id_titular as identificacion_titular
                     FROM " . $this->table_name . " f
                     LEFT JOIN titular t ON f.id_titular = t.id
                     ORDER BY f.fecha_creacion DESC";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Error al obtener facturas: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener estadísticas de facturas
     * @return array
     */
    public function obtenerEstadisticas() {
        try {
            $query = "SELECT 
                        COUNT(*) as total_contratos,
                        COALESCE(SUM(total_cartera), 0) as total_cartera,
                        COUNT(CASE WHEN dias_mora > 0 THEN 1 END) as contratos_mora
                      FROM " . $this->table_name;
            
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return [
                'total_contratos' => $resultado['total_contratos'] ?? 0,
                'contratos_activos' => $resultado['total_contratos'] ?? 0,
                'contratos_mora' => $resultado['contratos_mora'] ?? 0,
                'total_cartera' => $resultado['total_cartera'] ?? 0
            ];
        } catch (PDOException $e) {
            error_log("Error al obtener estadísticas: " . $e->getMessage());
            return [
                'total_contratos' => 0,
                'contratos_activos' => 0,
                'contratos_mora' => 0,
                'total_cartera' => 0
            ];
        }
    }

    /**
     * Procesar y limpiar datos del CSV
     * @param array $row Fila del CSV
     * @param int $id_titular ID del titular
     * @return array Datos procesados
     */
    public function procesarDatosCSV($row, $id_titular) {
        // Mapeo de campos del CSV a la nueva estructura de factura
        // Según las imágenes: NUM_FACTURA, DIAS_MORA, RANGO EDAD, TOTAL_CARTERA, ESTADO_ACTUAL, CIUDAD_ESTACION
        // Buscar en múltiples variantes de nombres de columnas (con espacios, con guiones bajos, mayúsculas/minúsculas)
        $num_factura = trim($row['NUM_FACTURA'] ?? $row['num_factura'] ?? $row['Num Factura'] ?? $row['NUMERO_FACTURA'] ?? $row['numero_factura'] ?? $row['CONTRATO'] ?? $row['contrato'] ?? '');
        $dias_mora = (int)($row['DIAS_MORA'] ?? $row['dias_mora'] ?? $row['Dias Mora'] ?? $row['DIAS EN MORA'] ?? $row['dias en mora'] ?? 0);
        $rango_edad = trim($row['RANGO EDAD'] ?? $row['rango edad'] ?? $row['Rango Edad'] ?? $row['RANGO_EDAD'] ?? $row['rango_edad'] ?? $row['EDAD MORA'] ?? $row['edad mora'] ?? '0-30');
        $total_cartera = (float)($row['TOTAL_CARTERA'] ?? $row['total_cartera'] ?? $row['Total Cartera'] ?? $row['TOTAL CARTERA'] ?? $row['total cartera'] ?? 0);
        $estado_actual = trim($row['ESTADO_ACTUAL'] ?? $row['estado_actual'] ?? $row['Estado Actual'] ?? $row['ESTADO ACTUAL'] ?? $row['estado actual'] ?? $row['FRANJA'] ?? $row['franja'] ?? '');
        $ciudad_estacion = trim($row['CIUDAD_ESTACION'] ?? $row['ciudad_estacion'] ?? $row['Ciudad Estacion'] ?? $row['CIUDAD ESTACION'] ?? $row['ciudad estacion'] ?? $row['CIUDAD'] ?? $row['ciudad'] ?? '');
        
        $data = [
            'num_factura' => $num_factura,
            'id_titular' => $id_titular, // Este es el ID de la tabla titular (PK), no id_titular del CSV
            'dias_mora' => $dias_mora,
            'rango_edad' => $rango_edad ?: '0-30',
            'total_cartera' => $total_cartera,
            'estado_actual' => $estado_actual ?: null,
            'ciudad_estacion' => $ciudad_estacion ?: null,
            'estado' => 'activo'
        ];

        return $data;
    }
}
?>

