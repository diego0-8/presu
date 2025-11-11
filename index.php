<?php
/**
 * Archivo principal del sistema IPS
 * Maneja las rutas y controladores
 */

// Incluir configuración principal
require_once 'config.php';

// Incluir controladores
require_once 'controller/AuthController.php';
require_once 'controller/AdminController.php';
require_once 'controller/CoordinadorController.php';
require_once 'controller/AsesorController.php';
require_once 'controller/CargaCSVController.php';
require_once 'controller/BaseDatosController.php';
require_once 'controller/UpdateController.php';

/**
 * Función helper para cargar modelos
 */
function cargarModelos($modelos) {
    foreach ($modelos as $modelo) {
        require_once "models/{$modelo}.php";
    }
}

// Obtener la acción solicitada
$action = $_GET['action'] ?? 'login';

// Crear instancia del controlador de autenticación
$authController = new AuthController();

// Manejar las diferentes acciones
switch ($action) {
    case 'login':
        $authController->login();
        break;
        
    case 'logout':
        $authController->logout();
        break;
        
    case 'admin_dashboard':
    case 'dashboard':
        // Verificar autenticación y rol de administrador
        $authController->requerirRol('administrador');
        
        // Obtener datos del usuario actual
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Crear instancia del controlador de administrador
        $adminController = new AdminController();
        
        // Obtener datos usando el controlador
        $usuarios = $adminController->obtenerUsuarios();
        $estadisticas = $adminController->obtenerEstadisticas();
        $coordinadores = $adminController->obtenerCoordinadores();
        $asignaciones = $adminController->obtenerAsignaciones();
        
        // Incluir la vista del dashboard
        include 'views/admin_dashboard.php';
        break;
        
    case 'coordinador_dashboard':
        $authController->requerirRol('coordinador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Crear instancia del controlador de coordinador
        $coordinadorController = new CoordinadorController();
        
        // Obtener datos usando el controlador
        $asesores = $coordinadorController->obtenerAsesores($usuario_actual['cedula']);
        $estadisticas = $coordinadorController->obtenerEstadisticas($usuario_actual['cedula']);
        
        // Asegurar que $asesores sea siempre un array
        if (!is_array($asesores)) {
            $asesores = [];
        }
        
        // Incluir la vista del dashboard de coordinador
        include 'views/Coord_dashboard.php';
        break;
        
    case 'coordinador_gestion':
        $authController->requerirRol('coordinador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Crear instancia del controlador de coordinador
        $coordinadorController = new CoordinadorController();
        
        // Obtener datos para gestión
        $asesores = $coordinadorController->obtenerAsesores($usuario_actual['cedula']);
        
        // Incluir la vista de gestión
        include 'views/Coord_gestion.php';
        break;
        
    case 'coordinador_tareas':
        $authController->requerirRol('coordinador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Crear instancia del controlador de coordinador
        $coordinadorController = new CoordinadorController();
        
        // Obtener tareas
        $tareas = $coordinadorController->obtenerTareas($usuario_actual['cedula']);
        
        // TODO: Crear vista de tareas
        echo "<h1>Tareas del Coordinador</h1>";
        echo "<p>Bienvenido, " . htmlspecialchars($usuario_actual['nombre_completo']) . "</p>";
        echo "<p>Tareas asignadas: " . count($tareas) . "</p>";
        echo "<a href='index.php?action=coordinador_dashboard'>Volver al Dashboard</a>";
        break;
        
    case 'coordinador_exporte':
        $authController->requerirRol('coordinador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Crear instancia del controlador de coordinador
        $coordinadorController = new CoordinadorController();
        
        // Obtener estadísticas para la vista de exporte
        $estadisticas = $coordinadorController->obtenerEstadisticas($usuario_actual['cedula']);
        
        // Incluir la vista de exporte
        include 'views/coord_export.php';
        break;
        
    case 'generar_reporte_gestiones':
        $authController->requerirRol('coordinador');
        
        require_once 'controller/CoordinadorController.php';
        $coordinadorController = new CoordinadorController();
        
        $fecha_inicio = $_GET['fecha_inicio'] ?? '';
        $fecha_fin = $_GET['fecha_fin'] ?? '';
        
        $coordinadorController->generarReporteGestiones($fecha_inicio, $fecha_fin);
        exit();
        break;
        
    case 'generar_reporte_tmo':
        $authController->requerirRol('coordinador');
        
        require_once 'controller/CoordinadorController.php';
        $coordinadorController = new CoordinadorController();
        
        $fecha_inicio = $_GET['fecha_inicio'] ?? '';
        $fecha_fin = $_GET['fecha_fin'] ?? '';
        
        $coordinadorController->generarReporteTMO($fecha_inicio, $fecha_fin);
        exit();
        break;
        
    case 'crear_tarea':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $coordinadorController = new CoordinadorController();
            
            // Recopilar datos del formulario
            $datos_tarea = [
                'coordinador_cedula' => $_SESSION['usuario_id'] ?? '',
                'asesor_cedula' => $_POST['asesor_cedula'] ?? '',
                'titulo' => $_POST['titulo'] ?? '',
                'descripcion' => $_POST['descripcion'] ?? '',
                'tipo_tarea' => $_POST['tipo_tarea'] ?? 'llamada',
                'prioridad' => $_POST['prioridad'] ?? 'media',
                'fecha_limite' => $_POST['fecha_limite'] ?? null,
                'cliente_id' => $_POST['cliente_id'] ?? null,
                'base_id' => $_POST['base_id'] ?? null,
                'observaciones' => $_POST['observaciones'] ?? '',
                'valor_objetivo' => $_POST['valor_objetivo'] ?? 0.00,
                'tiempo_estimado' => $_POST['tiempo_estimado'] ?? 0
            ];
            
            // Crear la tarea
            $response = $coordinadorController->crearTarea($datos_tarea);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
        break;
        
    case 'actualizar_tarea':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $coordinadorController = new CoordinadorController();
            
            $tarea_id = $_POST['tarea_id'] ?? '';
            $datos_actualizacion = $_POST;
            unset($datos_actualizacion['tarea_id']);
            
            // Actualizar la tarea
            $response = $coordinadorController->actualizarTarea($tarea_id, $datos_actualizacion);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
        break;
        
    case 'eliminar_tarea':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $coordinadorController = new CoordinadorController();
            
            $tarea_id = $_POST['tarea_id'] ?? '';
            
            // Eliminar la tarea
            $response = $coordinadorController->eliminarTarea($tarea_id);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
        break;
        
    case 'cambiar_estado_tarea':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $coordinadorController = new CoordinadorController();
            
            $tarea_id = $_POST['tarea_id'] ?? '';
            $nuevo_estado = $_POST['nuevo_estado'] ?? '';
            $resultado = $_POST['resultado'] ?? null;
            
            // Cambiar estado de la tarea
            $response = $coordinadorController->cambiarEstadoTarea($tarea_id, $nuevo_estado, $resultado);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
        break;
        
    case 'completar_asignacion':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $coordinadorController = new CoordinadorController();
            
            $asignacion_id = $_POST['asignacion_id'] ?? '';
            
            // Completar la asignación
            $response = $coordinadorController->completarAsignacion($asignacion_id);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
        break;
        
    case 'obtener_tarea':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'GET') {
            $coordinadorController = new CoordinadorController();
            
            $tarea_id = $_GET['id'] ?? '';
            
            // Obtener la tarea
            $tarea = $coordinadorController->obtenerTareaPorId($tarea_id);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($tarea);
            exit();
        }
        break;
    
    case 'obtener_detalles_asesor_coord':
        $authController->requerirRol('coordinador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $asesor_cedula = $_GET['asesor_cedula'] ?? null;
        
        if (!$asesor_cedula) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Cédula de asesor no proporcionada']);
            exit();
        }
        
        $coordinadorController = new CoordinadorController();
        $resultado = $coordinadorController->obtenerDetallesAsesor($asesor_cedula);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    
        
    case 'liberar_acceso_base':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $coordinadorController = new CoordinadorController();
            
            $asesor_cedula = $_POST['asesor_cedula'] ?? '';
            $base_id = $_POST['base_id'] ?? '';
            
            if (empty($asesor_cedula) || empty($base_id)) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Datos requeridos: asesor_cedula y base_id']);
                exit();
            }
            
            // Liberar acceso del asesor a la base
            $resultado = $coordinadorController->liberarAccesoBase($asesor_cedula, $base_id);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'obtener_tareas_coordinador':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'GET') {
            $coordinadorController = new CoordinadorController();
            
            $coordinador_cedula = $_SESSION['usuario_id'] ?? '';
            
            if (empty($coordinador_cedula)) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Usuario no autenticado']);
                exit();
            }
            
            // Obtener tareas del coordinador
            $resultado = $coordinadorController->obtenerTareasCoordinador($coordinador_cedula);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'asesor_dashboard':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Crear instancia del controlador de asesor
        $asesorController = new AsesorController();
        
        // Obtener datos usando el controlador
        $estadisticas = $asesorController->obtenerEstadisticas($usuario_actual['cedula']);
        $clientes = $asesorController->obtenerClientes($usuario_actual['cedula'], 'solo_tareas'); // Solo tareas específicas para la pestaña CLIENTES
        $tareas = $asesorController->obtenerTareas($usuario_actual['cedula']);
        
        // Incluir la vista del dashboard de asesor
        include 'views/asesor_dashboard.php';
        break;
        
    case 'asesor_gestionar':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Obtener ID del cliente desde la URL
        $cliente_id = $_GET['cliente_id'] ?? null;
        
        if (!$cliente_id) {
            // Redirigir al dashboard si no hay ID de cliente
            header('Location: index.php?action=asesor_dashboard');
            exit();
        }
        
        // Crear instancia del controlador de asesor
        $asesorController = new AsesorController();
        
        // Obtener datos del cliente específico
        $cliente_data = $asesorController->obtenerDatosCliente($cliente_id, $usuario_actual['cedula']);
        $contrato_data = $asesorController->obtenerDatosContrato($cliente_id);
        $historial_data = $asesorController->obtenerHistorialCliente($cliente_id);
        
        // Incluir la vista de gestión de cliente
        include 'views/asesor_gestionar.php';
        break;
        
    case 'obtener_datos_cliente':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $cliente_id = $_GET['cliente_id'] ?? null;
        
        if (!$cliente_id) {
            echo json_encode(['success' => false, 'message' => 'ID de cliente no proporcionado']);
            exit();
        }
        
        $asesorController = new AsesorController();
        $resultado = $asesorController->obtenerDatosCliente($cliente_id, $usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        
    case 'obtener_contratos_cliente':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $cliente_id = $_GET['cliente_id'] ?? null;
        
        if (!$cliente_id) {
            echo json_encode(['success' => false, 'message' => 'ID de cliente no proporcionado']);
            exit();
        }
        
        $asesorController = new AsesorController();
        $resultado = $asesorController->obtenerContratosCliente($cliente_id, $usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        
    case 'actualizar_info_cliente':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            $cliente_id = $input['cliente_id'] ?? null;
            $datos = $input['datos'] ?? [];
            
            if (!$cliente_id) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'ID de cliente no proporcionado']);
                exit();
            }
            
            $asesorController = new AsesorController();
            $resultado = $asesorController->actualizarInformacionCliente(
                $cliente_id, 
                $usuario_actual['cedula'], 
                $datos
            );
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'guardar_gestion':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            $cliente_id = $input['cliente_id'] ?? null;
            $datos = $input['datos'] ?? [];
            
            if (!$cliente_id) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'ID de cliente no proporcionado']);
                exit();
            }
            
            $asesorController = new AsesorController();
            $resultado = $asesorController->guardarGestion(
                $usuario_actual['cedula'], 
                $cliente_id, 
                $datos
            );
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'obtener_historial_gestiones':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $cliente_id = $_GET['cliente_id'] ?? null;
        
        if (!$cliente_id) {
            echo json_encode(['success' => false, 'message' => 'ID de cliente no proporcionado']);
            exit();
        }
        
        $asesorController = new AsesorController();
        $resultado = $asesorController->obtenerHistorialGestiones($cliente_id, $usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        
    case 'obtener_bases_acceso':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $asesorController = new AsesorController();
        $resultado = $asesorController->obtenerBasesAcceso($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        
    case 'buscar_cliente_asesor':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            $termino = $input['termino'] ?? '';
            $criterio = $input['criterio'] ?? 'auto';
            
            if (empty($termino)) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Término de búsqueda requerido'
                ]);
                exit();
            }
            
            $asesorController = new AsesorController();
            $resultados = $asesorController->buscarCliente($usuario_actual['cedula'], $criterio, $termino);
            
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'clientes' => $resultados
            ]);
            exit();
        }
        break;
        
        
    case 'admin_usuarios':
        $authController->requerirRol('administrador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        // Incluir la vista de gestión de usuarios
        include 'views/admin_crear_usuario.php';
        break;
        
    case 'admin_asignaciones':
        $authController->requerirRol('administrador');
        $usuario_actual = $authController->obtenerUsuarioActual();
        // Incluir la vista de asignaciones
        include 'views/admin_asignar_personal.php';
        break;
        
    case 'create_usuario':
        $authController->requerirRol('administrador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $adminController = new AdminController();
            
            // Recopilar datos del formulario
            $datos_usuario = [
                'cedula' => $_POST['cedula'] ?? '',
                'nombre_completo' => $_POST['nombre_completo'] ?? '',
                'usuario' => $_POST['usuario'] ?? '',
                'contrasena' => $_POST['contrasena'] ?? '',
                'estado' => $_POST['estado'] ?? 'activo',
                'rol' => $_POST['rol'] ?? ''
            ];
            
            // Crear el usuario usando el controlador
            $response = $adminController->crearUsuario($datos_usuario);
            
            // Responder con JSON si es AJAX
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'asignar_personal':
        $authController->requerirRol('administrador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $adminController = new AdminController();
            
            // Recopilar datos del formulario
            $datos_asignacion = [
                'asesor_cedula' => $_POST['asesor_cedula'] ?? '',
                'coordinador_cedula' => $_POST['coordinador_cedula'] ?? '',
                'notas' => '', // Campo removido del formulario
                'creado_por' => $_SESSION['usuario_id'] ?? ''
            ];
            
            // Crear la asignación usando el controlador
            $response = $adminController->asignarPersonal($datos_asignacion);
            
            // Responder con JSON si es AJAX
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'liberar_asignacion':
        $authController->requerirRol('administrador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $adminController = new AdminController();
            
            // Obtener ID de la asignación
            $asignacion_id = $_POST['id'] ?? '';
            
            if (empty($asignacion_id)) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'ID de asignación requerido']);
                exit();
            }
            
            // Liberar la asignación
            $resultado = $adminController->liberarAsignacion($asignacion_id);
            
            // Devolver respuesta JSON
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'cambiar_estado_usuario':
        $authController->requerirRol('administrador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $adminController = new AdminController();
            
            $cedula = $_POST['cedula'] ?? '';
            $nuevo_estado = $_POST['estado'] ?? '';
            
            // Cambiar estado del usuario usando el controlador
            $response = $adminController->cambiarEstadoUsuario($cedula, $nuevo_estado);
            
            // Responder con JSON si es AJAX
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'eliminar_usuario':
        $authController->requerirRol('administrador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $adminController = new AdminController();
            
            $cedula = $_POST['cedula'] ?? '';
            
            // Verificar que no sea el usuario actual
            if ($cedula === $_SESSION['usuario_id']) {
                $response = ['success' => false, 'message' => 'No puede eliminar su propio usuario'];
            } else {
                // Eliminar usuario usando el controlador
                $response = $adminController->eliminarUsuario($cedula);
            }
            
            // Responder con JSON si es AJAX
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'editar_usuario':
        $authController->requerirRol('administrador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $adminController = new AdminController();
            
            // Recopilar datos del formulario
            $datos_usuario = [
                'cedula' => $_POST['cedula'] ?? '',
                'nombre_completo' => $_POST['nombre_completo'] ?? '',
                'usuario' => $_POST['usuario'] ?? '',
                'contrasena' => $_POST['contrasena'] ?? '',
                'confirmar_contrasena' => $_POST['confirmar_contrasena'] ?? '',
                'rol' => $_POST['rol'] ?? '',
                'estado' => $_POST['estado'] ?? ''
            ];
            
            // Validar contraseñas si se proporcionaron
            if (!empty($datos_usuario['contrasena'])) {
                if ($datos_usuario['contrasena'] !== $datos_usuario['confirmar_contrasena']) {
                    $response = ['success' => false, 'message' => 'Las contraseñas no coinciden'];
                } elseif (strlen($datos_usuario['contrasena']) < 6) {
                    $response = ['success' => false, 'message' => 'La contraseña debe tener al menos 6 caracteres'];
                } else {
                    // Actualizar usuario con nueva contraseña
                    $response = $adminController->actualizarUsuario($datos_usuario);
                }
            } else {
                // Actualizar usuario sin cambiar contraseña
                unset($datos_usuario['contrasena']);
                unset($datos_usuario['confirmar_contrasena']);
                $response = $adminController->actualizarUsuario($datos_usuario);
            }
            
            // Responder con JSON si es AJAX
            if (isset($_POST['ajax'])) {
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'cargar_csv':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $cargaController = new CargaCSVController();
            
            // Obtener parámetros de carga
            $tipo_carga = $_POST['tipo_carga'] ?? 'nueva';
            $nombre_archivo = $_POST['nombre_archivo'] ?? '';
            $base_datos_id = $_POST['base_datos_id'] ?? '';
            
            error_log("index.php: Procesando carga CSV - Tipo: {$tipo_carga}, Nombre: {$nombre_archivo}, Base ID: {$base_datos_id}");
            
            // Verificar si se subió un archivo
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/';
                
                // Crear directorio si no existe
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = $_FILES['csv_file']['name'];
                $file_tmp = $_FILES['csv_file']['tmp_name'];
                $file_path = $upload_dir . uniqid() . '_' . $file_name;
                
                // Mover archivo subido
                if (move_uploaded_file($file_tmp, $file_path)) {
                    error_log("index.php: Archivo subido correctamente: {$file_path}");
                    
                    // IMPORTANTE: Siempre detectar automáticamente el separador del archivo
                    // El separador del formulario puede estar incorrecto, así que confiamos en la detección automática
                    error_log("index.php: Detectando separador automáticamente del archivo...");
                    $separador = $cargaController->detectarSeparador($file_path);
                    error_log("index.php: Separador detectado: " . var_export($separador, true));
                    error_log("index.php: Byte del separador: " . bin2hex($separador));
                    
                    // También registrar el separador del formulario para referencia (pero no usarlo)
                    $separador_formulario = $_POST['separator'] ?? null;
                    if ($separador_formulario !== null) {
                        error_log("index.php: Separador del formulario (no usado): " . var_export($separador_formulario, true));
                    }
                    
                    // Procesar archivo CSV con parámetros
                    $resultado = $cargaController->procesarCSV($file_path, $tipo_carga, $nombre_archivo, $base_datos_id, $separador);
                    
                    // Eliminar archivo temporal
                    unlink($file_path);
                    
                    error_log("index.php: Resultado del procesamiento: " . json_encode($resultado));
                    
                    // Responder con JSON
                    header('Content-Type: application/json');
                    echo json_encode($resultado);
                    exit();
                } else {
                    error_log("index.php: Error al mover archivo subido");
                    $response = ['success' => false, 'message' => 'Error al subir el archivo'];
                    header('Content-Type: application/json');
                    echo json_encode($response);
                    exit();
                }
            } else {
                error_log("index.php: No se seleccionó archivo o error en subida");
                $response = ['success' => false, 'message' => 'No se seleccionó ningún archivo o hubo un error en la subida'];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'cargar_csv_masivo':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            require_once 'controller/CargaCSVControllerMasivo.php';
            $cargaController = new CargaCSVControllerMasivo();
            
            // Obtener parámetros
            $tipo_carga = $_POST['tipo_carga'] ?? 'nueva';
            $nombre_archivo = $_POST['nombre_archivo'] ?? '';
            $base_datos_id = $_POST['base_datos_id'] ?? '';
            $offset = intval($_POST['offset'] ?? 0);
            $chunk_size = intval($_POST['chunk_size'] ?? 50000);
            
            // Verificar si es subida inicial o continuación
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                // Primera carga: subir archivo
                $upload_dir = 'uploads/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = $_FILES['csv_file']['name'];
                $file_tmp = $_FILES['csv_file']['tmp_name'];
                $file_path = $upload_dir . uniqid() . '_' . $file_name;
                
                if (move_uploaded_file($file_tmp, $file_path)) {
                    // Guardar ruta en sesión para siguientes chunks
                    $_SESSION['csv_file_path'] = $file_path;
                    $_SESSION['csv_tipo_carga'] = $tipo_carga;
                    $_SESSION['csv_nombre_archivo'] = $nombre_archivo;
                    $_SESSION['csv_base_id'] = $base_datos_id;
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Error al subir el archivo']);
                    exit();
                }
            } else {
                // Continuación: usar archivo de sesión
                $file_path = $_SESSION['csv_file_path'] ?? null;
                if (!$file_path || !file_exists($file_path)) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Archivo no encontrado. Por favor, recargue el archivo.']);
                    exit();
                }
                $tipo_carga = $_SESSION['csv_tipo_carga'] ?? $tipo_carga;
                $nombre_archivo = $_SESSION['csv_nombre_archivo'] ?? $nombre_archivo;
                $base_datos_id = $_SESSION['csv_base_id'] ?? $base_datos_id;
            }
            
            // Procesar chunk
            // Obtener separador del formulario o detectarlo automáticamente
            $separador = $_POST['separator'] ?? null;
            if ($separador) {
                // Convertir el separador del formulario
                $separadores_map = [
                    ',' => ',',
                    ';' => ';',
                    '\t' => "\t",
                    '|' => '|'
                ];
                $separador = $separadores_map[$separador] ?? null;
            }
            
            $resultado = $cargaController->procesarChunk($file_path, $tipo_carga, $nombre_archivo, $base_datos_id, $offset, $chunk_size, $separador);
            
            // Si finalizó, limpiar archivo y sesión
            if ($resultado['finalizado']) {
                if (file_exists($file_path)) {
                    unlink($file_path);
                }
                unset($_SESSION['csv_file_path']);
                unset($_SESSION['csv_tipo_carga']);
                unset($_SESSION['csv_nombre_archivo']);
                unset($_SESSION['csv_base_id']);
            }
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'validar_csv':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $cargaController = new CargaCSVController();
            
            // Verificar si se subió un archivo
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/';
                
                // Crear directorio si no existe
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = $_FILES['csv_file']['name'];
                $file_tmp = $_FILES['csv_file']['tmp_name'];
                $file_path = $upload_dir . uniqid() . '_' . $file_name;
                
                // Mover archivo subido
                if (move_uploaded_file($file_tmp, $file_path)) {
                    // Obtener separador del formulario o detectarlo automáticamente
                    $separador = $_POST['separator'] ?? null;
                    if ($separador) {
                        // Convertir el separador del formulario
                        $separadores_map = [
                            ',' => ',',
                            ';' => ';',
                            '\t' => "\t",
                            '|' => '|'
                        ];
                        $separador = $separadores_map[$separador] ?? null;
                    }
                    
                    // Validar archivo CSV
                    $resultado = $cargaController->validarCSV($file_path, $separador);
                    
                    // Eliminar archivo temporal
                    unlink($file_path);
                    
                    // Responder con JSON
                    header('Content-Type: application/json');
                    echo json_encode($resultado);
                    exit();
                } else {
                    $response = ['success' => false, 'message' => 'Error al subir el archivo'];
                    header('Content-Type: application/json');
                    echo json_encode($response);
                    exit();
                }
            } else {
                $response = ['success' => false, 'message' => 'No se seleccionó ningún archivo'];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'previsualizar_csv':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $cargaController = new CargaCSVController();
            
            // Verificar si se subió un archivo
            if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/';
                
                // Crear directorio si no existe
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_name = $_FILES['csv_file']['name'];
                $file_tmp = $_FILES['csv_file']['tmp_name'];
                $file_path = $upload_dir . uniqid() . '_' . $file_name;
                
                // Mover archivo subido
                if (move_uploaded_file($file_tmp, $file_path)) {
                    // Previsualizar archivo CSV
                    $resultado = $cargaController->previsualizarCSV($file_path);
                    
                    // Eliminar archivo temporal
                    unlink($file_path);
                    
                    // Responder con JSON
                    header('Content-Type: application/json');
                    echo json_encode($resultado);
                    exit();
                } else {
                    $response = ['success' => false, 'message' => 'Error al subir el archivo'];
                    header('Content-Type: application/json');
                    echo json_encode($response);
                    exit();
                }
            } else {
                $response = ['success' => false, 'message' => 'No se seleccionó ningún archivo'];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'descargar_plantilla':
        $authController->requerirRol('coordinador');
        
        // Crear plantilla CSV
        $headers = [
            'CONTRATO', 'TIPO DOCUMENTO', 'IDENTIFICACION', 'NOMBRE CONTRATANTE', 
            'CIUDAD', 'TEL1', 'TEL2', 'TEL3', 'TEL4', 'EMAIL CONTRATANTE',
            'MODALIDAD DE PAGO', 'FRANJA', 'DIAS EN MORA', 'EDAD MORA', 'TOTAL CARTERA'
        ];
        
        // Datos de ejemplo
        $ejemplo = [
            '112237960000', 'CC', '66762486', 'MONICA PATRICIA COLLAZOS AMAYA', 'CALI',
            '3186597515', '6605470', '6653127', '', 'monica@email.com',
            'MENSUAL', '13 dias', '14', '0-30 DIAS', '96726'
        ];
        
        // Generar CSV
        $csv_content = implode(',', $headers) . "\n";
        $csv_content .= implode(',', $ejemplo) . "\n";
        
        // Enviar archivo
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="plantilla_clientes.csv"');
        echo $csv_content;
        exit();
        break;
        
    case 'estadisticas_carga':
        $authController->requerirRol('coordinador');
        
        $cargaController = new CargaCSVController();
        $estadisticas = $cargaController->obtenerEstadisticas();
        
        header('Content-Type: application/json');
        echo json_encode($estadisticas);
        exit();
        break;
        
    case 'obtener_bases':
        $authController->requerirRol('coordinador');
        
        $baseDatosController = new BaseDatosController();
        $resultado = $baseDatosController->obtenerBases();
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    case 'obtener_estadisticas_bases':
        $authController->requerirRol('coordinador');
        
        $coordinadorController = new CoordinadorController();
        $estadisticas = $coordinadorController->obtenerEstadisticasBases();
        
        header('Content-Type: application/json');
        echo json_encode($estadisticas);
        exit();
        break;
        
    case 'obtener_clientes_no_asignados':
        $authController->requerirRol('coordinador');
        
        $base_id = $_GET['base_id'] ?? '';
        if (empty($base_id)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Base ID requerido']);
            exit();
        }
        
        $coordinadorController = new CoordinadorController();
        $clientes_no_asignados = $coordinadorController->obtenerClientesNoAsignados($base_id);
        
        header('Content-Type: application/json');
        echo json_encode($clientes_no_asignados);
        exit();
        break;
        
    case 'obtener_siguiente_cliente':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $asesorController = new AsesorController();
        $siguiente_cliente = $asesorController->obtenerSiguienteCliente($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($siguiente_cliente);
        exit();
        break;
        
    case 'obtener_historial':
        $authController->requerirRol('coordinador');
        
        $baseDatosController = new BaseDatosController();
        $resultado = $baseDatosController->obtenerHistorial();
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    case 'limpiar_historial':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $baseDatosController = new BaseDatosController();
            $resultado = $baseDatosController->limpiarHistorial();
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'eliminar_base':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $base_id = $_POST['base_id'] ?? '';
            
            if (empty($base_id)) {
                $response = ['success' => false, 'message' => 'ID de base requerido'];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
            
            $baseDatosController = new BaseDatosController();
            $resultado = $baseDatosController->eliminarBase($base_id);
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'exportar_historial':
        $authController->requerirRol('coordinador');
        
        $baseDatosController = new BaseDatosController();
        $resultado = $baseDatosController->exportarHistorial();
        
        if ($resultado['success']) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="historial_actividades.csv"');
            echo $resultado['csv_content'];
        } else {
            header('Content-Type: application/json');
            echo json_encode($resultado);
        }
        exit();
        break;
        
    case 'check_updates':
        $authController->requerirAutenticacion();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            // Respuesta simple sin dependencias complejas
            $resultado = [
                'success' => true,
                'has_updates' => false,
                'updates' => [],
                'timestamp' => time() * 1000
            ];
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'obtener_estadisticas_asesor':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $asesorController = new AsesorController();
        $estadisticas = $asesorController->obtenerEstadisticas($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($estadisticas);
        exit();
        break;
        
    case 'obtener_resumen_tareas':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        $asesorController = new AsesorController();
        $resumen_tareas = $asesorController->obtenerResumenTareas($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($resumen_tareas);
        exit();
        break;
        
    case 'obtener_clientes_filtrados':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        // Obtener filtros de la petición
        $filtros = [
            'gestionado' => $_GET['gestionado'] ?? '',
            'contactado' => $_GET['contactado'] ?? '',
            'fecha' => $_GET['fecha'] ?? ''
        ];
        
        $asesorController = new AsesorController();
        $clientes = $asesorController->obtenerClientes($usuario_actual['cedula'], 'solo_tareas', $filtros);
        
        header('Content-Type: application/json');
        echo json_encode($clientes);
        exit();
        break;
        
    case 'obtener_detalles_base':
        $authController->requerirRol('coordinador');
        
        $fecha_carga = $_GET['fecha'] ?? '';
        $baseDatosController = new BaseDatosController();
        $resultado = $baseDatosController->obtenerDetallesBase($fecha_carga);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    case 'obtener_asesores':
        $authController->requerirRol('coordinador');
        
        // Obtener solo asesores asignados activamente al coordinador
        $coordinadorController = new CoordinadorController();
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if (empty($usuario_actual['cedula'])) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'No se pudo identificar al coordinador',
                'asesores' => []
            ]);
            exit();
        }
        
        $asesores = $coordinadorController->obtenerAsesores($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'asesores' => $asesores
        ]);
        exit();
        break;
        
    case 'obtener_asesores_sin_acceso':
        $authController->requerirRol('coordinador');
        
        $coordinadorController = new CoordinadorController();
        $base_id = $_GET['base_id'] ?? '';
        
        if (empty($base_id)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'ID de base requerido', 'asesores' => []]);
            exit();
        }
        
        $resultado = $coordinadorController->obtenerAsesoresSinAccesoBase($base_id);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    case 'obtener_asesores_con_acceso':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'GET') {
            $coordinadorController = new CoordinadorController();
            
            $base_id = $_GET['base_id'] ?? '';
            
            if (empty($base_id)) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'ID de base requerido']);
                exit();
            }
            
            // Obtener asesores con acceso a la base
            $resultado = $coordinadorController->obtenerAsesoresConAccesoBase($base_id);
            
            // Responder con JSON
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;

    case 'guardar_asignaciones_base':
        $authController->requerirRol('coordinador');
        
        // Obtener datos del POST
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['base_id']) || !isset($input['asesor_ids'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Datos incompletos']);
            exit();
        }
        
        $baseId = $input['base_id'];
        $asesorIds = $input['asesor_ids'];
        
        // Crear controlador para manejar asignaciones
        $coordinadorController = new CoordinadorController();
        $resultado = $coordinadorController->guardarAsignacionesBase($baseId, $asesorIds);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    case 'guardar_acceso_base':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            $baseId = $input['base_id'];
            $asesorIds = $input['asesores'];
            
            // Crear controlador para manejar asignaciones
            $coordinadorController = new CoordinadorController();
            $resultado = $coordinadorController->guardarAsignacionesBase($baseId, $asesorIds);
            
            header('Content-Type: application/json');
            echo json_encode($resultado);
            exit();
        }
        break;
        
    case 'asignar_clientes':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            try {
                $input = json_decode(file_get_contents('php://input'), true);
                
                if (!$input) {
                    throw new Exception('Error al decodificar JSON');
                }
                
                $baseId = $input['base_id'] ?? '';
                $asesorCedula = $input['asesor_cedula'] ?? '';
                $clientesAsignar = intval($input['clientes_asignar'] ?? 0);
                // Obtener la cédula del coordinador desde la sesión
                $coordinadorCedula = $_SESSION['usuario_id'] ?? '';
                
                if (!$baseId || !$asesorCedula || !$clientesAsignar || !$coordinadorCedula) {
                    $response = [
                        'success' => false, 
                        'message' => 'Datos incompletos. Base: ' . ($baseId ?: 'vacío') . ', Asesor: ' . ($asesorCedula ?: 'vacío') . ', Clientes: ' . $clientesAsignar . ', Coordinador: ' . ($coordinadorCedula ?: 'vacío')
                    ];
                    header('Content-Type: application/json');
                    echo json_encode($response);
                    exit();
                }
                
                // Obtener las cédulas (id_titular) de los titulares de la base seleccionada
                $conn = getDBConnection();
                
                // Obtener todos los titulares de la base (por ahora, sin filtrar asignados)
                // TODO: Mejorar para excluir titulares ya asignados en tareas activas
                // Asegurar que baseId y clientesAsignar sean enteros
                $baseId = (int)$baseId;
                $clientesAsignar = (int)$clientesAsignar;
                
                // LIMIT no puede usar placeholder en algunas versiones, usar directamente el valor
                $limit_val = max(1, min($clientesAsignar, 1000)); // Limitar a máximo 1000 por seguridad
                
                $stmt = $conn->prepare("
                    SELECT t.id_titular 
                    FROM titular t
                    WHERE t.base_id = ? 
                        AND t.estado = 'activo'
                    ORDER BY t.id
                    LIMIT {$limit_val}
                ");
                $stmt->execute([$baseId]);
                $titulares_cedulas = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
                if (empty($titulares_cedulas)) {
                    $response = ['success' => false, 'message' => 'No hay titulares disponibles en la base seleccionada o ya están asignados'];
                    header('Content-Type: application/json');
                    echo json_encode($response);
                    exit();
                }
                
                // Crear datos para la asignación con cédulas de titulares
                // Asegurar que base_id sea un entero
                $datosAsignacion = [
                    'coordinador_cedula' => $coordinadorCedula,
                    'asesor_cedula' => $asesorCedula,
                    'estado' => 'pendiente',
                    'clientes_asignados' => json_encode(['clientes' => $titulares_cedulas]),
                    'base_id' => (int)$baseId  // Asegurar que sea entero
                ];
                
                // Usar el controlador para crear la asignación
                $coordinadorController = new CoordinadorController();
                $resultado = $coordinadorController->crearTarea($datosAsignacion);
                
                header('Content-Type: application/json');
                echo json_encode($resultado);
                exit();
                
            } catch (Exception $e) {
                error_log("Error en asignar_clientes: " . $e->getMessage());
                $response = [
                    'success' => false,
                    'message' => 'Error al procesar la asignación: ' . $e->getMessage()
                ];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
        }
        break;
        
    case 'obtener_asignaciones':
        $authController->requerirRol('coordinador');
        
        // Simular datos de asignaciones (aquí se implementaría la consulta real)
        $asignaciones = [
            [
                'id' => 1,
                'nombre_base' => 'Base del 23/10/2025',
                'nombre_asesor' => 'Fernanda Cortez',
                'clientes_asignados' => 25,
                'fecha_asignacion' => '2025-01-23 10:30:00'
            ],
            [
                'id' => 2,
                'nombre_base' => 'Base del 22/10/2025',
                'nombre_asesor' => 'Fernanda Cortez',
                'clientes_asignados' => 15,
                'fecha_asignacion' => '2025-01-22 14:15:00'
            ]
        ];
        
        $response = [
            'success' => true,
            'asignaciones' => $asignaciones
        ];
        
        header('Content-Type: application/json');
        echo json_encode($response);
        exit();
        break;
        
    case 'eliminar_asignacion':
        $authController->requerirRol('coordinador');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            $id = intval($input['id'] ?? 0);
            
            if (!$id) {
                $response = ['success' => false, 'message' => 'ID de asignación requerido'];
                header('Content-Type: application/json');
                echo json_encode($response);
                exit();
            }
            
            // Simular eliminación exitosa (aquí se implementaría la lógica real)
            $response = [
                'success' => true,
                'message' => 'Asignación eliminada exitosamente'
            ];
            
            header('Content-Type: application/json');
            echo json_encode($response);
            exit();
        }
        break;
        
    // =====================================================
    // RUTAS PARA SISTEMA DE MEDICIÓN DE TIEMPO (ASESORES)
    // =====================================================
    
    case 'crear_sesion_tiempo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        require_once 'models/Tiempo.php';
        $tiempo_model = new Tiempo();
        
        $resultado = $tiempo_model->crearSesion($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode($resultado);
        exit();
        break;
        
    case 'obtener_sesion_tiempo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        require_once 'models/Tiempo.php';
        $tiempo_model = new Tiempo();
        
        $sesion = $tiempo_model->obtenerSesionActiva($usuario_actual['cedula']);
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => $sesion !== null,
            'sesion' => $sesion
        ]);
        exit();
        break;
        
    case 'actualizar_tiempo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            require_once 'models/Tiempo.php';
            $tiempo_model = new Tiempo();
            
            $resultado = $tiempo_model->actualizarTiempo(
                $input['sesion_id'],
                $input['tiempo_total'],
                $input['tiempo_pausas'],
                $input['estado']
            );
            
            header('Content-Type: application/json');
            echo json_encode(['success' => $resultado]);
            exit();
        }
        break;
        
    case 'iniciar_pausa':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            require_once 'models/Tiempo.php';
            $tiempo_model = new Tiempo();
            
            $resultado = $tiempo_model->iniciarPausa($input['sesion_id'], $input['tipo_pausa']);
            
            header('Content-Type: application/json');
            echo json_encode(['success' => $resultado]);
            exit();
        }
        break;
        
    case 'finalizar_pausa':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            require_once 'models/Tiempo.php';
            $tiempo_model = new Tiempo();
            
            $resultado = $tiempo_model->finalizarPausa($input['sesion_id']);
            
            header('Content-Type: application/json');
            echo json_encode(['success' => $resultado]);
            exit();
        }
        break;
        
    case 'finalizar_sesion_tiempo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            require_once 'models/Tiempo.php';
            $tiempo_model = new Tiempo();
            
            $resultado = $tiempo_model->finalizarSesion($input['sesion_id']);
            
            header('Content-Type: application/json');
            echo json_encode(['success' => $resultado]);
            exit();
        }
        break;
        
    case 'guardar_actividad_extra':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            try {
                $conn = getDBConnection();
                
                // Insertar actividad extra en la tabla pausas
                $stmt = $conn->prepare("INSERT INTO pausas (sesion_id, tipo_pausa, hora_inicio, hora_fin, duracion_segundos, estado)
                                        VALUES (?, 'personal', NOW(), NOW(), ?, 'finalizada')");
                
                $resultado = $stmt->execute([
                    $input['sesion_id'],
                    $input['duracion_segundos']
                ]);
                
                header('Content-Type: application/json');
                echo json_encode(['success' => $resultado]);
                exit();
                
            } catch (Exception $e) {
                error_log("Error al guardar actividad extra: " . $e->getMessage());
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit();
            }
        }
        break;
        
    case 'verificar_contrasena':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            try {
                $conn = getDBConnection();
                
                // Obtener contraseña del usuario actual
                $stmt = $conn->prepare("SELECT contrasena FROM usuarios WHERE cedula = ?");
                $stmt->execute([$usuario_actual['cedula']]);
                $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($usuario) {
                    // Verificar contraseña
                    $verificado = password_verify($input['contrasena'], $usuario['contrasena']);
                    
                    if ($verificado) {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => true]);
                        exit();
                    }
                }
                
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Contraseña incorrecta']);
                exit();
                
            } catch (Exception $e) {
                error_log("Error al verificar contraseña: " . $e->getMessage());
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Error al verificar']);
                exit();
            }
        }
        break;
        
    case 'bloquear_asesor':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            try {
                $conn = getDBConnection();
                
                // Verificar si el asesor ya está bloqueado
                $stmt = $conn->prepare("SELECT id FROM bloqueos WHERE asesor_cedula = ? AND estado = 'activo'");
                $stmt->execute([$usuario_actual['cedula']]);
                $bloqueoExistente = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($bloqueoExistente) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'bloqueo_id' => $bloqueoExistente['id']]);
                    exit();
                }
                
                // Crear nuevo bloqueo
                $stmt = $conn->prepare("INSERT INTO bloqueos (asesor_cedula, sesion_id, tipo_pausa, tiempo_pausa_estimado, tiempo_excedido, hora_inicio_pausa, hora_bloqueo, estado)
                                        VALUES (?, ?, ?, ?, ?, NOW(), NOW(), 'activo')");
                
                $resultado = $stmt->execute([
                    $usuario_actual['cedula'],
                    $input['sesion_id'],
                    $input['tipo_pausa'],
                    $input['tiempo_pausa_estimado'],
                    $input['tiempo_excedido']
                ]);
                
                if ($resultado) {
                    $bloqueoId = $conn->lastInsertId();
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'bloqueo_id' => $bloqueoId]);
                } else {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Error al crear bloqueo']);
                }
                exit();
                
            } catch (Exception $e) {
                error_log("Error al bloquear asesor: " . $e->getMessage());
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit();
            }
        }
        break;
        
    case 'verificar_estado_bloqueo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        try {
            $conn = getDBConnection();
            
            // Verificar si el asesor tiene un bloqueo activo
            $stmt = $conn->prepare("SELECT id FROM bloqueos WHERE asesor_cedula = ? AND estado = 'activo'");
            $stmt->execute([$usuario_actual['cedula']]);
            $bloqueo = $stmt->fetch(PDO::FETCH_ASSOC);
            
            header('Content-Type: application/json');
            echo json_encode(['desbloqueado' => !$bloqueo]);
            exit();
            
        } catch (Exception $e) {
            error_log("Error al verificar estado de bloqueo: " . $e->getMessage());
            header('Content-Type: application/json');
            echo json_encode(['desbloqueado' => false]);
            exit();
        }
        break;
        
    case 'obtener_bloqueos_activos':
        $authController->requerirRol(['coordinador', 'superadmin']);
        $coordinador_actual = $authController->obtenerUsuarioActual();
        
        try {
            $conn = getDBConnection();
            
            // Obtener todos los bloqueos activos con información del asesor
            $stmt = $conn->prepare("
                SELECT 
                    b.id,
                    b.asesor_cedula,
                    u.nombre_completo as nombre_asesor,
                    b.sesion_id,
                    b.tipo_pausa,
                    b.tiempo_pausa_estimado,
                    b.tiempo_excedido,
                    b.hora_inicio_pausa,
                    b.hora_bloqueo,
                    b.estado
                FROM bloqueos b
                INNER JOIN usuarios u ON b.asesor_cedula = u.cedula
                WHERE b.estado = 'activo'
                ORDER BY b.hora_bloqueo DESC
            ");
            
            $stmt->execute();
            $bloqueos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'bloqueos' => $bloqueos]);
            exit();
            
        } catch (Exception $e) {
            error_log("Error al obtener bloqueos activos: " . $e->getMessage());
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $e->getMessage(), 'bloqueos' => []]);
            exit();
        }
        break;
        
    case 'desbloquear_asesor':
        $authController->requerirRol(['coordinador', 'superadmin']);
        $coordinador_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            try {
                $conn = getDBConnection();
                
                // Actualizar bloqueo a desbloqueado
                $stmt = $conn->prepare("
                    UPDATE bloqueos 
                    SET estado = 'desbloqueado',
                        coordinador_cedula = ?,
                        motivo_desbloqueo = ?,
                        hora_desbloqueo = NOW()
                    WHERE id = ?
                ");
                
                $stmt->execute([
                    $coordinador_actual['cedula'],
                    $input['motivo'],
                    $input['bloqueo_id']
                ]);
                
                // Registrar log de auditoría
                $stmt = $conn->prepare("
                    INSERT INTO logs_desbloqueos (bloqueo_id, coordinador_cedula, asesor_cedula, motivo_desbloqueo, hora_desbloqueo)
                    VALUES (?, ?, ?, ?, NOW())
                ");
                
                $stmt->execute([
                    $input['bloqueo_id'],
                    $coordinador_actual['cedula'],
                    $input['asesor_cedula'],
                    $input['motivo']
                ]);
                
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit();
                
            } catch (Exception $e) {
                error_log("Error al desbloquear asesor: " . $e->getMessage());
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
                exit();
            }
        }
        break;
        
    case 'iniciar_gestion_tiempo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            require_once 'models/Tiempo.php';
            $tiempo_model = new Tiempo();
            
            // Obtener sesión activa
            $sesion = $tiempo_model->obtenerSesionActiva($usuario_actual['cedula']);
            
            if ($sesion) {
                $resultado = $tiempo_model->iniciarGestion($sesion['id'], $input['cliente_id']);
                
                header('Content-Type: application/json');
                echo json_encode(['success' => $resultado, 'sesion_id' => $sesion['id']]);
            } else {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'No hay sesión activa']);
            }
            exit();
        }
        break;
        
    case 'finalizar_gestion_tiempo':
        $authController->requerirRol('asesor');
        $usuario_actual = $authController->obtenerUsuarioActual();
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            
            require_once 'models/Tiempo.php';
            $tiempo_model = new Tiempo();
            
            // Calcular tiempo de gestión en segundos
            $inicio = new DateTime($input['hora_inicio']);
            $fin = new DateTime($input['hora_fin']);
            $diferencia = $fin->diff($inicio);
            $tiempo_en_segundos = ($diferencia->h * 3600) + ($diferencia->i * 60) + $diferencia->s;
            
            $resultado = $tiempo_model->finalizarGestion($input['sesion_id'], $tiempo_en_segundos);
            
            header('Content-Type: application/json');
            echo json_encode(['success' => $resultado, 'tiempo_gestion' => $tiempo_en_segundos]);
            exit();
        }
        break;
        
    default:
        // Redirigir al login si la acción no es válida
        header('Location: index.php?action=login');
        exit();
}
?>
