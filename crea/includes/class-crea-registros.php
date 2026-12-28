<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-registros.php
 *
 * Reglas de los registros de una base: valida cada valor según su variable, guarda y anota el historial.
 * No depende del formulario: cualquier vía de captura debe pasar por aquí.
 *
 * Índice:
 *   1. Preparar (validación)
 *   2. Guardar (con historial)
 *   3. Historial
 *   4. Reglas por tipo
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Registros {

	/** Bytes que admite una columna TEXT de MySQL y MariaDB. */
	const MAXIMO_TEXT = 65535;

	/** Cambios que muestra el historial de un registro. */
	const LIMITE_HISTORIAL = 100;

	// ============================================================
	//  1. PREPARAR
	// ============================================================

	/**
	 * Valida los datos recibidos y arma las columnas que se guardarán.
	 *
	 * Al corregir, un valor que no cambió se acepta aunque hoy no cumpla la regla (una opción que se
	 * retiró del catálogo, un límite que se redujo): solo se revisa lo que la persona modificó.
	 *
	 * @param array      $variables Filas de crea_fields que no son del sistema.
	 * @param array      $recibido  Valores por identificador, sin diagonales.
	 * @param array|null $actual    Registro guardado, si se corrige.
	 * @param array      $apoyos    'html' => limpia HTML; 'relacion' => valores que admite una relación.
	 * @return array{datos: array, errores: array} Columnas a guardar y errores por identificador.
	 */
	public static function preparar( $variables, $recibido, $actual, $apoyos ) {
		$datos   = array();
		$errores = array();

		foreach ( $variables as $variable ) {
			$slug   = $variable['field_slug'];
			$tipo   = $variable['field_type'];
			$config = json_decode( (string) $variable['config'], true ) ?: array();
			$valor  = self::normalizar_entrada( isset( $recibido[ $slug ] ) ? $recibido[ $slug ] : '', $tipo );

			if ( $tipo === 'text_html' ) $valor = trim( (string) call_user_func( $apoyos['html'], $valor ) );

			$vacio = $valor === '' || $valor === array();
			if ( $vacio && ! empty( $variable['is_required'] ) ) {
				$errores[ $slug ] = 'Este dato es obligatorio.';
				continue;
			}

			$anterior   = $actual && isset( $actual[ $slug ] ) ? (string) $actual[ $slug ] : '';
			$texto      = is_array( $valor ) ? implode( ', ', $valor ) : $valor;
			$sin_cambio = $actual && ! $vacio && self::es_igual( $tipo, $texto, $anterior );

			if ( ! $vacio && ! $sin_cambio ) {
				$opciones = array();
				if ( $tipo === 'relation' ) $opciones = call_user_func( $apoyos['relacion'], $config );
				elseif ( in_array( $tipo, array( 'select', 'radio', 'checkbox' ), true ) ) $opciones = self::opciones( $config );

				$revision = self::revisar( $tipo, $valor, $config, $opciones, $anterior );
				if ( $revision['error'] !== '' ) {
					$errores[ $slug ] = $revision['error'];
					continue;
				}
				$texto = $revision['valor'];
			}

			// Un dato vacío se guarda como NULL: en número, fecha u hora, MySQL lo convertiría en cero
			$datos[ $slug ] = $vacio ? null : ( $sin_cambio ? $anterior : $texto );

			if ( self::usa_codigo( $tipo, $config ) && ! $sin_cambio ) {
				$datos[ 'id_' . $slug ] = $vacio ? null : self::codigos( is_array( $valor ) ? $valor : array( $valor ), $config );
			}
		}

		return array( 'datos' => $datos, 'errores' => $errores );
	}

	// ============================================================
	//  2. GUARDAR
	// ============================================================

	/**
	 * Agrega o corrige un registro y anota el cambio. Las dos cosas se guardan, o ninguna.
	 *
	 * @param array      $base   Fila de crea_forms.
	 * @param array      $variables Variables de la base.
	 * @param array      $datos  Columnas de preparar().
	 * @param array|null $actual Registro guardado, si se corrige.
	 * @return string 'creado', 'corregido', 'sin_cambios' o 'error'.
	 */
	public static function guardar( $base, $variables, $datos, $actual = null ) {
		global $wpdb;
		$tabla   = $wpdb->prefix . 'crea_data_' . $base['form_slug'];
		$ahora   = gmdate( 'Y-m-d H:i:s' );
		$usuario = get_current_user_id() ?: null;
		$cambios = $actual ? self::cambios( $variables, $datos, $actual ) : array();

		// Corregir un registro importado con errores lo da por revisado, aunque el dato ya estuviera bien
		if ( $actual && ! empty( $actual['crea_revision'] ) ) {
			$datos['crea_revision'] = null;
			$cambios[] = array( 'variable' => 'crea_revision', 'nombre' => 'Por revisar', 'antes' => (string) $actual['crea_revision'], 'despues' => '' );
		}
		if ( $actual && ! $cambios ) return 'sin_cambios';

		$datos['updated_at'] = $ahora;
		$datos['updated_by'] = $usuario;

		$wpdb->query( 'START TRANSACTION' );
		if ( $actual ) {
			$registro_id = (int) $actual['id'];
			$guardado    = $wpdb->update( $tabla, $datos, array( 'id' => $registro_id ) );
		} else {
			$datos['created_at'] = $ahora;
			$datos['created_by'] = $usuario;
			$guardado    = $wpdb->insert( $tabla, $datos );
			$registro_id = (int) $wpdb->insert_id;
		}

		if ( $guardado !== false && self::lleva_historial( $base ) ) {
			$guardado = $wpdb->insert( $wpdb->prefix . 'crea_historial', array(
				'form_id'      => (int) $base['id'],
				'record_id'    => $registro_id,
				'action_type'  => $actual ? 'update' : 'create',
				// Al crear no se copian los valores: ya están en el registro
				'changes_json' => wp_json_encode( $cambios, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'user_id'      => (int) $usuario,
				'user_name'    => mb_substr( (string) wp_get_current_user()->display_name, 0, 250 ),
				'created_at'   => $ahora,
			) );
		}

		if ( $guardado === false ) {
			$error = $wpdb->last_error;
			$wpdb->query( 'ROLLBACK' );
			error_log( '[CREA] No se pudo guardar un registro de la base ' . $base['id'] . ': ' . $error );
			return 'error';
		}

		$wpdb->query( 'COMMIT' );
		CREA_Consultas::invalidar( $base['id'] );
		return $actual ? 'corregido' : 'creado';
	}

	/**
	 * Lista de variables que cambiaron, con el valor anterior y el nuevo.
	 */
	private static function cambios( $variables, $datos, $actual ) {
		$cambios = array();
		foreach ( $variables as $variable ) {
			$slug = $variable['field_slug'];
			if ( ! array_key_exists( $slug, $datos ) ) continue;
			$antes = isset( $actual[ $slug ] ) ? (string) $actual[ $slug ] : '';
			$nuevo = (string) $datos[ $slug ];
			if ( self::es_igual( $variable['field_type'], $nuevo, $antes ) ) continue;
			if ( $variable['field_type'] === 'relation' ) {
				// El historial guarda el nombre de ese momento, no el identificador
				$config = json_decode( (string) $variable['config'], true ) ?: array();
				$antes  = CREA_Relaciones::etiqueta( $config, $antes );
				$nuevo  = CREA_Relaciones::etiqueta( $config, $nuevo );
			}
			$cambios[] = array( 'variable' => $slug, 'nombre' => $variable['field_name'], 'antes' => $antes, 'despues' => $nuevo );
		}
		return $cambios;
	}

	// ============================================================
	//  3. HISTORIAL
	// ============================================================

	/**
	 * Indica si la base guarda el historial de sus registros («Auditoría de Registros»).
	 */
	public static function lleva_historial( $base ) {
		return ! isset( $base['audit_records'] ) || (int) $base['audit_records'] === 1;
	}

	/**
	 * Cambios de un registro, del más reciente al más antiguo.
	 *
	 * @return array[] Con 'accion', 'usuario', 'fecha' (UTC, ISO 8601) y 'cambios'.
	 */
	public static function historial( $base_id, $registro_id ) {
		global $wpdb;
		$filas = $wpdb->get_results( $wpdb->prepare(
			"SELECT action_type, changes_json, user_name, created_at FROM {$wpdb->prefix}crea_historial
			 WHERE form_id = %d AND record_id = %d ORDER BY id DESC LIMIT %d",
			$base_id, $registro_id, self::LIMITE_HISTORIAL
		), ARRAY_A );

		$eventos = array_map( function ( $fila ) {
			return array(
				'accion'  => $fila['action_type'],
				'usuario' => $fila['user_name'],
				'fecha'   => str_replace( ' ', 'T', $fila['created_at'] ) . 'Z',
				'cambios' => json_decode( $fila['changes_json'], true ) ?: array(),
			);
		}, (array) $filas );

		// Un registro importado no tiene captura: su origen es el lote
		$base = $wpdb->get_var( $wpdb->prepare( "SELECT form_slug FROM {$wpdb->prefix}crea_forms WHERE id = %d", $base_id ) );
		$lote = $base ? $wpdb->get_row( $wpdb->prepare(
			"SELECT l.* FROM {$wpdb->prefix}crea_lotes l INNER JOIN `{$wpdb->prefix}crea_data_$base` d ON d.crea_lote = l.id WHERE d.id = %d", $registro_id
		), ARRAY_A ) : null;
		if ( $lote ) {
			$eventos[] = array( 'accion' => 'import', 'usuario' => $lote['user_name'], 'fecha' => str_replace( ' ', 'T', $lote['created_at'] ) . 'Z', 'cambios' => array() );
		}
		return $eventos;
	}

	// ============================================================
	//  4. REGLAS POR TIPO
	// ============================================================

	/**
	 * Convierte lo recibido en texto limpio, o en lista de textos si es de casillas.
	 */
	private static function normalizar_entrada( $valor, $tipo ) {
		if ( $tipo === 'checkbox' ) {
			$lista = array_map( function ( $v ) { return self::texto_limpio( $v, false ); }, array_filter( (array) $valor, 'is_scalar' ) );
			return array_values( array_unique( array_filter( $lista, function ( $v ) { return $v !== ''; } ) ) );
		}
		if ( ! is_scalar( $valor ) ) return '';
		if ( $tipo === 'text_html' ) return (string) $valor;
		return self::texto_limpio( $valor, $tipo === 'text_long' );
	}

	/**
	 * Texto plano sin caracteres de control. Conserva los signos < y >: sanitize_text_field() borraría el
	 * correo de «Nombre <correo@sitio.mx>». Por eso toda salida de un registro debe escaparse.
	 */
	private static function texto_limpio( $valor, $varios_renglones ) {
		$texto = wp_check_invalid_utf8( (string) $valor );
		$texto = $varios_renglones
			? preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $texto )
			: preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', $texto );
		return trim( (string) $texto );
	}

	/**
	 * Revisa un valor que no está vacío.
	 *
	 * @return array{valor: string, error: string}
	 */
	private static function revisar( $tipo, $valor, $config, $opciones, $anterior ) {
		$bien = function ( $v ) { return array( 'valor' => $v, 'error' => '' ); };
		$mal  = function ( $e ) { return array( 'valor' => '', 'error' => $e ); };
		$dato = function ( $clave, $omision ) use ( $config ) { return ! empty( $config[ $clave ] ) ? (int) $config[ $clave ] : $omision; };

		switch ( $tipo ) {
			case 'text_short':
				$maximo = min( 255, $dato( 'max_length', 255 ) );
				return mb_strlen( $valor ) > $maximo ? $mal( sprintf( 'Tiene %d caracteres y el máximo es %d.', mb_strlen( $valor ), $maximo ) ) : $bien( $valor );

			case 'text_long':
				$maximo = $dato( 'max_length', 0 );
				if ( $maximo && mb_strlen( $valor ) > $maximo ) return $mal( sprintf( 'Tiene %d caracteres y el máximo es %d.', mb_strlen( $valor ), $maximo ) );
				return strlen( $valor ) > self::MAXIMO_TEXT ? $mal( 'El texto es demasiado largo.' ) : $bien( $valor );

			case 'text_html':
				return strlen( $valor ) > self::MAXIMO_TEXT ? $mal( 'El contenido es demasiado largo. Si pegaste una imagen, usa un enlace en su lugar.' ) : $bien( $valor );

			case 'num_discrete':
				if ( ! preg_match( '/^[+-]?\d+$/', $valor ) ) return $mal( 'Escribe un número entero, sin puntos ni comas.' );
				$numero  = self::numero( $valor );
				$digitos = strlen( ltrim( $numero, '-' ) );
				$maximo  = min( 65, $dato( 'digits', 20 ) );
				return $digitos > $maximo ? $mal( sprintf( 'Tiene %d dígitos y el máximo es %d.', $digitos, $maximo ) ) : $bien( $numero );

			case 'num_continuous':
				if ( ! preg_match( '/^[+-]?(\d+(\.\d+)?|\.\d+)$/', $valor ) ) return $mal( 'Escribe un número. Usa punto para los decimales y no separes los miles.' );
				$numero    = self::numero( $valor );
				$partes    = explode( '.', ltrim( $numero, '-' ) );
				$decimales = isset( $config['decimals'] ) ? max( 0, min( 30, (int) $config['decimals'] ) ) : 8;
				$enteros   = min( 65 - $decimales, $dato( 'integers', 20 ) );
				if ( strlen( $partes[0] ) > $enteros ) return $mal( sprintf( 'La parte entera admite %d dígitos.', $enteros ) );
				if ( isset( $partes[1] ) && strlen( $partes[1] ) > $decimales ) return $mal( sprintf( 'Admite %d decimales.', $decimales ) );
				return $bien( $numero );

			case 'date':
				if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $p ) || (int) $p[1] < 1000 || ! checkdate( (int) $p[2], (int) $p[3], (int) $p[1] ) ) {
					return $mal( 'La fecha no es válida.' );
				}
				return $bien( $valor );

			case 'time':
				if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $valor, $p ) ) return $mal( 'La hora no es válida.' );
				return $bien( $p[1] . ':' . $p[2] . ':' . ( isset( $p[3] ) ? $p[3] : '00' ) );

			case 'select':
			case 'radio':
			case 'relation':
				return in_array( $valor, $opciones, true ) ? $bien( $valor ) : $mal( 'Elige una opción de la lista.' );

			case 'checkbox':
				// Las opciones ya marcadas se conservan aunque se hayan retirado del catálogo
				$validas  = array_merge( $opciones, $anterior === '' ? array() : array_map( 'trim', explode( ', ', $anterior ) ) );
				$extranas = array_diff( $valor, $validas );
				return $extranas ? $mal( 'Hay una opción que no está en la lista: ' . reset( $extranas ) . '.' ) : $bien( implode( ', ', $valor ) );
		}
		return $mal( 'El tipo de esta variable no se reconoce. Avisa al administrador.' );
	}

	/**
	 * Compara dos valores según su tipo: 1.5 y 1.50000000 son iguales, igual que 10:00 y 10:00:00.
	 */
	private static function es_igual( $tipo, $a, $b ) {
		if ( $a === $b ) return true;
		if ( $a === '' || $b === '' ) return false;
		if ( $tipo === 'num_discrete' || $tipo === 'num_continuous' ) return is_numeric( $a ) && is_numeric( $b ) && self::numero( $a ) === self::numero( $b );
		if ( $tipo === 'time' ) return substr( $a . ':00', 0, 8 ) === substr( $b . ':00', 0, 8 );
		// Los navegadores envían los saltos de línea como \r\n
		return str_replace( "\r\n", "\n", $a ) === str_replace( "\r\n", "\n", $b );
	}

	/**
	 * Número sin ceros sobrantes ni signo +. Se trabaja como texto para no perder precisión.
	 */
	private static function numero( $valor ) {
		$negativo = $valor[0] === '-';
		$partes   = explode( '.', ltrim( $valor, '+-' ), 2 );
		$entero   = ltrim( $partes[0], '0' );
		$decimal  = isset( $partes[1] ) ? rtrim( $partes[1], '0' ) : '';
		$numero   = ( $entero === '' ? '0' : $entero ) . ( $decimal === '' ? '' : '.' . $decimal );
		return $negativo && $numero !== '0' ? '-' . $numero : $numero;
	}

	/**
	 * Opciones de un catálogo, una por renglón.
	 */
	private static function opciones( $config ) {
		$opciones = isset( $config['options'] ) ? array_map( 'trim', explode( "\n", (string) $config['options'] ) ) : array();
		return array_values( array_filter( $opciones, function ( $o ) { return $o !== ''; } ) );
	}

	private static function usa_codigo( $tipo, $config ) {
		return in_array( $tipo, array( 'select', 'radio', 'checkbox' ), true )
			&& isset( $config['id_type'] ) && in_array( $config['id_type'], array( 'auto', 'manual' ), true );
	}

	/**
	 * Códigos de las opciones elegidas, separados por comas.
	 */
	private static function codigos( $elegidas, $config ) {
		// Se conserva la posición original de cada renglón: de ella depende el código
		$renglones = isset( $config['options'] ) ? array_map( 'trim', explode( "\n", (string) $config['options'] ) ) : array();
		$manuales  = isset( $config['manual_codes'] ) ? array_map( 'trim', explode( "\n", (string) $config['manual_codes'] ) ) : array();
		$codigos   = array();
		foreach ( $elegidas as $elegida ) {
			$indice = array_search( $elegida, $renglones, true );
			if ( $indice === false ) continue;
			if ( $config['id_type'] === 'auto' ) $codigos[] = $indice + 1;
			elseif ( isset( $manuales[ $indice ] ) && $manuales[ $indice ] !== '' ) $codigos[] = $manuales[ $indice ];
		}
		return $codigos ? implode( ', ', $codigos ) : null;
	}
}
