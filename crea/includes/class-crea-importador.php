<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-importador.php
 *
 * Importa y exporta registros. El navegador lee el archivo y envía los renglones por partes: el archivo
 * no se guarda en el servidor. Cada importación es un lote que se puede deshacer.
 *
 * Índice:
 *   1. Peticiones del panel
 *   2. Lotes
 *   3. Conversión de valores
 *   4. Exportación
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Importador {

	/** Renglones que admite cada petición. */
	const MAXIMO_POR_PARTE = 250;

	public function __construct() {
		add_action( 'wp_ajax_crea_importar_iniciar', array( $this, 'ajax_iniciar' ) );
		add_action( 'wp_ajax_crea_importar_parte', array( $this, 'ajax_parte' ) );
		add_action( 'wp_ajax_crea_importar_deshacer', array( $this, 'ajax_deshacer' ) );
		add_action( 'admin_post_crea_exportar', array( $this, 'exportar' ) );
	}

	// ============================================================
	//  1. PETICIONES DEL PANEL
	// ============================================================

	private function autorizar() {
		check_ajax_referer( 'crea_ajax_nonce', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permisos insuficientes.', 403 );
	}

	/**
	 * Abre un lote.
	 */
	public function ajax_iniciar() {
		$this->autorizar();
		global $wpdb;
		$base = self::base( isset( $_POST['base_id'] ) ? intval( $_POST['base_id'] ) : 0 );
		if ( ! $base ) wp_send_json_error( 'Base de datos no encontrada.', 404 );

		$archivo = isset( $_POST['archivo'] ) ? sanitize_text_field( wp_unslash( $_POST['archivo'] ) ) : '';
		$creado  = $wpdb->insert( $wpdb->prefix . 'crea_lotes', array(
			'form_id' => (int) $base['id'], 'archivo' => mb_substr( $archivo, 0, 250 ),
			'user_id' => get_current_user_id(), 'user_name' => mb_substr( (string) wp_get_current_user()->display_name, 0, 250 ),
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		) );
		if ( ! $creado ) wp_send_json_error( 'No se pudo iniciar la importación.', 500 );
		wp_send_json_success( array( 'lote' => (int) $wpdb->insert_id ) );
	}

	/**
	 * Revisa o guarda una parte del archivo. Sin 'lote' solo simula.
	 *
	 * Recibe 'filas' como JSON: lista de { n: renglón del archivo, v: { identificador: valor } }.
	 */
	public function ajax_parte() {
		$this->autorizar();
		$base  = self::base( isset( $_POST['base_id'] ) ? intval( $_POST['base_id'] ) : 0 );
		$filas = isset( $_POST['filas'] ) ? json_decode( wp_unslash( $_POST['filas'] ), true ) : null;
		if ( ! $base || ! is_array( $filas ) ) wp_send_json_error( 'La petición no es válida.', 400 );
		if ( count( $filas ) > self::MAXIMO_POR_PARTE ) wp_send_json_error( 'Demasiados renglones en una petición.', 413 );

		$lote = isset( $_POST['lote'] ) ? intval( $_POST['lote'] ) : 0;
		if ( $lote && ! self::lote_abierto( $lote, (int) $base['id'] ) ) wp_send_json_error( 'Esta importación ya no está abierta.', 409 );

		$resultado = self::procesar(
			$base, $filas, $lote,
			isset( $_POST['clave'] ) ? sanitize_key( $_POST['clave'] ) : '',
			! empty( $_POST['con_errores'] )
		);
		if ( $resultado === null ) wp_send_json_error( 'La base de datos rechazó esta parte. No se guardó ninguno de sus renglones.', 500 );
		wp_send_json_success( $resultado );
	}

	public function ajax_deshacer() {
		$this->autorizar();
		$resultado = self::deshacer( isset( $_POST['lote'] ) ? intval( $_POST['lote'] ) : 0 );
		is_array( $resultado ) ? wp_send_json_success( $resultado ) : wp_send_json_error( $resultado, 409 );
	}

	// ============================================================
	//  2. LOTES
	// ============================================================

	private static function base( $base_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}crea_forms WHERE id = %d", $base_id ), ARRAY_A );
	}

	private static function variables( $base_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}crea_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", $base_id ), ARRAY_A );
	}

	private static function lote_abierto( $lote, $base_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}crea_lotes WHERE id = %d AND form_id = %d AND undone_at IS NULL", $lote, $base_id ) );
	}

	/**
	 * Convierte, valida y, si hay lote, guarda los renglones. Una parte se guarda completa o no se guarda.
	 *
	 * @param array  $base        Fila de crea_forms.
	 * @param array  $filas       Renglones recibidos.
	 * @param int    $lote        Cero para simular.
	 * @param string $clave       Variable que identifica cada renglón: si su valor ya existe, se omite.
	 * @param bool   $con_errores Guardar también los renglones con errores, marcados «por revisar».
	 * @return array|null Con 'guardadas', 'omitidas' y 'errores' (renglón => variable => mensaje).
	 */
	public static function procesar( $base, $filas, $lote, $clave, $con_errores ) {
		global $wpdb;
		$variables = self::variables( $base['id'] );
		$tabla     = $wpdb->prefix . 'crea_data_' . $base['form_slug'];
		$por_slug  = array_column( $variables, null, 'field_slug' );
		$clave     = isset( $por_slug[ $clave ] ) ? $clave : '';
		$ahora     = gmdate( 'Y-m-d H:i:s' );
		$usuario   = get_current_user_id();

		// Las opciones de cada relación se leen una vez por parte, no por renglón
		$relaciones = array();
		foreach ( $variables as $variable ) {
			if ( $variable['field_type'] !== 'relation' ) continue;
			$config = json_decode( (string) $variable['config'], true ) ?: array();
			$relaciones[ $variable['field_slug'] ] = CREA_Relaciones::opciones( $config, $base['id'] );
		}
		$shortcodes = new ReflectionClass( 'CREA_Shortcodes' );
		$limpiador  = $shortcodes->newInstanceWithoutConstructor();

		$salida = array( 'guardadas' => 0, 'por_revisar' => 0, 'omitidas' => array(), 'errores' => array() );
		if ( $lote ) $wpdb->query( 'START TRANSACTION' );

		foreach ( $filas as $fila ) {
			$n       = isset( $fila['n'] ) ? (int) $fila['n'] : 0;
			$valores = isset( $fila['v'] ) && is_array( $fila['v'] ) ? $fila['v'] : array();
			$texto   = array();
			foreach ( $variables as $variable ) {
				$slug = $variable['field_slug'];
				if ( ! isset( $valores[ $slug ] ) || ! is_scalar( $valores[ $slug ] ) ) continue;
				$texto[ $slug ] = self::convertir( trim( (string) $valores[ $slug ] ), $variable, isset( $relaciones[ $slug ] ) ? $relaciones[ $slug ] : array() );
			}

			$preparado = CREA_Registros::preparar( $variables, $texto, null, array(
				'html'     => array( $limpiador, 'sanitize_rich_html' ),
				'relacion' => function ( $config ) use ( $relaciones, $por_slug ) {
					foreach ( $relaciones as $slug => $opciones ) {
						if ( ( json_decode( (string) $por_slug[ $slug ]['config'], true ) ?: array() ) === $config ) return array_map( 'strval', array_keys( $opciones ) );
					}
					return array();
				},
			) );
			$datos   = $preparado['datos'];
			$errores = $preparado['errores'];

			if ( $clave !== '' && isset( $datos[ $clave ] ) && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$tabla` WHERE `$clave` = %s LIMIT 1", $datos[ $clave ] ) ) ) {
				$salida['omitidas'][] = $n;
				continue;
			}
			if ( $errores ) {
				foreach ( $errores as $slug => $mensaje ) $salida['errores'][ $n ][ $por_slug[ $slug ]['field_name'] ] = $mensaje;
				if ( ! $con_errores ) continue;
			}
			if ( ! $lote ) {
				$errores ? $salida['por_revisar']++ : $salida['guardadas']++;
				continue;
			}

			$datos['created_at'] = $datos['updated_at'] = $ahora;
			$datos['created_by'] = $datos['updated_by'] = $usuario;
			$datos['crea_lote']  = $lote;
			if ( $errores ) $datos['crea_revision'] = self::nota( $errores, $por_slug, $valores );
			if ( ! $wpdb->insert( $tabla, $datos ) ) {
				error_log( '[CREA] Importación: ' . $wpdb->last_error );
				$wpdb->query( 'ROLLBACK' );
				return null;
			}
			$errores ? $salida['por_revisar']++ : $salida['guardadas']++;
		}

		if ( $lote ) {
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->prefix}crea_lotes SET guardadas = guardadas + %d, por_revisar = por_revisar + %d, omitidas = omitidas + %d WHERE id = %d",
				$salida['guardadas'], $salida['por_revisar'], count( $salida['omitidas'] ), $lote
			) );
			$wpdb->query( 'COMMIT' );
			CREA_Consultas::invalidar( $base['id'] );
		}
		return $salida;
	}

	/**
	 * Nota de un renglón con errores: qué falló y qué decía el archivo, para que no se pierda.
	 */
	private static function nota( $errores, $por_slug, $valores ) {
		$lineas = array();
		foreach ( $errores as $slug => $mensaje ) {
			$original = isset( $valores[ $slug ] ) && is_scalar( $valores[ $slug ] ) ? sanitize_textarea_field( (string) $valores[ $slug ] ) : '';
			$lineas[] = $por_slug[ $slug ]['field_name'] . ': ' . $mensaje . ( $original !== '' ? ' El archivo decía: «' . mb_substr( $original, 0, 500 ) . '».' : '' );
		}
		return implode( "\n", $lineas );
	}

	/**
	 * Elimina los registros de un lote que nadie ha corregido.
	 *
	 * @return array|string Conteos, o el motivo por el que no se puede.
	 */
	public static function deshacer( $lote ) {
		global $wpdb;
		$tabla_lotes = $wpdb->prefix . 'crea_lotes';
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT l.*, b.form_slug FROM $tabla_lotes l INNER JOIN {$wpdb->prefix}crea_forms b ON b.id = l.form_id WHERE l.id = %d", $lote ), ARRAY_A );
		if ( ! $fila ) return 'La importación no existe.';
		if ( $fila['undone_at'] ) return 'Esta importación ya se deshizo.';

		$ligados = CREA_Relaciones::registros_ligados( $fila['form_slug'], $lote );
		if ( $ligados ) return sprintf( 'No se puede deshacer: %d registro(s) de otras bases ya están ligados a estos.', $ligados );

		$tabla = $wpdb->prefix . 'crea_data_' . $fila['form_slug'];
		// Un registro corregido después tiene otra fecha de actualización: se conserva
		$borrados = $wpdb->query( $wpdb->prepare( "DELETE FROM `$tabla` WHERE crea_lote = %d AND updated_at = created_at", $lote ) );
		if ( $borrados === false ) return 'La base de datos no permitió deshacer la importación.';

		$conservados = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$tabla` WHERE crea_lote = %d", $lote ) );
		$wpdb->update( $tabla_lotes, array( 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $lote ) );
		CREA_Consultas::invalidar( $fila['form_id'] );
		return array( 'borrados' => (int) $borrados, 'conservados' => $conservados );
	}

	/**
	 * Importaciones de una base, de la más reciente a la más antigua.
	 */
	public static function lotes( $base_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}crea_lotes WHERE form_id = %d ORDER BY id DESC LIMIT 50", $base_id ), ARRAY_A );
	}

	// ============================================================
	//  3. CONVERSIÓN DE VALORES
	// ============================================================

	/**
	 * Adapta un texto del archivo a la forma que espera la variable. Si no reconoce el valor lo devuelve
	 * igual, para que la validación explique el problema.
	 *
	 * @return string|string[]
	 */
	public static function convertir( $valor, $variable, $opciones_relacion = array() ) {
		if ( $valor === '' ) return $variable['field_type'] === 'checkbox' ? array() : '';
		$config = json_decode( (string) $variable['config'], true ) ?: array();

		switch ( $variable['field_type'] ) {
			case 'date':
				if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/', $valor, $p ) ) return sprintf( '%04d-%02d-%02d', $p[1], $p[2], $p[3] );
				// En México el día va primero
				if ( preg_match( '#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $valor, $p ) ) return sprintf( '%04d-%02d-%02d', $p[3], $p[2], $p[1] );
				return $valor;

			case 'time':
				if ( ! preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*([ap])?\.?\s*m?\.?$/i', $valor, $p ) ) return $valor;
				$hora = (int) $p[1];
				if ( ! empty( $p[4] ) ) {
					if ( $hora < 1 || $hora > 12 ) return $valor;
					$hora = $hora % 12 + ( strtolower( $p[4] ) === 'p' ? 12 : 0 );
				}
				return sprintf( '%02d:%02d:%02d', $hora, $p[2], ! empty( $p[3] ) ? $p[3] : 0 );

			case 'num_discrete':
			case 'num_continuous':
				$numero = str_replace( array( ' ', "\xC2\xA0", '$', '%' ), '', $valor );
				// 1,234.50 es un número con miles separados; 1,5 se deja para que alguien lo revise
				if ( preg_match( '/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $numero ) ) $numero = str_replace( ',', '', $numero );
				if ( $variable['field_type'] === 'num_discrete' ) $numero = preg_replace( '/\.0+$/', '', $numero );
				return $numero;

			case 'select':
			case 'radio':
				return self::opcion_parecida( $valor, self::catalogo( $config ) );

			case 'checkbox':
				$catalogo = self::catalogo( $config );
				$entera   = self::opcion_parecida( $valor, $catalogo );
				if ( in_array( $entera, $catalogo, true ) ) return array( $entera );
				return array_map( function ( $parte ) use ( $catalogo ) { return self::opcion_parecida( trim( $parte ), $catalogo ); }, preg_split( '/\s*[,;|]\s*/', $valor, -1, PREG_SPLIT_NO_EMPTY ) );

			case 'relation':
				return self::clave_de_relacion( $valor, $opciones_relacion );
		}
		return $valor;
	}

	private static function catalogo( $config ) {
		return array_values( array_filter( array_map( 'trim', explode( "\n", isset( $config['options'] ) ? (string) $config['options'] : '' ) ), 'strlen' ) );
	}

	/** Texto sin acentos, mayúsculas ni espacios repetidos, para comparar. */
	private static function simple( $texto ) {
		return trim( preg_replace( '/\s+/u', ' ', mb_strtolower( remove_accents( (string) $texto ) ) ) );
	}

	/**
	 * Opción del catálogo que solo difiere en acentos, mayúsculas o espacios.
	 */
	private static function opcion_parecida( $valor, $catalogo ) {
		if ( in_array( $valor, $catalogo, true ) ) return $valor;
		$iguales = array_values( array_filter( $catalogo, function ( $opcion ) use ( $valor ) { return self::simple( $opcion ) === self::simple( $valor ); } ) );
		return count( $iguales ) === 1 ? $iguales[0] : $valor;
	}

	/**
	 * Identificador del registro maestro, buscado por su texto completo, por el dato principal o por el que
	 * lo distingue. Si hay más de uno, no se elige: queda por revisar.
	 */
	private static function clave_de_relacion( $valor, $opciones ) {
		$buscado = self::simple( $valor );
		$hallados = array();
		foreach ( $opciones as $clave => $texto ) {
			$partes = array_map( array( __CLASS__, 'simple' ), array_merge( array( $texto ), explode( CREA_Relaciones::SEPARADOR, $texto ) ) );
			if ( in_array( $buscado, $partes, true ) ) $hallados[] = (string) $clave;
		}
		// Un número suelto nunca se toma como identificador interno: podría ligar otro registro
		return count( $hallados ) === 1 ? $hallados[0] : ( isset( $opciones[ $valor ] ) ? '«' . $valor . '»' : $valor );
	}

	// ============================================================
	//  4. EXPORTACIÓN
	// ============================================================

	/**
	 * Descarga la base completa o su diccionario, en CSV. Escribe por partes: la memoria no crece con la base.
	 */
	public function exportar() {
		global $wpdb;
		$base_id = isset( $_GET['base_id'] ) ? intval( $_GET['base_id'] ) : 0;
		check_admin_referer( 'crea_exportar_' . $base_id );
		if ( ! CREA_Permisos::puede( 'descargar', $base_id ) ) wp_die( 'Tu cuenta no tiene permiso para descargar esta base.', '', array( 'response' => 403 ) );
		$base = self::base( $base_id );
		if ( ! $base ) wp_die( 'Base de datos no encontrada.', '', array( 'response' => 404 ) );

		$diccionario = isset( $_GET['que'] ) && $_GET['que'] === 'diccionario';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $base['form_slug'] . ( $diccionario ? '_diccionario_' : '_' ) . gmdate( 'Ymd' ) ) . '.csv"' );
		$salida = fopen( 'php://output', 'w' );
		fwrite( $salida, "\xEF\xBB\xBF" );
		foreach ( $diccionario ? self::filas_diccionario( $base_id ) : self::filas_base( $base ) as $fila ) {
			fputcsv( $salida, array_map( array( __CLASS__, 'celda' ), $fila ), ',', '"', '\\' );
		}
		fclose( $salida );
		exit;
	}

	/** Evita que una hoja de cálculo ejecute un texto como fórmula. */
	private static function celda( $valor ) {
		$valor = (string) $valor;
		return $valor !== '' && strpos( "=+-@\t\r", $valor[0] ) !== false && ! is_numeric( $valor ) ? "'" . $valor : $valor;
	}

	public static function filas_base( $base ) {
		global $wpdb;
		$tabla     = $wpdb->prefix . 'crea_data_' . $base['form_slug'];
		$variables = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}crea_fields WHERE form_id = %d ORDER BY field_order ASC, id ASC", $base['id'] ), ARRAY_A );
		yield array_merge( array( 'ID' ), array_column( $variables, 'field_name' ), array( 'Por revisar', 'Capturado (UTC)', 'Actualizado (UTC)' ) );

		$ultimo = 0;
		do {
			$filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$tabla` WHERE id > %d ORDER BY id ASC LIMIT 1000", $ultimo ), ARRAY_A );
			foreach ( (array) $filas as $fila ) {
				$ultimo = (int) $fila['id'];
				$celdas = array( $fila['id'] );
				foreach ( $variables as $variable ) {
					$valor    = isset( $fila[ $variable['field_slug'] ] ) ? $fila[ $variable['field_slug'] ] : '';
					$celdas[] = $variable['field_type'] === 'relation' ? CREA_Relaciones::etiqueta( json_decode( (string) $variable['config'], true ) ?: array(), $valor ) : $valor;
				}
				yield array_merge( $celdas, array( isset( $fila['crea_revision'] ) ? $fila['crea_revision'] : '', $fila['created_at'], $fila['updated_at'] ) );
			}
			$wpdb->flush();
		} while ( $filas && count( $filas ) === 1000 );
	}

	public static function filas_diccionario( $base_id ) {
		yield array( 'Variable', 'Identificador', 'Tipo', 'Obligatoria', 'Opciones', 'Códigos', 'Límites' );
		foreach ( self::variables( $base_id ) as $variable ) {
			$config  = json_decode( (string) $variable['config'], true ) ?: array();
			$limites = array();
			foreach ( array( 'max_length' => 'caracteres', 'digits' => 'dígitos', 'integers' => 'enteros', 'decimals' => 'decimales' ) as $clave => $unidad ) {
				if ( ! empty( $config[ $clave ] ) ) $limites[] = $config[ $clave ] . ' ' . $unidad;
			}
			$opciones = self::catalogo( $config );
			$codigos  = '';
			if ( isset( $config['id_type'] ) && $config['id_type'] === 'auto' ) $codigos = implode( ' | ', array_map( function ( $o, $i ) { return ( $i + 1 ) . ' = ' . $o; }, $opciones, array_keys( $opciones ) ) );
			elseif ( isset( $config['id_type'] ) && $config['id_type'] === 'manual' ) $codigos = str_replace( "\n", ' | ', (string) ( isset( $config['manual_codes'] ) ? $config['manual_codes'] : '' ) );
			if ( $variable['field_type'] === 'relation' ) $limites[] = 'Base ' . ( isset( $config['rel_base'] ) ? $config['rel_base'] : '' );
			yield array( $variable['field_name'], $variable['field_slug'], $variable['field_type'], $variable['is_required'] ? 'Sí' : 'No', implode( ' | ', $opciones ), $codigos, implode( ', ', $limites ) );
		}
	}
}
