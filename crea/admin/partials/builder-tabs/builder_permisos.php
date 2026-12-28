<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/partials/builder-tabs/builder_permisos.php
 *
 * Pestaña «Permisos»: quién captura, consulta, corrige y descarga en cada base.
 */
if ( ! defined( 'WPINC' ) ) { die; }

global $wpdb;
$bases   = $wpdb->get_results( "SELECT id, form_name, form_slug FROM {$wpdb->prefix}crea_forms ORDER BY form_name ASC", ARRAY_A );
$base_id = isset( $_GET['base_id'] ) ? intval( $_GET['base_id'] ) : 0;
$elegida = null;
foreach ( (array) $bases as $b ) {
	if ( (int) $b['id'] === $base_id ) $elegida = $b;
}
$permisos = $elegida ? CREA_Permisos::de_base( $base_id ) : null;
$valores  = $permisos !== null ? $permisos : CREA_Permisos::limpiar( array() );
// El administrador siempre puede: mostrarlo como opción haría pensar que se le puede quitar el acceso
$roles    = array_diff_key( wp_roles()->roles, array( 'administrator' => true ) );
?>

<?php if ( isset( $_GET['msg'] ) && $_GET['msg'] === 'perms_saved' ) : ?>
	<div class="notice notice-success is-dismissible"><p>Permisos guardados.</p></div>
<?php endif; ?>

<div class="crea-card" style="border-top: 4px solid var(--crea-primary);">
	<div class="crea-card-header"><h2>Permisos por base</h2></div>

	<form method="get" action="admin.php" style="margin-bottom: 25px;">
		<input type="hidden" name="page" value="crea-builder">
		<input type="hidden" name="tab" value="permisos">
		<label for="crea-permisos-base" style="font-weight: 600; display: block; margin-bottom: 8px;">Base de datos:</label>
		<select name="base_id" id="crea-permisos-base" class="crea-searchable-select" onchange="this.form.submit()">
			<option value="0">-- Selecciona una base --</option>
			<?php foreach ( (array) $bases as $b ) : ?>
				<option value="<?php echo intval( $b['id'] ); ?>" <?php selected( $base_id, (int) $b['id'] ); ?>><?php echo esc_html( $b['form_name'] . ' (' . $b['form_slug'] . ')' ); ?></option>
			<?php endforeach; ?>
		</select>
		<noscript><button type="submit" class="button">Ver</button></noscript>
	</form>

	<?php if ( $elegida ) : ?>
	<form method="post" id="crea-form-permisos">
		<?php wp_nonce_field( 'crea_save_perms_' . $base_id, 'crea_perms_nonce' ); ?>
		<input type="hidden" name="save_permissions" value="1">
		<input type="hidden" name="base_id" value="<?php echo intval( $base_id ); ?>">

		<fieldset style="margin-bottom: 20px;">
			<legend style="font-weight: 600; margin-bottom: 8px;">¿Quién tiene acceso a «<?php echo esc_html( $elegida['form_name'] ); ?>»?</legend>
			<p><label><input type="radio" name="permisos_modo" value="general" <?php checked( $permisos === null ); ?>> <strong>Permisos generales:</strong> capturan desde Colaborador; consultan, corrigen y descargan desde Editor.</label></p>
			<p><label><input type="radio" name="permisos_modo" value="propio" <?php checked( $permisos !== null ); ?>> <strong>Permisos propios de esta base:</strong> solo las personas y los roles que elijas.</label></p>
		</fieldset>

		<div id="crea-permisos-propios" <?php echo $permisos === null ? 'hidden' : ''; ?>>
			<p class="description">Los administradores siempre tienen acceso. Para datos personales, elige personas en lugar de roles.</p>
			<?php foreach ( CREA_Permisos::ETIQUETAS as $accion => $etiqueta ) : ?>
			<fieldset style="border: 1px solid #E2E8F0; border-radius: 8px; padding: 15px; margin-bottom: 15px;">
				<legend style="font-weight: 600; padding: 0 8px;"><?php echo esc_html( $etiqueta ); ?></legend>
				<label for="crea-usuarios-<?php echo esc_attr( $accion ); ?>" style="display: block; margin-bottom: 4px;">Personas</label>
				<select multiple name="permisos[<?php echo esc_attr( $accion ); ?>][usuarios][]" id="crea-usuarios-<?php echo esc_attr( $accion ); ?>" class="crea-buscar-usuarios" style="width: 100%;">
					<?php foreach ( $valores[ $accion ]['usuarios'] as $id ) : $usuario = get_userdata( $id ); if ( ! $usuario ) continue; ?>
						<option value="<?php echo intval( $id ); ?>" selected><?php echo esc_html( $usuario->display_name . ' (' . $usuario->user_login . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
				<div style="display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 12px;">
					<?php foreach ( $roles as $rol => $datos ) : ?>
						<label><input type="checkbox" name="permisos[<?php echo esc_attr( $accion ); ?>][roles][]" value="<?php echo esc_attr( $rol ); ?>" <?php checked( in_array( $rol, $valores[ $accion ]['roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $datos['name'] ) ); ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<?php endforeach; ?>
			<p class="description">Quitar la descarga oculta los botones, pero quien puede consultar la tabla ve los datos en su pantalla y podría copiarlos.</p>
		</div>

		<p style="text-align: right;"><button type="submit" class="button button-primary button-large">Guardar permisos</button></p>
	</form>

	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const propios = document.getElementById('crea-permisos-propios');
		document.querySelectorAll('[name="permisos_modo"]').forEach(opcion => opcion.addEventListener('change', () => { propios.hidden = opcion.value !== 'propio'; }));

		if (typeof jQuery === 'undefined' || !jQuery.fn.select2) return;
		jQuery('.crea-buscar-usuarios').select2({
			width: '100%',
			placeholder: 'Escribe un nombre, usuario o correo',
			minimumInputLength: 2,
			language: { inputTooShort: () => 'Escribe al menos 2 letras', noResults: () => 'Sin resultados', searching: () => 'Buscando…', errorLoading: () => 'No se pudo buscar' },
			ajax: {
				url: crea_ajax_obj.ajax_url, type: 'POST', delay: 250, dataType: 'json',
				data: params => ({ action: 'crea_buscar_usuarios', security: crea_ajax_obj.nonce, termino: params.term }),
				processResults: respuesta => ({ results: respuesta.success ? respuesta.data : [] })
			}
		});
	});
	</script>
	<?php endif; ?>
</div>
