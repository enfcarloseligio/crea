<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/class-crea-tableros-admin.php
 *
 * Panel de los tableros: crear, editar con vista previa, duplicar y eliminar. Solo administradores.
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Tableros_Admin {

	const PAGINA = 'crea-tableros';

	public function __construct() {
		add_action( 'admin_init', array( $this, 'procesar' ) );
		add_action( 'wp_ajax_crea_tablero_previa', array( $this, 'ajax_previa' ) );
		add_action( 'wp_ajax_crea_tablero_guardar', array( $this, 'ajax_guardar' ) );
	}

	public static function url( $datos = array() ) {
		return add_query_arg( $datos, admin_url( 'admin.php?page=' . self::PAGINA ) );
	}

	public function mostrar() {
		$tablero = isset( $_GET['tablero'] ) ? CREA_Tableros::leer( intval( $_GET['tablero'] ) ) : null;
		include CREA_PATH . 'admin/partials/' . ( $tablero ? 'crea-tablero-editor.php' : 'crea-tableros.php' );
	}

	/**
	 * Crea, duplica o elimina un tablero desde la lista.
	 */
	public function procesar() {
		if ( ! isset( $_POST['crea_tablero_accion'] ) || ! current_user_can( 'manage_options' ) ) return;
		check_admin_referer( 'crea_tableros', 'crea_tableros_nonce' );
		$accion = sanitize_key( $_POST['crea_tablero_accion'] );
		$id     = isset( $_POST['tablero'] ) ? intval( $_POST['tablero'] ) : 0;

		if ( $accion === 'crear' ) {
			$base_id = isset( $_POST['base_id'] ) ? intval( $_POST['base_id'] ) : 0;
			$nombre  = isset( $_POST['nombre'] ) ? self::nombre( wp_unslash( $_POST['nombre'] ) ) : '';
			$origen  = CREA_Consultas::origen( $base_id );
			if ( ! $origen ) $this->volver( 'sin_variables' );
			if ( $nombre === '' ) $nombre = $origen['base']['form_name'];
			$id = CREA_Tableros::guardar( $base_id, array( 'nombre' => $nombre, 'descripcion' => '', 'config' => CREA_Tableros::proponer( $origen ), 'permisos' => null ) );
			$this->volver( $id ? 'creado' : 'error', $id );
		}

		$tablero = CREA_Tableros::leer( $id );
		if ( ! $tablero ) $this->volver( 'error' );
		if ( $accion === 'eliminar' ) $this->volver( CREA_Tableros::eliminar( $id ) ? 'eliminado' : 'error' );
		if ( $accion === 'duplicar' ) {
			$permisos = $tablero['permisos'] === null || $tablero['permisos'] === '' ? null : CREA_Permisos::ordenar_quienes( json_decode( $tablero['permisos'], true ) );
			$nuevo    = CREA_Tableros::guardar( $tablero['form_id'], array( 'nombre' => self::nombre( $tablero['nombre'] . ' (copia)' ), 'descripcion' => (string) $tablero['descripcion'], 'config' => $tablero['config'], 'permisos' => $permisos ) );
			$this->volver( $nuevo ? 'creado' : 'error', $nuevo );
		}
		$this->volver( 'error' );
	}

	private function volver( $mensaje, $id = 0 ) {
		wp_safe_redirect( self::url( array_filter( array( 'tablero' => $id, 'msg' => $mensaje ) ) ) );
		exit;
	}

	private static function nombre( $texto ) {
		return mb_substr( sanitize_text_field( $texto ), 0, 150 );
	}

	/**
	 * Revisa la petición del editor. Si algo falla, responde el error y termina.
	 *
	 * @return array tablero, origen, configuración limpia y datos recibidos.
	 */
	private function peticion() {
		if ( ! check_ajax_referer( 'crea_tableros_editor', 'security', false ) ) wp_send_json_error( array( 'Tu sesión cambió o terminó. Recarga la página.' ), 403 );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( array( 'Permisos insuficientes.' ), 403 );
		$tablero = CREA_Tableros::leer( isset( $_POST['tablero'] ) ? intval( $_POST['tablero'] ) : 0 );
		$origen  = $tablero ? CREA_Consultas::origen( $tablero['form_id'] ) : null;
		if ( ! $origen ) wp_send_json_error( array( 'El tablero o su base ya no existen.' ), 404 );
		$recibido = isset( $_POST['datos'] ) && is_string( $_POST['datos'] ) ? json_decode( wp_unslash( $_POST['datos'] ), true ) : null;
		if ( ! is_array( $recibido ) || ! isset( $recibido['config'] ) || ! is_array( $recibido['config'] ) ) wp_send_json_error( array( 'No llegaron los datos completos. Inténtalo de nuevo.' ), 400 );
		return array( $tablero, $origen, CREA_Tableros::limpiar( $recibido['config'] ), $recibido );
	}

	/**
	 * Calcula el tablero como quedaría, sin guardarlo.
	 */
	public function ajax_previa() {
		list( , $origen, $config, $recibido ) = $this->peticion();
		$valores = array();
		foreach ( $config['tarjetas'] as $tarjeta ) {
			if ( $tarjeta['cond_variable'] !== '' && ! isset( $valores[ $tarjeta['cond_variable'] ] ) ) $valores[ $tarjeta['cond_variable'] ] = CREA_Calculos::valores( $origen, $tarjeta['cond_variable'] );
		}
		wp_send_json_success( array(
			'errores' => CREA_Tableros::errores( $origen, $config ),
			'valores' => (object) $valores,
			'datos'   => CREA_Tableros::datos( $origen, $config, isset( $recibido['filtros'] ) ? $recibido['filtros'] : null, false ),
		) );
	}

	public function ajax_guardar() {
		list( $tablero, $origen, $config, $recibido ) = $this->peticion();
		$errores = CREA_Tableros::errores( $origen, $config );
		$nombre  = isset( $recibido['nombre'] ) && is_string( $recibido['nombre'] ) ? self::nombre( $recibido['nombre'] ) : '';
		if ( $nombre === '' ) array_unshift( $errores, 'Escribe el nombre del tablero.' );
		if ( $errores ) wp_send_json_error( $errores, 422 );

		// Si otra persona lo guardó mientras estaba abierto, no se pisan sus cambios
		if ( ! isset( $recibido['version'] ) || $recibido['version'] !== (string) $tablero['updated_at'] ) wp_send_json_error( array( 'Este tablero se guardó desde otra ventana. Recarga la página para ver la versión actual; lo que cambiaste aquí se perderá.' ), 409 );

		$permisos = null;
		if ( isset( $recibido['permisos'] ) && is_array( $recibido['permisos'] ) ) $permisos = CREA_Permisos::limpiar_quienes( $recibido['permisos'] );
		$datos = array( 'nombre' => $nombre, 'descripcion' => isset( $recibido['descripcion'] ) && is_string( $recibido['descripcion'] ) ? sanitize_textarea_field( $recibido['descripcion'] ) : '', 'config' => $config, 'permisos' => $permisos );
		if ( ! CREA_Tableros::guardar( $tablero['form_id'], $datos, $tablero['id'] ) ) wp_send_json_error( array( 'No se pudo guardar. Inténtalo de nuevo.' ), 500 );
		wp_send_json_success( array( 'version' => CREA_Tableros::leer( $tablero['id'] )['updated_at'] ) );
	}
}
