<?php
require_once 'config.php';
require_once 'models/Cliente.php';
require_once 'models/Contrato.php';

class CargaCSVControllerOptimizado {
    private $cliente_model;
    private $contrato_model;
    private $batch_size = 1000; // Procesar en lotes de 1000 registros
    private $max_execution_time = 300; // 5 minutos máximo

    public function __construct() {
        $this->cliente_model = new Cliente();
        $this->contrato_model = new Contrato();
        
        // Aumentar límites para archivos masivos
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', $this->max_execution_time);
    }

    /**
     * Procesar archivo CSV de manera optimizada para archivos masivos
     * @param string $file_path Ruta del archivo CSV
     * @return array Resultado del procesamiento
     */
    public function procesarCSVMasivo($file_path) {
        $resultado = [
            'success' => false,
            'total_filas' => 0,
            'clientes_creados' => 0,
            'contratos_creados' => 0,
            'errores' => [],
            'mensaje' => '',
            'tiempo_procesamiento' => 0,
            'velocidad' => 0
        ];

        $inicio_tiempo = microtime(true);

        try {
            // Verificar que el archivo existe
            if (!file_exists($file_path)) {
                $resultado['errores'][] = 'El archivo no existe';
                return $resultado;
            }

            // Abrir archivo
            $handle = fopen($file_path, 'r');
            if (!$handle) {
                $resultado['errores'][] = 'No se pudo abrir el archivo';
                return $resultado;
            }

            // Leer encabezados
            $headers = fgetcsv($handle, 1000, ',');
            if (!$headers) {
                $resultado['errores'][] = 'No se pudieron leer los encabezados del archivo';
                fclose($handle);
                return $resultado;
            }

            // Limpiar y normalizar encabezados
            $headers = array_map('trim', $headers);
            
            // Remover BOM del primer header si existe
            if (!empty($headers[0])) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
                $headers[0] = trim($headers[0]);
            }

            // Verificar encabezados requeridos
            $headers_requeridos = [
                'CONTRATO', 'TIPO DOCUMENTO', 'IDENTIFICACION', 'NOMBRE CONTRATANTE', 
                'CIUDAD', 'TEL1', 'TEL2', 'TEL3', 'TEL4', 'EMAIL CONTRATANTE',
                'MODALIDAD DE PAGO', 'FRANJA', 'DIAS EN MORA', 'EDAD MORA', 'TOTAL CARTERA'
            ];

            $headers_faltantes = [];
            foreach ($headers_requeridos as $header) {
                if (!in_array($header, $headers)) {
                    $headers_faltantes[] = $header;
                }
            }

            if (!empty($headers_faltantes)) {
                $resultado['errores'][] = 'Faltan encabezados requeridos: ' . implode(', ', $headers_faltantes);
                fclose($handle);
                return $resultado;
            }

            // Arrays para procesamiento por lotes
            $clientes_batch = [];
            $contratos_batch = [];
            $clientes_existentes = [];
            $contratos_existentes = [];

            // Pre-cargar clientes y contratos existentes para evitar consultas repetidas
            $this->precargarExistentes($clientes_existentes, $contratos_existentes);

            // Procesar archivo por lotes
            $fila_actual = 0;
            while (($row = fgetcsv($handle, 1000, ',')) !== FALSE) {
                $fila_actual++;
                
                // Saltar filas vacías
                if (empty(array_filter($row))) {
                    continue;
                }

                // Crear array asociativo
                $row_data = array_combine($headers, $row);
                
                // Procesar cliente
                $cliente_data = $this->cliente_model->procesarDatosCSV($row_data);
                
                // Validar datos requeridos del cliente
                if (empty($cliente_data['identificacion']) || empty($cliente_data['nombre_completo'])) {
                    $resultado['errores'][] = "Fila $fila_actual: Faltan datos requeridos (identificación o nombre)";
                    continue;
                }

                // Verificar si el cliente ya existe
                $cliente_id = null;
                if (isset($clientes_existentes[$cliente_data['identificacion']])) {
                    $cliente_id = $clientes_existentes[$cliente_data['identificacion']];
                } else {
                    // Agregar a lote de clientes para insertar
                    $clientes_batch[] = $cliente_data;
                    $cliente_id = 'nuevo_' . count($clientes_batch); // ID temporal
                }

                // Procesar contrato
                $contrato_data = $this->contrato_model->procesarDatosCSV($row_data, $cliente_id);
                
                // Validar datos del contrato
                if (empty($contrato_data['contrato'])) {
                    $resultado['errores'][] = "Fila $fila_actual: Falta número de contrato";
                    continue;
                }

                // Verificar si el contrato ya existe
                if (!isset($contratos_existentes[$contrato_data['contrato']])) {
                    $contratos_batch[] = $contrato_data;
                } else {
                    $resultado['errores'][] = "Fila $fila_actual: El contrato {$contrato_data['contrato']} ya existe";
                }

                // Procesar lote cuando alcance el tamaño definido
                if (count($clientes_batch) >= $this->batch_size) {
                    $this->procesarLote($clientes_batch, $contratos_batch, $clientes_existentes, $contratos_existentes, $resultado);
                    $clientes_batch = [];
                    $contratos_batch = [];
                }

                // Mostrar progreso cada 10,000 filas
                if ($fila_actual % 10000 == 0) {
                    echo "Procesadas $fila_actual filas...\n";
                }
            }

            // Procesar lote final
            if (!empty($clientes_batch)) {
                $this->procesarLote($clientes_batch, $contratos_batch, $clientes_existentes, $contratos_existentes, $resultado);
            }

            fclose($handle);

            // Calcular métricas finales
            $tiempo_total = microtime(true) - $inicio_tiempo;
            $resultado['tiempo_procesamiento'] = round($tiempo_total, 2);
            $resultado['velocidad'] = round($fila_actual / $tiempo_total, 0);
            $resultado['total_filas'] = $fila_actual;

            // Determinar si el procesamiento fue exitoso
            $resultado['success'] = $resultado['clientes_creados'] > 0 || $resultado['contratos_creados'] > 0;
            
            if ($resultado['success']) {
                $resultado['mensaje'] = "Procesamiento completado. Clientes creados: {$resultado['clientes_creados']}, Contratos creados: {$resultado['contratos_creados']}";
            } else {
                $resultado['mensaje'] = "No se pudieron procesar los datos del archivo";
            }

        } catch (Exception $e) {
            $resultado['errores'][] = 'Error general: ' . $e->getMessage();
            $resultado['mensaje'] = 'Error durante el procesamiento del archivo';
        }

        return $resultado;
    }

    /**
     * Pre-cargar clientes y contratos existentes para optimizar consultas
     */
    private function precargarExistentes(&$clientes_existentes, &$contratos_existentes) {
        try {
            $pdo = getDBConnection();
            
            // Cargar clientes existentes
            $stmt = $pdo->query("SELECT id, `IDENTIFICACION` FROM clientes");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $clientes_existentes[$row['IDENTIFICACION']] = $row['id'];
            }
            
            // Cargar contratos existentes
            $stmt = $pdo->query("SELECT `CONTRATO` FROM contratos");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $contratos_existentes[$row['CONTRATO']] = true;
            }
            
        } catch (Exception $e) {
            error_log("Error al pre-cargar existentes: " . $e->getMessage());
        }
    }

    /**
     * Procesar un lote de clientes y contratos
     */
    private function procesarLote($clientes_batch, $contratos_batch, &$clientes_existentes, &$contratos_existentes, &$resultado) {
        try {
            $pdo = getDBConnection();
            $pdo->beginTransaction();

            // Insertar clientes en lote
            if (!empty($clientes_batch)) {
                $clientes_insertados = $this->insertarClientesLote($pdo, $clientes_batch, $clientes_existentes);
                $resultado['clientes_creados'] += $clientes_insertados;
            }

            // Actualizar IDs de clientes en contratos
            foreach ($contratos_batch as &$contrato) {
                if (strpos($contrato['id_cliente'], 'nuevo_') === 0) {
                    $indice = (int)str_replace('nuevo_', '', $contrato['id_cliente']) - 1;
                    if (isset($clientes_batch[$indice])) {
                        $identificacion = $clientes_batch[$indice]['identificacion'];
                        if (isset($clientes_existentes[$identificacion])) {
                            $contrato['id_cliente'] = $clientes_existentes[$identificacion];
                        }
                    }
                }
            }

            // Insertar contratos en lote
            if (!empty($contratos_batch)) {
                $contratos_insertados = $this->insertarContratosLote($pdo, $contratos_batch, $contratos_existentes);
                $resultado['contratos_creados'] += $contratos_insertados;
            }

            $pdo->commit();

        } catch (Exception $e) {
            $pdo->rollback();
            $resultado['errores'][] = 'Error en lote: ' . $e->getMessage();
        }
    }

    /**
     * Insertar clientes en lote
     */
    private function insertarClientesLote($pdo, $clientes_batch, &$clientes_existentes) {
        $insertados = 0;
        
        foreach ($clientes_batch as $cliente_data) {
            // Verificar si ya existe
            if (isset($clientes_existentes[$cliente_data['identificacion']])) {
                continue;
            }

            $query = "INSERT INTO clientes 
                     (`TIPO DE IDENTIFICACION`, `IDENTIFICACION`, `NOMBRE CONTRATANTE`, `CIUDAD`, 
                      `TEL 1`, `TEL 2`, `TEL 3`, `TEL 4`, `EMAIL CONTRATANTE`) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmt = $pdo->prepare($query);
            $result = $stmt->execute([
                $cliente_data['tipo_identificacion'],
                $cliente_data['identificacion'],
                $cliente_data['nombre_completo'],
                $cliente_data['ciudad'],
                $cliente_data['tel1'],
                $cliente_data['tel2'],
                $cliente_data['tel3'],
                $cliente_data['tel4'],
                $cliente_data['email']
            ]);

            if ($result) {
                $cliente_id = $pdo->lastInsertId();
                $clientes_existentes[$cliente_data['identificacion']] = $cliente_id;
                $insertados++;
            }
        }

        return $insertados;
    }

    /**
     * Insertar contratos en lote
     */
    private function insertarContratosLote($pdo, $contratos_batch, &$contratos_existentes) {
        $insertados = 0;
        
        foreach ($contratos_batch as $contrato_data) {
            // Verificar si ya existe
            if (isset($contratos_existentes[$contrato_data['contrato']])) {
                continue;
            }

            $query = "INSERT INTO contratos 
                     (`CONTRATO`, `ID_CLIENTE`, `MODALIDAD DE PAGO`, `FRANJA`, 
                      `DIAS EN MORA`, `EDAD MORA`, `TOTAL CARTERA`) 
                     VALUES (?, ?, ?, ?, ?, ?, ?)";

            $stmt = $pdo->prepare($query);
            $result = $stmt->execute([
                $contrato_data['contrato'],
                $contrato_data['id_cliente'],
                $contrato_data['modalidad_pago'],
                $contrato_data['franja'],
                $contrato_data['dias_mora'],
                $contrato_data['edad_mora'],
                $contrato_data['total_cartera']
            ]);

            if ($result) {
                $contratos_existentes[$contrato_data['contrato']] = true;
                $insertados++;
            }
        }

        return $insertados;
    }

    /**
     * Obtener estadísticas de la carga
     */
    public function obtenerEstadisticas() {
        $cliente_stats = $this->cliente_model->obtenerEstadisticas();
        $contrato_stats = $this->contrato_model->obtenerEstadisticas();

        return [
            'clientes' => $cliente_stats,
            'contratos' => $contrato_stats
        ];
    }
}
?>
