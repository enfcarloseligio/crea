<?php
/**
 * Archivo: wp-content/plugins/crea/includes/shortcodes/class-crea-shortcodes.php
 * Descripción: Controlador para la gestión y renderizado de shortcodes en el frontend.
 */
if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Shortcodes {

    /** Envío con errores que se vuelve a mostrar en esta misma petición. */
    private $pendiente = null;

    public function __construct() {
        // Registro de shortcodes dinámicos por perfil de acceso durante la inicialización
        add_action( 'init', array( $this, 'register_dynamic_shortcodes' ) );
        
        // Interceptor de envíos POST para la captura y procesamiento de registros
        add_action( 'template_redirect', array( $this, 'process_form_submission' ) );
        add_action( 'template_redirect', array( $this, 'enviar_cabeceras_sin_cache' ) );
        add_action( 'wp_ajax_crea_historial', array( $this, 'ajax_historial' ) );
        add_action( 'wp_ajax_crea_consultar', array( $this, 'ajax_consultar' ) );
        add_action( 'wp_ajax_crea_exportar', array( $this, 'ajax_exportar' ) );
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
     * Permiso del usuario actual sobre una base. Las reglas están en CREA_Permisos.
     */
    public static function puede( $accion, $base_id ) {
        return CREA_Permisos::puede( $accion, $base_id );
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
        if ( $entrada && preg_match( '/\[crea_table(ro)?_/', (string) $entrada->post_content ) ) nocache_headers();
    }

    /**
     * Evita que los plugins de caché guarden páginas con registros o formularios.
     */
    private function excluir_de_cache() {
        if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    }

    /**
     * Recibe la captura o la corrección de un registro. Las reglas y el guardado están en CREA_Registros.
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
            
            $actual = $is_edit ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$physical_table` WHERE id = %d", $record_id ), ARRAY_A ) : null;
            if ( $is_edit && ! $actual ) {
                wp_die( 'El registro indicado no existe.', '', array( 'response' => 404 ) );
            }

            // Extracción de la estructura de variables configuradas para captura
            $fields = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table_fields WHERE form_id = %d AND is_system = 0 ORDER BY field_order ASC, id ASC", $base_id ), ARRAY_A );
            $recibido = isset($_POST['crea_data']) ? (array) wp_unslash( $_POST['crea_data'] ) : array();

            // Si otra persona guardó el registro mientras estaba abierto, no se pisan sus cambios
            $version = isset($_POST['crea_version']) ? sanitize_text_field( wp_unslash( $_POST['crea_version'] ) ) : null;
            if ( $is_edit && $version !== null && $version !== (string) $actual['updated_at'] ) {
                $this->dejar_pendiente( $base_id, $record_id, $fields, array(), array(), 'Otra persona guardó este registro mientras lo tenías abierto. Aquí están los datos actuales: revísalos y vuelve a hacer tu corrección.' );
                return;
            }

            $preparado = CREA_Registros::preparar( $fields, $recibido, $actual, array(
                'html'     => function( $html ) { return $this->sanitize_rich_html( $html ); },
                'relacion' => function( $config ) use ( $base_id ) { return array_map( 'strval', array_keys( CREA_Relaciones::opciones( $config, $base_id ) ) ); },
            ) );
            if ( $preparado['errores'] ) {
                $this->dejar_pendiente( $base_id, $record_id, $fields, $recibido, $preparado['errores'], 'No se guardó. Corrige estos datos y vuelve a intentarlo:' );
                return;
            }

            $resultado = CREA_Registros::guardar( $form, $fields, $preparado['datos'], $actual );
            if ( $resultado === 'error' ) {
                $this->dejar_pendiente( $base_id, $record_id, $fields, $recibido, array(), 'No se pudo guardar por un problema del servidor. Tus datos siguen aquí: inténtalo de nuevo o avisa al administrador.', 500 );
                return;
            }

            $mensajes = array( 'creado' => 'success', 'corregido' => 'edit_success', 'sin_cambios' => 'no_change' );
            $redirect_url = remove_query_arg( array('crea_msg') );
            wp_safe_redirect( add_query_arg( 'crea_msg', $mensajes[ $resultado ], $redirect_url ) );
            exit;
        }
    }

    /**
     * Conserva lo que escribió la persona para mostrarlo de nuevo, con los errores señalados.
     *
     * @param int   $registro_id Cero si es una captura nueva.
     * @param array $errores     Mensajes por identificador de variable.
     */
    private function dejar_pendiente( $base_id, $registro_id, $variables, $recibido, $errores, $mensaje, $estado = 422 ) {
        $valores = array();
        foreach ( $variables as $variable ) {
            $slug = $variable['field_slug'];
            if ( ! isset( $recibido[ $slug ] ) ) {
                // Las casillas sin marcar no se envían
                if ( $recibido ) $valores[ $slug ] = '';
                continue;
            }
            $valor = $recibido[ $slug ];
            if ( is_array( $valor ) ) $valor = array_values( array_filter( $valor, 'is_scalar' ) );
            elseif ( $variable['field_type'] === 'text_html' ) $valor = $this->sanitize_rich_html( $valor );
            $valores[ $slug ] = $valor;
        }

        $this->pendiente = array(
            'base' => (int) $base_id, 'registro' => (int) $registro_id,
            'valores' => $valores, 'errores' => $errores, 'mensaje' => $mensaje,
        );
        status_header( $estado );
        nocache_headers();
    }

    /**
     * Envío pendiente de corregir de una base, o null.
     */
    private function pendiente_de( $base_id, $es_correccion ) {
        $p = $this->pendiente;
        return $p && $p['base'] === (int) $base_id && ( $p['registro'] > 0 ) === $es_correccion ? $p : null;
    }

    /**
     * Aviso con los errores del envío y los datos que recupera el navegador.
     */
    private function bloque_pendiente( $pendiente, $variables, $id ) {
        if ( ! $pendiente ) return '';
        $html = '<div class="crea-aviso-errores" id="' . esc_attr( $id ) . '" role="alert" tabindex="-1"><strong>' . esc_html( $pendiente['mensaje'] ) . '</strong>';
        if ( $pendiente['errores'] ) {
            $html .= '<ul>';
            foreach ( $variables as $variable ) {
                if ( isset( $pendiente['errores'][ $variable['field_slug'] ] ) ) {
                    $html .= '<li>' . esc_html( $variable['field_name'] . ': ' . $pendiente['errores'][ $variable['field_slug'] ] ) . '</li>';
                }
            }
            $html .= '</ul>';
        }
        $datos = array( 'registro' => $pendiente['registro'], 'valores' => (object) $pendiente['valores'], 'errores' => (object) $pendiente['errores'] );
        $html .= '</div><script type="application/json" id="' . esc_attr( $id ) . '-datos">' . wp_json_encode( $datos, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
        return $html . '<style>.crea-aviso-errores{background:#FEE2E2;border-left:4px solid #DC2626;color:#7F1D1D;padding:15px 20px;margin:15px 20px;border-radius:4px}.crea-aviso-errores ul{margin:8px 0 0;padding-left:20px}.crea-error-campo{color:#B91C1C;font-size:13px;margin:4px 0 0}.crea-field-group [aria-invalid="true"]{border-color:#DC2626}</style>';
    }

    /**
     * Responde el historial de un registro a quien puede corregirlo.
     */
    public function ajax_historial() {
        $base_id = isset( $_POST['base_id'] ) ? intval( $_POST['base_id'] ) : 0;
        $registro_id = isset( $_POST['record_id'] ) ? intval( $_POST['record_id'] ) : 0;
        check_ajax_referer( 'crea_historial_' . $base_id, 'security' );
        if ( ! self::puede( 'editar', $base_id ) ) wp_send_json_error( 'Tu cuenta no tiene permiso para ver el historial.', 403 );
        wp_send_json_success( CREA_Registros::historial( $base_id, $registro_id ) );
    }

    /**
     * Renglones de una página de la tabla, ya escapados.
     */
    private function filas_html( $origen, $records, $is_editor_mode ) {
        $form   = $origen['base'];
        $fields = $origen['variables'];
        ob_start();
        include plugin_dir_path( __FILE__ ) . 'views/view-table-rows.php';
        return ob_get_clean();
    }

    /**
     * Revisa el permiso de una consulta y devuelve la base, los filtros y si es la vista de corrección.
     * Si algo falla, responde el error y termina.
     */
    private function peticion_de_consulta() {
        $base_id = isset( $_POST['base_id'] ) ? intval( $_POST['base_id'] ) : 0;
        if ( ! check_ajax_referer( 'crea_consultar_' . $base_id, 'security', false ) ) wp_send_json_error( 'Tu sesión cambió o terminó. Recarga la página.', 403 );
        $editor = isset( $_POST['modo'] ) && $_POST['modo'] === 'editor';
        if ( ! self::puede( $editor ? 'editar' : 'consultar', $base_id ) ) wp_send_json_error( 'Tu cuenta no tiene permiso para consultar esta base.', 403 );
        $origen = CREA_Consultas::origen( $base_id );
        if ( ! $origen ) wp_send_json_error( 'La base ya no existe.', 404 );
        $pedido = isset( $_POST['consulta'] ) && is_string( $_POST['consulta'] ) ? json_decode( wp_unslash( $_POST['consulta'] ), true ) : null;
        return array( $origen, CREA_Consultas::limpiar( $pedido ), $editor );
    }

    /**
     * Responde una página de la tabla.
     */
    public function ajax_consultar() {
        list( $origen, $pedido, $editor ) = $this->peticion_de_consulta();
        $consulta = CREA_Consultas::pagina( $origen, $pedido, is_user_logged_in() );
        wp_send_json_success( array(
            'filas'   => $this->filas_html( $origen, $consulta['registros'], $editor ),
            'total'   => $consulta['total'],
            'pagina'  => $consulta['pagina'],
            'paginas' => $consulta['paginas'],
        ) );
    }

    /**
     * Responde una parte de la descarga, con las columnas elegidas.
     */
    public function ajax_exportar() {
        list( $origen, $pedido ) = $this->peticion_de_consulta();
        if ( ! self::puede( 'descargar', $origen['base']['id'] ) ) wp_send_json_error( 'Tu cuenta no tiene permiso para descargar esta base.', 403 );

        $sistema   = is_user_logged_in();
        $variables = array_column( $origen['variables'], null, 'field_slug' );
        $permitido = array_merge( $sistema ? array( 'id', 'created_at', 'created_by' ) : array(), array_keys( $variables ) );
        $pedidas   = isset( $_POST['columnas'] ) && is_string( $_POST['columnas'] ) ? json_decode( wp_unslash( $_POST['columnas'] ), true ) : null;
        $columnas  = array_values( array_filter( (array) $pedidas, function( $c ) use ( $permitido ) { return is_string( $c ) && in_array( $c, $permitido, true ); } ) );
        if ( ! $columnas || count( $columnas ) !== count( (array) $pedidas ) ) wp_send_json_error( 'Elige al menos una columna. Si el problema sigue, recarga la página.', 400 );

        $registros   = CREA_Consultas::parte( $origen, $pedido, $sistema, isset( $_POST['parte'] ) ? intval( $_POST['parte'] ) : 0 );
        $capturistas = in_array( 'created_by', $columnas, true ) ? CREA_Consultas::capturistas( array_values( array_unique( array_filter( array_map( 'intval', array_column( $registros, 'created_by' ) ) ) ) ) ) : array();
        $configs     = array_map( function( $v ) { return json_decode( (string) $v['config'], true ) ?: array(); }, $variables );
        $filas       = array();
        foreach ( $registros as $registro ) {
            $fila = array();
            foreach ( $columnas as $columna ) {
                $valor = isset( $registro[ $columna ] ) ? (string) $registro[ $columna ] : '';
                if ( $columna === 'created_at' ) $valor = (int) strtotime( $valor . ' UTC' );
                elseif ( $columna === 'created_by' ) $valor = isset( $capturistas[ (int) $valor ] ) ? $capturistas[ (int) $valor ] : 'Desconocido';
                elseif ( $columna !== 'id' && $variables[ $columna ]['field_type'] === 'relation' ) $valor = CREA_Relaciones::etiqueta( $configs[ $columna ], $valor );
                elseif ( $columna !== 'id' && $variables[ $columna ]['field_type'] === 'text_html' ) $valor = $this->sanitize_rich_html( $valor );
                $fila[] = $valor;
            }
            $filas[] = $fila;
        }
        wp_send_json_success( array( 'filas' => $filas, 'sigue' => count( $registros ) === CREA_Consultas::POR_PARTE ) );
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
    public function sanitize_rich_html( $html ) {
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

        $origen = CREA_Consultas::origen( $base_id );
        if ( ! $origen ) {
            return '<p style="color:var(--crea-danger);">Error: La base de datos no existe o no tiene variables.</p>';
        }
        $form     = $origen['base'];
        $fields   = $origen['variables'];
        $resumen  = CREA_Consultas::resumen( $origen );
        $consulta = CREA_Consultas::pagina( $origen, CREA_Consultas::limpiar( array() ), is_user_logged_in() );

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

        $origen = CREA_Consultas::origen( $base_id );
        if ( ! $origen ) {
            return '<p style="color:var(--crea-danger);">Error: La base de datos no existe o no tiene variables.</p>';
        }
        $form     = $origen['base'];
        $fields   = $origen['variables'];
        $resumen  = CREA_Consultas::resumen( $origen );
        $consulta = CREA_Consultas::pagina( $origen, CREA_Consultas::limpiar( array() ), is_user_logged_in() );

        ob_start();
        include plugin_dir_path( __FILE__ ) . 'views/view-table-editor.php';
        return ob_get_clean();
    }
}