<?php
require_once 'config.php';
require_once 'models/BaseCliente.php';
require_once 'models/Historial.php';
require_once 'models/Titular.php';
require_once 'models/Factura.php';

class CargaCSVController {
    private $base_model;
    private $historial_model;
    private $titular_model;
    private $factura_model;

    public function __construct() {
        $this->base_model = new BaseCliente();
        $this->historial_model = new Historial();
        $this->titular_model = new Titular();
        $this->factura_model = new Factura();
    }

    /**
     * Detectar el separador del archivo CSV
     * @param string $file_path Ruta del archivo
     * @return string Separador detectado (',' o ';' o '\t' o '|')
     */
    public function detectarSeparador($file_path) {
        $handle = fopen($file_path, 'r');
        if (!$handle) {
            return ','; // Por defecto
        }
        
        $primera_linea = fgets($handle);
        fclose($handle);
        
        if (!$primera_linea) {
            return ',';
        }
        
        // Contar ocurrencias de cada separador
        $separadores = [
            ';' => substr_count($primera_linea, ';'),
            ',' => substr_count($primera_linea, ','),
            "\t" => substr_count($primera_linea, "\t"),
            '|' => substr_count($primera_linea, '|')
        ];
        
        // Retornar el separador con más ocurrencias
        arsort($separadores);
        $separador = key($separadores);
        
        return $separador ?: ','; // Por defecto coma si no se detecta
    }

    /**
     * Procesar archivo CSV
     * @param string $file_path Ruta del archivo CSV
     * @param string $tipo_carga Tipo de carga: 'nueva' o 'existente'
     * @param string $nombre_archivo Nombre del archivo (para carga nueva)
     * @param string $base_datos_id ID de la base de datos (para carga existente)
     * @param string $separador Separador del CSV (opcional, se detecta si no se proporciona)
     * @return array Resultado del procesamiento
     */
    public function procesarCSV($file_path, $tipo_carga = 'nueva', $nombre_archivo = '', $base_datos_id = '', $separador = null) {
        $resultado = [
            'success' => false,
            'total_filas' => 0,
            'clientes_creados' => 0, // Mantener nombre para compatibilidad
            'contratos_creados' => 0, // Mantener nombre para compatibilidad
            'errores' => [],
            'mensaje' => '',
            'tipo_carga' => $tipo_carga,
            'nombre_archivo' => $nombre_archivo,
            'base_datos_id' => $base_datos_id,
            'base_id' => null
        ];

        try {
            $base_id = null;
            
            // Validar parámetros según el tipo de carga
            if ($tipo_carga === 'nueva') {
                if (empty($nombre_archivo)) {
                    $resultado['errores'][] = 'El nombre del archivo es requerido para carga nueva';
                    return $resultado;
                }
                
                // Crear nueva base de datos
                $base_data = [
                    'nombre' => $nombre_archivo,
                    'descripcion' => "Base creada desde archivo CSV: {$nombre_archivo}",
                    'creado_por' => $_SESSION['usuario_id'] ?? 'sistema'
                ];
                
                $base_result = $this->base_model->crear($base_data);
                if (!$base_result['success']) {
                    $resultado['errores'][] = 'Error al crear base de datos: ' . $base_result['message'];
                    return $resultado;
                }
                
                $base_id = $base_result['id'];
                $resultado['base_id'] = $base_id;
                $resultado['base_datos_id'] = $base_id;  // También actualizar base_datos_id para consistencia
                error_log("CargaCSVController: Procesando carga nueva - Nombre: {$nombre_archivo}, Base ID: {$base_id}");
                
            } elseif ($tipo_carga === 'existente') {
                if (empty($base_datos_id)) {
                    $resultado['errores'][] = 'El ID de la base de datos es requerido para carga existente';
                    return $resultado;
                }
                
                // Validar que la base de datos existe
                if (!$this->validarBaseDatosExistente($base_datos_id)) {
                    $resultado['errores'][] = 'La base de datos seleccionada no existe';
                    return $resultado;
                }
                
                $base_id = $base_datos_id;
                $resultado['base_id'] = $base_id;
                error_log("CargaCSVController: Procesando carga existente - Base ID: {$base_id}");
            } else {
                $resultado['errores'][] = 'Tipo de carga inválido';
                return $resultado;
            }
            // Verificar que el archivo existe
            if (!file_exists($file_path)) {
                $resultado['errores'][] = 'El archivo no existe';
                return $resultado;
            }

            // Detectar separador si no se proporciona
            if ($separador === null) {
                $separador = $this->detectarSeparador($file_path);
                error_log("CargaCSVController: Separador detectado automáticamente: " . var_export($separador, true));
            } else {
                error_log("CargaCSVController: Usando separador proporcionado: " . var_export($separador, true) . " (hex: " . bin2hex($separador) . ")");
            }

            // Leer el archivo CSV
            $handle = fopen($file_path, 'r');
            if (!$handle) {
                $resultado['errores'][] = 'No se pudo abrir el archivo';
                return $resultado;
            }

            // Leer encabezados con el separador detectado
            $headers = fgetcsv($handle, 10000, $separador);
            if (!$headers) {
                $resultado['errores'][] = 'No se pudieron leer los encabezados del archivo';
                fclose($handle);
                return $resultado;
            }

            // Limpiar y normalizar encabezados (remover espacios extra)
            $headers = array_map(function($header) {
                return trim($header);
            }, $headers);
            
            // Remover BOM (Byte Order Mark) del primer header si existe
            if (!empty($headers[0])) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
                $headers[0] = trim($headers[0]);
            }
            $resultado['total_filas'] = 0;

            // Procesar cada fila con el separador detectado
            while (($row = fgetcsv($handle, 10000, $separador)) !== FALSE) {
                $resultado['total_filas']++;
                
                // Saltar filas vacías
                if (empty(array_filter($row))) {
                    continue;
                }

                // Crear array asociativo
                $row_data = array_combine($headers, $row);
                
                // Procesar titular
                $titular_data = $this->titular_model->procesarDatosCSV($row_data);
                
                // Agregar base_id a los datos del titular
                $titular_data['base_id'] = $base_id;
                
                // Validar datos requeridos
                if (empty($titular_data['id_titular']) || empty($titular_data['nombre_titular'])) {
                    error_log("CargaCSVController: Fila {$resultado['total_filas']} - ID Titular: " . var_export($titular_data['id_titular'] ?? 'NO EXISTE', true));
                    error_log("CargaCSVController: Fila {$resultado['total_filas']} - Nombre: " . var_export($titular_data['nombre_titular'] ?? 'NO EXISTE', true));
                    $resultado['errores'][] = "Fila {$resultado['total_filas']}: Faltan datos requeridos (identificación o nombre)";
                    continue;
                }

                // Lógica de duplicados según el tipo de carga
                $titular_id = null;
                
                if ($tipo_carga === 'nueva') {
                    // Carga nueva: siempre crear nuevos registros (pueden existir en otras bases)
                    $titular_result = $this->titular_model->crear($titular_data);
                    if ($titular_result['success']) {
                        $titular_id = $titular_result['id'];
                        $resultado['clientes_creados']++;
                        error_log("CargaCSVController: Titular creado para base nueva - ID: {$titular_id}, Identificación: {$titular_data['id_titular']}");
                    } else {
                        $resultado['errores'][] = "Fila {$resultado['total_filas']}: Error al crear titular - " . $titular_result['message'];
                        continue;
                    }
                } else if ($tipo_carga === 'existente') {
                    // Carga existente: verificar duplicados solo dentro de la misma base
                    $titular_existente_en_base = $this->verificarTitularEnBase($titular_data['id_titular'], $base_id);
                    
                    if ($titular_existente_en_base) {
                        // Titular ya existe en esta base, usar el existente
                        $titular_id = $titular_existente_en_base['id'];
                        error_log("CargaCSVController: Titular ya existe en base {$base_id} - ID: {$titular_id}");
                    } else {
                        // Crear nuevo titular para esta base
                        $titular_result = $this->titular_model->crear($titular_data);
                        if ($titular_result['success']) {
                            $titular_id = $titular_result['id'];
                            $resultado['clientes_creados']++;
                            error_log("CargaCSVController: Titular creado para base existente - ID: {$titular_id}, Base: {$base_id}");
                        } else {
                            $resultado['errores'][] = "Fila {$resultado['total_filas']}: Error al crear titular - " . $titular_result['message'];
                            continue;
                        }
                    }
                }

                // Procesar factura
                $factura_data = $this->factura_model->procesarDatosCSV($row_data, $titular_id);
                
                // Agregar base_id a los datos de la factura
                $factura_data['base_id'] = $base_id;
                
                // Validar datos de la factura
                if (empty($factura_data['num_factura'])) {
                    $resultado['errores'][] = "Fila {$resultado['total_filas']}: Falta número de factura";
                    continue;
                }

                // Lógica de duplicados de facturas según el tipo de carga
                if ($tipo_carga === 'nueva') {
                    // Carga nueva: siempre crear nuevas facturas (pueden existir en otras bases)
                    $factura_result = $this->factura_model->crear($factura_data);
                    if ($factura_result['success']) {
                        $resultado['contratos_creados']++;
                        error_log("CargaCSVController: Factura creada para base nueva - Número: {$factura_data['num_factura']}");
                    } else {
                        $resultado['errores'][] = "Fila {$resultado['total_filas']}: Error al crear factura - " . $factura_result['message'];
                    }
                } else if ($tipo_carga === 'existente') {
                    // Carga existente: verificar duplicados solo dentro de la misma base
                    $factura_existente_en_base = $this->verificarFacturaEnBase($factura_data['num_factura'], $base_id);
                    
                    if ($factura_existente_en_base) {
                        // Factura ya existe en esta base
                        $resultado['errores'][] = "Fila {$resultado['total_filas']}: La factura {$factura_data['num_factura']} ya existe en esta base";
                        error_log("CargaCSVController: Factura duplicada en base {$base_id} - Número: {$factura_data['num_factura']}");
                    } else {
                        // Crear nueva factura para esta base
                        $factura_result = $this->factura_model->crear($factura_data);
                        if ($factura_result['success']) {
                            $resultado['contratos_creados']++;
                            error_log("CargaCSVController: Factura creada para base existente - Número: {$factura_data['num_factura']}, Base: {$base_id}");
                        } else {
                            $resultado['errores'][] = "Fila {$resultado['total_filas']}: Error al crear factura - " . $factura_result['message'];
                        }
                    }
                }
            }

            fclose($handle);

            // Determinar si el procesamiento fue exitoso
            $resultado['success'] = $resultado['clientes_creados'] > 0 || $resultado['contratos_creados'] > 0;
            
            if ($resultado['success']) {
                if ($tipo_carga === 'nueva') {
                    $resultado['mensaje'] = "Base nueva creada exitosamente. Clientes creados: {$resultado['clientes_creados']}, Contratos creados: {$resultado['contratos_creados']}. Los duplicados entre bases están permitidos.";
                } else {
                    $resultado['mensaje'] = "Datos añadidos a la base existente. Clientes creados: {$resultado['clientes_creados']}, Contratos creados: {$resultado['contratos_creados']}. Los duplicados dentro de la misma base fueron evitados.";
                }
                
                // Registrar en historial
                $this->registrarHistorialCarga($tipo_carga, $resultado, $base_id);
            } else {
                $resultado['mensaje'] = "No se pudieron procesar los datos del archivo";
                
                // Registrar error en historial
                $this->registrarHistorialCarga($tipo_carga, $resultado, $base_id, false);
            }
            
            // Agregar información sobre el tipo de carga
            $resultado['tipo_carga_procesada'] = $tipo_carga;
            $resultado['total_errores'] = count($resultado['errores']);

        } catch (Exception $e) {
            $resultado['errores'][] = 'Error general: ' . $e->getMessage();
            $resultado['mensaje'] = 'Error durante el procesamiento del archivo';
        }

        return $resultado;
    }

    /**
     * Validar archivo CSV antes del procesamiento
     * @param string $file_path Ruta del archivo CSV
     * @param string $separador Separador del CSV (opcional, se detecta si no se proporciona)
     * @return array Resultado de la validación
     */
    public function validarCSV($file_path, $separador = null) {
        $resultado = [
            'success' => false,
            'errores' => [],
            'warnings' => [],
            'info' => []
        ];

        try {
            if (!file_exists($file_path)) {
                $resultado['errores'][] = 'El archivo no existe';
                return $resultado;
            }

            // Detectar separador si no se proporciona
            if ($separador === null) {
                $separador = $this->detectarSeparador($file_path);
            }
            
            $handle = fopen($file_path, 'r');
            if (!$handle) {
                $resultado['errores'][] = 'No se pudo abrir el archivo';
                return $resultado;
            }

            // Leer encabezados con el separador detectado
            $headers = fgetcsv($handle, 10000, $separador);
            if (!$headers) {
                $resultado['errores'][] = 'No se pudieron leer los encabezados';
                fclose($handle);
                return $resultado;
            }

            // Normalizar encabezados (remover espacios extra y BOM)
            $headers_normalizados = [];
            foreach ($headers as $index => $header) {
                $header_limpio = trim($header);
                // Remover BOM del primer header si existe
                if ($index === 0) {
                    $header_limpio = preg_replace('/^\xEF\xBB\xBF/', '', $header_limpio);
                    $header_limpio = trim($header_limpio);
                }
                $headers_normalizados[] = $header_limpio;
            }
            $headers = $headers_normalizados;
            
            // Verificar encabezados requeridos según el nuevo formato
            $headers_requeridos = [
                'ID TITULAR', 'NOMBRE TITULAR', 'TELEFONO 1 TITULAR',
                'ID CODEUDOR 1', 'NOMBRE CODEUDOR 1', 'TELEFONO CODEUDOR 1',
                'NUM_FACTURA', 'DIAS_MORA', 'RANGO EDAD',
                'TOTAL_CARTERA', 'ESTADO_ACTUAL', 'CIUDAD_ESTACION'
            ];

            $headers_faltantes = [];
            foreach ($headers_requeridos as $header) {
                if (!in_array($header, $headers)) {
                    $headers_faltantes[] = $header;
                }
            }

            if (!empty($headers_faltantes)) {
                $resultado['errores'][] = 'Faltan encabezados requeridos: ' . implode(', ', $headers_faltantes);
            }

            // Contar filas con el separador detectado
            $total_filas = 0;
            $filas_vacias = 0;
            while (($row = fgetcsv($handle, 10000, $separador)) !== FALSE) {
                $total_filas++;
                if (empty(array_filter($row))) {
                    $filas_vacias++;
                }
            }

            fclose($handle);

            $resultado['info'][] = "Total de filas: {$total_filas}";
            $resultado['info'][] = "Filas vacías: {$filas_vacias}";
            $resultado['info'][] = "Filas con datos: " . ($total_filas - $filas_vacias);

            if (empty($resultado['errores'])) {
                $resultado['success'] = true;
                $resultado['info'][] = 'Archivo válido para procesamiento';
            }

        } catch (Exception $e) {
            $resultado['errores'][] = 'Error durante la validación: ' . $e->getMessage();
        }

        return $resultado;
    }

    /**
     * Previsualizar archivo CSV
     * @param string $file_path Ruta del archivo CSV
     * @param string $separador Separador del CSV (opcional, se detecta si no se proporciona)
     * @return array Resultado de la previsualización
     */
    public function previsualizarCSV($file_path, $separador = null) {
        $resultado = [
            'success' => false,
            'mensaje' => '',
            'headers' => [],
            'preview_data' => [],
            'info' => [],
            'errores' => []
        ];

        try {
            // Verificar que el archivo existe
            if (!file_exists($file_path)) {
                $resultado['errores'][] = 'El archivo no existe';
                return $resultado;
            }

            // Detectar separador si no se proporciona
            if ($separador === null) {
                $separador = $this->detectarSeparador($file_path);
            }

            // Leer el archivo CSV
            $handle = fopen($file_path, 'r');
            if (!$handle) {
                $resultado['errores'][] = 'No se pudo abrir el archivo';
                return $resultado;
            }

            // Leer encabezados con el separador detectado
            $headers = fgetcsv($handle, 10000, $separador);
            if (!$headers) {
                $resultado['errores'][] = 'No se pudieron leer los encabezados del archivo';
                fclose($handle);
                return $resultado;
            }

            // Limpiar y normalizar encabezados (remover espacios extra)
            $headers = array_map(function($header) {
                return trim($header);
            }, $headers);
            
            // Remover BOM (Byte Order Mark) del primer header si existe
            if (!empty($headers[0])) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
                $headers[0] = trim($headers[0]);
            }

            $resultado['headers'] = $headers;

            // Leer las primeras 10 filas para previsualización con el separador detectado
            $preview_data = [];
            $row_count = 0;
            $max_preview_rows = 10;

            while (($row = fgetcsv($handle, 10000, $separador)) !== FALSE && $row_count < $max_preview_rows) {
                // Saltar filas vacías
                if (!empty(array_filter($row))) {
                    $preview_data[] = $row;
                    $row_count++;
                }
            }

            fclose($handle);

            $resultado['preview_data'] = $preview_data;
            $resultado['success'] = true;
            $resultado['mensaje'] = "Se previsualizaron {$row_count} filas del archivo CSV";

            // Agregar información del archivo
            $resultado['info'][] = "Total de encabezados: " . count($headers);
            $resultado['info'][] = "Filas previsualizadas: {$row_count}";
            $resultado['info'][] = "Encabezados encontrados: " . implode(', ', $headers);

            // Verificar encabezados requeridos según el nuevo formato
            $headers_requeridos = [
                'ID TITULAR', 'NOMBRE TITULAR', 'TELEFONO 1 TITULAR',
                'ID CODEUDOR 1', 'NOMBRE CODEUDOR 1', 'TELEFONO CODEUDOR 1',
                'NUM_FACTURA', 'DIAS_MORA', 'RANGO EDAD',
                'TOTAL_CARTERA', 'ESTADO_ACTUAL', 'CIUDAD_ESTACION'
            ];

            $headers_faltantes = [];
            foreach ($headers_requeridos as $header) {
                if (!in_array($header, $headers)) {
                    $headers_faltantes[] = $header;
                }
            }

            if (!empty($headers_faltantes)) {
                $resultado['warnings'][] = 'Faltan encabezados requeridos: ' . implode(', ', $headers_faltantes);
            } else {
                $resultado['info'][] = 'Todos los encabezados requeridos están presentes';
            }

        } catch (Exception $e) {
            $resultado['errores'][] = 'Error general: ' . $e->getMessage();
            $resultado['mensaje'] = 'Error durante la previsualización del archivo';
        }

        return $resultado;
    }

    /**
     * Obtener estadísticas de la carga
     * @return array
     */
    public function obtenerEstadisticas() {
        $titular_stats = $this->titular_model->obtenerEstadisticas();
        $factura_stats = $this->factura_model->obtenerEstadisticas();

        return [
            'clientes' => $titular_stats, // Compatibilidad con código anterior
            'contratos' => $factura_stats // Compatibilidad con código anterior
        ];
    }

    /**
     * Verificar si un cliente existe en una base específica
     * @param string $identificacion Identificación del cliente
     * @param string $base_datos_id ID de la base de datos
     * @return array|false Datos del cliente si existe, false si no
     */
    private function verificarTitularEnBase($id_titular, $base_id) {
        try {
            $conn = getDBConnection();
            
            $query = "SELECT * FROM titular 
                      WHERE id_titular = :id_titular 
                      AND base_id = :base_id";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':id_titular', $id_titular);
            $stmt->bindParam(':base_id', $base_id);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                error_log("CargaCSVController: Titular encontrado en base {$base_id} - ID: {$result['id']}, Identificación: {$id_titular}");
            }
            
            return $result ?: false;
            
        } catch (Exception $e) {
            error_log("CargaCSVController: Error verificando cliente en base: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verificar si un contrato existe en una base específica
     * @param string $contrato_numero Número del contrato
     * @param string $base_datos_id ID de la base de datos
     * @return array|false Datos del contrato si existe, false si no
     */
    private function verificarFacturaEnBase($num_factura, $base_id) {
        try {
            $conn = getDBConnection();
            
            $query = "SELECT f.* FROM factura f
                      INNER JOIN titular t ON f.id_titular = t.id
                      WHERE f.num_factura = :num_factura 
                      AND f.base_id = :base_id";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':num_factura', $num_factura);
            $stmt->bindParam(':base_id', $base_id);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                error_log("CargaCSVController: Factura encontrada en base {$base_id} - Número: {$num_factura}");
            }
            
            return $result ?: false;
            
        } catch (Exception $e) {
            error_log("CargaCSVController: Error verificando contrato en base: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Validar que una base de datos existe
     * @param string $base_datos_id ID de la base de datos
     * @return bool True si existe, false si no
     */
    private function validarBaseDatosExistente($base_datos_id) {
        try {
            $conn = getDBConnection();
            
            // Verificar si existe una base de datos con ese ID
            // Verificar base usando bases_clientes
            $query = "SELECT COUNT(*) as count FROM bases_clientes WHERE id = :base_id";
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':fecha_carga', $base_datos_id);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $existe = $result['count'] > 0;
            
            error_log("CargaCSVController: Validando base de datos {$base_datos_id} - Existe: " . ($existe ? 'Sí' : 'No'));
            
            return $existe;
            
        } catch (Exception $e) {
            error_log("CargaCSVController: Error validando base de datos: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener estadísticas de una base de datos
     * @param string $base_datos_id ID de la base de datos
     * @return array Estadísticas de la base
     */
    public function obtenerEstadisticasBase($base_datos_id) {
        try {
            $conn = getDBConnection();
            
            $query = "SELECT 
                        COUNT(*) as total_clientes,
                        COUNT(CASE WHEN estado = 'activo' THEN 1 END) as clientes_activos,
                        MIN(fecha_creacion) as fecha_creacion
                      FROM titular 
                      WHERE base_id = :base_id";
            
            $stmt = $conn->prepare($query);
            $stmt->bindParam(':base_id', $base_datos_id);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            return [
                'success' => true,
                'total_clientes' => $result['total_clientes'] ?? 0,
                'clientes_activos' => $result['clientes_activos'] ?? 0,
                'fecha_creacion' => $result['fecha_creacion'] ?? null
            ];
            
        } catch (Exception $e) {
            error_log("CargaCSVController: Error obteniendo estadísticas: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Registrar actividad de carga en historial
     * @param string $tipo_carga
     * @param array $resultado
     * @param int $base_id
     * @param bool $exitoso
     */
    private function registrarHistorialCarga($tipo_carga, $resultado, $base_id, $exitoso = true) {
        try {
            $descripcion = $exitoso 
                ? "Carga CSV exitosa: {$resultado['clientes_creados']} clientes, {$resultado['contratos_creados']} contratos"
                : "Error en carga CSV: " . implode(', ', $resultado['errores']);
            
            $historial_data = [
                'tipo_actividad' => 'carga_csv',
                'descripcion' => $descripcion,
                'archivo_tarea' => $resultado['nombre_archivo'] ?? 'Archivo CSV',
                'usuario_id' => $_SESSION['usuario_id'] ?? 'sistema',
                'base_id' => $base_id,
                'estado' => $exitoso ? 'exitoso' : 'error',
                'detalles' => json_encode([
                    'tipo_carga' => $tipo_carga,
                    'total_filas' => $resultado['total_filas'],
                    'clientes_creados' => $resultado['clientes_creados'],
                    'contratos_creados' => $resultado['contratos_creados'],
                    'errores' => $resultado['errores']
                ])
            ];
            
            $this->historial_model->registrar($historial_data);
        } catch (Exception $e) {
            error_log("CargaCSVController: Error registrando historial: " . $e->getMessage());
        }
    }
}
?>
