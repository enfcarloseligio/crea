<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/partials/crea-builder.php
 */
if ( ! defined( 'WPINC' ) ) { die; }

$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'bases';
if ( ! in_array( $active_tab, array( 'bases', 'variables', 'permisos', 'importar', 'auditoria' ), true ) ) $active_tab = 'bases';
?>

<div class="wrap">
	<h1 class="wp-heading-inline">Gestor de Bases de Datos</h1>
	<hr class="wp-header-end">

	<h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">
		<a href="?page=crea-builder&tab=bases" class="nav-tab <?php echo $active_tab == 'bases' ? 'nav-tab-active' : ''; ?>">Mis Bases</a>
		<a href="?page=crea-builder&tab=variables" class="nav-tab <?php echo $active_tab == 'variables' ? 'nav-tab-active' : ''; ?>">Variables (Columnas)</a>
		<a href="?page=crea-builder&tab=permisos" class="nav-tab <?php echo $active_tab == 'permisos' ? 'nav-tab-active' : ''; ?>">Permisos</a>
		<a href="?page=crea-builder&tab=importar" class="nav-tab <?php echo $active_tab == 'importar' ? 'nav-tab-active' : ''; ?>">Importar y exportar</a>
		<a href="?page=crea-builder&tab=auditoria" class="nav-tab <?php echo $active_tab == 'auditoria' ? 'nav-tab-active' : ''; ?>">Auditoría (Base)</a>
	</h2>

	<?php
	$tab_file = CREA_PATH . 'admin/partials/builder-tabs/builder_' . $active_tab . '.php';
	if ( file_exists( $tab_file ) ) {
		include_once $tab_file;
	} else {
		echo '<div class="crea-card"><div class="crea-card-header"><h2>En construcción</h2></div><p>Esta sección estará disponible próximamente.</p></div>';
	}
	?>
</div>