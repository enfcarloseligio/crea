<?php
/**
 * Archivo: wp-content/plugins/crea/includes/shortcodes/class-crea-shortcodes.php
 * Descripción: Controlador para la gestión y renderizado de shortcodes en el frontend.
 */
if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Shortcodes {

    public function __construct() {
        // Registro de shortcodes dinámicos por perfil de acceso durante la inicialización
        add_action( 'init', array( $this, 'register_dynamic_shortcodes' ) );
        
        // Interceptor de envíos POST para la captura y procesamiento de registros
        add_action( 'template_redirect', array( $this, 'process_form_submission' ) );
        add_action( 'template_redirect', array( $this, 'enviar_cabeceras_sin_cache' ) );
    }

    /**
     * Registra dinámicamente los shortcodes basándose en las bases de datos existentes.
     */
    public function register_dynamic_shortcodes() {
        global $wpdb;
        $table_forms = $wpdb->prefix . 'crea_forms';
        
        if ( ! CREA_DB::tabla_existe( $table_forms ) ) return;

        $base_ids = $wpdb->get_col("SELECT id FROM $table_forms");
        
        if ( !empty($base_ids) ) {
            foreach ( $base_ids as $id ) {
                add_shortcode( "crea_table_a_{$id}", array( $this, 'render_placeholder' ) );
                add_shortcode( "crea_table_er_{$id}", array( $this, 'render_table_editor' ) );
                add_shortcode( "crea_table_ar_{$id}", array( $this, 'render_form_add' ) ); 
                add_shortcode( "crea_table_vr_{$id}", array( $this, 'render_table_view' ) );
            }
        }
    }

    /**
     * Indica si el usuario actual puede realizar una acción sobre una base.
     *
     * Capacidades por omisión: capturar, desde Colaborador (edit_posts); consultar y editar, desde
     * Editor (edit_others_posts). El filtro 'crea_capacidad_requerida' permite exigir otra capacidad
     * por acción o por base.
     *
     * @param string $accion  'capturar', 'consultar' o 'editar'.
     * @param int    $base_id Identificador de la base de datos.
     * @return bool
     */
    public static function puede( $accion, $base_id ) {
        $capacidades = array(
            'capturar'  => 'edit_posts',
            'consultar' => 'edit_others_posts',
            'editar'    => 'edit_others_posts',
        );
        if ( ! isset( $capacidades[ $accion ] ) || ! is_user_logged_in() ) return false;

        $capacidad = apply_filters( 'crea_capacidad_requerida', $capacidades[ $accion ], $accion, (int) $base_id );
        return is_string( $capacidad ) && $capacidad !== '' && current_user_can( $capacidad );
    }

    /**
     * Aviso que sustituye al módulo cuando el usuario no tiene permiso.
     */
    private function aviso_sin_permiso() {
        $texto = is_user_logged_in()
            ? 'Tu cuenta no tiene permiso para ver este contenido.'
            : 'Inicia sesión con una cuenta autorizada para ver este contenido.';
        return '<p class="crea-aviso-permiso" role="alert">' . esc_html( $texto ) . '</p>';
    }

    /**
     * Pide al navegador y a los servidores intermedios que no guarden las páginas con módulos de CREA.
     */
    public function enviar_cabeceras_sin_cache() {
        $entrada = is_singular() ? get_post() : null;
        if ( $entrada && strpos( (string) $entrada->post_content, '[crea_table_' ) !== false ) nocache_headers();
    }

    /**
     * Evita que los plugins de caché guarden páginas con registros o formularios.
     */
    private function excluir_de_cache() {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    }

    /**
     * Procesa los datos del formulario, calcula identificadores estadísticos y guarda el registro.
     */
    public function process_form_submission() {
        if ( isset($_POST['crea_action']) && in_array($_POST['crea_action'], array('save_new_record', 'edit_existing_record'), true) ) {
            $base_id = isset($_POST['base_id']) ? intval($_POST['base_id']) : 0;
            $is_edit = ($_POST['crea_action'] === 'edit_existing_record');
            $record_id = ( $is_edit && isset($_POST['record_id']) ) ? intval($_POST['record_id']) : 0;
            
            // Validación del token de seguridad (Nonce): la captura y la edición usan uno distinto
            $nonce_action = ( $is_edit ? 'crea_edit_record_' : 'crea_submit_record_' ) . $base_id;
            $nonce = isset($_POST['crea_record_nonce']) ? sanitize_text_field( wp_unslash( $_POST['crea_record_nonce'] ) ) : '';
            if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
                wp_die( 'Error de validación. La sesión ha expirado o la solicitud es inválida.', '', array( 'response' => 403 ) );
            }

            if ( ! self::puede( $is_edit ? 'editar' : 'capturar', $base_id ) ) {
                wp_die( 'Tu cuenta no tiene permiso para realizar esta acción.', '', array( 'response' => 403 ) );
            }

            global $wpdb;
            $table_forms = $wpdb->prefix . 'crea_forms';
            $table_fields = $wpdb->prefix . 'crea_fields';
            
            $form = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $base_id ), ARRAY_A );
            if ( ! $form ) wp_die('Referencia a base de datos no encontrada.');
            
            $physical_table = $wpdb->prefix . "crea_data_" . $form['form_slug'];
            
            if ( $is_edit && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$physical_table` WHERE id = %d", $record_id ) ) ) {
                wp_die( 'El registro indicado no existe.', '', array( 'response' => 404 ) );
            }

            // Extracción de la estructura de variables configuradas para captura
            $fields = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table_fields WHERE form_id = %d AND is_system = 0", $base_id ), ARRAY_A );
            
            $insert_data = array();
            $crea_data = isset($_POST['crea_data']) ? (array) wp_unslash( $_POST['crea_data'] ) : array();

            foreach ( $fields as $field ) {
                $slug = $field['field_slug'];
                $val = isset($crea_data[$slug]) ? $crea_data[$slug] : '';
                // Solo se aceptan textos o listas de textos
                if ( is_array($val) ) $val = array_values( array_filter( $val, 'is_scalar' ) );
                $recibido = $val;

                if ( is_array($val) ) {
                    $val = implode(', ', array_map('sanitize_text_field', $val));
                } elseif ( $field['field_type'] === 'text_html' ) {
                    // Sanitización controlada para preservar estilos inline e incrustaciones
                    $val = $this->sanitize_rich_html($val);
                } else {
                    $val = sanitize_textarea_field($val);
                }
                
                $insert_data[$slug] = $val;

                // Procesamiento de codificación estadística para variables categóricas
                $config = json_decode($field['config'], true) ?: array();
                
                if ( in_array($field['field_type'], array('select', 'radio', 'checkbox')) && isset($config['id_type']) && in_array($config['id_type'], array('auto', 'manual')) ) {
                    
                    $options_array = isset($config['options']) ? array_map('trim', explode("\n", $config['options'])) : array();
                    
                    $selected_texts = is_array($recibido) ? $recibido : array($val);
                    if($val === '') $selected_texts = array();

                    $calculated_ids = array();

                    foreach($selected_texts as $sel_text) {
                        $index = array_search( trim( (string) $sel_text ), $options_array, true );
                        if ( $index !== false ) {
                            if ( $config['id_type'] === 'auto' ) {
                                $calculated_ids[] = $index + 1;
                            } elseif ( $config['id_type'] === 'manual' ) {
                                $manual_codes = isset($config['manual_codes']) ? array_map('trim', explode("\n", $config['manual_codes'])) : array();
                                $calculated_ids[] = isset($manual_codes[$index]) ? $manual_codes[$index] : null;
                            }
                        }
                    }

                    // Asignación del valor codificado a la columna de sistema correspondiente
                    $insert_data['id_' . $slug] = implode(', ', $calculated_ids);
                }
            }

            // Asignación de metadatos de trazabilidad
            $current_time = gmdate('Y-m-d H:i:s');
            $current_user_id = get_current_user_id();
            
            $insert_data['updated_at'] = $current_time;
            $insert_data['updated_by'] = $current_user_id ?: null;

            // Inserción o Actualización en la estructura física
            if ( $is_edit ) {
                $processed = $wpdb->update( $physical_table, $insert_data, array('id' => $record_id) );
                $msg_param = 'edit_success';
            } else {
                $insert_data['created_at'] = $current_time;
                $insert_data['created_by'] = $current_user_id ?: null;
                $processed = $wpdb->insert( $physical_table, $insert_data );
                $msg_param = 'success';
            }

            if ( $processed !== false ) {
                $redirect_url = remove_query_arg( array('crea_msg') );
                $redirect_url = add_query_arg( 'crea_msg', $msg_param, $redirect_url );
                wp_safe_redirect( $redirect_url );
                exit;
            } else {
                error_log( '[CREA] No se pudo guardar un registro de la base ' . $base_id . ': ' . $wpdb->last_error );
                wp_die( 'No se pudieron guardar los datos. Inténtalo de nuevo o avisa al administrador del sitio.', '', array( 'response' => 500 ) );
            }
        }
    }

    /**
     * Indica si la dirección de un iframe pertenece a un servicio autorizado.
     *
     * El filtro 'crea_dominios_incrustados' permite agregar dominios. Se comparan completos: un
     * subdominio debe indicarse por separado.
     *
     * @param string $url Dirección del atributo src.
     * @return bool
     */
    private function es_incrustacion_permitida( $url ) {
        $partes = wp_parse_url( trim( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) ) );
        if ( ! is_array( $partes ) || empty( $partes['host'] ) ) return false;
        // Con usuario o diagonales invertidas, el navegador podría entender otro dominio
        if ( isset( $partes['user'] ) || strpos( $url, '\\' ) !== false ) return false;
        if ( isset( $partes['scheme'] ) && strtolower( $partes['scheme'] ) !== 'https' ) return false;

        $dominios = (array) apply_filters( 'crea_dominios_incrustados', array(
            'www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com',
        ) );
        return in_array( strtolower( $partes['host'] ), array_map( 'strtolower', array_filter( $dominios ) ), true );
    }

    /**
     * Acepta los colores rgb(), rgba(), hsl() y hsla(), que WordPress descarta en los estilos en línea.
     * El resto de la declaración conserva la validación de WordPress.
     */
    public function permitir_colores_css( $permitido, $declaracion ) {
        if ( $permitido ) return true;
        $sin_colores = preg_replace( '/\b(?:rgba?|hsla?)\([\d\s.,%\/]+\)/i', '', $declaracion );
        if ( ! is_string( $sin_colores ) || $sin_colores === $declaracion ) return false;
        return preg_match( '%[\\\(&=}]|/\*%', $sin_colores ) === 0;
    }

    /**
     * Impide que el contenido capturado se superponga a la página (ventanas falsas).
     */
    public function quitar_posicion_css( $propiedades ) {
        return array_diff( $propiedades, array( 'position', 'top', 'right', 'bottom', 'left', 'z-index' ) );
    }

    /**
     * Sanitiza código HTML preservando atributos de diseño, colores inline y elementos de video.
     */
    private function sanitize_rich_html( $html ) {
        $limpio = $this->limpiar_html( (string) $html );
        if ( is_string( $limpio ) ) return $limpio;

        // Una expresión regular agotó su límite: se conserva el texto, sin formato, en lugar de perderlo
        error_log( '[CREA] No se pudo limpiar un campo HTML: ' . preg_last_error_msg() );
        return esc_html( wp_strip_all_tags( (string) $html ) );
    }

    /**
     * Pasos de la limpieza de HTML.
     *
     * @return string|null Null si una expresión regular falló.
     */
    private function limpiar_html( $html ) {
        // ☀️ Eliminación de etiquetas peligrosas antes del procesamiento
        $html = preg_replace( '/<script\b[^>]*>(.*?)<\/script>/is', '', $html );

        // ☀️ Preservación de atributos de estilo mediante codificación temporal controlada
        $html = preg_replace_callback( '/\bstyle=(["\'])(.*?)\1/is', function( $matches ) {
            // Se restaura el formato rgb/rgba de forma segura
            $safe_style = preg_replace_callback( '/rgb\s*\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)/i', function($m) {
                return sprintf( 'rgb(%d,%d,%d)', min(255, $m[1]), min(255, $m[2]), min(255, $m[3]) );
            }, $matches[2] );
            return 'style="' . esc_attr( $safe_style ) . '"';
        }, $html );

        if ( ! is_string( $html ) ) return null;

        $allowed = wp_kses_allowed_html( 'post' );

        $common_attributes = array(
            'style' => true,
            'title' => true,
        );

        $extended_tags = array(
            'span', 'p', 'div', 'mark', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 
            'strong', 'b', 'em', 'i', 'u', 's', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 
            'ul', 'ol', 'li', 'blockquote', 'code', 'pre', 'br'
        );

        foreach ( $extended_tags as $tag ) {
            if ( ! isset( $allowed[$tag] ) ) {
                $allowed[$tag] = array();
            }
            $allowed[$tag] = array_merge( $allowed[$tag], $common_attributes );
        }

        $allowed['iframe'] = array(
            'src'             => true,
            'width'           => true,
            'height'          => true,
            'frameborder'     => true,
            'allowfullscreen' => true,
            'loading'         => true,
            'title'           => true,
            'style'           => true,
        );

        $allowed['video'] = array(
            'src'      => true,
            'width'    => true,
            'height'   => true,
            'controls' => true,
            'autoplay' => true,
            'muted'    => true,
            'loop'     => true,
            'poster'   => true,
            'style'    => true,
        );

        $allowed['source'] = array(
            'src'  => true,
            'type' => true,
        );

        // Sin clases ni identificadores: con ellos se podría imitar un cuadro del plugin o del sitio
        foreach ( $allowed as $tag => $atributos ) {
            if ( is_array( $atributos ) ) unset( $allowed[$tag]['class'], $allowed[$tag]['id'] );
        }

        // Los colores funcionales se conservan solo durante esta sanitización
        add_filter( 'safecss_filter_attr_allow_css', array( $this, 'permitir_colores_css' ), 10, 2 );
        add_filter( 'safe_style_css', array( $this, 'quitar_posicion_css' ) );
        $clean_html = wp_kses( $html, $allowed );
        remove_filter( 'safe_style_css', array( $this, 'quitar_posicion_css' ) );
        remove_filter( 'safecss_filter_attr_allow_css', array( $this, 'permitir_colores_css' ), 10 );

        // Se retiran los iframes de dominios no autorizados y los que no indican dirección
        $clean_html = preg_replace_callback( '/<iframe\b[^>]*>(?:.*?<\/iframe\s*>)?/is', function( $m ) {
            $etiqueta = new WP_HTML_Tag_Processor( $m[0] );
            if ( ! $etiqueta->next_tag( 'iframe' ) ) return '';
            $src = $etiqueta->get_attribute( 'src' );
            if ( ! is_string( $src ) || ! $this->es_incrustacion_permitida( $src ) ) return '';

            // El video se reproduce, pero no puede navegar la página ni abrir formularios
            $etiqueta->set_attribute( 'sandbox', 'allow-scripts allow-same-origin allow-presentation allow-popups' );
            $etiqueta->set_attribute( 'allow', 'fullscreen; encrypted-media; picture-in-picture' );
            return $etiqueta->get_updated_html();
        }, $clean_html );

        return $clean_html;
    }

    /**
     * Opciones de una variable de relación: los valores distintos de una variable de la base maestra.
     *
     * Las ve quien capture en la base, aunque no pueda consultar la maestra. El filtro
     * 'crea_opciones_relacion' permite reducirlas o vaciarlas.
     *
     * @param array $config  Ajustes de la variable.
     * @param int   $base_id Base en la que se captura.
     * @return string[]
     */
    private function opciones_relacion( $config, $base_id ) {
        global $wpdb;
        $maestra = isset( $config['rel_base'] ) ? (string) $config['rel_base'] : '';
        $columna = isset( $config['rel_field'] ) ? sanitize_key( $config['rel_field'] ) : '';
        $campo   = isset( $config['rel_cond_field'] ) ? sanitize_key( $config['rel_cond_field'] ) : '';
        $valor   = isset( $config['rel_cond_value'] ) ? (string) $config['rel_cond_value'] : '';
        if ( $maestra === '' || $columna === '' ) return array();

        // Solo se consultan bases y variables registradas: sus nombres forman parte del SQL
        $maestra_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}crea_forms WHERE form_slug = %s", $maestra ) );
        if ( ! $maestra_id ) return array();
        $variables = $wpdb->get_col( $wpdb->prepare( "SELECT field_slug FROM {$wpdb->prefix}crea_fields WHERE form_id = %d", $maestra_id ) );
        $variables[] = 'id';
        $con_condicion = $campo !== '' && $valor !== '';
        foreach ( $con_condicion ? array( $columna, $campo ) : array( $columna ) as $nombre ) {
            if ( ! in_array( $nombre, $variables, true ) || ! preg_match( '/^[a-z0-9_]+$/', $nombre ) ) return array();
        }
        if ( ! preg_match( '/^[a-z0-9_]+$/', $maestra ) ) return array();

        $tabla = $wpdb->prefix . 'crea_data_' . $maestra;
        $sql   = "SELECT DISTINCT `$columna` FROM `$tabla`";
        if ( $con_condicion ) $sql .= $wpdb->prepare( " WHERE `$campo` = %s", $valor );
        $opciones = array_filter( (array) $wpdb->get_col( $sql . " ORDER BY `$columna` ASC" ), function( $opcion ) {
            return $opcion !== null && $opcion !== '';
        } );

        return array_map( 'strval', (array) apply_filters( 'crea_opciones_relacion', array_values( $opciones ), $config, (int) $base_id ) );
    }

    /**
     * Renderiza un contenedor temporal para módulos en desarrollo.
     */
    public function render_placeholder($atts, $content = null, $tag = '') {
        return '<div style="padding: 20px; border: 1px dashed #cbd5e1; text-align: center; color: #64748b; background: #f8fafc; border-radius: 6px;">Módulo pendiente de implementación: <strong>[' . esc_html($tag) . ']</strong></div>';
    }

    /**
     * Renderiza la interfaz de captura de registros (Perfil Capturista).
     */
    public function render_form_add( $atts, $content = null, $tag = '' ) {
        $base_id = intval( str_replace( 'crea_table_ar_', '', $tag ) );

        if ( $base_id <= 0 ) {
            return '<p style="color:var(--crea-danger);">Error: Identificador de base de datos no reconocido.</p>';
        }

        $this->excluir_de_cache();
        if ( ! self::puede( 'capturar', $base_id ) ) return $this->aviso_sin_permiso();

        global $wpdb;
        $table_forms = $wpdb->prefix . 'crea_forms';
        $table_fields = $wpdb->prefix . 'crea_fields';

        $form = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $base_id ), ARRAY_A );
        if ( ! $form ) {
            return '<p style="color:var(--crea-danger);">Error: Estructura de base de datos inexistente.</p>';
        }

        $fields = $wpdb->get_results( $wpdb->prepare( 
            "SELECT * FROM $table_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", 
            $base_id 
        ), ARRAY_A );

        if ( empty( $fields ) ) {
            return '<div style="padding: 20px; border: 1px dashed #cbd5e1; text-align: center; color: #64748b; background: #f8fafc; border-radius: 6px;">El diccionario de datos no contiene variables configuradas para captura.</div>';
        }

        ob_start();
        include plugin_dir_path( __FILE__ ) . 'views/view-form.php';
        return ob_get_clean();
    }

    /**
     * Renderiza la tabla de visualización de datos (Perfil Analista).
     */
    public function render_table_view( $atts, $content = null, $tag = '' ) {
        $base_id = intval( str_replace( 'crea_table_vr_', '', $tag ) );

        if ( $base_id <= 0 ) {
            return '<p style="color:var(--crea-danger);">Error: Identificador de base de datos no reconocido.</p>';
        }

        $this->excluir_de_cache();
        if ( ! self::puede( 'consultar', $base_id ) ) return $this->aviso_sin_permiso();

        global $wpdb;
        $table_forms = $wpdb->prefix . 'crea_forms';
        $table_fields = $wpdb->prefix . 'crea_fields';

        $form = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $base_id ), ARRAY_A );
        if ( ! $form ) {
            return '<p style="color:var(--crea-danger);">Error: Estructura de base de datos inexistente.</p>';
        }

        $physical_table = $wpdb->prefix . "crea_data_" . $form['form_slug'];

        if ( ! CREA_DB::tabla_existe( $physical_table ) ) {
            return '<p style="color:var(--crea-danger);">Error: Estructura física de datos no localizada en el servidor.</p>';
        }

        $fields = $wpdb->get_results( $wpdb->prepare( 
            "SELECT * FROM $table_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", 
            $base_id 
        ), ARRAY_A );

        $records = $wpdb->get_results( "SELECT * FROM `$physical_table` ORDER BY created_at DESC", ARRAY_A );

        ob_start();
        include plugin_dir_path( __FILE__ ) . 'views/view-table.php';
        return ob_get_clean();
    }

    /**
     * Renderiza la tabla con permisos de edición (Perfil Editor).
     */
    public function render_table_editor( $atts, $content = null, $tag = '' ) {
        $base_id = intval( str_replace( 'crea_table_er_', '', $tag ) );

        if ( $base_id <= 0 ) return '<p style="color:var(--crea-danger);">Error: Identificador de base de datos no reconocido.</p>';

        $this->excluir_de_cache();
        if ( ! self::puede( 'editar', $base_id ) ) return $this->aviso_sin_permiso();

        global $wpdb;
        $table_forms = $wpdb->prefix . 'crea_forms';
        $table_fields = $wpdb->prefix . 'crea_fields';

        $form = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $base_id ), ARRAY_A );
        if ( ! $form ) return '<p style="color:var(--crea-danger);">Error: Estructura de base de datos inexistente.</p>';

        $physical_table = $wpdb->prefix . "crea_data_" . $form['form_slug'];

        if ( ! CREA_DB::tabla_existe( $physical_table ) ) {
            return '<p style="color:var(--crea-danger);">Error: Estructura física de datos no localizada en el servidor.</p>';
        }

        $fields = $wpdb->get_results( $wpdb->prepare( 
            "SELECT * FROM $table_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", 
            $base_id 
        ), ARRAY_A );

        $records = $wpdb->get_results( "SELECT * FROM `$physical_table` ORDER BY created_at DESC", ARRAY_A );

        ob_start();
        include plugin_dir_path( __FILE__ ) . 'views/view-table-editor.php';
        return ob_get_clean();
    }
}