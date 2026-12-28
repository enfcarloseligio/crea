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

		// Columna de las primeras versiones, obligatoria y ya sin uso: podía impedir guardar variables
		if ( self::columna_existe( $table_fields, 'field_label' ) ) {
			$wpdb->query( "ALTER TABLE `$table_fields` MODIFY COLUMN field_label varchar(100) DEFAULT NULL" );
		}
	}
}