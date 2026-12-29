<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/includes/class-crea-db.php
 */
if ( ! defined( 'WPINC' ) ) { die; }

class CREA_DB {

	/** Opción con la versión del plugin que revisó las tablas por última vez. */
	const OPCION_ESQUEMA = 'crea_esquema';

	/**
	 * Crea o actualiza las tablas maestras una vez por versión del plugin.
	 */
	public static function actualizar_esquema() {
		if ( get_option( self::OPCION_ESQUEMA ) === CREA_VERSION ) return;

		( new self() )->create_master_tables();
		update_option( self::OPCION_ESQUEMA, CREA_VERSION );
	}

	/**
	 * Agrega a las bases existentes el lote de cada registro y su nota «por revisar».
	 */
	private static function agregar_columnas_de_importacion() {
		global $wpdb;
		foreach ( (array) $wpdb->get_col( "SELECT form_slug FROM {$wpdb->prefix}crea_forms" ) as $slug ) {
			$tabla = $wpdb->prefix . 'crea_data_' . $slug;
			if ( ! self::tabla_existe( $tabla ) || self::columna_existe( $tabla, 'crea_lote' ) ) continue;
			$wpdb->query( "ALTER TABLE `$tabla` ADD COLUMN crea_lote BIGINT(20) DEFAULT NULL" );
			$wpdb->query( "ALTER TABLE `$tabla` ADD COLUMN crea_revision TEXT DEFAULT NULL" );
		}
	}

	/**
	 * Pasa a texto los códigos de las casillas: varias opciones («1, 3») no caben en una columna numérica.
	 */
	private static function ampliar_codigos_de_casillas() {
		global $wpdb;
		$campos = $wpdb->prefix . 'crea_fields';
		$filas  = $wpdb->get_results(
			"SELECT c.id, c.field_slug, b.form_slug FROM $campos c
			 INNER JOIN $campos v ON v.form_id = c.form_id AND v.field_slug = c.parent_slug
			 INNER JOIN {$wpdb->prefix}crea_forms b ON b.id = c.form_id
			 WHERE c.is_system = 1 AND c.field_type = 'num_discrete' AND v.field_type = 'checkbox'",
			ARRAY_A
		);
		foreach ( (array) $filas as $fila ) {
			$tabla = $wpdb->prefix . 'crea_data_' . $fila['form_slug'];
			if ( ! self::tabla_existe( $tabla ) || ! self::columna_existe( $tabla, $fila['field_slug'] ) ) continue;
			if ( false !== $wpdb->query( "ALTER TABLE `$tabla` MODIFY COLUMN `{$fila['field_slug']}` VARCHAR(255) DEFAULT NULL" ) ) {
				$wpdb->update( $campos, array( 'field_type' => 'text_short', 'config' => '{"max_length":255}' ), array( 'id' => $fila['id'] ) );
			}
		}
	}

	/**
	 * Indica si existe una tabla con ese nombre exacto.
	 */
	public static function tabla_existe( $tabla ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tabla ) ) ) === $tabla;
	}

	/**
	 * Indica si una tabla del plugin tiene una columna con ese nombre exacto.
	 */
	public static function columna_existe( $tabla, $columna ) {
		global $wpdb;
		return in_array( $columna, (array) $wpdb->get_col( "SHOW COLUMNS FROM `$tabla`" ), true );
	}

	public function create_master_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		// Tabla de formularios
		$table_forms = $wpdb->prefix . 'crea_forms';
		$sql_forms = "CREATE TABLE $table_forms (
			id mediumint(9) NOT NULL AUTO_INCREMENT,
			form_name varchar(100) NOT NULL,
			form_slug varchar(100) NOT NULL,
			data_year varchar(4) DEFAULT '',
			cut_date date DEFAULT NULL,
			data_source text DEFAULT '',
			description text DEFAULT '',
			audit_records tinyint(1) DEFAULT 1,
			permisos longtext,
			created_by bigint(20) unsigned DEFAULT 0,
			updated_by bigint(20) unsigned DEFAULT 0,
			created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			updated_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY form_slug (form_slug)
		) $charset_collate;";

		// Tabla de campos
		$table_fields = $wpdb->prefix . 'crea_fields';
		$sql_fields = "CREATE TABLE $table_fields (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			form_id bigint(20) NOT NULL,
			field_name varchar(255) NOT NULL,
			field_slug varchar(255) NOT NULL,
			field_type varchar(50) NOT NULL,
			is_required tinyint(1) DEFAULT 0,
			config longtext,
			is_system tinyint(1) DEFAULT 0,
			parent_slug varchar(255) DEFAULT NULL,
			field_order int(11) DEFAULT 0,
			created_by bigint(20),
			updated_by bigint(20),
			created_at datetime,
			updated_at datetime,
			PRIMARY KEY  (id),
			KEY form_id (form_id)
		) $charset_collate;";

		// Tabla de auditoría
		$table_audit = $wpdb->prefix . 'crea_audit_log';
		$sql_audit = "CREATE TABLE $table_audit (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			form_id mediumint(9) NOT NULL,
			action_type varchar(50) NOT NULL,
			changes_json longtext DEFAULT '',
			user_id bigint(20) unsigned DEFAULT 0,
			created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";

		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
		dbDelta( $sql_forms );
		dbDelta( $sql_fields );
		dbDelta( $sql_audit );

		// Historial de los registros: qué cambió, quién y cuándo
		$table_history = $wpdb->prefix . 'crea_historial';
		$sql_history = "CREATE TABLE $table_history (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			form_id bigint(20) NOT NULL,
			record_id bigint(20) NOT NULL,
			action_type varchar(20) NOT NULL,
			changes_json longtext,
			user_id bigint(20) DEFAULT 0,
			user_name varchar(250) DEFAULT '',
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY registro (form_id,record_id)
		) $charset_collate;";
		dbDelta( $sql_history );

		// Importaciones: cada una es un lote que se puede deshacer
		$table_batches = $wpdb->prefix . 'crea_lotes';
		$sql_batches = "CREATE TABLE $table_batches (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			form_id bigint(20) NOT NULL,
			archivo varchar(250) DEFAULT '',
			user_id bigint(20) DEFAULT 0,
			user_name varchar(250) DEFAULT '',
			guardadas int(11) DEFAULT 0,
			por_revisar int(11) DEFAULT 0,
			omitidas int(11) DEFAULT 0,
			created_at datetime DEFAULT NULL,
			undone_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id)
		) $charset_collate;";
		dbDelta( $sql_batches );

		// Tableros: tarjetas, filtros y quién los ve
		$table_boards = $wpdb->prefix . 'crea_tableros';
		$sql_boards = "CREATE TABLE $table_boards (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			form_id bigint(20) NOT NULL,
			nombre varchar(150) NOT NULL,
			descripcion text,
			config longtext,
			permisos longtext,
			created_by bigint(20) DEFAULT 0,
			updated_by bigint(20) DEFAULT 0,
			created_at datetime DEFAULT NULL,
			updated_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id)
		) $charset_collate;";
		dbDelta( $sql_boards );

		self::agregar_columnas_de_importacion();

		self::ampliar_codigos_de_casillas();

		// Índices para filtrar y ordenar bases grandes
		foreach ( (array) $wpdb->get_col( "SELECT id FROM $table_forms" ) as $base_id ) CREA_Consultas::indices( $base_id );

		// Columna de las primeras versiones, obligatoria y ya sin uso: podía impedir guardar variables
		if ( self::columna_existe( $table_fields, 'field_label' ) ) {
			$wpdb->query( "ALTER TABLE `$table_fields` MODIFY COLUMN field_label varchar(100) DEFAULT NULL" );
		}
	}
}