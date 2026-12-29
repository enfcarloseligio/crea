<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-calculos.php
 *
 * Cálculos de los tableros: agrupa los registros en la base de datos y entrega solo los resultados.
 *
 * Con cifras protegidas ($minimo mayor que cero) los conteos se redondean a múltiplos del mínimo y los
 * menores no se muestran, sin distinguirlos de los que valen cero. El redondeo evita que se deduzcan
 * restando totales o combinando filtros.
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Calculos {

	/** Variables por las que se puede agrupar, y variables que se pueden sumar o promediar. */
	const AGRUPABLES = array( 'select', 'radio', 'checkbox', 'relation', 'text_short', 'num_discrete', 'date' );
	const MEDIBLES   = array( 'num_discrete', 'num_continuous' );

	const MAX_GRUPOS     = 50;
	const MAX_COLUMNAS   = 15;
	const MAX_PERIODOS   = 240;
	const PRIMER_ANIO    = 1900;
	const FECHA_CAPTURA  = 'captura';

	const MESES = array( '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre' );

	/** Clave de INEGI y nombre de cada entidad. */
	const ENTIDADES = array(
		'01' => 'Aguascalientes', '02' => 'Baja California', '03' => 'Baja California Sur', '04' => 'Campeche', '05' => 'Coahuila', '06' => 'Colima',
		'07' => 'Chiapas', '08' => 'Chihuahua', '09' => 'Ciudad de México', '10' => 'Durango', '11' => 'Guanajuato', '12' => 'Guerrero', '13' => 'Hidalgo',
		'14' => 'Jalisco', '15' => 'Estado de México', '16' => 'Michoacán', '17' => 'Morelos', '18' => 'Nayarit', '19' => 'Nuevo León', '20' => 'Oaxaca',
		'21' => 'Puebla', '22' => 'Querétaro', '23' => 'Quintana Roo', '24' => 'San Luis Potosí', '25' => 'Sinaloa', '26' => 'Sonora', '27' => 'Tabasco',
		'28' => 'Tamaulipas', '29' => 'Tlaxcala', '30' => 'Veracruz', '31' => 'Yucatán', '32' => 'Zacatecas',
	);

	/** Otras formas de escribirlas, sin acentos ni signos. */
	const OTROS_NOMBRES = array(
		'coahuila de zaragoza' => '05', 'cdmx' => '09', 'distrito federal' => '09', 'df' => '09', 'd f' => '09', 'mexico' => '15', 'edomex' => '15',
		'edo de mexico' => '15', 'edo mexico' => '15', 'edo mex' => '15', 'michoacan de ocampo' => '16', 'queretaro de arteaga' => '22',
		'veracruz de ignacio de la llave' => '30', 'veracruz llave' => '30',
	);

	// =========================================================
	// 1. TABLERO
	// =========================================================

	/**
	 * Calcula todas las tarjetas de un tablero.
	 *
	 * @param array $origen  Lo que devuelve CREA_Consultas::origen().
	 * @param array $config  Configuración ya limpia del tablero.
	 * @param array $filtros Lo que devuelve limpiar_filtros().
	 * @return array total, oculto (si el resultado completo está protegido) y tarjetas.
	 */
	public static function tablero( $origen, $config, $filtros ) {
		global $wpdb;
		$minimo = (int) $config['minimo'];
		$donde  = self::donde( $origen, $config, $filtros );
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$origen['tabla']}` d" . self::unir( $donde ) );
		$oculto = $minimo && $total < $minimo;
		$salida = array( 'total' => $oculto ? null : self::redondear( $total, $minimo ), 'oculto' => $oculto, 'minimo' => $minimo, 'tarjetas' => array() );
		if ( $oculto ) return $salida;

		foreach ( $config['tarjetas'] as $tarjeta ) {
			$base = array( 'id' => $tarjeta['id'], 'tipo' => $tarjeta['tipo'], 'ancho' => $tarjeta['ancho'], 'calculo' => $tarjeta['calculo'], 'titulo' => self::titulo( $origen, $tarjeta ), 'notas' => array() );
			$falta = self::falta( $origen, $tarjeta );
			$salida['tarjetas'][] = $falta !== '' ? array( 'error' => $falta ) + $base : self::tarjeta( $origen, $donde, $tarjeta, $minimo ) + $base;
		}
		return $salida;
	}

	/**
	 * Lo que le falta a una tarjeta para calcularse, o cadena vacía.
	 */
	public static function falta( $origen, $tarjeta ) {
		if ( $tarjeta['tipo'] !== 'indicador' ) {
			$variable = self::dimension( $origen, $tarjeta['variable'] );
			if ( ! $variable ) return 'Elige la variable por la que se agrupa; la anterior ya no existe o no sirve para agrupar.';
			if ( $tarjeta['tipo'] === 'linea' && $variable['field_type'] !== 'date' ) return 'Una línea necesita una variable de fecha.';
			if ( $tarjeta['tipo'] === 'mapa' && $variable['field_type'] === 'date' ) return 'El mapa necesita una variable con la entidad.';
		}
		if ( $tarjeta['tipo'] === 'cruzada' ) {
			$segunda = self::dimension( $origen, $tarjeta['variable2'] );
			if ( ! $segunda ) return 'Elige la variable de las columnas.';
			// Una fecha sí se puede cruzar consigo misma: meses contra años
			if ( $tarjeta['variable'] === $tarjeta['variable2'] && ( $segunda['field_type'] !== 'date' || $tarjeta['periodo'] === $tarjeta['periodo2'] ) ) return 'Elige dos variables distintas para los renglones y las columnas.';
		}
		if ( in_array( $tarjeta['calculo'], array( 'suma', 'promedio', 'mediana' ), true ) ) {
			$medida = self::variable( $origen, $tarjeta['medida'] );
			if ( ! $medida || ! in_array( $medida['field_type'], self::MEDIBLES, true ) ) return 'Elige la variable numérica que se calcula.';
		}
		if ( $tarjeta['tipo'] === 'indicador' ) {
			$condicion = self::dimension( $origen, $tarjeta['cond_variable'] );
			if ( $tarjeta['cond_variable'] !== '' && ( ! $condicion || $condicion['field_type'] === 'date' ) ) return 'La variable de la condición ya no existe o no sirve para esto.';
			if ( $tarjeta['calculo'] === 'porcentaje' && ! $condicion ) return 'Un porcentaje necesita una condición: qué variable y qué valor.';
			if ( $condicion && $tarjeta['cond_valor'] === '' ) return 'Elige el valor de la condición.';
		}
		return '';
	}

	// =========================================================
	// 2. VARIABLES Y FILTROS
	// =========================================================

	public static function variable( $origen, $id ) {
		foreach ( $origen['variables'] as $variable ) {
			if ( (string) $variable['id'] === (string) $id ) return $variable;
		}
		return null;
	}

	/**
	 * Variable por la que se puede agrupar. La fecha de captura se trata como una más.
	 */
	public static function dimension( $origen, $id ) {
		if ( $id === self::FECHA_CAPTURA ) return array( 'id' => self::FECHA_CAPTURA, 'field_name' => 'Fecha de captura', 'field_slug' => 'created_at', 'field_type' => 'date', 'config' => '' );
		$variable = self::variable( $origen, $id );
		return $variable && in_array( $variable['field_type'], self::AGRUPABLES, true ) ? $variable : null;
	}

	/**
	 * Limpia los filtros que envía el navegador. Solo quedan los del tablero.
	 *
	 * @return array valores (id de variable => valor), anio y mes.
	 */
	public static function limpiar_filtros( $origen, $config, $recibido ) {
		$recibido = is_array( $recibido ) ? array_map( 'strval', array_filter( $recibido, 'is_scalar' ) ) : array();
		$limpio   = array( 'valores' => array(), 'anio' => '', 'mes' => '' );
		foreach ( $config['filtros'] as $id ) {
			if ( isset( $recibido[ 'v' . $id ] ) && $recibido[ 'v' . $id ] !== '' && self::dimension( $origen, $id ) ) $limpio['valores'][ $id ] = mb_substr( $recibido[ 'v' . $id ], 0, 255 );
		}
		if ( $config['fecha'] !== '' && isset( $recibido['anio'] ) && preg_match( '/^[12]\d{3}$/', $recibido['anio'] ) ) {
			$limpio['anio'] = $recibido['anio'];
			if ( isset( $recibido['mes'], self::MESES[ $recibido['mes'] ] ) ) $limpio['mes'] = $recibido['mes'];
		}
		return $limpio;
	}

	/**
	 * Opciones de los filtros. Con cifras protegidas no se ofrecen valores con pocos registros.
	 *
	 * @return array variables (id, nombre y opciones) y anios.
	 */
	public static function opciones( $origen, $config ) {
		$salida = array( 'variables' => array(), 'fecha' => '', 'anios' => array() );
		foreach ( $config['filtros'] as $id ) {
			$variable = self::dimension( $origen, $id );
			if ( ! $variable || $variable['field_type'] === 'date' ) continue;
			$salida['variables'][] = array( 'id' => $id, 'nombre' => $variable['field_name'], 'opciones' => self::valores( $origen, $id, (int) $config['minimo'] ) );
		}
		$fecha = $config['fecha'] !== '' ? self::dimension( $origen, $config['fecha'] ) : null;
		if ( $fecha && $fecha['field_type'] === 'date' ) {
			$grupos = self::agrupar( $origen, array(), array( array( $fecha, 'anio' ) ) );
			$salida['fecha'] = $fecha['field_name'];
			foreach ( $grupos['celdas'] as $anio => $celda ) {
				if ( $celda['n'] >= max( 1, (int) $config['minimo'] ) ) $salida['anios'][] = (string) $anio;
			}
			rsort( $salida['anios'] );
		}
		return $salida;
	}

	/**
	 * Valores registrados de una variable, en su orden natural.
	 *
	 * @return array[] Cada uno con 'valor' y 'texto'.
	 */
	public static function valores( $origen, $id, $minimo = 0 ) {
		$variable = self::dimension( $origen, $id );
		if ( ! $variable || $variable['field_type'] === 'date' ) return array();
		$grupos = self::agrupar( $origen, array(), array( array( $variable, '' ) ) );
		$claves = array_keys( array_filter( $grupos['celdas'], function ( $celda ) use ( $minimo ) { return $celda['n'] >= max( 1, $minimo ); } ) );
		$claves = array_slice( self::ordenar( $claves, $variable, '' ), 0, CREA_Consultas::MAX_OPCIONES );
		return array_map( function ( $clave ) use ( $variable ) { return array( 'valor' => (string) $clave, 'texto' => self::texto( $variable, '', $clave ) ); }, $claves );
	}

	/**
	 * Condiciones SQL de los filtros, ya preparadas.
	 */
	private static function donde( $origen, $config, $filtros ) {
		global $wpdb;
		$partes = array();
		foreach ( $filtros['valores'] as $id => $valor ) {
			$variable = self::dimension( $origen, $id );
			if ( $variable ) $partes[] = CREA_Consultas::condicion_de_valor( $variable, $valor );
		}
		$fecha = $config['fecha'] !== '' ? self::dimension( $origen, $config['fecha'] ) : null;
		if ( $fecha && $filtros['anio'] !== '' ) {
			$inicio = strtotime( $filtros['anio'] . '-' . ( $filtros['mes'] ?: '01' ) . '-01 00:00:00 UTC' );
			$fin    = strtotime( $filtros['mes'] ? '+1 month' : '+1 year', $inicio );
			$desfase = $fecha['id'] === self::FECHA_CAPTURA ? self::desfase() * 60 : 0;
			$formato = $fecha['id'] === self::FECHA_CAPTURA ? 'Y-m-d H:i:s' : 'Y-m-d';
			$partes[] = $wpdb->prepare( "d.`{$fecha['field_slug']}` >= %s", gmdate( $formato, $inicio - $desfase ) );
			$partes[] = $wpdb->prepare( "d.`{$fecha['field_slug']}` < %s", gmdate( $formato, $fin - $desfase ) );
		}
		return $partes;
	}

	private static function unir( $partes ) {
		return $partes ? ' WHERE (' . implode( ') AND (', $partes ) . ')' : '';
	}

	/** Minutos entre UTC, como se guarda la captura, y la hora del sitio. */
	private static function desfase() {
		return (int) ( wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) ) / 60 );
	}

	// =========================================================
	// 3. AGRUPACIÓN
	// =========================================================

	private static function celda() {
		return array( 'n' => 0, 'nm' => 0, 's' => 0.0, 'v' => array() );
	}

	private static function sumar( &$celda, $fila ) {
		$celda['n']  += (int) $fila['n'];
		$celda['nm'] += (int) $fila['nm'];
		$celda['s']  += (float) $fila['s'];
		if ( isset( $fila['m'] ) && (int) $fila['nm'] ) $celda['v'][ (string) $fila['m'] ] = ( isset( $celda['v'][ (string) $fila['m'] ] ) ? $celda['v'][ (string) $fila['m'] ] : 0 ) + (int) $fila['nm'];
	}

	/**
	 * Agrupa los registros por una o dos dimensiones.
	 *
	 * Una casilla con varias opciones cuenta en cada una, pero una sola vez en los totales.
	 *
	 * @param array      $dimensiones Cada una con la variable y el periodo, si es fecha.
	 * @param array|null $medida      Variable numérica.
	 * @param bool       $mediana     Si hacen falta los valores para la mediana.
	 * @return array celdas, columnas, total (con dato en las dimensiones) y sin_dato (registros).
	 */
	private static function agrupar( $origen, $donde, $dimensiones, $medida = null, $mediana = false ) {
		global $wpdb;
		$campos = $grupos = array();
		foreach ( $dimensiones as $i => $dimension ) {
			$campos[] = self::expresion( $dimension[0], $dimension[1] ) . " AS g$i";
			$grupos[] = "g$i";
		}
		$columna  = $medida ? "d.`{$medida['field_slug']}`" : '';
		$campos[] = 'COUNT(*) AS n';
		$campos[] = $medida ? "COUNT($columna) AS nm" : '0 AS nm';
		$campos[] = $medida ? "SUM($columna) AS s" : '0 AS s';
		if ( $mediana ) { $campos[] = "$columna AS m"; $grupos[] = 'm'; }
		$filas = (array) $wpdb->get_results( 'SELECT ' . implode( ', ', $campos ) . " FROM `{$origen['tabla']}` d" . self::unir( $donde ) . ( $grupos ? ' GROUP BY ' . implode( ', ', $grupos ) : '' ), ARRAY_A );

		$salida = array( 'celdas' => array(), 'columnas' => array(), 'cruces' => array(), 'total' => self::celda(), 'sin_dato' => 0 );
		foreach ( $filas as $fila ) {
			$partes = array();
			foreach ( $dimensiones as $i => $dimension ) $partes[] = self::partes( $dimension[0], $dimension[1], $fila[ "g$i" ] );
			if ( in_array( array(), $partes, true ) ) { $salida['sin_dato'] += (int) $fila['n']; continue; }
			self::sumar( $salida['total'], $fila );
			foreach ( isset( $partes[0] ) ? $partes[0] : array() as $a ) {
				if ( ! isset( $salida['celdas'][ $a ] ) ) $salida['celdas'][ $a ] = self::celda();
				self::sumar( $salida['celdas'][ $a ], $fila );
				foreach ( isset( $partes[1] ) ? $partes[1] : array() as $b ) {
					if ( ! isset( $salida['cruces'][ $a ][ $b ] ) ) $salida['cruces'][ $a ][ $b ] = self::celda();
					self::sumar( $salida['cruces'][ $a ][ $b ], $fila );
				}
			}
			foreach ( isset( $partes[1] ) ? $partes[1] : array() as $b ) {
				if ( ! isset( $salida['columnas'][ $b ] ) ) $salida['columnas'][ $b ] = self::celda();
				self::sumar( $salida['columnas'][ $b ], $fila );
			}
		}
		return $salida;
	}

	private static function expresion( $variable, $periodo ) {
		$columna = "d.`{$variable['field_slug']}`";
		if ( $variable['field_type'] !== 'date' ) return $columna;
		$desfase = $variable['id'] === self::FECHA_CAPTURA ? self::desfase() : 0;
		if ( $desfase ) $columna = "DATE_ADD($columna, INTERVAL $desfase MINUTE)";
		if ( $periodo === 'anio' ) return "SUBSTR($columna, 1, 4)";
		return $periodo === 'mes_del_anio' ? "SUBSTR($columna, 6, 2)" : "SUBSTR($columna, 1, 7)";
	}

	/**
	 * Valores de un grupo: ninguno si no hay dato y varios si es una casilla.
	 */
	private static function partes( $variable, $periodo, $valor ) {
		$valor = trim( (string) $valor );
		if ( $valor === '' ) return array();
		if ( $variable['field_type'] === 'checkbox' ) return array_values( array_unique( array_filter( array_map( 'trim', explode( ', ', $valor ) ), 'strlen' ) ) );
		if ( $variable['field_type'] === 'relation' && $valor === '0' ) return array();
		if ( $variable['field_type'] === 'date' ) {
			if ( $periodo === 'mes_del_anio' ) return isset( self::MESES[ $valor ] ) ? array( $valor ) : array();
			return (int) substr( $valor, 0, 4 ) >= self::PRIMER_ANIO ? array( $valor ) : array();
		}
		return array( $valor );
	}

	// =========================================================
	// 4. RESULTADO DE CADA CELDA
	// =========================================================

	private static function redondear( $n, $minimo ) {
		return $minimo ? (int) round( $n / $minimo ) * $minimo : (int) $n;
	}

	/**
	 * Valor que se muestra, o null si no hay dato o está protegido.
	 *
	 * @param int $base Registros que equivalen al 100 %.
	 */
	private static function valor( $celda, $calculo, $base, $minimo ) {
		if ( $calculo === 'conteo' || $calculo === 'porcentaje' ) {
			if ( $minimo && $celda['n'] < $minimo ) return null;
			$n = self::redondear( $celda['n'], $minimo );
			if ( $calculo === 'conteo' ) return $n;
			if ( ! $base || ( $minimo && $base < $minimo ) ) return null;
			return min( 100, round( $n / self::redondear( $base, $minimo ) * 100, $minimo ? 0 : 2 ) );
		}
		if ( ! $celda['nm'] || ( $minimo && $celda['nm'] < $minimo ) ) return null;
		if ( $calculo === 'suma' ) return $minimo ? null : round( $celda['s'], 4 );
		return round( $calculo === 'promedio' ? $celda['s'] / $celda['nm'] : self::mediana( $celda ), $minimo ? 1 : 4 );
	}

	private static function mediana( $celda ) {
		$valores = $celda['v'];
		uksort( $valores, function ( $a, $b ) { return (float) $a <=> (float) $b; } );
		$bajo = (int) floor( ( $celda['nm'] - 1 ) / 2 );
		$alto = (int) floor( $celda['nm'] / 2 );
		$van  = 0;
		$suma = 0.0;
		foreach ( $valores as $valor => $veces ) {
			if ( $bajo >= $van && $bajo < $van + $veces ) $suma += (float) $valor;
			if ( $alto >= $van && $alto < $van + $veces ) return ( $suma + (float) $valor ) / 2;
			$van += $veces;
		}
		return 0.0;
	}

	/** Registros en los que se basa una celda, para mostrarlos junto al resultado. */
	private static function casos( $celda, $calculo, $minimo ) {
		$n = in_array( $calculo, array( 'conteo', 'porcentaje' ), true ) ? $celda['n'] : $celda['nm'];
		return $minimo && $n < $minimo ? null : self::redondear( $n, $minimo );
	}

	private static function nota_sin_dato( $n, $minimo ) {
		if ( ! $n || ( $minimo && $n < $minimo ) ) return array();
		return array( number_format( self::redondear( $n, $minimo ) ) . ' sin dato, no incluidos.' );
	}

	// =========================================================
	// 5. TARJETAS
	// =========================================================

	private static function tarjeta( $origen, $donde, $tarjeta, $minimo ) {
		$medida  = in_array( $tarjeta['calculo'], array( 'suma', 'promedio', 'mediana' ), true ) ? self::variable( $origen, $tarjeta['medida'] ) : null;
		$mediana = $tarjeta['calculo'] === 'mediana';
		if ( $tarjeta['tipo'] === 'indicador' ) return self::indicador( $origen, $donde, $tarjeta, $medida, $minimo );

		$variable = self::dimension( $origen, $tarjeta['variable'] );
		if ( $tarjeta['tipo'] === 'cruzada' ) return self::cruzada( $origen, $donde, $tarjeta, $variable, $medida, $minimo );

		$grupos = self::agrupar( $origen, $donde, array( array( $variable, $tarjeta['periodo'] ) ), $medida, $mediana );
		$notas  = self::nota_sin_dato( $grupos['sin_dato'], $minimo );
		if ( $tarjeta['tipo'] === 'mapa' ) return self::mapa( $grupos, $variable, $tarjeta, $minimo, $notas );
		if ( $variable['field_type'] === 'date' ) return self::periodos( $grupos, $variable, $tarjeta, $minimo, $notas );
		return self::barras( $grupos, $variable, $tarjeta, $minimo, $notas );
	}

	private static function fila( $clave, $nombre, $celda, $tarjeta, $base, $minimo ) {
		return array( 'clave' => (string) $clave, 'nombre' => $nombre, 'valor' => self::valor( $celda, $tarjeta['calculo'], $base, $minimo ), 'casos' => self::casos( $celda, $tarjeta['calculo'], $minimo ) );
	}

	private static function indicador( $origen, $donde, $tarjeta, $medida, $minimo ) {
		$condicion = $tarjeta['cond_variable'] !== '' ? self::dimension( $origen, $tarjeta['cond_variable'] ) : null;
		$notas     = array();
		$base      = 0;
		if ( $condicion && $tarjeta['calculo'] === 'porcentaje' ) {
			$grupos = self::agrupar( $origen, $donde, array( array( $condicion, '' ) ) );
			$base   = $grupos['total']['n'];
			$notas  = self::nota_sin_dato( $grupos['sin_dato'], $minimo );
		}
		if ( $condicion ) $donde[] = CREA_Consultas::condicion_de_valor( $condicion, $tarjeta['cond_valor'] );
		$celda = self::agrupar( $origen, $donde, array(), $medida, $tarjeta['calculo'] === 'mediana' )['total'];
		return array( 'valor' => self::valor( $celda, $tarjeta['calculo'], $base, $minimo ), 'casos' => self::casos( $celda, $tarjeta['calculo'], $minimo ), 'notas' => $notas );
	}

	private static function barras( $grupos, $variable, $tarjeta, $minimo, $notas ) {
		$calculo  = $tarjeta['calculo'];
		$contable = $calculo === 'conteo' || $calculo === 'porcentaje';
		$base     = $grupos['total']['n'];
		$valores  = $chicos = array();
		foreach ( $grupos['celdas'] as $clave => $celda ) {
			$valor = self::valor( $celda, $calculo, $base, $minimo );
			if ( $valor === null ) $chicos[ $clave ] = $celda; else $valores[ $clave ] = $valor;
		}
		$orden = self::ordenar( array_keys( $valores ), $variable, '' );
		$lugar = array_flip( $orden );
		usort( $orden, function ( $a, $b ) use ( $valores, $lugar ) { return $valores[ $b ] <=> $valores[ $a ] ?: $lugar[ $a ] <=> $lugar[ $b ]; } );
		$dentro = array_slice( $orden, 0, $tarjeta['limite'] );
		$fuera  = array_slice( $orden, $tarjeta['limite'] );
		if ( $tarjeta['orden'] === 'natural' ) $dentro = self::ordenar( $dentro, $variable, '' );

		$filas = array();
		foreach ( $dentro as $clave ) $filas[] = self::fila( $clave, self::texto( $variable, '', $clave ), $grupos['celdas'][ $clave ], $tarjeta, $base, $minimo );

		// Lo que no cabe se junta en un renglón, si sumar tiene sentido: una casilla se contaría varias veces
		$resto = count( $fuera ) + count( $chicos );
		if ( $resto && $contable && $variable['field_type'] !== 'checkbox' ) {
			$otras = self::celda();
			foreach ( array_merge( $fuera, array_keys( $chicos ) ) as $clave ) $otras['n'] += $grupos['celdas'][ $clave ]['n'];
			$fila = self::fila( '', $minimo ? 'Otros' : sprintf( 'Otros (%d)', $resto ), $otras, $tarjeta, $base, $minimo );
			if ( $fila['valor'] !== null ) { $fila['resto'] = true; $filas[] = $fila; }
		} elseif ( $fuera ) {
			$notas[] = sprintf( 'Se muestran %d de %d.', count( $dentro ), count( $orden ) );
		}
		if ( $chicos && $minimo ) $notas[] = sprintf( 'No se nombran los grupos con menos de %d registros.', $minimo );
		if ( $variable['field_type'] === 'checkbox' && $contable ) $notas[] = 'Un registro puede tener varias opciones.';
		return array( 'filas' => $filas, 'variable' => $variable['field_name'], 'notas' => $notas );
	}

	private static function periodos( $grupos, $variable, $tarjeta, $minimo, $notas ) {
		$periodo = $tarjeta['periodo'];
		$claves  = array_map( 'strval', array_keys( $grupos['celdas'] ) );
		sort( $claves, SORT_STRING );
		if ( $periodo === 'mes_del_anio' ) {
			$claves = $claves ? array_map( 'strval', array_keys( self::MESES ) ) : array();
		} elseif ( $claves ) {
			$todos  = self::serie( $claves[0], end( $claves ), $periodo );
			if ( count( $todos ) > self::MAX_PERIODOS ) {
				// Una fecha mal capturada alargaría la gráfica: se muestra el tramo más reciente hasta hoy
				$hoy   = wp_date( $periodo === 'anio' ? 'Y' : 'Y-m' );
				$hasta = end( $claves ) > $hoy ? $hoy : end( $claves );
				$todos = array_values( array_filter( $todos, function ( $clave ) use ( $hasta ) { return strcmp( $clave, $hasta ) <= 0; } ) );
				$todos = array_slice( $todos, -self::MAX_PERIODOS );
				$notas[] = 'Hay fechas muy lejanas que no se muestran: revisa si están bien capturadas.';
			}
			$claves = $todos;
		}
		$filas = array();
		foreach ( $claves as $clave ) {
			$celda = isset( $grupos['celdas'][ $clave ] ) ? $grupos['celdas'][ $clave ] : self::celda();
			$filas[] = self::fila( $clave, self::texto( $variable, $periodo, $clave ), $celda, $tarjeta, $grupos['total']['n'], $minimo );
		}
		return array( 'filas' => $filas, 'variable' => $variable['field_name'], 'fecha' => true, 'periodo' => $periodo, 'notas' => $notas );
	}

	/** Todos los años o meses entre dos, para que los vacíos también se vean. */
	private static function serie( $desde, $hasta, $periodo ) {
		if ( $periodo === 'anio' ) return array_map( 'strval', range( (int) $desde, (int) $hasta ) );
		$numero = function ( $mes ) { return (int) substr( $mes, 0, 4 ) * 12 + (int) substr( $mes, 5, 2 ) - 1; };
		return array_map( function ( $n ) { return sprintf( '%04d-%02d', intdiv( $n, 12 ), $n % 12 + 1 ); }, range( $numero( $desde ), $numero( $hasta ) ) );
	}

	private static function mapa( $grupos, $variable, $tarjeta, $minimo, $notas ) {
		$entidades = array_fill_keys( array_map( 'strval', array_keys( self::ENTIDADES ) ), null );
		$ajenos    = 0;
		foreach ( $grupos['celdas'] as $clave => $celda ) {
			$entidad = self::clave_entidad( self::texto( $variable, '', $clave ) );
			if ( $entidad === '' ) { $ajenos += $celda['n']; continue; }
			$suma = $entidades[ $entidad ] ?: self::celda();
			foreach ( $celda['v'] as $valor => $veces ) $suma['v'][ $valor ] = ( isset( $suma['v'][ $valor ] ) ? $suma['v'][ $valor ] : 0 ) + $veces;
			foreach ( array( 'n', 'nm', 's' ) as $dato ) $suma[ $dato ] += $celda[ $dato ];
			$entidades[ $entidad ] = $suma;
		}
		$filas = array();
		foreach ( $entidades as $clave => $celda ) $filas[] = self::fila( str_pad( $clave, 2, '0', STR_PAD_LEFT ), self::ENTIDADES[ $clave ], $celda ?: self::celda(), $tarjeta, $grupos['total']['n'], $minimo );
		if ( $ajenos && ( ! $minimo || $ajenos >= $minimo ) ) $notas[] = number_format( self::redondear( $ajenos, $minimo ) ) . ' con una entidad que no se reconoce, no incluidos en el mapa.';
		$notas[] = 'Mapa: INEGI, Marco Geoestadístico 2025, simplificado.';
		return array( 'filas' => $filas, 'variable' => $variable['field_name'], 'notas' => $notas );
	}

	/**
	 * Clave de INEGI de una entidad escrita con su nombre o con su número, o cadena vacía.
	 */
	public static function clave_entidad( $texto ) {
		$texto = trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( (string) $texto ) ) ) );
		if ( preg_match( '/^\d{1,2}$/', $texto ) ) return isset( self::ENTIDADES[ sprintf( '%02d', $texto ) ] ) ? sprintf( '%02d', $texto ) : '';
		if ( isset( self::OTROS_NOMBRES[ $texto ] ) ) return self::OTROS_NOMBRES[ $texto ];
		static $nombres = null;
		if ( $nombres === null ) {
			$nombres = array();
			foreach ( self::ENTIDADES as $clave => $nombre ) $nombres[ strtolower( remove_accents( $nombre ) ) ] = sprintf( '%02d', $clave );
		}
		return isset( $nombres[ $texto ] ) ? $nombres[ $texto ] : '';
	}

	private static function cruzada( $origen, $donde, $tarjeta, $variable, $medida, $minimo ) {
		$segunda = self::dimension( $origen, $tarjeta['variable2'] );
		$calculo = $tarjeta['calculo'];
		$grupos  = self::agrupar( $origen, $donde, array( array( $variable, $tarjeta['periodo'] ), array( $segunda, $tarjeta['periodo2'] ) ), $medida, $calculo === 'mediana' );
		$notas   = self::nota_sin_dato( $grupos['sin_dato'], $minimo );

		$elegir = function ( $celdas, $dimension, $periodo, $limite ) use ( $minimo, &$notas ) {
			$claves = array_keys( array_filter( $celdas, function ( $celda ) use ( $minimo ) { return $celda['n'] >= max( 1, $minimo ); } ) );
			usort( $claves, function ( $a, $b ) use ( $celdas ) { return $celdas[ $b ]['n'] <=> $celdas[ $a ]['n'] ?: strnatcasecmp( (string) $a, (string) $b ); } );
			if ( count( $claves ) > $limite ) $notas[] = sprintf( '%s: se muestran %d de %d.', $dimension['field_name'], $limite, count( $claves ) );
			return self::ordenar( array_slice( $claves, 0, $limite ), $dimension, $periodo );
		};
		$renglones = $elegir( $grupos['celdas'], $variable, $tarjeta['periodo'], self::MAX_GRUPOS );
		$columnas  = $elegir( $grupos['columnas'], $segunda, $tarjeta['periodo2'], self::MAX_COLUMNAS );

		$filas = array();
		foreach ( $renglones as $a ) {
			// El porcentaje es del renglón: cómo se reparte cada grupo
			$base    = $grupos['celdas'][ $a ]['n'];
			$valores = array();
			foreach ( $columnas as $b ) $valores[] = self::valor( isset( $grupos['cruces'][ $a ][ $b ] ) ? $grupos['cruces'][ $a ][ $b ] : self::celda(), $calculo, $base, $minimo );
			$filas[] = array( 'nombre' => self::texto( $variable, $tarjeta['periodo'], $a ), 'valores' => $valores, 'total' => self::valor( $grupos['celdas'][ $a ], $calculo, $base, $minimo ) );
		}
		$totales = array();
		foreach ( $columnas as $b ) $totales[] = self::valor( $grupos['columnas'][ $b ], $calculo, $grupos['total']['n'], $minimo );
		if ( $calculo === 'porcentaje' ) $notas[] = 'Porcentaje de cada renglón.';
		if ( $variable['field_type'] === 'checkbox' || $segunda['field_type'] === 'checkbox' ) $notas[] = 'Un registro puede tener varias opciones.';
		return array(
			'variable' => $variable['field_name'], 'variable2' => $segunda['field_name'],
			'columnas' => array_map( function ( $b ) use ( $segunda, $tarjeta ) { return self::texto( $segunda, $tarjeta['periodo2'], $b ); }, $columnas ),
			'filas' => $filas, 'totales' => $totales, 'total' => self::valor( $grupos['total'], $calculo, $grupos['total']['n'], $minimo ), 'notas' => $notas,
		);
	}

	// =========================================================
	// 6. TEXTOS Y ORDEN
	// =========================================================

	private static function texto( $variable, $periodo, $clave ) {
		$clave = (string) $clave;
		if ( $variable['field_type'] === 'date' ) {
			if ( $periodo === 'mes_del_anio' ) return self::MESES[ $clave ];
			return $periodo === 'anio' ? $clave : self::MESES[ substr( $clave, 5, 2 ) ] . ' de ' . substr( $clave, 0, 4 );
		}
		return CREA_Relaciones::etiqueta( json_decode( (string) $variable['config'], true ) ?: array(), $clave );
	}

	/**
	 * Orden natural: el de las opciones de la variable, el del calendario o el alfabético.
	 */
	private static function ordenar( $claves, $variable, $periodo ) {
		$claves = array_map( 'strval', $claves );
		if ( $variable['field_type'] === 'date' ) { sort( $claves, SORT_STRING ); return $claves; }
		$config   = json_decode( (string) $variable['config'], true ) ?: array();
		$opciones = isset( $config['options'] ) ? array_flip( array_map( 'trim', explode( "\n", (string) $config['options'] ) ) ) : array();
		$textos   = array();
		foreach ( $claves as $clave ) $textos[ $clave ] = remove_accents( self::texto( $variable, $periodo, $clave ) );
		usort( $claves, function ( $a, $b ) use ( $opciones, $textos ) {
			$lugar = function ( $clave ) use ( $opciones ) { return isset( $opciones[ $clave ] ) ? $opciones[ $clave ] : PHP_INT_MAX; };
			return $lugar( $a ) <=> $lugar( $b ) ?: strnatcasecmp( $textos[ $a ], $textos[ $b ] );
		} );
		return $claves;
	}

	/**
	 * Título de una tarjeta: el que se escribió o uno que describe lo que muestra.
	 */
	public static function titulo( $origen, $tarjeta ) {
		if ( $tarjeta['titulo'] !== '' ) return $tarjeta['titulo'];
		$nombre  = function ( $id ) use ( $origen ) { $v = self::dimension( $origen, $id ) ?: self::variable( $origen, $id ); return $v ? $v['field_name'] : '…'; };
		$inicios = array( 'conteo' => 'Registros', 'porcentaje' => 'Porcentaje', 'suma' => 'Suma de ', 'promedio' => 'Promedio de ', 'mediana' => 'Mediana de ' );
		$titulo  = $inicios[ $tarjeta['calculo'] ] . ( substr( $inicios[ $tarjeta['calculo'] ], -1 ) === ' ' ? $nombre( $tarjeta['medida'] ) : '' );
		if ( $tarjeta['tipo'] === 'indicador' ) {
			if ( $tarjeta['cond_variable'] === '' ) return $titulo;
			$condicion = self::dimension( $origen, $tarjeta['cond_variable'] );
			return $titulo . ' · ' . $nombre( $tarjeta['cond_variable'] ) . ': ' . ( $condicion ? self::texto( $condicion, '', $tarjeta['cond_valor'] ) : '…' );
		}
		$periodos = array( 'anio' => ' (por año)', 'mes' => ' (por mes)', 'mes_del_anio' => ' (mes del año)' );
		$grupo    = function ( $id, $periodo ) use ( $origen, $nombre, $periodos ) {
			$v = self::dimension( $origen, $id );
			return $nombre( $id ) . ( $v && $v['field_type'] === 'date' ? $periodos[ $periodo ] : '' );
		};
		$titulo .= ' por ' . $grupo( $tarjeta['variable'], $tarjeta['periodo'] );
		return $tarjeta['tipo'] === 'cruzada' ? $titulo . ' y ' . $grupo( $tarjeta['variable2'], $tarjeta['periodo2'] ) : $titulo;
	}
}
