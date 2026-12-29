<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/partials/crea-tablero-editor.php
 *
 * Editor de un tablero con vista previa. Los controles de las tarjetas los arma crea-tableros-editor.js.
 *
 * @var array $tablero Lo que devuelve CREA_Tableros::leer().
 */
if ( ! defined( 'WPINC' ) ) { die; }

$origen = CREA_Consultas::origen( $tablero['form_id'] );
if ( ! $origen ) {
	echo '<div class="wrap"><h1>Tablero</h1><div class="notice notice-error"><p>La base de este tablero ya no existe o no tiene variables.</p></div><p><a href="' . esc_url( CREA_Tableros_Admin::url() ) . '">Volver a los tableros</a></p></div>';
	return;
}

CREA_Tableros::encolar();
wp_enqueue_script( 'crea-tableros-editor', CREA_URL . 'admin/assets/js/crea-tableros-editor.js', array( 'crea-tablero', 'jquery', 'select2' ), CREA_VERSION, true );
$variables = array( array( 'id' => CREA_Calculos::FECHA_CAPTURA, 'nombre' => 'Fecha de captura', 'tipo' => 'date' ) );
foreach ( $origen['variables'] as $v ) {
	if ( in_array( $v['field_type'], array_merge( CREA_Calculos::AGRUPABLES, CREA_Calculos::MEDIBLES ), true ) ) $variables[] = array( 'id' => (string) $v['id'], 'nombre' => $v['field_name'], 'tipo' => $v['field_type'] );
}
wp_localize_script( 'crea-tableros-editor', 'crea_tableros_editor', array(
	'datos' => wp_json_encode( array(
		'tablero' => (int) $tablero['id'], 'token' => wp_create_nonce( 'crea_tableros_editor' ), 'version' => (string) $tablero['updated_at'],
		'config' => $tablero['config'], 'variables' => $variables, 'tipos' => CREA_Tableros::TIPOS, 'calculos' => CREA_Tableros::CALCULOS,
		'periodos' => CREA_Tableros::PERIODOS, 'limites' => CREA_Tableros::LIMITES, 'max_tarjetas' => CREA_Tableros::MAX_TARJETAS, 'max_filtros' => CREA_Tableros::MAX_FILTROS,
	) ),
) );

$propios = $tablero['permisos'] !== null && $tablero['permisos'] !== '';
$quienes = CREA_Permisos::ordenar_quienes( $propios ? json_decode( $tablero['permisos'], true ) : array() );
$roles   = array_diff_key( wp_roles()->roles, array( 'administrator' => true ) );
?>
<div class="wrap" id="crea-editor-tablero">
	<h1 class="wp-heading-inline">Editar tablero</h1>
	<a class="page-title-action" href="<?php echo esc_url( CREA_Tableros_Admin::url() ); ?>">Todos los tableros</a>
	<hr class="wp-header-end">
	<p>Base: <strong><?php echo esc_html( $origen['base']['form_name'] ); ?></strong> · Para mostrarlo, pega en una página <code id="crea-sc-tablero">[crea_tablero_<?php echo intval( $tablero['id'] ); ?>]</code>
		<button type="button" class="button button-small crea-copy-btn" data-target="crea-sc-tablero">Copiar</button></p>

	<div class="crea-editor-columnas">
		<div class="crea-editor-controles">
			<div class="crea-card">
				<div class="crea-card-header"><h2>General</h2></div>
				<p><label for="crea-t-nombre">Nombre</label><input type="text" id="crea-t-nombre" maxlength="150" value="<?php echo esc_attr( $tablero['nombre'] ); ?>"></p>
				<p><label for="crea-t-descripcion">Descripción</label><textarea id="crea-t-descripcion" rows="2"><?php echo esc_textarea( (string) $tablero['descripcion'] ); ?></textarea></p>
				<p><label for="crea-t-fecha">Filtro de año y mes</label><select id="crea-t-fecha"></select></p>
				<fieldset><legend>Otros filtros (hasta <?php echo intval( CREA_Tableros::MAX_FILTROS ); ?>)</legend><div id="crea-t-filtros"></div></fieldset>
				<p><label for="crea-t-minimo">Proteger cifras pequeñas</label>
					<select id="crea-t-minimo" aria-describedby="crea-t-minimo-nota">
						<?php foreach ( CREA_Tableros::MINIMOS as $m ) : ?><option value="<?php echo intval( $m ); ?>"><?php echo $m ? 'Ocultar las menores de ' . intval( $m ) : 'No proteger'; ?></option><?php endforeach; ?>
					</select></p>
				<p class="description" id="crea-t-minimo-nota">Con datos de personas, déjalo activado. Además de ocultar, redondea los conteos para que no se deduzcan restando. Se aplica a todos, también a los administradores.</p>
				<p><label class="crea-en-linea"><input type="checkbox" id="crea-t-descargas"> Permitir descargar cada tarjeta (imagen y CSV)</label></p>
			</div>

			<div class="crea-card">
				<div class="crea-card-header"><h2>Tarjetas</h2></div>
				<div id="crea-t-tarjetas"></div>
				<p><button type="button" class="button" id="crea-t-agregar">Agregar tarjeta</button></p>
			</div>

			<div class="crea-card">
				<div class="crea-card-header"><h2>Quién lo ve</h2></div>
				<p><label class="crea-en-linea"><input type="radio" name="crea-t-modo" value="base" <?php checked( ! $propios ); ?>> Quien puede consultar la base</label></p>
				<p><label class="crea-en-linea"><input type="radio" name="crea-t-modo" value="propio" <?php checked( $propios ); ?>> Solo las personas y los roles que elijas</label></p>
				<div id="crea-t-propios" <?php echo $propios ? '' : 'hidden'; ?>>
					<p><label for="crea-t-usuarios">Personas</label>
						<select multiple id="crea-t-usuarios" style="width: 100%;">
							<?php foreach ( $quienes['usuarios'] as $id ) : $usuario = get_userdata( $id ); if ( ! $usuario ) continue; ?>
								<option value="<?php echo intval( $id ); ?>" selected><?php echo esc_html( $usuario->display_name . ' (' . $usuario->user_login . ')' ); ?></option>
							<?php endforeach; ?>
						</select></p>
					<fieldset><legend>Roles</legend>
						<?php foreach ( $roles as $rol => $datos ) : ?>
							<label class="crea-en-linea"><input type="checkbox" class="crea-t-rol" value="<?php echo esc_attr( $rol ); ?>" <?php checked( in_array( $rol, $quienes['roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $datos['name'] ) ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description">Verán los resultados sin poder abrir los registros. Los administradores siempre tienen acceso.</p>
				</div>
			</div>
		</div>

		<div class="crea-editor-previa">
			<div class="crea-card">
				<div class="crea-card-header crea-editor-barra"><h2>Vista previa</h2>
					<span id="crea-t-aviso" role="status"></span>
					<button type="button" class="button button-primary" id="crea-t-guardar">Guardar</button></div>
				<ul id="crea-t-errores" class="crea-editor-errores" role="alert" hidden></ul>
				<div class="crea-tablero" id="crea-t-previa"></div>
			</div>
		</div>
	</div>
</div>
