<?php
require_once 'config.php';
require_once 'models/Cliente.php';
require_once 'models/Contrato.php';
require_once 'models/BaseCliente.php';
require_once 'models/Historial.php';

/**
 * Controlador optimizado para carga masiva de archivos CSV
 * Soporta archivos de más de 1 millón de registros con procesamiento por lotes
 */
class CargaCSVControllerMasivo {
    private $cliente_model;
    private $contrato_model;
    private $base_model;
    private $historial_model;
    private $batch_size = 5000; // Procesar en lotes de 5000 registros
    private $max_memory_per_batch = 128 * 1024 * 1024; // 128MB por lote

    public function __construct() {
        $this->cliente_model = new Cliente();
        $this->contrato_model = new Contrato();
        $this->base_model = new BaseCliente();
        $this->historial_model = new Historial();
        
        // Configurar límites de PHP para archivos grandes
        ini_set('memory_limit', '1024M'); // 1GB
        ini_set('max_execution_time', 0); // Sin límite de tiempo
        ini_set('post_max_size', '2G');
        ini_set('upload_max_filesize', '2G');
        
        // Optimizar conexión PDO
        $conn = getDBConnection();
        $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false); // Desactivar emulación
        $conn->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false); // Sin buffer para lotes grandes
    }

    /**
     * Detectar el separador del archivo CSV
     * @param string $file_path Ruta del archivo
     * @return string Separador detectado (',' o ';' o '\t' o '|')
     */
    private function detectarSeparador($file_path) {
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
     * Procesar archivo CSV por chunks (para archivos muy grandes)
     * @param string $file_path Ruta del archivo CSV
     * @param string $tipo_carga Tipo de carga: 'nueva' o 'existente'
     * @param string $nombre_archivo Nombre del archivo
     * @param string $base_datos_id ID de la base de datos
     * @param int $offset Línea desde la cual empezar (para chunks)
     * @param int $chunk_size Tamaño del chunk a procesar
     * @param string $separador Separador del CSV (opcional, se detecta si no se proporciona)
     * @return array Resultado del procesamiento
     */
    public function procesarChunk($file_path, $tipo_carga = 'nueva', $nombre_archivo = '', $base_datos_id = '', $offset = 0, $chunk_size = 50000, $separador = null) {
        $resultado = [
            'success' => false,
            'total_procesadas' => 0,
            'clientes_creados' => 0,
            'contratos_creados' => 0,
            'errores' => [],
            'mensaje' => '',
            'siguiente_offset' => 0,
            'finalizado' => false
        ];

        try {
            // Obtener o crear base_id
            $base_id = $this->obtenerOcrearBase($tipo_carga, $nombre_archivo, $base_datos_id);
            if (!$base_id) {
                $resultado['errores'][] = 'Error al obtener o crear base de datos';
                return $resultado;
            }

            if (!file_exists($file_path)) {
                $resultado['errores'][] = 'El archivo no existe';
                return $resultado;
            }

            // Detectar separador si no se proporciona
            if ($separador === null) {
                $separador = $this->detectarSeparador($file_path);
            }

            // Leer archivo línea por línea (eficiente en memoria)
            $handle = fopen($file_path, 'r');
            if (!$handle) {
                $resultado['errores'][] = 'No se pudo abrir el archivo';
                return $resultado;
            }

            // Saltar hasta el offset si es necesario
            if ($offset > 0) {
                $linea_actual = 0;
                while ($linea_actual < $offset && ($line = fgets($handle)) !== false) {
                    $linea_actual++;
                }
            }

            // Leer encabezados si es la primera vez (offset = 0)
            $headers = null;
            if ($offset === 0) {
                $headers_line = fgetcsv($handle, 0, $separador);
                if (!$headers_line) {
                    fclose($handle);
                    $resultado['errores'][] = 'No se pudieron leer los encabezados';
                    return $resultado;
                }
                // Normalizar encabezados (remover espacios extra)
                $headers = array_map(function($header) {
                    return trim($header);
                }, $headers_line);
                if (!empty($headers[0])) {
                    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
                    $headers[0] = trim($headers[0]);
                }
            } else {
                // Cargar headers desde sesión o archivo temporal
                $headers = $this->cargarHeaders($file_path);
            }

            // Preparar lotes
            $clientes_batch = [];
            $contratos_batch = [];
            $map_cliente_id = []; // Mapeo temporal ID nuevo -> ID real

            // Procesar chunk
            $lineas_procesadas = 0;
            $total_chunk = 0;

            while (($row = fgetcsv($handle, 0, $separador)) !== FALSE && $total_chunk < $chunk_size) {
                $total_chunk++;
                
                // Saltar filas vacías
                if (empty(array_filter($row))) {
                    continue;
                }

                // Validar que la fila tiene suficientes columnas
                if (count($row) < count($headers)) {
                    continue;
                }

                try {
                    // Crear array asociativo
                    $row_data = array_combine($headers, $row);
                    
                    // Procesar cliente
                    $cliente_data = $this->cliente_model->procesarDatosCSV($row_data);
                    $cliente_data['base_id'] = $base_id;

                    // Validar datos requeridos
                    if (empty($cliente_data['identificacion']) || empty($cliente_data['nombre_completo'])) {
                        $resultado['errores'][] = "Fila " . ($offset + $total_chunk) . ": Faltan datos requeridos";
                        continue;
                    }

                    // Agregar a lote de clientes
                    $cliente_temp_id = 'temp_' . count($clientes_batch);
                    $clientes_batch[] = [
                        'data' => $cliente_data,
                        'temp_id' => $cliente_temp_id
                    ];

                    // Procesar contrato
                    $contrato_data = $this->contrato_model->procesarDatosCSV($row_data, $cliente_temp_id);
                    $contrato_data['base_id'] = $base_id;

                    // Validar contrato
                    if (!empty($contrato_data['contrato'])) {
                        $contratos_batch[] = [
                            'data' => $contrato_data,
                            'cliente_temp_id' => $cliente_temp_id
                        ];
                    }

                    // Procesar lote cuando alcance el tamaño
                    if (count($clientes_batch) >= $this->batch_size) {
                        $resultado_lote = $this->procesarLote($clientes_batch, $contratos_batch, $base_id, $map_cliente_id);
                        $resultado['clientes_creados'] += $resultado_lote['clientes'];
                        $resultado['contratos_creados'] += $resultado_lote['contratos'];
                        $resultado['errores'] = array_merge($resultado['errores'], $resultado_lote['errores']);
                        
                        // Limpiar lotes
                        $clientes_batch = [];
                        $contratos_batch = [];
                        
                        // Liberar memoria
                        if (memory_get_usage() > $this->max_memory_per_batch) {
                            gc_collect_cycles();
                        }
                    }

                    $lineas_procesadas++;

                } catch (Exception $e) {
                    $resultado['errores'][] = "Fila " . ($offset + $total_chunk) . ": " . $e->getMessage();
                }
            }

            // Procesar lote final
            if (!empty($clientes_batch)) {
                $resultado_lote = $this->procesarLote($clientes_batch, $contratos_batch, $base_id, $map_cliente_id);
                $resultado['clientes_creados'] += $resultado_lote['clientes'];
                $resultado['contratos_creados'] += $resultado_lote['contratos'];
                $resultado['errores'] = array_merge($resultado['errores'], $resultado_lote['errores']);
            }

            // Calcular siguiente offset
            $resultado['siguiente_offset'] = $offset + $total_chunk;
            $resultado['total_procesadas'] = $lineas_procesadas;
            
            // Verificar si es el final del archivo
            $resultado['finalizado'] = feof($handle);
            
            fclose($handle);

            // Guardar headers para siguiente chunk
            if (!$resultado['finalizado'] && $headers) {
                $this->guardarHeaders($file_path, $headers);
            }

            $resultado['success'] = $resultado['clientes_creados'] > 0 || $resultado['contratos_creados'] > 0;

        } catch (Exception $e) {
            $resultado['errores'][] = 'Error general: ' . $e->getMessage();
            error_log("CargaCSVControllerMasivo Error: " . $e->getMessage());
        }

        return $resultado;
    }

    /**
     * Procesar lote de clientes y contratos usando INSERT múltiple
     */
    private function procesarLote($clientes_batch, $contratos_batch, $base_id, &$map_cliente_id) {
        $resultado = [
            'clientes' => 0,
            'contratos' => 0,
            'errores' => []
        ];

        $conn = getDBConnection();
        
        try {
            $conn->beginTransaction();

            // Insertar clientes usando INSERT múltiple (mucho más rápido)
            if (!empty($clientes_batch)) {
                $clientes_insertados = $this->insertarClientesBatch($conn, $clientes_batch, $base_id, $map_cliente_id);
                $resultado['clientes'] = $clientes_insertados;
            }

            // Actualizar IDs de clientes en contratos
            foreach ($contratos_batch as &$contrato_item) {
                $temp_id = $contrato_item['cliente_temp_id'];
                if (isset($map_cliente_id[$temp_id])) {
                    $contrato_item['data']['id_cliente'] = $map_cliente_id[$temp_id];
                }
            }

            // Insertar contratos usando INSERT múltiple
            if (!empty($contratos_batch)) {
                $contratos_insertados = $this->insertarContratosBatch($conn, $contratos_batch, $base_id);
                $resultado['contratos'] = $contratos_insertados;
            }

            $conn->commit();

        } catch (Exception $e) {
            $conn->rollBack();
            $resultado['errores'][] = 'Error en lote: ' . $e->getMessage();
            error_log("Error procesando lote: " . $e->getMessage());
        }

        return $resultado;
    }

    /**
     * Insertar múltiples clientes en una sola query (INSERT múltiple)
     */
    private function insertarClientesBatch($conn, $clientes_batch, $base_id, &$map_cliente_id) {
        $insertados = 0;
        
        try {
            // Construir query INSERT múltiple
            $values = [];
            $params = [];
            $param_count = 0;

            foreach ($clientes_batch as $item) {
                $cliente = $item['data'];
                $values[] = "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $params[] = $base_id;
                $params[] = $cliente['tipo_identificacion'] ?? '';
                $params[] = $cliente['identificacion'];
                $params[] = $cliente['nombre_completo'];
                $params[] = $cliente['ciudad'] ?? '';
                $params[] = $cliente['tel1'] ?? null;
                $params[] = $cliente['tel2'] ?? null;
                $params[] = $cliente['tel3'] ?? null;
                $params[] = $cliente['tel4'] ?? null;
                $params[] = $cliente['email'] ?? null;
            }

            $query = "INSERT INTO clientes 
                     (base_id, `TIPO DE IDENTIFICACION`, `IDENTIFICACION`, `NOMBRE CONTRATANTE`, `CIUDAD`, 
                      `TEL 1`, `TEL 2`, `TEL 3`, `TEL 4`, `EMAIL CONTRATANTE`) 
                     VALUES " . implode(', ', $values);

            $stmt = $conn->prepare($query);
            $stmt->execute($params);

            // Obtener IDs insertados
            $first_id = $conn->lastInsertId();
            foreach ($clientes_batch as $index => $item) {
                $map_cliente_id[$item['temp_id']] = $first_id + $index;
                $insertados++;
            }

        } catch (PDOException $e) {
            // Si falla el INSERT múltiple, intentar uno por uno (más lento pero más seguro)
            error_log("INSERT múltiple falló, usando inserción individual: " . $e->getMessage());
            return $this->insertarClientesUnoPorUno($conn, $clientes_batch, $base_id, $map_cliente_id);
        }

        return $insertados;
    }

    /**
     * Insertar clientes uno por uno (fallback)
     */
    private function insertarClientesUnoPorUno($conn, $clientes_batch, $base_id, &$map_cliente_id) {
        $insertados = 0;
        $query = "INSERT INTO clientes 
                 (base_id, `TIPO DE IDENTIFICACION`, `IDENTIFICACION`, `NOMBRE CONTRATANTE`, `CIUDAD`, 
                  `TEL 1`, `TEL 2`, `TEL 3`, `TEL 4`, `EMAIL CONTRATANTE`) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($query);

        foreach ($clientes_batch as $item) {
            $cliente = $item['data'];
            try {
                $stmt->execute([
                    $base_id,
                    $cliente['tipo_identificacion'] ?? '',
                    $cliente['identificacion'],
                    $cliente['nombre_completo'],
                    $cliente['ciudad'] ?? '',
                    $cliente['tel1'] ?? null,
                    $cliente['tel2'] ?? null,
                    $cliente['tel3'] ?? null,
                    $cliente['tel4'] ?? null,
                    $cliente['email'] ?? null
                ]);
                $map_cliente_id[$item['temp_id']] = $conn->lastInsertId();
                $insertados++;
            } catch (PDOException $e) {
                // Ignorar duplicados u otros errores específicos
                error_log("Error insertando cliente: " . $e->getMessage());
            }
        }

        return $insertados;
    }

    /**
     * Insertar múltiples contratos en una sola query
     */
    private function insertarContratosBatch($conn, $contratos_batch, $base_id) {
        $insertados = 0;
        
        try {
            $values = [];
            $params = [];

            foreach ($contratos_batch as $item) {
                $contrato = $item['data'];
                if (!isset($contrato['id_cliente']) || empty($contrato['id_cliente'])) {
                    continue; // Saltar si no tiene cliente válido
                }
                $values[] = "(?, ?, ?, ?, ?, ?, ?, ?)";
                $params[] = $contrato['contrato'];
                $params[] = $contrato['id_cliente'];
                $params[] = $base_id;
                $params[] = $contrato['modalidad_pago'] ?? 'mensual';
                $params[] = $contrato['franja'] ?? '';
                $params[] = $contrato['dias_mora'] ?? 0;
                $params[] = $contrato['edad_mora'] ?? '0-30';
                $params[] = $contrato['total_cartera'] ?? 0.00;
            }

            if (empty($values)) {
                return 0;
            }

            $query = "INSERT INTO contratos 
                     (`CONTRATO`, `ID_CLIENTE`, base_id, `MODALIDAD DE PAGO`, `FRANJA`, 
                      `DIAS EN MORA`, `EDAD MORA`, `TOTAL CARTERA`) 
                     VALUES " . implode(', ', $values);

            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $insertados = count($values);

        } catch (PDOException $e) {
            error_log("Error en INSERT múltiple de contratos: " . $e->getMessage());
            // Fallback a inserción individual si es necesario
        }

        return $insertados;
    }

    /**
     * Obtener o crear base de datos
     */
    private function obtenerOcrearBase($tipo_carga, $nombre_archivo, $base_datos_id) {
        if ($tipo_carga === 'nueva') {
            $base_data = [
                'nombre' => $nombre_archivo,
                'descripcion' => "Base creada desde archivo CSV: {$nombre_archivo}",
                'creado_por' => $_SESSION['usuario_id'] ?? 'sistema'
            ];
            $base_result = $this->base_model->crear($base_data);
            return $base_result['success'] ? $base_result['id'] : null;
        } else {
            return $base_datos_id;
        }
    }

    /**
     * Guardar headers temporalmente
     */
    private function guardarHeaders($file_path, $headers) {
        $temp_file = sys_get_temp_dir() . '/csv_headers_' . md5($file_path) . '.txt';
        file_put_contents($temp_file, json_encode($headers));
    }

    /**
     * Cargar headers desde archivo temporal
     */
    private function cargarHeaders($file_path) {
        $temp_file = sys_get_temp_dir() . '/csv_headers_' . md5($file_path) . '.txt';
        if (file_exists($temp_file)) {
            return json_decode(file_get_contents($temp_file), true);
        }
        return null;
    }
}

?>

