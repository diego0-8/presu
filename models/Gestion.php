<?php

class Gestion {
    
    /**
     * Crear una nueva gestión
     */
    public static function crear($data) {
        try {
            $conn = getDBConnection();
            
            // Log para diagnóstico
            error_log("Gestion::crear - Datos recibidos: " . json_encode($data));
            
            $sql = "INSERT INTO gestiones (
                asesor_cedula,
                titular_id,
                canal_contacto,
                factura_id,
                nivel1_tipo,
                nivel2_clasificacion,
                nivel3_detalle,
                observaciones,
                llamada_telefonica,
                whatsapp,
                correo_electronico,
                sms,
                correo_fisico,
                mensajeria_aplicacion,
                duracion_segundos
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $conn->prepare($sql);
            $params = [
                $data['asesor_cedula'],
                $data['cliente_id'] ?? $data['titular_id'], // Compatibilidad: acepta cliente_id o titular_id
                $data['canal_contacto'] ?? null,
                $data['factura_id'] ?? $data['contrato_id'] ?? null, // Compatibilidad: acepta contrato_id o factura_id
                $data['nivel1_tipo'] ?? null,
                $data['nivel2_clasificacion'] ?? null,
                $data['nivel3_detalle'] ?? null,
                $data['observaciones'] ?? null,
                $data['llamada_telefonica'] ?? 'no',
                $data['whatsapp'] ?? 'no',
                $data['correo_electronico'] ?? 'no',
                $data['sms'] ?? 'no',
                $data['correo_fisico'] ?? 'no',
                $data['mensajeria_aplicacion'] ?? 'no',
                $data['duracion_segundos'] ?? 0
            ];
            
            error_log("Gestion::crear - Ejecutando INSERT con parámetros: " . json_encode($params));
            
            $result = $stmt->execute($params);
            
            if ($result) {
                $gestion_id = $conn->lastInsertId();
                error_log("Gestion::crear - Gestión guardada exitosamente. ID: {$gestion_id}, Asesor: {$data['asesor_cedula']}, Cliente: {$data['cliente_id']}");
                
                return [
                    'success' => true,
                    'message' => 'Gestión guardada exitosamente',
                    'id' => $gestion_id
                ];
            } else {
                $error_info = $stmt->errorInfo();
                error_log("Gestion::crear - Error al ejecutar: " . json_encode($error_info));
                
                return [
                    'success' => false,
                    'message' => 'Error al guardar la gestión: ' . ($error_info[2] ?? 'Error desconocido')
                ];
            }
            
        } catch (Exception $e) {
            error_log("Gestion::crear - Excepción: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
            
            return [
                'success' => false,
                'message' => 'Error: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Obtener gestiones de un asesor para un cliente (OPTIMIZADO)
     */
    public static function obtenerGestionesCliente($cliente_id, $asesor_cedula, $limit = 100) {
        try {
            $conn = getDBConnection();
            
            // Usar índice compuesto - ahora usa titular_id
            $sql = "SELECT * FROM gestiones 
                    WHERE titular_id = ? AND asesor_cedula = ?
                    ORDER BY fecha_creacion DESC
                    LIMIT " . (int)$limit;
            
            $stmt = $conn->prepare($sql);
            $stmt->execute([$cliente_id, $asesor_cedula]);
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Error obteniendo gestiones: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Obtener historial de gestiones de un cliente (OPTIMIZADO)
     */
    public static function obtenerHistorial($cliente_id, $limit = 200) {
        try {
            $conn = getDBConnection();
            
            error_log("Gestion::obtenerHistorial - Consultando historial para cliente ID: {$cliente_id}, Límite: {$limit}");
            
            // Convertir límite a entero para evitar problemas con PDO
            $limit = (int)$limit;
            
            // Usar índice - ahora usa titular_id
            // IMPORTANTE: LIMIT no puede usar placeholder en algunos sistemas, usar directamente
            // JOIN con factura para obtener el número de factura
            $sql = "SELECT g.*, u.nombre_completo as asesor_nombre, f.num_factura
                    FROM gestiones g
                    LEFT JOIN usuarios u ON g.asesor_cedula = u.cedula
                    LEFT JOIN factura f ON g.factura_id = f.id
                    WHERE g.titular_id = ?
                    ORDER BY g.fecha_creacion DESC
                    LIMIT {$limit}";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute([$cliente_id]);
            $gestiones = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            error_log("Gestion::obtenerHistorial - Gestiones encontradas: " . count($gestiones));
            if (count($gestiones) > 0) {
                error_log("Gestion::obtenerHistorial - Primera gestión: ID=" . $gestiones[0]['id'] . ", Asesor=" . $gestiones[0]['asesor_cedula']);
            }
            
            return $gestiones;
            
        } catch (Exception $e) {
            error_log("Gestion::obtenerHistorial - Error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
            return [];
        }
    }
    
    /**
     * Obtener estadísticas de gestiones por fecha (OPTIMIZADO para reportes)
     */
    public static function obtenerEstadisticasPorFecha($fecha_inicio, $fecha_fin, $asesor_cedula = null) {
        try {
            $conn = getDBConnection();
            
            $sql = "SELECT 
                        DATE(fecha_creacion) as fecha,
                        COUNT(*) as total_gestiones,
                        COUNT(DISTINCT titular_id) as clientes_unicos,
                        AVG(duracion_segundos) as tiempo_promedio
                    FROM gestiones
                    WHERE fecha_creacion BETWEEN ? AND ?
                    " . ($asesor_cedula ? "AND asesor_cedula = ?" : "") . "
                    GROUP BY DATE(fecha_creacion)
                    ORDER BY fecha DESC";
            
            $stmt = $conn->prepare($sql);
            if ($asesor_cedula) {
                $stmt->execute([$fecha_inicio, $fecha_fin, $asesor_cedula]);
            } else {
                $stmt->execute([$fecha_inicio, $fecha_fin]);
            }
            
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            error_log("Error obteniendo estadísticas: " . $e->getMessage());
            return [];
        }
    }
}

?>
