<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-permisos.php
 *
 * Quién puede hacer qué en cada base. Una base usa los permisos generales hasta que un administrador
 * le asigna los suyos, por rol o por persona.
 *
 * @package CREA
 */

if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Permisos {

	/** Acciones y capacidad de WordPress que exigen cuando la base no tiene permisos propios. */
	const ACCIONES = array(
		'capturar'  => 'edit_posts',
		'consultar' => 'edit_others_posts',
		'editar'    => 'edit_others_posts',
		'descargar' => 'edit_others_posts',
	);

	/** Permisos ya leídos en esta petición, por base. */
	private static $leidos = array();

	/** Texto de cada acción en el panel. */
	const ETIQUETAS = array(
		'capturar'  => 'Capturar registros',
		'consultar' => 'Consultar la tabla',
		'editar'    => 'Corregir registros y ver su historial',
		'descargar' => 'Descargar los datos',
	);

	/**
	 * Indica si el usuario actual puede realizar una acción sobre una base.
	 *
	 * Un administrador siempre puede. Con permisos propios basta con tener uno de los roles elegidos o
	 * estar en la lista de personas. Sin ellos se exige la capacidad general, que se puede cambiar con
	 * el filtro 'crea_capacidad_requerida'. El filtro 'crea_puede' tiene la última palabra.
	 *
	 * @param string $accion  Una de ACCIONES.
	 * @param int    $base_id Base consultada.
	 * @return bool
	 */
	public static function puede( $accion, $base_id ) {
		if ( ! isset( self::ACCIONES[ $accion ] ) || ! is_user_logged_in() ) return false;
		if ( current_user_can( 'manage_options' ) ) return true;

		$propios = self::de_base( $base_id );
		if ( $propios !== null ) {
			$puede = self::alcanza( $propios[ $accion ] );
		} else {
			$capacidad = apply_filters( 'crea_capacidad_requerida', self::ACCIONES[ $accion ], $accion, (int) $base_id );
			$puede     = is_string( $capacidad ) && $capacidad !== '' && current_user_can( $capacidad );
		}

		return (bool) apply_filters( 'crea_puede', (bool) $puede, $accion, (int) $base_id );
	}

	/**
	 * Permisos propios de una base, o null si usa los generales.
	 *
	 * Si lo guardado no se puede leer, nadie más que un administrador tiene acceso: un dato dañado no
	 * debe abrir la base.
	 *
	 * @return array|null Por acción: 'roles' (string[]) y 'usuarios' (int[]).
	 */
	public static function de_base( $base_id ) {
		$base_id = (int) $base_id;
		if ( array_key_exists( $base_id, self::$leidos ) ) return self::$leidos[ $base_id ];

		global $wpdb;
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT permisos FROM {$wpdb->prefix}crea_forms WHERE id = %d", $base_id ) );
		if ( $fila && ( $fila->permisos === null || $fila->permisos === '' ) ) return self::$leidos[ $base_id ] = null;

		return self::$leidos[ $base_id ] = self::ordenar( $fila ? json_decode( $fila->permisos, true ) : array() );
	}

	/**
	 * Guarda los permisos de una base.
	 *
	 * @param array|null $permisos Lo que devuelve limpiar(), o null para usar los generales.
	 * @param int        $usuario  Quien hace el cambio.
	 * @return bool
	 */
	public static function guardar( $base_id, $permisos, $usuario ) {
		global $wpdb;
		$guardado = $wpdb->update(
			$wpdb->prefix . 'crea_forms',
			array( 'permisos' => $permisos === null ? null : wp_json_encode( $permisos ), 'updated_by' => $usuario, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'id' => (int) $base_id )
		);
		unset( self::$leidos[ (int) $base_id ] );
		return $guardado !== false;
	}

	/**
	 * Arma los permisos a partir de lo recibido: solo roles y usuarios que existen.
	 *
	 * @param array $recibido Por acción: 'roles' y 'usuarios'.
	 */
	public static function limpiar( $recibido ) {
		return array_map( array( __CLASS__, 'limpiar_quienes' ), self::ordenar( $recibido ) );
	}

	/**
	 * Deja en una lista de personas y roles solo los que existen.
	 */
	public static function limpiar_quienes( $recibido ) {
		$quienes = self::ordenar_quienes( $recibido );
		return array(
			'roles'    => array_values( array_intersect( $quienes['roles'], array_keys( wp_roles()->roles ) ) ),
			'usuarios' => array_values( array_filter( $quienes['usuarios'], function ( $id ) { return (bool) get_userdata( $id ); } ) ),
		);
	}

	/**
	 * Indica si el usuario actual está en una lista de personas y roles.
	 */
	public static function alcanza( $quienes ) {
		$usuario = wp_get_current_user();
		return in_array( (int) $usuario->ID, $quienes['usuarios'], true ) || array_intersect( (array) $usuario->roles, $quienes['roles'] );
	}

	/**
	 * Da la forma esperada a los permisos, con una lista vacía en lo que falte.
	 */
	private static function ordenar( $datos ) {
		$permisos = array();
		foreach ( array_keys( self::ACCIONES ) as $accion ) {
			$permisos[ $accion ] = self::ordenar_quienes( is_array( $datos ) && isset( $datos[ $accion ] ) ? $datos[ $accion ] : array() );
		}
		return $permisos;
	}

	/**
	 * Lista de roles y personas, vacía en lo que falte o no se pueda leer.
	 */
	public static function ordenar_quienes( $quienes ) {
		$quienes = is_array( $quienes ) ? $quienes : array();
		$roles   = isset( $quienes['roles'] ) ? array_filter( (array) $quienes['roles'], 'is_string' ) : array();
		$ids     = isset( $quienes['usuarios'] ) ? array_filter( array_map( 'intval', array_filter( (array) $quienes['usuarios'], 'is_scalar' ) ) ) : array();
		return array( 'roles' => array_values( array_unique( $roles ) ), 'usuarios' => array_values( array_unique( $ids ) ) );
	}

	/**
	 * Describe a quién alcanza un permiso, para la auditoría.
	 *
	 * @param array|null $permisos Lo que devuelve de_base().
	 */
	public static function describir( $permisos, $accion ) {
		if ( $permisos === null ) return 'Permisos generales';
		$roles   = wp_roles()->roles;
		$nombres = array();
		foreach ( $permisos[ $accion ]['roles'] as $rol ) $nombres[] = 'Rol ' . ( isset( $roles[ $rol ] ) ? translate_user_role( $roles[ $rol ]['name'] ) : $rol );
		foreach ( $permisos[ $accion ]['usuarios'] as $id ) {
			$usuario   = get_userdata( $id );
			$nombres[] = $usuario ? $usuario->display_name : 'Usuario #' . $id;
		}
		return $nombres ? implode( ', ', $nombres ) : 'Solo administradores';
	}
}
