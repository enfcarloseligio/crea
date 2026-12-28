<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/partials/builder-tabs/builder_importar.php
 *
 * Pestaña «Importar y exportar»: carga de CSV o Excel con revisión previa, lotes y descargas completas.
 * El comportamiento está en admin/assets/js/crea-importar.js.
 */
if ( ! defined( 'WPINC' ) ) { die; }

global $wpdb;
$bases   = $wpdb->get_results( "SELECT id, form_name, form_slug FROM {$wpdb->prefix}crea_forms ORDER BY form_name ASC", ARRAY_A );
$base_id = isset( $_GET['base_id'] ) ? intval( $_GET['base_id'] ) : 0;
$elegida = null;
foreach ( (array) $bases as $b ) {
	if ( (int) $b['id'] === $base_id ) $elegida = $b;
}
$variables = $elegida ? $wpdb->get_results( $wpdb->prepare( "SELECT field_name, field_slug, field_type, is_required FROM {$wpdb->prefix}crea_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", $base_id ), ARRAY_A ) : array();
?>

<div class="crea-card" style="border-top: 4px solid var(--crea-primary);">
	<div class="crea-card-header"><h2>Importar y exportar</h2></div>

	<form method="get" action="admin.php" style="margin-bottom: 25px;">
		<input type="hidden" name="page" value="crea-builder">
		<input type="hidden" name="tab" value="importar">
		<label for="crea-importar-base" style="font-weight: 600; display: block; margin-bottom: 8px;">Base de datos:</label>
		<select name="base_id" id="crea-importar-base" class="crea-searchable-select" onchange="this.form.submit()">
			<option value="0">-- Selecciona una base --</option>
			<?php foreach ( (array) $bases as $b ) : ?>
				<option value="<?php echo intval( $b['id'] ); ?>" <?php selected( $base_id, (int) $b['id'] ); ?>><?php echo esc_html( $b['form_name'] . ' (' . $b['form_slug'] . ')' ); ?></option>
			<?php endforeach; ?>
		</select>
	</form>

	<?php if ( $elegida && ! $variables ) : ?>
		<p>Esta base todavía no tiene variables. Agrégalas primero en la pestaña <strong>Variables</strong>.</p>
	<?php elseif ( $elegida ) :
		$enlace = function ( $que ) use ( $base_id ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=crea_exportar&base_id=' . $base_id . '&que=' . $que ), 'crea_exportar_' . $base_id );
		};
	?>
		<h3>Exportar</h3>
		<p>
			<a class="button" href="<?php echo esc_url( $enlace( 'base' ) ); ?>">Base completa (CSV)</a>
			<a class="button" href="<?php echo esc_url( $enlace( 'diccionario' ) ); ?>">Diccionario de datos (CSV)</a>
		</p>

		<h3>Importar</h3>
		<div id="crea-importador" data-base="<?php echo intval( $base_id ); ?>" data-variables="<?php echo htmlspecialchars( wp_json_encode( $variables ), ENT_QUOTES, 'UTF-8', true ); ?>">
			<p class="description">El archivo se lee en tu navegador y no se guarda en el servidor. La primera fila debe tener los nombres de las columnas.</p>
			<p>
				<label for="crea-archivo" style="font-weight: 600;">1. Archivo CSV o Excel</label><br>
				<input type="file" id="crea-archivo" accept=".csv,.xlsx,.xls">
				<label for="crea-hoja" id="crea-hoja-grupo" hidden> Hoja: <select id="crea-hoja"></select></label>
			</p>
			<div id="crea-paso-columnas" hidden>
				<h4>2. Qué columna va en cada variable</h4>
				<table class="widefat striped" id="crea-columnas"><thead><tr><th scope="col">Columna del archivo</th><th scope="col">Ejemplo</th><th scope="col">Variable de la base</th></tr></thead><tbody></tbody></table>
				<p id="crea-sin-columna" class="description"></p>
				<p><label>Folio que identifica cada renglón: <select id="crea-clave"><option value="">Ninguno</option></select></label>
				<span class="description">Si ya existe en la base, el renglón se omite. Permite repetir una importación sin duplicar.</span></p>
				<p><label><input type="checkbox" id="crea-con-errores"> Importar también los renglones con errores, marcados <strong>«por revisar»</strong>. El dato con error queda vacío y su valor original se conserva en una nota.</label></p>
				<p><button type="button" class="button button-large" id="crea-revisar">3. Revisar sin guardar</button>
				<button type="button" class="button button-primary button-large" id="crea-importar" disabled>4. Importar</button></p>
			</div>
			<progress id="crea-avance" max="100" value="0" style="width: 100%;" hidden></progress>
			<div id="crea-resultado" role="status" aria-live="polite"></div>
		</div>

		<?php $lotes = CREA_Importador::lotes( $base_id ); if ( $lotes ) : ?>
		<h3>Importaciones anteriores</h3>
		<table class="widefat striped">
			<thead><tr><th scope="col">Fecha</th><th scope="col">Archivo</th><th scope="col">Quién</th><th scope="col">Guardados</th><th scope="col">Por revisar</th><th scope="col">Omitidos</th><th scope="col">Acción</th></tr></thead>
			<tbody>
			<?php foreach ( $lotes as $lote ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( 'd/m/Y H:i', (int) strtotime( $lote['created_at'] . ' UTC' ) ) ); ?></td>
					<td><?php echo esc_html( $lote['archivo'] ); ?></td>
					<td><?php echo esc_html( $lote['user_name'] ); ?></td>
					<td><?php echo intval( $lote['guardadas'] ); ?></td>
					<td><?php echo intval( $lote['por_revisar'] ); ?></td>
					<td><?php echo intval( $lote['omitidas'] ); ?></td>
					<td><?php if ( $lote['undone_at'] ) : ?>Deshecha<?php else : ?><button type="button" class="button crea-deshacer" data-lote="<?php echo intval( $lote['id'] ); ?>" data-total="<?php echo intval( $lote['guardadas'] ) + intval( $lote['por_revisar'] ); ?>">Deshacer</button><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>

		<script src="<?php echo esc_url( CREA_URL . 'assets/libs/sheetjs/xlsx.full.min.js?ver=0.20.3' ); ?>"></script>
		<script src="<?php echo esc_url( CREA_URL . 'admin/assets/js/crea-importar.js?ver=' . CREA_VERSION ); ?>"></script>
	<?php endif; ?>
</div>
