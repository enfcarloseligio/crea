<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-relaciones.php
 *
 * Variables de relación: ligan un registro con otro de una base maestra.
 *
 * Hay dos modos (ajuste 'rel_modo'):
 *   - 'clave': se guarda el identificador del registro maestro y se muestra su dato actual.
 *   - 'texto': copia del dato. Es el de las relaciones creadas antes de la 0.28.0 que ya tienen registros.
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Relaciones {

	/** Separa el dato principal del que lo distingue: «Escuela de Enfermería · 09PSU0001X». */
	const SEPARADOR = ' · ';

	public static function es_clave( $config ) {
		return isset( $config['rel_modo'] ) && $config['rel_modo'] === 'clave';
	}

	/**
	 * Opciones de una relación, como valor que se guarda => texto que se muestra.
	 *
	 * Las ve quien capture en la base, aunque no pueda consultar la maestra. El filtro
	 * 'crea_opciones_relacion' permite reducirlas o vaciarlas.
	 *
	 * @param array $config  Ajustes de la variable.
	 * @param int   $base_id Base en la que se captura.
	 * @return array<string,string>
	 */
	public static function opciones( $config, $base_id ) {
		global $wpdb;
		$origen = self::origen( $config );
		if ( ! $origen ) return array();

		$condicion = '';
		if ( $origen['campo'] !== '' ) $condicion = $wpdb->prepare( " WHERE `{$origen['campo']}` = %s", $origen['valor'] );

		if ( self::es_clave( $config ) ) {
			$opciones = self::textos( $origen, $condicion );
		} else {
			$textos   = array_map( 'strval', (array) $wpdb->get_col( "SELECT DISTINCT `{$origen['columna']}` FROM `{$origen['tabla']}`$condicion ORDER BY `{$origen['columna']}` ASC" ) );
			$textos   = array_values( array_filter( $textos, function ( $texto ) { return $texto !== ''; } ) );
			$opciones = $textos ? array_combine( $textos, $textos ) : array();
		}

		return array_map( 'strval', (array) apply_filters( 'crea_opciones_relacion', $opciones, $config, (int) $base_id ) );
	}

	/**
	 * Texto actual de cada registro maestro, por identificador. Sin la condición de captura: un registro
	 * ya ligado debe poder leerse aunque hoy no se ofrezca.
	 *
	 * @return array<int,string>
	 */
	public static function etiquetas( $config ) {
		static $leidas = array();
		$origen = self::es_clave( $config ) ? self::origen( $config ) : null;
		if ( ! $origen ) return array();

		$llave = $origen['tabla'] . '|' . $origen['columna'] . '|' . $origen['distintivo'];
		if ( ! isset( $leidas[ $llave ] ) ) $leidas[ $llave ] = self::textos( $origen, '' );
		return $leidas[ $llave ];
	}

	/**
	 * Texto de un valor guardado.
	 */
	public static function etiqueta( $config, $valor ) {
		if ( $valor === null || $valor === '' ) return '';
		if ( ! self::es_clave( $config ) ) return (string) $valor;
		$etiquetas = self::etiquetas( $config );
		return isset( $etiquetas[ (int) $valor ] ) ? $etiquetas[ (int) $valor ] : 'Registro no disponible (#' . (int) $valor . ')';
	}

	/**
	 * Subconsulta con el dato principal del registro maestro, para ordenar por él.
	 *
	 * @param string $columna Columna SQL con el identificador guardado.
	 * @return string Cadena vacía si la relación no es por clave o la base maestra no existe.
	 */
	public static function sql_texto( $config, $columna ) {
		$origen = self::es_clave( $config ) ? self::origen( $config ) : null;
		return $origen ? "(SELECT m.`{$origen['columna']}` FROM `{$origen['tabla']}` m WHERE m.id = $columna)" : '';
	}

	/**
	 * Revisa los ajustes de una relación.
	 *
	 * @return string Mensaje de error, o cadena vacía.
	 */
	public static function error_config( $config ) {
		if ( empty( $config['rel_base'] ) || empty( $config['rel_field'] ) ) return 'Elige la base maestra y la variable que se mostrará.';
		return self::origen( $config ) ? '' : 'La base maestra no tiene alguna de las variables indicadas. Revisa cómo están escritas.';
	}

	/**
	 * Variables de otras bases que dependen de una base, o de una de sus variables.
	 *
	 * @return string[] Como «Bajas → Escuela».
	 */
	public static function en_uso( $base_slug, $variable_slug = null ) {
		global $wpdb;
		$filas = $wpdb->get_results(
			"SELECT b.form_name, v.field_name, v.config FROM {$wpdb->prefix}crea_fields v
			 INNER JOIN {$wpdb->prefix}crea_forms b ON b.id = v.form_id WHERE v.field_type = 'relation'",
			ARRAY_A
		);
		$usos = array();
		foreach ( (array) $filas as $fila ) {
			$config = json_decode( (string) $fila['config'], true ) ?: array();
			if ( ! isset( $config['rel_base'] ) || $config['rel_base'] !== $base_slug ) continue;
			$usadas = array_intersect_key( $config, array_flip( array( 'rel_field', 'rel_extra', 'rel_cond_field' ) ) );
			if ( $variable_slug === null || in_array( $variable_slug, $usadas, true ) ) $usos[] = $fila['form_name'] . ' → ' . $fila['field_name'];
		}
		return $usos;
	}

	/**
	 * Cuántos registros de otras bases están ligados a los de un lote importado.
	 */
	public static function registros_ligados( $base_slug, $lote ) {
		global $wpdb;
		$maestra = $wpdb->prefix . 'crea_data_' . $base_slug;
		$filas   = $wpdb->get_results(
			"SELECT b.form_slug, v.field_slug, v.config FROM {$wpdb->prefix}crea_fields v
			 INNER JOIN {$wpdb->prefix}crea_forms b ON b.id = v.form_id WHERE v.field_type = 'relation'",
			ARRAY_A
		);
		$total = 0;
		foreach ( (array) $filas as $fila ) {
			$config = json_decode( (string) $fila['config'], true ) ?: array();
			$tabla  = $wpdb->prefix . 'crea_data_' . $fila['form_slug'];
			if ( ! self::es_clave( $config ) || $config['rel_base'] !== $base_slug || ! CREA_DB::tabla_existe( $tabla ) ) continue;
			$total += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$tabla` WHERE `{$fila['field_slug']}` IN ( SELECT id FROM `$maestra` WHERE crea_lote = %d )", $lote ) );
		}
		return $total;
	}

	/**
	 * Tabla y columnas de la base maestra. Solo admite bases y variables registradas, porque sus nombres
	 * forman parte del SQL.
	 *
	 * @return array|null
	 */
	private static function origen( $config ) {
		global $wpdb;
		$dato    = function ( $clave ) use ( $config ) { return isset( $config[ $clave ] ) ? sanitize_key( $config[ $clave ] ) : ''; };
		$maestra = $dato( 'rel_base' );
		$columna = $dato( 'rel_field' );
		if ( $maestra === '' || $columna === '' || $maestra !== (string) $config['rel_base'] ) return null;

		$valor      = isset( $config['rel_cond_value'] ) ? (string) $config['rel_cond_value'] : '';
		$campo      = $valor !== '' ? $dato( 'rel_cond_field' ) : '';
		$distintivo = $dato( 'rel_extra' );

		$maestra_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}crea_forms WHERE form_slug = %s", $maestra ) );
		if ( ! $maestra_id ) return null;
		$variables   = $wpdb->get_col( $wpdb->prepare( "SELECT field_slug FROM {$wpdb->prefix}crea_fields WHERE form_id = %d", $maestra_id ) );
		$variables[] = 'id';
		foreach ( array_filter( array( $columna, $campo, $distintivo ) ) as $nombre ) {
			if ( ! in_array( $nombre, $variables, true ) ) return null;
		}

		$tabla = $wpdb->prefix . 'crea_data_' . $maestra;
		return CREA_DB::tabla_existe( $tabla ) ? compact( 'tabla', 'columna', 'campo', 'valor', 'distintivo' ) : null;
	}

	/**
	 * Lee identificador y texto de los registros maestros. Si dos textos coinciden, agrega el
	 * identificador para que no se confundan.
	 *
	 * @return array<int,string>
	 */
	private static function textos( $origen, $condicion ) {
		global $wpdb;
		$extra  = $origen['distintivo'] !== '' && $origen['distintivo'] !== $origen['columna'] ? $origen['distintivo'] : '';
		$campos = "`id`, `{$origen['columna']}` AS principal" . ( $extra !== '' ? ", `$extra` AS distintivo" : '' );
		$filas  = $wpdb->get_results( "SELECT $campos FROM `{$origen['tabla']}`$condicion ORDER BY principal ASC, id ASC", ARRAY_A );

		$textos = array();
		foreach ( (array) $filas as $fila ) {
			$principal = trim( (string) $fila['principal'] );
			if ( $principal === '' ) continue;
			$distintivo = $extra !== '' ? trim( (string) $fila['distintivo'] ) : '';
			$textos[ (int) $fila['id'] ] = $distintivo === '' ? $principal : $principal . self::SEPARADOR . $distintivo;
		}
		$veces = array_count_values( $textos );
		foreach ( $textos as $id => $texto ) {
			if ( $veces[ $texto ] > 1 ) $textos[ $id ] = $texto . ' (#' . $id . ')';
		}
		return $textos;
	}
}
