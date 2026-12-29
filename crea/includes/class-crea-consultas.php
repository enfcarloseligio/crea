<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-consultas.php
 *
 * Motor de consultas: busca, filtra, ordena y cuenta registros en la base de datos, y entrega solo la
 * página que se pide.
 *
 * Los nombres de columna salen siempre de las variables registradas, nunca de la petición. Los valores
 * se preparan con $wpdb->prepare().
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Consultas {

	/** Registros por página que se pueden elegir. */
	const POR_PAGINA = array( 25, 50, 100, 250 );

	/** Registros que se entregan en cada parte de una descarga. */
	const POR_PARTE = 2500;

	/** Opciones que se ofrecen en un filtro; con más, conviene el buscador. */
	const MAX_OPCIONES = 1000;

	/** Índices por base: cada uno acelera los filtros, pero hace más lento guardar. */
	const MAX_INDICES = 20;

	// =========================================================
	// 1. BASE
	// =========================================================

	/**
	 * Una base con sus variables y el nombre de su tabla.
	 *
	 * @return array|null Con 'base', 'variables' y 'tabla'; null si no existe.
	 */
	public static function origen( $base_id ) {
		global $wpdb;
		$base = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}crea_forms WHERE id = %d", $base_id ), ARRAY_A );
		if ( ! $base ) return null;
		$tabla = $wpdb->prefix . 'crea_data_' . $base['form_slug'];
		if ( ! CREA_DB::tabla_existe( $tabla ) ) return null;
		$variables = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}crea_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", $base_id ), ARRAY_A );
		return array( 'base' => $base, 'variables' => (array) $variables, 'tabla' => $tabla );
	}

	private static function config( $variable ) {
		return json_decode( (string) $variable['config'], true ) ?: array();
	}

	public static function es_filtrable( $variable ) {
		$config = self::config( $variable );
		return $variable['field_type'] !== 'text_html' && ! empty( $config['is_filterable'] );
	}

	private static function es_relacion_clave( $variable ) {
		return $variable['field_type'] === 'relation' && CREA_Relaciones::es_clave( self::config( $variable ) );
	}

	// =========================================================
	// 2. CONSULTA
	// =========================================================

	/**
	 * Limpia lo que pide el navegador.
	 *
	 * @param mixed $pedido buscar, anio, mes, desde y hasta (marcas de tiempo), capturista, revisar,
	 *                      filtros (variable => valor), orden (columna), asc, pagina y por_pagina.
	 */
	public static function limpiar( $pedido ) {
		$pedido = is_array( $pedido ) ? $pedido : array();
		$texto  = function ( $clave, $patron = null ) use ( $pedido ) {
			$valor = isset( $pedido[ $clave ] ) && is_scalar( $pedido[ $clave ] ) ? (string) $pedido[ $clave ] : '';
			return $patron && ! preg_match( $patron, $valor ) ? '' : $valor;
		};
		$por_pagina = (int) $texto( 'por_pagina' );
		$filtros    = isset( $pedido['filtros'] ) && is_array( $pedido['filtros'] ) ? $pedido['filtros'] : array();
		return array(
			'buscar'     => mb_substr( trim( wp_check_invalid_utf8( $texto( 'buscar' ) ) ), 0, 200 ),
			'anio'       => $texto( 'anio', '/^\d{4}$/' ),
			'mes'        => $texto( 'mes', '/^(0[1-9]|1[0-2])$/' ),
			'desde'      => $texto( 'desde', '/^\d{1,11}$/' ),
			'hasta'      => $texto( 'hasta', '/^\d{1,11}$/' ),
			'capturista' => $texto( 'capturista', '/^\d+$/' ),
			'revisar'    => ! empty( $pedido['revisar'] ),
			'filtros'    => array_filter( array_map( 'strval', array_filter( $filtros, 'is_scalar' ) ), 'strlen' ),
			'orden'      => $texto( 'orden', '/^[a-z0-9_]+$/' ),
			'asc'        => ! empty( $pedido['asc'] ),
			'pagina'     => max( 1, (int) $texto( 'pagina' ) ),
			'por_pagina' => in_array( $por_pagina, self::POR_PAGINA, true ) ? $por_pagina : self::POR_PAGINA[0],
		);
	}

	/**
	 * Página de registros que cumple los filtros.
	 *
	 * @param array $origen  Lo que devuelve origen().
	 * @param array $pedido  Lo que devuelve limpiar().
	 * @param bool  $sistema Si la persona ve los datos del sistema (folio, fecha y capturista).
	 * @return array registros, total, pagina y paginas.
	 */
	public static function pagina( $origen, $pedido, $sistema ) {
		global $wpdb;
		$condicion = self::condicion( $origen, $pedido, $sistema );
		$total     = $condicion === '' ? self::resumen( $origen )['total'] : (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$origen['tabla']}` d$condicion" );
		$paginas   = max( 1, (int) ceil( $total / $pedido['por_pagina'] ) );
		$pagina    = min( $pedido['pagina'], $paginas );
		return array(
			'registros' => $total ? self::leer( $origen, $condicion, $pedido, $sistema, $pedido['por_pagina'], ( $pagina - 1 ) * $pedido['por_pagina'] ) : array(),
			'total'     => $total,
			'pagina'    => $pagina,
			'paginas'   => $paginas,
		);
	}

	/**
	 * Parte de una descarga, con los mismos filtros y orden que la tabla.
	 */
	public static function parte( $origen, $pedido, $sistema, $parte ) {
		return self::leer( $origen, self::condicion( $origen, $pedido, $sistema ), $pedido, $sistema, self::POR_PARTE, max( 0, (int) $parte ) * self::POR_PARTE );
	}

	/**
	 * Un registro por su identificador, o null.
	 */
	public static function registro( $origen, $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$origen['tabla']}` WHERE id = %d", $id ), ARRAY_A );
	}

	/**
	 * Primero ordena solo los identificadores y después trae los registros: ordenar filas completas, con
	 * textos largos, es mucho más lento.
	 */
	private static function leer( $origen, $condicion, $pedido, $sistema, $cuantos, $salto ) {
		global $wpdb;
		$orden = self::orden( $origen, $pedido, $sistema );
		$ids   = array_map( 'intval', $wpdb->get_col( "SELECT d.id FROM `{$origen['tabla']}` d$condicion ORDER BY $orden LIMIT " . (int) $cuantos . ' OFFSET ' . (int) $salto ) );
		if ( ! $ids ) return array();
		$filas = array();
		foreach ( $wpdb->get_results( "SELECT * FROM `{$origen['tabla']}` WHERE id IN (" . implode( ',', $ids ) . ')', ARRAY_A ) as $fila ) $filas[ (int) $fila['id'] ] = $fila;
		$lista = array();
		foreach ( $ids as $id ) {
			if ( isset( $filas[ $id ] ) ) $lista[] = $filas[ $id ];
		}
		return $lista;
	}

	private static function orden( $origen, $pedido, $sistema ) {
		global $wpdb;
		$sentido = $pedido['asc'] ? 'ASC' : 'DESC';
		$columna = '';
		if ( $sistema && in_array( $pedido['orden'], array( 'id', 'created_at' ), true ) ) $columna = 'd.' . $pedido['orden'];
		if ( $sistema && $pedido['orden'] === 'created_by' ) $columna = "(SELECT u.display_name FROM {$wpdb->users} u WHERE u.ID = d.created_by)";
		foreach ( $columna === '' ? $origen['variables'] : array() as $variable ) {
			if ( $variable['field_slug'] !== $pedido['orden'] ) continue;
			$columna = "d.`{$variable['field_slug']}`";
			// Una relación se ordena por el texto que se ve, no por el identificador
			if ( self::es_relacion_clave( $variable ) ) $columna = CREA_Relaciones::sql_texto( self::config( $variable ), $columna ) ?: $columna;
		}
		return $columna === '' ? 'd.created_at DESC, d.id DESC' : "$columna $sentido, d.id DESC";
	}

	/**
	 * Condición SQL ya preparada, o cadena vacía si se piden todos.
	 */
	private static function condicion( $origen, $pedido, $sistema ) {
		global $wpdb;
		$partes = array();

		if ( $pedido['buscar'] !== '' ) $partes[] = self::busqueda( $origen, $pedido['buscar'], $sistema );

		if ( $sistema ) {
			$inicio = $fin = '';
			if ( $pedido['anio'] !== '' ) {
				$inicio = $pedido['anio'] . '-' . ( $pedido['mes'] ?: '01' ) . '-01 00:00:00';
				$fin    = gmdate( 'Y-m-d H:i:s', strtotime( $inicio . ' UTC ' . ( $pedido['mes'] ? '+1 month' : '+1 year' ) ) );
			}
			if ( $pedido['desde'] !== '' ) $inicio = gmdate( 'Y-m-d H:i:s', (int) $pedido['desde'] );
			if ( $pedido['hasta'] !== '' ) $fin = gmdate( 'Y-m-d H:i:s', (int) $pedido['hasta'] );
			if ( $inicio !== '' ) $partes[] = $wpdb->prepare( 'd.created_at >= %s', $inicio );
			if ( $fin !== '' ) $partes[] = $wpdb->prepare( 'd.created_at < %s', $fin );
			if ( $pedido['capturista'] !== '' ) $partes[] = $wpdb->prepare( 'd.created_by = %d', $pedido['capturista'] );
			if ( $pedido['revisar'] ) $partes[] = "d.crea_revision IS NOT NULL AND d.crea_revision <> ''";
		}

		foreach ( $origen['variables'] as $variable ) {
			$slug = $variable['field_slug'];
			if ( ! isset( $pedido['filtros'][ $slug ] ) || ! self::es_filtrable( $variable ) ) continue;
			$partes[] = self::condicion_de_valor( $variable, $pedido['filtros'][ $slug ] );
		}
		return $partes ? ' WHERE (' . implode( ') AND (', $partes ) . ')' : '';
	}

	/**
	 * Condición SQL, ya preparada, de los registros que tienen un valor en una variable.
	 */
	public static function condicion_de_valor( $variable, $valor ) {
		global $wpdb;
		$slug = $variable['field_slug'];
		if ( self::es_relacion_clave( $variable ) ) return $wpdb->prepare( "d.`$slug` = %d", $valor );
		// Una casilla guarda varias opciones juntas («A, B»): se busca una completa
		if ( $variable['field_type'] === 'checkbox' ) return $wpdb->prepare( "CONCAT(', ', d.`$slug`, ', ') LIKE %s", '%, ' . $wpdb->esc_like( $valor ) . ', %' );
		return $wpdb->prepare( "d.`$slug` = %s", $valor );
	}

	/**
	 * Busca el texto en todas las variables, menos las de HTML, y en los datos del sistema.
	 */
	private static function busqueda( $origen, $texto, $sistema ) {
		global $wpdb;
		$como   = '%' . $wpdb->esc_like( $texto ) . '%';
		$partes = array();
		foreach ( $origen['variables'] as $variable ) {
			$slug = $variable['field_slug'];
			if ( $variable['field_type'] === 'text_html' ) continue;
			if ( self::es_relacion_clave( $variable ) ) {
				$ids = self::que_contienen( CREA_Relaciones::etiquetas( self::config( $variable ) ), $texto );
				if ( $ids ) $partes[] = "d.`$slug` IN (" . implode( ',', $ids ) . ')';
			} else {
				$partes[] = $wpdb->prepare( "d.`$slug` LIKE %s", $como );
			}
		}
		// Las fechas se guardan como aaaa-mm-dd, pero la gente las escribe como dd/mm/aaaa
		if ( preg_match( '#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$#', $texto, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			foreach ( $origen['variables'] as $variable ) {
				if ( $variable['field_type'] === 'date' ) $partes[] = $wpdb->prepare( "d.`{$variable['field_slug']}` = %s", sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] ) );
			}
		}
		if ( $sistema ) {
			if ( ctype_digit( $texto ) && strlen( $texto ) < 19 ) $partes[] = $wpdb->prepare( 'd.id = %d', $texto );
			$ids = self::que_contienen( self::capturistas( self::resumen( $origen )['capturistas'] ), $texto );
			if ( $ids ) $partes[] = 'd.created_by IN (' . implode( ',', $ids ) . ')';
		}
		return $partes ? implode( ' OR ', $partes ) : '1 = 0';
	}

	/**
	 * Identificadores cuyo texto contiene lo buscado, sin distinguir acentos ni mayúsculas.
	 */
	private static function que_contienen( $textos, $buscado ) {
		$plano   = function ( $texto ) { return mb_strtolower( remove_accents( (string) $texto ) ); };
		$buscado = $plano( $buscado );
		return array_map( 'intval', array_keys( array_filter( $textos, function ( $texto ) use ( $plano, $buscado ) {
			return strpos( $plano( $texto ), $buscado ) !== false;
		} ) ) );
	}

	// =========================================================
	// 3. RESUMEN PARA LOS FILTROS
	// Se guarda en caché hasta que cambia un registro o una variable.
	// =========================================================

	/**
	 * Total de registros y valores que ofrecen los filtros.
	 *
	 * @return array total, por_revisar, capturistas (ids), meses (año => meses) y opciones (variable => valores).
	 */
	public static function resumen( $origen ) {
		global $wpdb;
		$tabla     = $origen['tabla'];
		$filtrable = array_values( array_filter( $origen['variables'], array( __CLASS__, 'es_filtrable' ) ) );
		$clave     = 'crea_res_' . (int) $origen['base']['id'] . '_' . md5( self::version( $origen['base']['id'] ) . CREA_VERSION . wp_json_encode( array_map( function ( $v ) { return array( $v['field_slug'], $v['field_type'], $v['config'] ); }, $filtrable ) ) );
		$guardado  = get_transient( $clave );
		if ( is_array( $guardado ) ) return $guardado;

		$resumen = array(
			'total'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$tabla`" ),
			'por_revisar' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$tabla` WHERE crea_revision IS NOT NULL AND crea_revision <> ''" ),
			'capturistas' => array_values( array_filter( array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT created_by FROM `$tabla`" ) ) ) ),
			'meses'       => array(),
			'opciones'    => array(),
		);
		foreach ( $wpdb->get_col( "SELECT DISTINCT SUBSTR(created_at, 1, 7) FROM `$tabla` WHERE created_at IS NOT NULL" ) as $mes ) {
			if ( preg_match( '/^([1-9]\d{3})-(\d{2})$/', (string) $mes, $m ) ) $resumen['meses'][ $m[1] ][] = $m[2];
		}
		krsort( $resumen['meses'] );
		$resumen['meses'] = array_map( function ( $meses ) { sort( $meses ); return $meses; }, $resumen['meses'] );

		foreach ( $filtrable as $variable ) {
			$slug    = $variable['field_slug'];
			$valores = array_map( 'strval', $wpdb->get_col( "SELECT DISTINCT `$slug` FROM `$tabla` WHERE `$slug` IS NOT NULL ORDER BY `$slug` LIMIT " . ( self::MAX_OPCIONES + 1 ) ) );
			if ( $variable['field_type'] === 'checkbox' && $valores ) {
				$valores = array_unique( array_map( 'trim', explode( ', ', implode( ', ', $valores ) ) ) );
				sort( $valores );
			}
			$resumen['opciones'][ $slug ] = array_values( array_filter( $valores, function ( $valor ) { return trim( $valor ) !== ''; } ) );
		}
		set_transient( $clave, $resumen, HOUR_IN_SECONDS );
		return $resumen;
	}

	/**
	 * Opciones de un filtro, como valor => texto.
	 */
	public static function opciones_de( $variable, $resumen ) {
		$valores = isset( $resumen['opciones'][ $variable['field_slug'] ] ) ? $resumen['opciones'][ $variable['field_slug'] ] : array();
		$textos  = array();
		foreach ( array_slice( $valores, 0, self::MAX_OPCIONES ) as $valor ) $textos[ $valor ] = CREA_Relaciones::etiqueta( self::config( $variable ), $valor );
		if ( self::es_relacion_clave( $variable ) ) uasort( $textos, function ( $a, $b ) { return strnatcasecmp( remove_accents( $a ), remove_accents( $b ) ); } );
		return $textos;
	}

	/**
	 * Nombres de los capturistas, por identificador.
	 */
	public static function capturistas( $ids ) {
		if ( $ids ) cache_users( $ids );
		$nombres = array();
		foreach ( $ids as $id ) {
			$persona        = get_userdata( $id );
			$nombres[ $id ] = $persona ? $persona->display_name : 'ID: ' . $id;
		}
		return $nombres;
	}

	private static function opcion( $base_id ) {
		return 'crea_datos_' . (int) $base_id;
	}

	/**
	 * Cambia cada vez que se guarda, importa o deshace algo en una base: sirve para la caché.
	 */
	public static function version( $base_id ) {
		return (string) get_option( self::opcion( $base_id ), '' );
	}

	/**
	 * Descarta el resumen de una base: se llama al guardar, importar o deshacer.
	 */
	public static function invalidar( $base_id ) {
		update_option( self::opcion( $base_id ), uniqid( '', true ), false );
	}

	public static function olvidar( $base_id ) {
		delete_option( self::opcion( $base_id ) );
	}

	// =========================================================
	// 4. ÍNDICES
	// =========================================================

	/**
	 * Quita el índice de una variable antes de cambiar su columna: MySQL podría rechazar el tipo nuevo.
	 */
	public static function quitar_indice( $tabla, $variable_id ) {
		global $wpdb;
		$nombre = 'crea_v' . (int) $variable_id;
		$hay    = wp_list_pluck( (array) $wpdb->get_results( "SHOW INDEX FROM `$tabla`" ), 'Key_name' );
		if ( in_array( $nombre, $hay, true ) ) $wpdb->query( "ALTER TABLE `$tabla` DROP INDEX `$nombre`" );
	}

	/**
	 * Pone un índice a la fecha de captura, a las variables con filtro y a las relaciones, y quita los que
	 * ya no se usan.
	 */
	public static function indices( $base_id ) {
		global $wpdb;
		$origen = self::origen( $base_id );
		if ( ! $origen ) return;
		$tabla  = $origen['tabla'];
		$tipos  = wp_list_pluck( (array) $wpdb->get_results( "SHOW COLUMNS FROM `$tabla`" ), 'Type', 'Field' );
		$deseos = array( 'crea_creado' => 'created_at' );
		foreach ( $origen['variables'] as $variable ) {
			if ( count( $deseos ) >= self::MAX_INDICES ) break;
			// Las casillas se buscan dentro del texto: un índice no les sirve
			$conviene = self::es_relacion_clave( $variable ) || ( self::es_filtrable( $variable ) && $variable['field_type'] !== 'checkbox' );
			if ( $conviene && isset( $tipos[ $variable['field_slug'] ] ) ) $deseos[ 'crea_v' . (int) $variable['id'] ] = $variable['field_slug'];
		}
		$hay = array_unique( wp_list_pluck( (array) $wpdb->get_results( "SHOW INDEX FROM `$tabla`" ), 'Key_name' ) );
		foreach ( $hay as $nombre ) {
			if ( preg_match( '/^crea_v\d+$/', $nombre ) && ! isset( $deseos[ $nombre ] ) ) $wpdb->query( "ALTER TABLE `$tabla` DROP INDEX `$nombre`" );
		}
		foreach ( array_diff_key( $deseos, array_flip( $hay ) ) as $nombre => $columna ) {
			// De un texto basta el principio, y así el índice cabe en cualquier versión de MySQL
			$largo = isset( $tipos[ $columna ] ) && preg_match( '/char|text/i', $tipos[ $columna ] ) ? '(100)' : '';
			if ( preg_match( '/^varchar\((\d+)\)/i', isset( $tipos[ $columna ] ) ? $tipos[ $columna ] : '', $m ) && (int) $m[1] <= 100 ) $largo = '';
			$wpdb->query( "ALTER TABLE `$tabla` ADD INDEX `$nombre` (`$columna`$largo)" );
		}
	}
}
