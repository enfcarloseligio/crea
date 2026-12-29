<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/crea.php
 *
 * @package           CREA
 * @author            Juan Carlos De La Cruz Eligio | @enfcarloseligio
 * @copyright         2026 Juan Carlos De La Cruz Eligio
 * @license           GPL-2.0-or-later
 *
 * Plugin Name:       CREA - Custom Database Builder
 * Description:       Constructor Relacional de Entornos Analíticos. Plataforma dinámica para la creación de bases de datos y análisis estadístico.
 * Version:           0.31.0
 * Author:            Juan Carlos De La Cruz Eligio | @enfcarloseligio
 * Text Domain:       crea
 */

if ( ! defined( 'WPINC' ) ) {
    die;
}

/**
 * Definición de constantes globales.
 */
define( 'CREA_VERSION', '0.31.0' );
define( 'CREA_PATH', plugin_dir_path( __FILE__ ) );
define( 'CREA_URL', plugin_dir_url( __FILE__ ) );

/**
 * Lógica de activación segura.
 */
function activate_crea_plugin() {
    $db_file = CREA_PATH . 'includes/class-crea-db.php';
    
    if ( file_exists( $db_file ) ) {
        require_once $db_file;
        if ( class_exists( 'CREA_DB' ) ) {
            $crea_db = new CREA_DB();
            $crea_db->create_master_tables();
        }
    }

    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'activate_crea_plugin' );

/**
 * Tablas maestras, permisos, relaciones, tableros y reglas de los registros.
 */
require_once CREA_PATH . 'includes/class-crea-db.php';
require_once CREA_PATH . 'includes/class-crea-permisos.php';
require_once CREA_PATH . 'includes/class-crea-relaciones.php';
require_once CREA_PATH . 'includes/class-crea-consultas.php';
require_once CREA_PATH . 'includes/class-crea-calculos.php';
require_once CREA_PATH . 'includes/class-crea-tableros.php';
require_once CREA_PATH . 'includes/class-crea-registros.php';
require_once CREA_PATH . 'includes/class-crea-importador.php';
new CREA_Importador();
new CREA_Tableros();

// Tras actualizar el plugin, las tablas deben estar listas aunque nadie haya abierto el panel
add_action( 'init', array( 'CREA_DB', 'actualizar_esquema' ), 5 );

/**
 * Carga del Orquestador.
 */
$includes_crea = CREA_PATH . 'includes/class-crea.php';
if ( file_exists( $includes_crea ) ) {
    require_once $includes_crea;
    if ( class_exists( 'CREA' ) ) {
        $crea_core = new CREA();
        $crea_core->run();
    }
}

/**
 * Carga del Motor de Shortcodes (Frontend).
 */
$shortcodes_file = CREA_PATH . 'includes/shortcodes/class-crea-shortcodes.php';
if ( file_exists( $shortcodes_file ) ) {
    require_once $shortcodes_file;
    if ( class_exists( 'CREA_Shortcodes' ) ) {
        // Al instanciar la clase, el constructor ejecuta el add_action('init', ...)
        $crea_shortcodes = new CREA_Shortcodes();
    }
}