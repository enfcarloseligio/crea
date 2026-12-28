<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/partials/settings-tabs/settings_permisos.php
 */
if ( ! defined( 'WPINC' ) ) { die; }
?>
<div class="crea-card" style="border-top: 4px solid var(--crea-primary);">
	<div class="crea-card-header">
		<h2>Permisos y Accesos</h2>
	</div>
	<p>Los permisos se asignan en cada base. Solo los administradores crean bases, cambian su estructura y reparten permisos.</p>
	<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=crea-builder&tab=permisos' ) ); ?>">Ir a los permisos por base</a></p>
</div>