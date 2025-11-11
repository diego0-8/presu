<?php require_once 'config.php'; ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Coordinador - <?php echo APP_NAME; ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/admin-dashboard.css">
    <link rel="stylesheet" href="assets/css/coordinador-dashboard.css">
</head>
<body>

    <?php 
    // Incluir navbar compartido
    $action = 'coordinador_dashboard';
    include 'views/Navbar.php'; 
    ?>

    <div class="main-container">
        <?php 
        // Incluir header compartido
        include 'views/Header.php'; 
        ?>

        <!-- Sección Principal del Dashboard -->
        <section class="current-call-section">
            <div class="call-details">
                <h3>ESTADÍSTICAS DEL COORDINADOR</h3>
                <p class="call-info">Sistema <?php echo APP_NAME; ?></p>
                <p class="call-info">Gestión de Asesores</p>
                <small>Resumen de Actividad</small>
                <div class="media-controls">
                    <button class="media-button" onclick="openModal('nueva-tarea')">
                        <i class="fas fa-plus"></i> Nueva Tarea
                    </button>
                    <button class="media-button" onclick="openModal('asignar-cliente')">
                        <i class="fas fa-user-plus"></i> Asignar Cliente
                    </button>
                    <button class="media-button" onclick="openModal('generar-reporte')">
                        <i class="fas fa-file-alt"></i> Generar Reporte
                    </button>
                    <button class="media-button" onclick="openModal('configuracion')">
                        <i class="fas fa-cog"></i> Configuración
                    </button>
                </div>
                
            </div>
            
            <div class="call-main-view">
                <div class="client-info">
                    <i class="fas fa-chart-line"></i>
                    <div>
                        <span class="client-name">Panel de Coordinación</span>
                        <span class="client-company"><?php echo APP_NAME; ?> - Gestión de Equipo</span>
                    </div>
                </div>

                <div class="main-tabs">
                    <span class="active" onclick="cambiarTab('estadisticas')">ESTADÍSTICAS</span>
                    <span onclick="cambiarTab('asesores')">ASESORES</span>
                </div>
                
                <div class="content-sections">
                    <!-- PESTAÑA 1: ESTADÍSTICAS -->
                    <div class="tab-content active" id="tab-estadisticas">
                        <div class="left-content">
                            <!-- Widgets de Estadísticas -->
                            <h4 class="section-title">Resumen de Coordinación</h4>
                            <div class="form-section">
                                <div class="input-group">
                                    <label>Asesores Asignados</label>
                                    <input type="text" value="<?php echo $estadisticas['asesores_asignados'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Bases de Clientes</label>
                                    <input type="text" value="<?php echo $estadisticas['bases_clientes'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Tareas Realizadas</label>
                                    <input type="text" value="<?php echo $estadisticas['tareas_realizadas'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Total Clientes</label>
                                    <input type="text" value="<?php echo $estadisticas['total_clientes'] ?? 0; ?>" readonly>
                                </div>
                            </div>
                            
                            <!-- Segunda fila de estadísticas -->
                            <div class="form-section">
                                <div class="input-group">
                                    <label>Clientes Gestionados</label>
                                    <input type="text" value="<?php echo $estadisticas['clientes_gestionados'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Clientes Pendientes</label>
                                    <input type="text" value="<?php echo $estadisticas['clientes_pendientes'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Tareas Pendientes</label>
                                    <input type="text" value="<?php echo $estadisticas['tareas_pendientes'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Eficiencia (%)</label>
                                    <input type="text" value="<?php 
                                        $total = $estadisticas['total_clientes'] ?? 0;
                                        $gestionados = $estadisticas['clientes_gestionados'] ?? 0;
                                        echo ($total > 0) ? round(($gestionados / $total) * 100, 1) : 0;
                                    ?>%" readonly>
                                </div>
                            </div>

                            <!-- Tercera fila de estadísticas -->
                            <div class="form-section">
                                <div class="input-group">
                                    <label>Total Contratos</label>
                                    <input type="text" value="<?php echo $estadisticas['total_contratos'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Total Cartera</label>
                                    <input type="text" value="$<?php echo number_format($estadisticas['total_cartera'] ?? 0, 0, ',', '.'); ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Clientes Nuevos (30 días)</label>
                                    <input type="text" value="<?php echo $estadisticas['clientes_nuevos'] ?? 0; ?>" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Promedio por Asesor</label>
                                    <input type="text" value="<?php 
                                        $asesores = $estadisticas['asesores_asignados'] ?? 0;
                                        $clientes = $estadisticas['total_clientes'] ?? 0;
                                        echo ($asesores > 0) ? round($clientes / $asesores, 1) : 0;
                                    ?>" readonly>
                                </div>
                            </div>

                            <!-- Porcentajes de Rendimiento -->
                            <h4>Rendimiento del Equipo</h4>
                            <div class="form-section">
                                <div class="input-group">
                                    <label>Asesores Activos (%)</label>
                                    <input type="text" value="<?php 
                                        $total_asesores = $estadisticas['asesores_asignados'] ?? 0;
                                        $asesores_activos = $estadisticas['asesores_activos'] ?? 0;
                                        echo ($total_asesores > 0) ? round(($asesores_activos / $total_asesores) * 100, 1) : 0;
                                    ?>%" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Clientes Atendidos (%)</label>
                                    <input type="text" value="<?php 
                                        $total = $estadisticas['total_clientes'] ?? 0;
                                        $atendidos = $estadisticas['clientes_gestionados'] ?? 0;
                                        echo ($total > 0) ? round(($atendidos / $total) * 100, 1) : 0;
                                    ?>%" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Tareas Completadas (%)</label>
                                    <input type="text" value="<?php 
                                        $total_tareas = ($estadisticas['tareas_realizadas'] ?? 0) + ($estadisticas['tareas_pendientes'] ?? 0);
                                        $completadas = $estadisticas['tareas_realizadas'] ?? 0;
                                        echo ($total_tareas > 0) ? round(($completadas / $total_tareas) * 100, 1) : 0;
                                    ?>%" readonly>
                                </div>
                                <div class="input-group">
                                    <label>Productividad (%)</label>
                                    <input type="text" value="<?php 
                                        $asesores = $estadisticas['asesores_asignados'] ?? 0;
                                        $clientes = $estadisticas['total_clientes'] ?? 0;
                                        echo ($asesores > 0) ? round($clientes / $asesores, 1) : 0;
                                    ?>" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- PESTAÑA 2: ASESORES -->
                    <div class="tab-content" id="tab-asesores">
                        <div class="left-content">
                            <div class="asesores-header">
                                <h4 class="section-title">Mis Asesores</h4>
                                <div class="table-actions">
                                    <button class="btn btn-sm btn-secondary" onclick="refreshAsesores()">
                                        <i class="fas fa-sync-alt"></i> Actualizar
                                    </button>
                                </div>
                            </div>
                            
                            
                            <!-- Tabla de asesores -->
                            <div class="asesores-table-container">
                                
                                <div class="table-responsive">
                                    <table class="asesores-table">
                                        <thead>
                                            <tr>
                                                <th>Asesor</th>
                                                <th>Clientes Asignados</th>
                                                <th>Clientes Gestionados</th>
                                                <th>Estado</th>
                                                <th>Última Actividad</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!empty($asesores) && is_array($asesores)): ?>
                                                <?php foreach ($asesores as $asesor): ?>
                                                    <tr data-asesor-id="<?php echo $asesor['cedula']; ?>">
                                                        <td>
                                                            <div class="user-info">
                                                                <div class="user-avatar">
                                                                    <?php echo strtoupper(substr($asesor['nombre_completo'], 0, 1)); ?>
                                                                </div>
                                                                <div class="user-details">
                                                                    <strong><?php echo htmlspecialchars($asesor['nombre_completo']); ?></strong>
                                                                    <small>Usuario: <?php echo $asesor['usuario']; ?></small>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td>
                                                            <span class="client-count"><?php echo $asesor['clientes_asignados'] ?? 0; ?></span>
                                                        </td>
                                                        <td>
                                                            <span class="managed-count"><?php echo $asesor['clientes_gestionados'] ?? 0; ?></span>
                                                        </td>
                                                        <td>
                                                            <span class="estado-badge estado-<?php echo $asesor['estado']; ?>">
                                                                <i class="fas fa-circle"></i>
                                                                <?php echo ucfirst($asesor['estado']); ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <span class="last-activity">
                                                                <?php echo isset($asesor['ultima_actividad']) ? date('d/m/Y H:i', strtotime($asesor['ultima_actividad'])) : 'N/A'; ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <div class="action-buttons">
                                                                <button class="btn-action btn-details" onclick="verDetallesAsesor('<?php echo $asesor['cedula']; ?>')" title="Ver Detalles">
                                                                    <i class="fas fa-eye"></i>
                                                                </button>
                                                                <button class="btn-action btn-assign" onclick="asignarClienteAsesor('<?php echo $asesor['cedula']; ?>')" title="Asignar Cliente">
                                                                    <i class="fas fa-user-plus"></i>
                                                                </button>
                                                                <button class="btn-action btn-message" onclick="enviarMensaje('<?php echo $asesor['cedula']; ?>')" title="Enviar Mensaje">
                                                                    <i class="fas fa-envelope"></i>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="6" class="no-data">
                                                        <i class="fas fa-users"></i>
                                                        <p>No hay asesores asignados</p>
                                                        <small>Contacte al administrador para asignar asesores a su equipo</small>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <aside class="right-sidebar">
                        <h4>Acciones Rápidas</h4>
                        <div class="quick-actions-sidebar">
                            <button class="action-btn-sidebar" onclick="openModal('nueva-tarea')">
                                <i class="fas fa-plus"></i> Nueva Tarea
                            </button>
                            <button class="action-btn-sidebar" onclick="openModal('asignar-cliente')">
                                <i class="fas fa-user-plus"></i> Asignar Cliente
                            </button>
                            <button class="action-btn-sidebar" onclick="openModal('generar-reporte')">
                                <i class="fas fa-file-alt"></i> Reporte
                            </button>
                            <button class="action-btn-sidebar" onclick="openModal('configuracion')">
                                <i class="fas fa-cog"></i> Configuración
                            </button>
                        </div>
                    </aside>
                </div>
            </div>
        </section>
    </div>

    <script src="assets/js/coord-dashboard.js"></script>

</body>
</html>
