<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-tableros.php
 *
 * Tableros: su configuración, quién los ve, su shortcode y los datos que piden al servidor.
 *
 * Quien ve un tablero recibe resultados, nunca registros. Los cálculos están en CREA_Calculos.
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Tableros {

	const TIPOS = array(
		'indicador' => 'Indicador (una cifra)',
		'barras'    => 'Barras',
		'linea'     => 'Línea de tiempo',
		'mapa'      => 'Mapa por entidad',
		'cruzada'   => 'Tabla cruzada',
	);

	const CALCULOS = array(
		'conteo'     => 'Contar registros',
		'porcentaje' => 'Porcentaje',
		'suma'       => 'Suma',
		'promedio'   => 'Promedio',
		'mediana'    => 'Mediana',
	);

	const PERIODOS = array( 'mes' => 'Mes', 'anio' => 'Año', 'mes_del_anio' => 'Mes del año (enero a diciembre)' );
	const ANCHOS   = array( 'cuarto', 'tercio', 'mitad', 'completo' );
	const LIMITES  = array( 5, 10, 15, 20, 35, 50 );

	/** Mínimo de registros para mostrar una cifra; cero no protege nada. */
	const MINIMOS = array( 0, 3, 5, 10 );

	const MAX_TARJETAS = 24;
	const MAX_FILTROS  = 6;

	public function __construct() {
		add_action( 'init', array( $this, 'registrar_shortcodes' ) );
		add_action( 'wp_ajax_crea_tablero_datos', array( $this, 'ajax_datos' ) );
	}

	// =========================================================
	// 1. TABLEROS GUARDADOS
	// =========================================================

	private static function tabla() {
		global $wpdb;
		return $wpdb->prefix . 'crea_tableros';
	}

	/**
	 * Un tablero con su configuración ya leída, o null.
	 */
	public static function leer( $id ) {
		global $wpdb;
		$fila = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::tabla() . ' WHERE id = %d', $id ), ARRAY_A );
		if ( ! $fila ) return null;
		$fila['config'] = self::limpiar( json_decode( (string) $fila['config'], true ) );
		return $fila;
	}

	/**
	 * Todos los tableros con el nombre de su base.
	 */
	public static function lista() {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT t.*, b.form_name FROM ' . self::tabla() . " t LEFT JOIN {$wpdb->prefix}crea_forms b ON b.id = t.form_id ORDER BY t.nombre ASC, t.id ASC", ARRAY_A );
	}

	/**
	 * Guarda un tablero y deja constancia en la auditoría de su base.
	 *
	 * @param array $datos nombre, descripcion, config (limpia) y permisos (null = los de la base).
	 * @param int   $id    Cero para crearlo.
	 * @return int Identificador, o cero si no se pudo.
	 */
	public static function guardar( $base_id, $datos, $id = 0 ) {
		global $wpdb;
		$antes = $id ? self::leer( $id ) : null;
		$ahora = gmdate( 'Y-m-d H:i:s' );
		$fila  = array(
			'nombre' => $datos['nombre'], 'descripcion' => $datos['descripcion'], 'config' => wp_json_encode( $datos['config'] ),
			'permisos' => $datos['permisos'] === null ? null : wp_json_encode( $datos['permisos'] ),
			'updated_by' => get_current_user_id(), 'updated_at' => $ahora,
		);
		if ( $antes ) {
			if ( false === $wpdb->update( self::tabla(), $fila, array( 'id' => (int) $id ) ) ) return 0;
		} else {
			$fila += array( 'form_id' => (int) $base_id, 'created_by' => get_current_user_id(), 'created_at' => $ahora );
			if ( ! $wpdb->insert( self::tabla(), $fila ) ) return 0;
			$id = (int) $wpdb->insert_id;
		}

		$resumen = function ( $t ) {
			$permisos = array_key_exists( 'permisos', $t ) && is_string( $t['permisos'] ) ? json_decode( $t['permisos'], true ) : ( isset( $t['permisos'] ) ? $t['permisos'] : null );
			return array(
				'Tablero'            => $t['nombre'],
				'Descripción'        => $t['descripcion'] !== '' ? $t['descripcion'] : 'Vacío',
				'Tarjetas'           => (string) count( $t['config']['tarjetas'] ),
				'Cifras protegidas'  => $t['config']['minimo'] ? 'Mínimo de ' . $t['config']['minimo'] . ' registros' : 'No',
				'Descargas'          => $t['config']['descargas'] ? 'Sí' : 'No',
				'Quién ve el tablero' => $t['permisos'] === null || $t['permisos'] === '' ? 'Quien consulta la base' : CREA_Permisos::describir( array( 'ver' => CREA_Permisos::ordenar_quienes( $permisos ) ), 'ver' ),
			);
		};
		$nuevo = $resumen( $datos );
		$viejo = $antes ? $resumen( $antes ) : array();
		$diff  = array();
		foreach ( $nuevo as $dato => $valor ) {
			if ( ! $antes || $dato === 'Tablero' || $viejo[ $dato ] !== $valor ) $diff[ $dato ] = array( 'old' => $antes ? $viejo[ $dato ] : 'N/A', 'new' => $valor );
		}
		if ( $antes && wp_json_encode( $antes['config'] ) !== wp_json_encode( $datos['config'] ) ) $diff['Contenido'] = array( 'old' => 'Versión anterior', 'new' => 'Modificado' );
		if ( ! $antes || count( $diff ) > 1 || $viejo['Tablero'] !== $nuevo['Tablero'] ) self::auditar( $antes ? $antes['form_id'] : $base_id, $antes ? 'edit_board' : 'add_board', $diff );
		return (int) $id;
	}

	public static function eliminar( $id ) {
		global $wpdb;
		$tablero = self::leer( $id );
		if ( ! $tablero || ! $wpdb->delete( self::tabla(), array( 'id' => (int) $id ), array( '%d' ) ) ) return false;
		self::auditar( $tablero['form_id'], 'delete_board', array( 'Tablero' => array( 'old' => $tablero['nombre'], 'new' => 'N/A (Eliminado)' ) ) );
		return true;
	}

	/**
	 * Elimina los tableros de una base que se borra.
	 */
	public static function olvidar( $base_id ) {
		global $wpdb;
		$wpdb->delete( self::tabla(), array( 'form_id' => (int) $base_id ), array( '%d' ) );
	}

	private static function auditar( $base_id, $accion, $diff ) {
		global $wpdb;
		$base    = $wpdb->get_row( $wpdb->prepare( "SELECT form_name, form_slug FROM {$wpdb->prefix}crea_forms WHERE id = %d", $base_id ), ARRAY_A );
		$persona = wp_get_current_user();
		$datos   = array(
			'user'      => array( 'ID' => $persona->ID, 'username' => $persona->user_login, 'name' => $persona->display_name ),
			'base_slug' => $base ? $base['form_slug'] : '', 'base_name' => $base ? $base['form_name'] : '', 'diff' => $diff,
		);
		$wpdb->insert( $wpdb->prefix . 'crea_audit_log', array( 'form_id' => (int) $base_id, 'action_type' => $accion, 'changes_json' => wp_json_encode( $datos ), 'user_id' => $persona->ID, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
	}

	// =========================================================
	// 2. CONFIGURACIÓN
	// =========================================================

	/**
	 * Da la forma esperada a la configuración, sin confiar en lo recibido.
	 *
	 * Las variables se guardan por su identificador numérico: cambiarles el nombre no rompe el tablero.
	 */
	public static function limpiar( $recibido ) {
		$recibido = is_array( $recibido ) ? $recibido : array();
		$dato     = function ( $de, $clave, $omision = '' ) { return isset( $de[ $clave ] ) && is_scalar( $de[ $clave ] ) ? (string) $de[ $clave ] : $omision; };
		$uno_de   = function ( $valor, $lista, $omision ) { return in_array( $valor, $lista, true ) ? $valor : $omision; };
		$variable = function ( $valor ) { return $valor === CREA_Calculos::FECHA_CAPTURA || preg_match( '/^[1-9]\d{0,18}$/', $valor ) ? $valor : ''; };
		$lista    = function ( $clave ) use ( $recibido ) { return isset( $recibido[ $clave ] ) && is_array( $recibido[ $clave ] ) ? $recibido[ $clave ] : array(); };

		$filtros = array();
		foreach ( $lista( 'filtros' ) as $id ) {
			$id = is_scalar( $id ) ? $variable( (string) $id ) : '';
			if ( $id !== '' && $id !== CREA_Calculos::FECHA_CAPTURA ) $filtros[] = $id;
		}

		$tarjetas = array();
		foreach ( array_slice( array_values( array_filter( $lista( 'tarjetas' ), 'is_array' ) ), 0, self::MAX_TARJETAS ) as $i => $t ) {
			$tarjetas[] = array(
				'id'            => 't' . ( $i + 1 ),
				'tipo'          => $uno_de( $dato( $t, 'tipo' ), array_keys( self::TIPOS ), 'indicador' ),
				'titulo'        => mb_substr( sanitize_text_field( $dato( $t, 'titulo' ) ), 0, 150 ),
				'ancho'         => $uno_de( $dato( $t, 'ancho' ), self::ANCHOS, 'mitad' ),
				'calculo'       => $uno_de( $dato( $t, 'calculo' ), array_keys( self::CALCULOS ), 'conteo' ),
				'medida'        => $variable( $dato( $t, 'medida' ) ),
				'variable'      => $variable( $dato( $t, 'variable' ) ),
				'periodo'       => $uno_de( $dato( $t, 'periodo' ), array_keys( self::PERIODOS ), 'mes' ),
				'variable2'     => $variable( $dato( $t, 'variable2' ) ),
				'periodo2'      => $uno_de( $dato( $t, 'periodo2' ), array_keys( self::PERIODOS ), 'anio' ),
				'orden'         => $uno_de( $dato( $t, 'orden' ), array( 'valor', 'natural' ), 'valor' ),
				'limite'        => $uno_de( (int) $dato( $t, 'limite' ), self::LIMITES, 10 ),
				'cond_variable' => $variable( $dato( $t, 'cond_variable' ) ),
				'cond_valor'    => mb_substr( $dato( $t, 'cond_valor' ), 0, 255 ),
			);
		}
		return array(
			'fecha'     => $variable( $dato( $recibido, 'fecha' ) ),
			'filtros'   => array_slice( array_values( array_unique( $filtros ) ), 0, self::MAX_FILTROS ),
			// Un dato dañado no debe dejar las cifras sin proteger
			'minimo'    => (int) $uno_de( $dato( $recibido, 'minimo', '5' ), array_map( 'strval', self::MINIMOS ), '5' ),
			'descargas' => (bool) $dato( $recibido, 'descargas' ),
			'tarjetas'  => $tarjetas,
		);
	}

	/**
	 * Revisa la configuración con las variables de la base.
	 *
	 * @return string[] Un mensaje por problema.
	 */
	public static function errores( $origen, $config ) {
		$errores = array();
		foreach ( $config['tarjetas'] as $i => $tarjeta ) {
			$falta = CREA_Calculos::falta( $origen, $tarjeta );
			if ( $falta === '' && $config['minimo'] && $tarjeta['calculo'] === 'suma' ) $falta = 'Una suma puede revelar el dato de una persona: usa el promedio, o quita la protección de cifras pequeñas.';
			if ( $falta !== '' ) $errores[] = sprintf( 'Tarjeta %d: %s', $i + 1, $falta );
		}
		foreach ( $config['filtros'] as $id ) {
			$variable = CREA_Calculos::dimension( $origen, $id );
			if ( ! $variable || $variable['field_type'] === 'date' ) $errores[] = 'Quita el filtro cuya variable ya no existe o no sirve para filtrar.';
		}
		$fecha = $config['fecha'] !== '' ? CREA_Calculos::dimension( $origen, $config['fecha'] ) : null;
		if ( $config['fecha'] !== '' && ( ! $fecha || $fecha['field_type'] !== 'date' ) ) $errores[] = 'La fecha del filtro de año y mes ya no existe.';
		return array_values( array_unique( $errores ) );
	}

	/**
	 * Tablero inicial según las variables de la base, para no empezar en blanco.
	 */
	public static function proponer( $origen ) {
		$fechas = $grupos = $mapa = array();
		foreach ( $origen['variables'] as $v ) {
			$id = (string) $v['id'];
			if ( $v['field_type'] === 'date' ) $fechas[] = $id;
			elseif ( ! $mapa && in_array( $v['field_type'], array( 'select', 'radio', 'text_short', 'relation' ), true ) && preg_match( '/(^|\s)(entidad|estado)(\s|$)/i', $v['field_name'] ) && self::parece_entidad( $origen, $id ) ) $mapa[] = $id;
			elseif ( in_array( $v['field_type'], array( 'select', 'radio', 'checkbox', 'relation' ), true ) ) $grupos[] = $id;
		}
		$fecha    = $fechas ? $fechas[0] : CREA_Calculos::FECHA_CAPTURA;
		$tarjetas = array(
			array( 'tipo' => 'indicador', 'ancho' => 'cuarto' ),
			array( 'tipo' => 'linea', 'variable' => $fecha, 'periodo' => 'mes', 'ancho' => 'completo' ),
		);
		if ( $mapa ) $tarjetas[] = array( 'tipo' => 'mapa', 'variable' => $mapa[0], 'ancho' => 'mitad' );
		foreach ( array_slice( $grupos, 0, 3 ) as $id ) $tarjetas[] = array( 'tipo' => 'barras', 'variable' => $id, 'ancho' => 'mitad' );
		return self::limpiar( array( 'fecha' => $fecha, 'filtros' => array_slice( array_merge( $mapa, $grupos ), 0, 3 ), 'minimo' => 5, 'descargas' => true, 'tarjetas' => $tarjetas ) );
	}

	private static function parece_entidad( $origen, $id ) {
		$valores = array_slice( CREA_Calculos::valores( $origen, $id ), 0, 40 );
		if ( ! $valores ) return true;
		$conocidas = array_filter( $valores, function ( $v ) { return CREA_Calculos::clave_entidad( $v['texto'] ) !== ''; } );
		return count( $conocidas ) * 2 >= count( $valores );
	}

	// =========================================================
	// 3. PERMISOS
	// =========================================================

	/**
	 * Indica si el usuario actual puede ver un tablero.
	 *
	 * Sin permisos propios lo ve quien puede consultar la base. Con ellos basta estar en la lista, aunque
	 * no pueda abrir los registros. El filtro 'crea_puede_ver_tablero' tiene la última palabra, salvo
	 * para los administradores.
	 */
	public static function puede_ver( $tablero ) {
		if ( ! is_user_logged_in() ) return false;
		if ( current_user_can( 'manage_options' ) ) return true;
		$propios = $tablero['permisos'];
		$puede   = $propios === null || $propios === ''
			? CREA_Permisos::puede( 'consultar', $tablero['form_id'] )
			: CREA_Permisos::alcanza( CREA_Permisos::ordenar_quienes( json_decode( $propios, true ) ) );
		return (bool) apply_filters( 'crea_puede_ver_tablero', $puede, (int) $tablero['id'], (int) $tablero['form_id'] );
	}

	// =========================================================
	// 4. DATOS
	// =========================================================

	/**
	 * Resultados de un tablero, en caché hasta que cambie un registro de su base o de las relacionadas.
	 */
	public static function datos( $origen, $config, $recibido, $con_cache = true ) {
		$filtros = CREA_Calculos::limpiar_filtros( $origen, $config, $recibido );
		if ( ! $con_cache ) return CREA_Calculos::tablero( $origen, $config, $filtros ) + array( 'filtros' => CREA_Calculos::opciones( $origen, $config ) );

		$versiones = array( CREA_Consultas::version( $origen['base']['id'] ) );
		foreach ( $origen['variables'] as $variable ) {
			$ajustes = $variable['field_type'] === 'relation' ? json_decode( (string) $variable['config'], true ) : null;
			if ( ! empty( $ajustes['rel_base'] ) ) $versiones[] = self::version_por_slug( $ajustes['rel_base'] );
		}
		$huella = md5( wp_json_encode( array( CREA_VERSION, $versiones, $origen['variables'], $config, wp_timezone_string() ) ) );
		$clave  = 'crea_tab_' . md5( $huella . wp_json_encode( $filtros ) );
		$datos  = get_transient( $clave );
		if ( ! is_array( $datos ) ) {
			$datos = CREA_Calculos::tablero( $origen, $config, $filtros );
			set_transient( $clave, $datos, HOUR_IN_SECONDS );
		}
		$opciones = get_transient( 'crea_top_' . $huella );
		if ( ! is_array( $opciones ) ) {
			$opciones = CREA_Calculos::opciones( $origen, $config );
			set_transient( 'crea_top_' . $huella, $opciones, HOUR_IN_SECONDS );
		}
		return $datos + array( 'filtros' => $opciones );
	}

	private static function version_por_slug( $slug ) {
		global $wpdb;
		static $leidas = array();
		if ( ! isset( $leidas[ $slug ] ) ) $leidas[ $slug ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}crea_forms WHERE form_slug = %s", $slug ) );
		return CREA_Consultas::version( $leidas[ $slug ] );
	}

	/**
	 * Responde los datos de un tablero a quien puede verlo.
	 */
	public function ajax_datos() {
		$id = isset( $_POST['tablero'] ) ? intval( $_POST['tablero'] ) : 0;
		if ( ! check_ajax_referer( 'crea_tablero_' . $id, 'security', false ) ) wp_send_json_error( 'Tu sesión cambió o terminó. Recarga la página.', 403 );
		$tablero = self::leer( $id );
		if ( ! $tablero || ! self::puede_ver( $tablero ) ) wp_send_json_error( 'Tu cuenta no tiene permiso para ver este tablero.', 403 );
		$origen = CREA_Consultas::origen( $tablero['form_id'] );
		if ( ! $origen ) wp_send_json_error( 'La base de este tablero ya no existe o no tiene variables.', 404 );
		$filtros = isset( $_POST['filtros'] ) && is_string( $_POST['filtros'] ) ? json_decode( wp_unslash( $_POST['filtros'] ), true ) : null;
		wp_send_json_success( self::datos( $origen, $tablero['config'], $filtros ) );
	}

	// =========================================================
	// 5. SHORTCODE
	// =========================================================

	/**
	 * Registra [crea_tablero_ID] para cada tablero.
	 */
	public function registrar_shortcodes() {
		global $wpdb;
		if ( get_option( CREA_DB::OPCION_ESQUEMA ) !== CREA_VERSION ) return;
		foreach ( (array) $wpdb->get_col( 'SELECT id FROM ' . self::tabla() ) as $id ) add_shortcode( 'crea_tablero_' . (int) $id, array( $this, 'mostrar' ) );
	}

	/**
	 * Estilos y programas que necesita un tablero.
	 */
	public static function encolar() {
		wp_enqueue_style( 'crea-tablero', CREA_URL . 'assets/css/crea-tablero.css', array(), CREA_VERSION );
		wp_enqueue_script( 'crea-d3', CREA_URL . 'assets/libs/d3/d3.min.js', array(), '7.9.0', true );
		wp_enqueue_script( 'crea-tablero', CREA_URL . 'assets/js/crea-tablero.js', array( 'crea-d3' ), CREA_VERSION, true );
		$colores = wp_parse_args( get_option( 'crea_front_colors', array() ), array( 'primary' => '#2563EB' ) );
		wp_localize_script( 'crea-tablero', 'crea_tablero', array(
			'ajax' => admin_url( 'admin-ajax.php' ), 'mapa' => CREA_URL . 'assets/mapas/entidades.json?ver=' . CREA_VERSION, 'color' => $colores['primary'],
		) );
	}

	public function mostrar( $atributos, $contenido, $etiqueta ) {
		$tablero = self::leer( (int) substr( $etiqueta, strlen( 'crea_tablero_' ) ) );
		if ( ! $tablero || ! self::puede_ver( $tablero ) ) {
			$texto = is_user_logged_in() ? 'Tu cuenta no tiene permiso para ver este contenido.' : 'Inicia sesión con una cuenta autorizada para ver este contenido.';
			return '<p class="crea-aviso-permiso" role="alert">' . esc_html( $texto ) . '</p>';
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
		self::encolar();
		return sprintf(
			'<div class="crea-tablero" data-tablero="%d" data-token="%s" data-nombre="%s" data-descargas="%d"><header class="crea-tab-encabezado"><h2>%s</h2>%s</header><noscript><p>Este tablero necesita JavaScript.</p></noscript></div>',
			(int) $tablero['id'], esc_attr( wp_create_nonce( 'crea_tablero_' . (int) $tablero['id'] ) ), esc_attr( $tablero['nombre'] ), $tablero['config']['descargas'] ? 1 : 0,
			esc_html( $tablero['nombre'] ), $tablero['descripcion'] !== '' ? '<p>' . nl2br( esc_html( $tablero['descripcion'] ) ) . '</p>' : ''
		);
	}
}
