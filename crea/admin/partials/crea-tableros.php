<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/partials/crea-tableros.php
 *
 * Lista de tableros y formulario para crear uno.
 */
if ( ! defined( 'WPINC' ) ) { die; }

global $wpdb;
$bases    = (array) $wpdb->get_results( "SELECT id, form_name, form_slug FROM {$wpdb->prefix}crea_forms ORDER BY form_name ASC", ARRAY_A );
$tableros = CREA_Tableros::lista();
$avisos   = array(
	'eliminado'     => array( 'success', 'Tablero eliminado. Los registros de la base no cambiaron.' ),
	'sin_variables' => array( 'error', 'Esa base todavía no tiene variables. Agrégalas y vuelve a crear el tablero.' ),
	'error'         => array( 'error', 'No se pudo completar la acción. Inténtalo de nuevo.' ),
);
$msg = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : '';
?>
<div class="wrap">
	<h1 class="wp-heading-inline">Tableros</h1>
	<hr class="wp-header-end">
	<?php if ( isset( $avisos[ $msg ] ) ) : ?>
		<div class="notice notice-<?php echo esc_attr( $avisos[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $avisos[ $msg ][1] ); ?></p></div>
	<?php endif; ?>

	<div class="crea-card" style="border-top: 4px solid var(--crea-primary);">
		<div class="crea-card-header"><h2>Crear un tablero</h2></div>
		<?php if ( $bases ) : ?>
		<form method="post" class="crea-tableros-crear">
			<?php wp_nonce_field( 'crea_tableros', 'crea_tableros_nonce' ); ?>
			<input type="hidden" name="crea_tablero_accion" value="crear">
			<p><label for="crea-tablero-base">Base de datos</label>
				<select name="base_id" id="crea-tablero-base" required>
					<option value="">Elige una base</option>
					<?php foreach ( $bases as $b ) : ?><option value="<?php echo intval( $b['id'] ); ?>"><?php echo esc_html( $b['form_name'] . ' (' . $b['form_slug'] . ')' ); ?></option><?php endforeach; ?>
				</select></p>
			<p><label for="crea-tablero-nombre">Nombre</label>
				<input type="text" name="nombre" id="crea-tablero-nombre" maxlength="150" placeholder="Si lo dejas vacío, el de la base"></p>
			<p><button type="submit" class="button button-primary">Crear tablero</button></p>
		</form>
		<p class="description">Se crea con una propuesta según las variables de la base; después la ajustas a tu gusto.</p>
		<?php else : ?>
		<p>Primero crea una base de datos en <a href="<?php echo esc_url( admin_url( 'admin.php?page=crea-builder' ) ); ?>">Mis Bases</a>.</p>
		<?php endif; ?>
	</div>

	<?php if ( $tableros ) : ?>
	<div class="crea-card" style="overflow-x: auto;">
		<table class="crea-table">
			<thead><tr><th>Tablero</th><th>Base</th><th>Lo ven</th><th>Shortcode</th><th>Acciones</th></tr></thead>
			<tbody>
			<?php foreach ( $tableros as $t ) : $sc = 'crea-sc-tablero-' . intval( $t['id'] ); ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( CREA_Tableros_Admin::url( array( 'tablero' => intval( $t['id'] ) ) ) ); ?>"><?php echo esc_html( $t['nombre'] ); ?></a></strong></td>
					<td><?php echo esc_html( $t['form_name'] ); ?></td>
					<td><?php echo $t['permisos'] === null || $t['permisos'] === '' ? 'Quien consulta la base' : esc_html( CREA_Permisos::describir( array( 'ver' => CREA_Permisos::ordenar_quienes( json_decode( $t['permisos'], true ) ) ), 'ver' ) ); ?></td>
					<td><code id="<?php echo esc_attr( $sc ); ?>">[crea_tablero_<?php echo intval( $t['id'] ); ?>]</code> <button type="button" class="button button-small crea-copy-btn" data-target="<?php echo esc_attr( $sc ); ?>">Copiar</button></td>
					<td>
						<form method="post" class="crea-tableros-acciones">
							<?php wp_nonce_field( 'crea_tableros', 'crea_tableros_nonce', true, true ); ?>
							<input type="hidden" name="tablero" value="<?php echo intval( $t['id'] ); ?>">
							<a class="button button-small" href="<?php echo esc_url( CREA_Tableros_Admin::url( array( 'tablero' => intval( $t['id'] ) ) ) ); ?>">Editar</a>
							<button type="submit" class="button button-small" name="crea_tablero_accion" value="duplicar">Duplicar</button>
							<button type="submit" class="button button-small button-link-delete" name="crea_tablero_accion" value="eliminar" onclick="return confirm(<?php echo esc_attr( wp_json_encode( '¿Eliminar el tablero «' . $t['nombre'] . '»? Los registros de la base no cambian.' ) ); ?>);">Eliminar</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</div>
