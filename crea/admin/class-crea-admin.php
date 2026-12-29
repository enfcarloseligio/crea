<?php
/**
 * Ruta del archivo: wp-content/plugins/crea/admin/class-crea-admin.php
 */
if ( ! defined( 'WPINC' ) ) { die; }

class CREA_Admin {

    private $plugin_name;
    private $tableros;

    public function __construct( $plugin_name ) {
        $this->plugin_name = $plugin_name;
        $this->tableros = new CREA_Tableros_Admin();
        add_action( 'admin_init', array( $this, 'process_form_actions' ) );
        add_action( 'wp_ajax_crea_check_slug', array( $this, 'ajax_check_slug' ) );
        add_action( 'wp_ajax_crea_reorder_vars', array( $this, 'ajax_reorder_vars' ) );
        add_action( 'wp_ajax_crea_buscar_usuarios', array( $this, 'ajax_buscar_usuarios' ) );
    }

    public function ajax_check_slug() {
        check_ajax_referer( 'crea_ajax_nonce', 'security' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permisos insuficientes.', 403 );

        global $wpdb;
        $slug = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
        $slug = str_replace('-', '_', $slug);
        $table_forms = $wpdb->prefix . 'crea_forms';
        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table_forms WHERE form_slug = %s", $slug ) );
        wp_send_json( array( 'exists' => (bool) $exists, 'sanitized' => $slug ) );
    }

    /**
     * Busca personas para asignarles permisos sobre una base.
     */
    public function ajax_buscar_usuarios() {
        check_ajax_referer( 'crea_ajax_nonce', 'security' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permisos insuficientes.', 403 );

        $termino = isset( $_POST['termino'] ) ? sanitize_text_field( wp_unslash( $_POST['termino'] ) ) : '';
        if ( mb_strlen( $termino ) < 2 ) wp_send_json_success( array() );

        $usuarios = get_users( array(
            'search' => '*' . $termino . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
            'number' => 20, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_login' ),
        ) );
        wp_send_json_success( array_map( function( $u ) {
            return array( 'id' => (int) $u->ID, 'text' => $u->display_name . ' (' . $u->user_login . ')' );
        }, $usuarios ) );
    }

    public function ajax_reorder_vars() {
        check_ajax_referer( 'crea_ajax_nonce', 'security' );
        if (!current_user_can('manage_options')) wp_send_json_error('Permisos insuficientes.');
        
        global $wpdb;
        $table_fields = $wpdb->prefix . 'crea_fields';
        $order = isset($_POST['order']) && is_array($_POST['order']) ? array_map( 'intval', $_POST['order'] ) : [];
        $base_id = isset($_POST['base_id']) ? intval($_POST['base_id']) : 0;
        
        if (empty($order) || $base_id === 0) wp_send_json_error('Datos inválidos.');
        
        $pos = 10; 
        foreach ($order as $var_id) {
            // Con form_id, el orden de una base no puede alterar las variables de otra
            if ( false === $wpdb->update( $table_fields, ['field_order' => $pos], ['id' => $var_id, 'form_id' => $base_id], ['%d'], ['%d', '%d'] ) ) {
                wp_send_json_error( 'No se pudo guardar el orden. Inténtalo de nuevo.' );
            }
            $pos += 10;
        }
        
        wp_send_json_success('Orden actualizado correctamente.');
    }

    /**
     * Evita que una hoja de cálculo ejecute como fórmula un texto exportado que empieza con = + - @.
     */
    private function neutralizar_formula( $valor ) {
        $valor = (string) $valor;
        return ( $valor !== '' && strpos( "=+-@\t\r", $valor[0] ) !== false && ! is_numeric( $valor ) ) ? "'" . $valor : $valor;
    }

    /**
     * Revisa el identificador de una variable: formato, nombres reservados y repetidos en la base.
     *
     * @param string     $slug    Identificador ya limpio.
     * @param int        $base_id Base a la que pertenece.
     * @param array|null $actual  Variable que se edita, para no compararla consigo misma.
     * @return string Mensaje de error, o cadena vacía si es válido.
     */
    private function error_identificador( $slug, $base_id, $actual = null ) {
        if ( ! preg_match( '/^[a-z0-9_]{1,60}$/', $slug ) ) {
            return 'El identificador solo admite letras sin acento, números y guion bajo, con 60 caracteres como máximo.';
        }
        if ( in_array( $slug, array( 'id', 'created_at', 'created_by', 'updated_at', 'updated_by', 'crea_lote', 'crea_revision' ), true ) ) {
            return 'El identificador «' . $slug . '» está reservado por el sistema. Elige otro.';
        }

        global $wpdb;
        $repetidos = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, parent_slug FROM {$wpdb->prefix}crea_fields WHERE form_id = %d AND field_slug IN ( %s, %s )",
            $base_id, $slug, 'id_' . $slug
        ), ARRAY_A );
        foreach ( (array) $repetidos as $fila ) {
            $es_la_misma = $actual && ( (int) $fila['id'] === (int) $actual['id'] || $fila['parent_slug'] === $actual['field_slug'] );
            if ( ! $es_la_misma ) return 'Ya existe una variable con el identificador «' . $slug . '» o con el de su código en esta base.';
        }
        return '';
    }

    /**
     * Tipo de columna de una variable. Los tamaños se ajustan a los límites de MySQL y MariaDB.
     */
    private function tipo_sql( $tipo, $config ) {
        $entero = function( $clave, $omision, $minimo, $maximo ) use ( $config ) {
            $valor = isset( $config[$clave] ) && (int) $config[$clave] > 0 ? (int) $config[$clave] : $omision;
            return max( $minimo, min( $maximo, $valor ) );
        };

        switch ( $tipo ) {
            case 'text_short':
            case 'select':
            case 'radio':
                return 'VARCHAR(' . $entero( 'max_length', 255, 1, 255 ) . ')';
            case 'num_discrete':
                return 'DECIMAL(' . $entero( 'digits', 20, 1, 65 ) . ', 0)';
            case 'num_continuous':
                $decimales = isset( $config['decimals'] ) ? max( 0, min( 30, (int) $config['decimals'] ) ) : 8;
                $enteros   = $entero( 'integers', 20, 1, 65 - $decimales );
                return 'DECIMAL(' . ( $enteros + $decimales ) . ', ' . $decimales . ')';
            case 'relation':
                return CREA_Relaciones::es_clave( $config ) ? 'BIGINT(20) UNSIGNED' : 'VARCHAR(255)';
            case 'date':
                return 'DATE';
            case 'time':
                return 'TIME';
        }
        return 'TEXT';
    }

    public function process_form_actions() {
        // admin_init también se ejecuta en admin-ajax.php y admin-post.php, para cualquier usuario
        if ( ! current_user_can( 'manage_options' ) ) return;

        // WordPress agrega diagonales a las comillas de lo recibido; aquí se trabaja con el texto original
        $post = wp_unslash( $_POST );
        $get  = wp_unslash( $_GET );

        global $wpdb;
        $table_forms = $wpdb->prefix . 'crea_forms';
        $table_audit = $wpdb->prefix . 'crea_audit_log';
        $table_fields = $wpdb->prefix . 'crea_fields';
        $current_user_id = get_current_user_id();
        
        CREA_DB::actualizar_esquema();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $current_time = gmdate('Y-m-d H:i:s');
        
        $current_wp_user = wp_get_current_user();
        $user_snapshot = array(
            'ID'       => $current_wp_user->ID,
            'username' => $current_wp_user->user_login,
            'name'     => $current_wp_user->display_name
        );

        // ☀️ NUEVO: Diccionario de etiquetas actualizado para Auditoría
        $config_labels = [
            'max_length' => 'Caracteres Máximos', 'digits' => 'Dígitos Enteros',
            'integers' => 'Dígitos Enteros', 'decimals' => 'Decimales',
            'time_zone' => 'Zona Horaria', 'time_format' => 'Formato de Visualización (Hora)',
            'options' => 'Opciones de Catálogo', 'default' => 'Selección por Defecto', 
            'id_type' => 'Tipo de Codificación', 'manual_codes' => 'Códigos Manuales', 
            'rel_base' => 'Base Maestra', 'rel_field' => 'Variable a Extraer', 
            'rel_extra' => 'Variable que la distingue', 'rel_modo' => 'Modo de relación',
            'rel_cond_field' => 'Campo Condicional', 'rel_cond_value' => 'Valor Condicional',
            'is_filterable' => 'Filtro Analítico Habilitado'
        ];

        if ( isset($get['crea_export']) && isset($get['base_slug']) && current_user_can('manage_options') ) {
            check_admin_referer( 'crea_auditoria', 'crea_auditoria_nonce' );
            $selected_slug = sanitize_text_field($get['base_slug']);
            if (!empty($selected_slug)) {
                $filter_user   = isset( $get['filter_user'] ) ? intval( $get['filter_user'] ) : 0;
                $filter_action = isset( $get['filter_action'] ) ? sanitize_text_field( $get['filter_action'] ) : 'all';
                $filter_year   = isset( $get['filter_year'] ) ? sanitize_text_field( $get['filter_year'] ) : 'all';

                $like_query = '%"base_slug":"' . $wpdb->esc_like($selected_slug) . '"%';
                $current_form_id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_forms WHERE form_slug = %s", $selected_slug));
                
                $base_where = $current_form_id ? $wpdb->prepare("(form_id = %d OR changes_json LIKE %s)", $current_form_id, $like_query) : $wpdb->prepare("(changes_json LIKE %s)", $like_query);
                $query_where = "WHERE " . $base_where;
                if ( $filter_user > 0 ) $query_where .= $wpdb->prepare(" AND user_id = %d", $filter_user);
                if ( $filter_action !== 'all' ) $query_where .= $wpdb->prepare(" AND action_type = %s", $filter_action);
                if ( $filter_year !== 'all' ) $query_where .= $wpdb->prepare(" AND YEAR(created_at) = %d", $filter_year);

                $total_items = $wpdb->get_var("SELECT COUNT(*) FROM $table_audit $query_where");
                
                if ($total_items > 5000) {
                    $redirect_url = remove_query_arg('crea_export');
                    $redirect_url = add_query_arg('msg', 'export_limit', $redirect_url);
                    wp_redirect($redirect_url);
                    exit;
                }

                $logs = $wpdb->get_results("SELECT * FROM $table_audit $query_where ORDER BY created_at DESC", ARRAY_A);
                $export_type = $get['crea_export'];
                $filename = sanitize_file_name( "auditoria_{$selected_slug}_" . gmdate('Ymd_His') );

                if ($export_type === 'csv') {
                    header('Content-Type: text/csv; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
                    $output = fopen('php://output', 'w');
                    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
                    
                    fputcsv($output, array('Fecha (UTC)', 'ID Usuario', 'Username', 'Nombre Real', 'Accion', 'Slug Base', 'Nombre Base', 'Valores Anteriores', 'Nuevos Valores'), ',', '"', '\\');
                    
                    foreach ($logs as $log) {
                        $payload = json_decode($log['changes_json'], true);
                        $username  = isset($payload['user']['username']) ? $payload['user']['username'] : 'N/A';
                        $name      = isset($payload['user']['name']) ? $payload['user']['name'] : 'N/A';
                        $base_slug = isset($payload['base_slug']) ? $payload['base_slug'] : 'N/A';
                        $base_name = isset($payload['base_name']) ? $payload['base_name'] : 'N/A';
                        
                        $old_str = [];
                        $new_str = [];
                        
                        if (isset($payload['diff']) && is_array($payload['diff'])) {
                            foreach ($payload['diff'] as $campo => $valores) {
                                $o_val = isset($valores['old']) ? $valores['old'] : '';
                                $n_val = isset($valores['new']) ? $valores['new'] : '';
                                $old_str[] = "$campo: $o_val";
                                $new_str[] = "$campo: $n_val";
                            }
                        }
                        
                        $old_final = implode(' | ', $old_str);
                        $new_final = implode(' | ', $new_str);
                        
                        $action_label = $log['action_type'];
                        if ($action_label === 'create') $action_label = 'Creación de Base';
                        if ($action_label === 'update_meta') $action_label = 'Edición de Base';
                        if ($action_label === 'delete') $action_label = 'Eliminación de Base';
                        if ($action_label === 'add_col') $action_label = 'Creación de Variable';
                        if ($action_label === 'edit_col') $action_label = 'Edición de Variable';
                        if ($action_label === 'update_perms') $action_label = 'Cambio de Permisos';
                        if ($action_label === 'delete_col') $action_label = 'Eliminación de Variable';
                        if ($action_label === 'add_board') $action_label = 'Creación de Tablero';
                        if ($action_label === 'edit_board') $action_label = 'Edición de Tablero';
                        if ($action_label === 'delete_board') $action_label = 'Eliminación de Tablero';

                        fputcsv($output, array_map( array( $this, 'neutralizar_formula' ), array($log['created_at'], $log['user_id'], $username, $name, $action_label, $base_slug, $base_name, $old_final, $new_final) ), ',', '"', '\\');
                    }
                    fclose($output);
                    exit;
                } elseif ($export_type === 'json') {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Content-Disposition: attachment; filename="' . $filename . '.json"');
                    echo wp_json_encode($logs);
                    exit;
                }
            }
        }

        $labels_map = array('form_name' => 'Nombre Base', 'form_slug' => 'Nombre Sistema', 'data_year' => 'Año de Datos', 'cut_date' => 'Fecha de Corte', 'data_source' => 'Fuente / Referencia', 'description' => 'Comentarios', 'audit_records' => 'Auditoría de Registros');

        if ( isset( $post['create_base'] ) && isset( $post['crea_save_base_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_save_base_nonce'], 'crea_save_base_action' ) ) wp_die( 'Error de seguridad.' );
            
            $form_slug = str_replace('-', '_', sanitize_title( $post['form_slug'] ));
            // MySQL admite 64 caracteres en el nombre de una tabla, incluido el prefijo
            $maximo = 64 - strlen( $wpdb->prefix . 'crea_data_' );
            if ( ! preg_match( '/^[a-z0-9_]+$/', $form_slug ) || strlen( $form_slug ) > $maximo ) {
                wp_die( esc_html( sprintf( 'El nombre de sistema solo admite letras sin acento, números y guion bajo, con %d caracteres como máximo.', $maximo ) ), '', array( 'back_link' => true ) );
            }
            $data = array(
                'form_name'     => sanitize_text_field( $post['form_name'] ),
                'form_slug'     => $form_slug,
                'data_year'     => sanitize_text_field( $post['form_year'] ),
                'data_source'   => sanitize_textarea_field( $post['form_source'] ),
                'description'   => sanitize_textarea_field( $post['form_comments'] ),
                'audit_records' => isset($post['audit_records']) ? intval($post['audit_records']) : 1,
                'created_by'    => $current_user_id,
                'updated_by'    => $current_user_id,
                'created_at'    => $current_time,
                'updated_at'    => $current_time
            );
            if ( !empty( $post['form_cut_date'] ) ) $data['cut_date'] = sanitize_text_field( $post['form_cut_date'] );

            $inserted = $wpdb->insert( $table_forms, $data );
            if ( false === $inserted ) wp_die( 'Error SQL al crear la base.' );
            $new_id = $wpdb->insert_id;
            
            $diff = array();
            foreach ($data as $key => $val) {
                if (in_array($key, ['created_by', 'updated_by', 'created_at', 'updated_at', 'form_id', 'id'])) continue;
                $label = isset($labels_map[$key]) ? $labels_map[$key] : ucwords(str_replace('_', ' ', $key));
                $v_new = ($val === '') ? 'Vacío' : $val;
                if ($key === 'audit_records') $v_new = $val == 1 ? 'Activada' : 'Desactivada';
                $diff[$label] = array('old' => 'N/A', 'new' => $v_new);
            }
            
            $log_payload = array( 'user' => $user_snapshot, 'base_slug' => $form_slug, 'base_name' => $data['form_name'], 'diff' => $diff );
            $wpdb->insert( $table_audit, array('form_id' => $new_id, 'action_type' => 'create', 'changes_json' => wp_json_encode($log_payload), 'user_id' => $current_user_id, 'created_at' => $current_time) );
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=bases&msg=created' ) );
            exit;
        }

        if ( isset( $post['edit_base'] ) && isset( $post['crea_edit_base_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_edit_base_nonce'], 'crea_edit_base_action' ) ) wp_die( 'Error de seguridad.' );
            
            $id = intval( $post['edit_id'] );
            $old_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $id ), ARRAY_A );
            if ( ! $old_data ) wp_die( 'Base de datos no encontrada.' );

            $data = array(
                'form_name'     => sanitize_text_field( $post['edit_name'] ),
                'data_year'     => sanitize_text_field( $post['edit_year'] ),
                'data_source'   => sanitize_textarea_field( $post['edit_source'] ),
                'description'   => sanitize_textarea_field( $post['edit_comments'] ),
                'audit_records' => isset($post['edit_audit_records']) ? intval($post['edit_audit_records']) : 1,
                'updated_by'    => $current_user_id,
                'updated_at'    => $current_time
            );
            $data['cut_date'] = !empty( $post['edit_cut_date'] ) ? sanitize_text_field( $post['edit_cut_date'] ) : null;

            $diff = array();
            foreach ($data as $key => $new_val) {
                if (in_array($key, ['created_by', 'updated_by', 'created_at', 'updated_at'])) continue;
                $old_val = isset($old_data[$key]) ? (string)$old_data[$key] : '';
                $new_val_str = (string)$new_val;
                
                if ($old_val !== $new_val_str) {
                    $label = isset($labels_map[$key]) ? $labels_map[$key] : ucwords(str_replace('_', ' ', $key));
                    $v_old = ($old_val === '') ? 'Vacío' : $old_val;
                    $v_new = ($new_val_str === '') ? 'Vacío' : $new_val_str;
                    if ($key === 'audit_records') {
                        $v_old = $old_val == '1' ? 'Activada' : 'Desactivada';
                        $v_new = $new_val_str == '1' ? 'Activada' : 'Desactivada';
                    }
                    $diff[$label] = array( 'old' => $v_old, 'new' => $v_new );
                }
            }

            $updated = $wpdb->update( $table_forms, $data, array( 'id' => $id ) );

            if ( $updated === false ) wp_die( 'No se pudieron guardar los cambios de la base. Inténtalo de nuevo.', '', array( 'back_link' => true ) );
            if ( !empty($diff) ) {
                $log_payload = array( 'user' => $user_snapshot, 'base_slug' => $old_data['form_slug'], 'base_name' => $data['form_name'], 'diff' => $diff );
                $wpdb->insert( $table_audit, array('form_id' => $id, 'action_type' => 'update_meta', 'changes_json' => wp_json_encode($log_payload), 'user_id' => $current_user_id, 'created_at' => $current_time) );
            }
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=bases&msg=updated' ) );
            exit;
        }

        if ( isset( $post['delete_base'] ) && isset( $post['crea_delete_base_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_delete_base_nonce'], 'crea_delete_base_action' ) ) wp_die( 'Error de seguridad.' );
            
            $id = intval( $post['delete_id'] );
            
            // La tabla que se elimina es siempre la de la base indicada, no la que diga el formulario
            $old_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $id ), ARRAY_A );
            if ( ! $old_data || $old_data['form_slug'] === '' ) wp_die( 'Base de datos no encontrada.' );
            $slug = $old_data['form_slug'];
            $usos = CREA_Relaciones::en_uso( $slug );
            if ( $usos ) wp_die( esc_html( 'No se puede eliminar: otras bases dependen de esta (' . implode( '; ', $usos ) . '). Quita antes esas relaciones.' ), '', array( 'back_link' => true ) );
            $base_name = $old_data['form_name'];
            
            $diff = array();
            if ($old_data) {
                foreach ($old_data as $key => $val) {
                    if (in_array($key, ['id', 'created_by', 'updated_by', 'created_at', 'updated_at'])) continue;
                    $label = isset($labels_map[$key]) ? $labels_map[$key] : ucwords(str_replace('_', ' ', $key));
                    $v_old = ($val === '' || $val === null) ? 'Vacío' : $val;
                    if ($key === 'audit_records') $v_old = $val == 1 ? 'Activada' : 'Desactivada';
                    $diff[$label] = array('old' => $v_old, 'new' => 'N/A (Eliminado)');
                }
            }
            $diff['Estado Crítico'] = array('old' => 'Base Activa', 'new' => 'Base y registros eliminados permanentemente');

            $physical_table = $wpdb->prefix . "crea_data_" . $slug;
            $wpdb->query("DROP TABLE IF EXISTS `$physical_table`");
            
            $wpdb->delete( $table_fields, array( 'form_id' => $id ), array( '%d' ) );
            // El historial contiene datos de los registros: se elimina con ellos
            $wpdb->delete( $wpdb->prefix . 'crea_historial', array( 'form_id' => $id ), array( '%d' ) );
            $wpdb->delete( $wpdb->prefix . 'crea_lotes', array( 'form_id' => $id ), array( '%d' ) );
            $wpdb->delete( $table_forms, array( 'id' => $id ), array( '%d' ) );
            CREA_Consultas::olvidar( $id );
            CREA_Tableros::olvidar( $id );
            
            $log_payload = array( 'user' => $user_snapshot, 'base_slug' => $slug, 'base_name' => $base_name, 'diff' => $diff );
            $wpdb->insert( $table_audit, array('form_id' => $id, 'action_type' => 'delete', 'changes_json' => wp_json_encode($log_payload), 'user_id' => $current_user_id, 'created_at' => $current_time) );
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=bases&msg=deleted' ) );
            exit;
        }

        if ( isset( $post['create_variable'] ) && isset( $post['crea_save_variable_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_save_variable_nonce'], 'crea_save_variable_action' ) ) wp_die( 'Error de seguridad.' );
            
            $base_id = intval($post['base_id']);
            $base_info = $wpdb->get_row($wpdb->prepare("SELECT form_name, form_slug FROM $table_forms WHERE id = %d", $base_id));
            if (!$base_info) wp_die('Base de datos no encontrada.');

            $field_name = sanitize_text_field($post['field_name']);
            $field_slug = str_replace('-', '_', sanitize_title($post['field_slug']));
            $error_slug = $this->error_identificador( $field_slug, $base_id );
            if ( $error_slug !== '' ) wp_die( esc_html( $error_slug ), '', array( 'back_link' => true ) );
            $field_type = sanitize_text_field($post['field_type']);
            $is_required = isset($post['is_required']) ? 1 : 0;
            
            $human_types = [
                'text_short' => 'Texto Corto', 'text_long' => 'Texto Largo', 'text_html' => 'Editor HTML',
                'num_discrete' => 'Numérico Discreto', 'num_continuous' => 'Numérico Continuo',
                'date' => 'Fecha', 'time' => 'Hora',
                'select' => 'Menú Desplegable', 'radio' => 'Botones de Radio', 'checkbox' => 'Casillas Múltiples',
                'relation' => 'Base Relacional'
            ];

            $config = [];
            
            // ☀️ NUEVO: Atrapamos el Filtro al crear
            if (isset($post['is_filterable'])) {
                $config['is_filterable'] = intval($post['is_filterable']);
            }
            
            $diff = [
                'Nombre Variable' => ['old' => 'N/A', 'new' => $field_name],
                'Slug SQL (Columna)' => ['old' => 'N/A', 'new' => $field_slug],
                'Tipo de Dato' => ['old' => 'N/A', 'new' => isset($human_types[$field_type]) ? $human_types[$field_type] : $field_type],
                'Dato Obligatorio' => ['old' => 'N/A', 'new' => $is_required ? 'Sí' : 'No']
            ];

            if (in_array($field_type, ['text_short', 'text_long'])) {
                $config['max_length'] = intval($post['text_max_length']);
            } elseif ($field_type === 'num_discrete') {
                $config['digits'] = intval($post['num_disc_digits']);
            } elseif ($field_type === 'num_continuous') {
                $config['integers'] = intval($post['num_cont_integers']);
                $config['decimals'] = intval($post['num_cont_decimals']);
            } elseif ($field_type === 'time') {
                $config['time_zone'] = sanitize_text_field($post['time_zone_default']);
                $config['time_format'] = sanitize_text_field($post['time_format']); // ☀️ NUEVO
            } elseif (in_array($field_type, ['select', 'radio', 'checkbox'])) {
                $config['options'] = sanitize_textarea_field($post['categorical_options']);
                $config['default'] = isset($post['categorical_default']) ? array_map('sanitize_text_field', (array) $post['categorical_default']) : [];
                $config['id_type'] = sanitize_text_field($post['categorical_id_type']);
                if ($config['id_type'] === 'manual') {
                    $config['manual_codes'] = sanitize_textarea_field($post['categorical_manual_codes']);
                }
            } elseif ($field_type === 'relation') {
                $config['rel_base'] = sanitize_text_field($post['rel_base_slug']);
                $config['rel_field'] = sanitize_text_field($post['rel_field_slug']);
                $config['rel_extra'] = isset($post['rel_extra']) ? sanitize_key($post['rel_extra']) : '';
                $config['rel_modo'] = 'clave';
                $config['rel_cond_field'] = sanitize_text_field($post['rel_cond_field']);
                $config['rel_cond_value'] = sanitize_text_field($post['rel_cond_value']);
                $error_rel = CREA_Relaciones::error_config( $config );
                if ( $error_rel !== '' ) wp_die( esc_html( $error_rel ), '', array( 'back_link' => true ) );
            }

            foreach($config as $k => $v) {
                $lbl = isset($config_labels[$k]) ? $config_labels[$k] : ucwords(str_replace('_', ' ', $k));
                if (is_array($v)) $v = empty($v) ? 'Ninguna' : implode(", ", $v);
                $v = str_replace("\n", ", ", (string)$v);
                
                // Formateos especiales para auditoría legible
                if ($k === 'is_filterable') $v = ($v == 1) ? 'Sí (Habilitado)' : 'No (Deshabilitado)';
                
                $diff[$lbl] = ['old' => 'N/A', 'new' => ($v === '') ? 'Vacío' : $v];
            }

            $max_order = $wpdb->get_var($wpdb->prepare("SELECT MAX(field_order) FROM $table_fields WHERE form_id = %d", $base_id));
            $next_order = intval($max_order) + 10;

            $has_twin = false;
            if (in_array($field_type, ['select', 'radio', 'checkbox']) && isset($config['id_type']) && in_array($config['id_type'], ['auto', 'manual'])) {
                $has_twin = true;
            }

            $inserted_field = $wpdb->insert($table_fields, [
                'form_id' => $base_id, 'field_name' => $field_name, 'field_slug' => $field_slug,
                'field_type' => $field_type, 'is_required' => $is_required, 'config' => wp_json_encode($config),
                'is_system' => 0, 'field_order' => $next_order, 'created_by' => $current_user_id,
                'updated_by' => $current_user_id, 'created_at' => $current_time, 'updated_at' => $current_time
            ]);

            if ( false === $inserted_field ) {
                error_log( '[CREA] No se pudo guardar la variable ' . $field_slug . ': ' . $wpdb->last_error );
                wp_die( 'No se pudo guardar la variable. Inténtalo de nuevo.', '', array( 'back_link' => true ) );
            }

            if ($has_twin) {
                $twin_type = ($config['id_type'] === 'auto' && $field_type !== 'checkbox') ? 'num_discrete' : 'text_short';
                $twin_conf = ($config['id_type'] === 'auto' && $field_type !== 'checkbox') ? wp_json_encode(['digits'=>20]) : wp_json_encode(['max_length'=>255]);
                $wpdb->insert($table_fields, [
                    'form_id' => $base_id, 'field_name' => 'ID ' . $field_name, 'field_slug' => 'id_' . $field_slug,
                    'field_type' => $twin_type, 'is_required' => 0, 'config' => $twin_conf, 'is_system' => 1,
                    'parent_slug' => $field_slug, 'field_order' => $next_order + 1, 'created_by' => $current_user_id,
                    'updated_by' => $current_user_id, 'created_at' => $current_time, 'updated_at' => $current_time
                ]);
                $diff['Columna de Sistema (ID)'] = ['old' => 'N/A', 'new' => 'Generada automáticamente (id_'.$field_slug.')'];
            }

            $physical_table = $wpdb->prefix . "crea_data_" . $base_info->form_slug;
            $sql_physical = "CREATE TABLE IF NOT EXISTS $physical_table (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                created_at datetime DEFAULT NULL,
                created_by bigint(20) DEFAULT NULL,
                updated_at datetime DEFAULT NULL,
                updated_by bigint(20) DEFAULT NULL,
                crea_lote bigint(20) DEFAULT NULL,
                crea_revision text,
                PRIMARY KEY  (id)
            ) {$wpdb->get_charset_collate()};";
            dbDelta( $sql_physical );

            $sql_type = $this->tipo_sql( $field_type, $config );

            if ( ! CREA_DB::columna_existe( $physical_table, $field_slug ) ) {
                if ( false === $wpdb->query("ALTER TABLE `$physical_table` ADD COLUMN `$field_slug` $sql_type") ) {
                    // Sin su columna, la variable impediría guardar registros
                    error_log( '[CREA] No se pudo crear la columna ' . $field_slug . ': ' . $wpdb->last_error );
                    $wpdb->query( $wpdb->prepare( "DELETE FROM $table_fields WHERE form_id = %d AND ( field_slug = %s OR parent_slug = %s )", $base_id, $field_slug, $field_slug ) );
                    wp_die( 'La base de datos no permitió crear la variable. No se guardó ningún cambio.', '', array( 'back_link' => true ) );
                }
                if ($has_twin) {
                    $twin_sql_type = ($config['id_type'] === 'auto' && $field_type !== 'checkbox') ? 'DECIMAL(20,0)' : 'VARCHAR(255)';
                    $wpdb->query("ALTER TABLE `$physical_table` ADD COLUMN `id_$field_slug` $twin_sql_type");
                }
            }

            $log_payload = array('user' => $user_snapshot, 'base_slug' => $base_info->form_slug, 'base_name' => $base_info->form_name, 'diff' => $diff);
            $wpdb->insert( $table_audit, array('form_id' => $base_id, 'action_type' => 'add_col', 'changes_json' => wp_json_encode($log_payload), 'user_id' => $current_user_id, 'created_at' => $current_time) );

            CREA_Consultas::indices( $base_id );
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=variables&base_id=' . $base_id . '&msg=var_created' ) );
            exit;
        }

        if ( isset( $post['edit_variable_advanced'] ) && isset( $post['crea_edit_var_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_edit_var_nonce'], 'crea_edit_var_action' ) ) wp_die( 'Error de seguridad.' );
            
            $var_id = intval($post['edit_var_id']);
            $old_field = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_fields WHERE id = %d", $var_id), ARRAY_A);
            if (!$old_field || $old_field['is_system'] == 1) wp_die('Variable inválida o protegida por el sistema.');
            
            $base_id = $old_field['form_id'];
            $base_info = $wpdb->get_row($wpdb->prepare("SELECT form_name, form_slug FROM $table_forms WHERE id = %d", $base_id));
            
            $physical_table = $wpdb->prefix . "crea_data_" . $base_info->form_slug;
            $count_rows = 0;
            if ( CREA_DB::tabla_existe( $physical_table ) ) {
                $count_rows = intval($wpdb->get_var("SELECT COUNT(*) FROM `$physical_table`"));
            }

            if ($count_rows > 0) {
                $new_slug = $old_field['field_slug'];
                $new_type = $old_field['field_type'];
            } else {
                $new_slug = str_replace('-', '_', sanitize_title($post['edit_field_slug']));
                $new_type = sanitize_text_field($post['edit_field_type']);
                $error_slug = $this->error_identificador( $new_slug, $base_id, $old_field );
                if ( $error_slug === '' && $new_slug !== $old_field['field_slug'] && CREA_Relaciones::en_uso( $base_info->form_slug, $old_field['field_slug'] ) ) {
                    $error_slug = 'No se puede cambiar el identificador: otras bases usan esta variable en una relación.';
                }
                if ( $error_slug !== '' ) wp_die( esc_html( $error_slug ), '', array( 'back_link' => true ) );
            }

            $new_name = sanitize_text_field($post['edit_field_name']);
            $new_req = isset($post['edit_is_required']) ? 1 : 0;

            $config = [];
            
            // ☀️ NUEVO: Atrapamos el Filtro en edición
            if (isset($post['edit_is_filterable'])) {
                $config['is_filterable'] = intval($post['edit_is_filterable']);
            }

            if (in_array($new_type, ['text_short', 'text_long'])) {
                $config['max_length'] = intval($post['edit_text_max_length']);
            } elseif ($new_type === 'num_discrete') {
                $config['digits'] = intval($post['edit_num_disc_digits']);
            } elseif ($new_type === 'num_continuous') {
                $config['integers'] = intval($post['edit_num_cont_integers']);
                $config['decimals'] = intval($post['edit_num_cont_decimals']);
            } elseif ($new_type === 'time') {
                $config['time_zone'] = sanitize_text_field($post['edit_time_zone_default']);
                $config['time_format'] = sanitize_text_field($post['edit_time_format']); // ☀️ NUEVO
            } elseif (in_array($new_type, ['select', 'radio', 'checkbox'])) {
                $config['options'] = sanitize_textarea_field($post['edit_categorical_options']);
                $config['default'] = isset($post['edit_categorical_default']) ? array_map('sanitize_text_field', (array) $post['edit_categorical_default']) : [];
                $config['id_type'] = sanitize_text_field($post['edit_categorical_id_type']);
                if ($config['id_type'] === 'manual') $config['manual_codes'] = sanitize_textarea_field($post['edit_categorical_manual_codes']);
            } elseif ($new_type === 'relation') {
                $config['rel_base'] = sanitize_text_field($post['edit_rel_base_slug']);
                $config['rel_field'] = sanitize_text_field($post['edit_rel_field_slug']);
                $config['rel_extra'] = isset($post['edit_rel_extra']) ? sanitize_key($post['edit_rel_extra']) : '';
                $config['rel_modo'] = 'clave';
                $config['rel_cond_field'] = sanitize_text_field($post['edit_rel_cond_field']);
                $config['rel_cond_value'] = sanitize_text_field($post['edit_rel_cond_value']);
                if ( $count_rows > 0 ) {
                    // Los registros ya guardados apuntan a esa base y con ese modo: cambiarlos los dejaría sin sentido
                    $config_rel = json_decode( (string) $old_field['config'], true ) ?: [];
                    $config['rel_modo'] = CREA_Relaciones::es_clave( $config_rel ) ? 'clave' : 'texto';
                    if ( $config['rel_modo'] === 'clave' ) $config['rel_base'] = $config_rel['rel_base'];
                }
                $error_rel = CREA_Relaciones::error_config( $config );
                if ( $error_rel !== '' ) wp_die( esc_html( $error_rel ), '', array( 'back_link' => true ) );
            }

            // Con registros guardados no se crea ni se quita la columna del código: se conserva su modo
            if ( $count_rows > 0 && in_array( $new_type, ['select', 'radio', 'checkbox'], true ) ) {
                $config_actual = json_decode( (string) $old_field['config'], true ) ?: [];
                $config['id_type'] = isset( $config_actual['id_type'] ) ? $config_actual['id_type'] : 'none';
            }

            $new_config_json = wp_json_encode($config);
            $human_types = ['text_short'=>'Texto Corto', 'text_long'=>'Texto Largo', 'text_html'=>'Editor HTML', 'num_discrete'=>'Numérico Discreto', 'num_continuous'=>'Numérico Continuo', 'date'=>'Fecha', 'time'=>'Hora', 'select'=>'Menú Desplegable', 'radio'=>'Botones de Radio', 'checkbox'=>'Casillas Múltiples', 'relation'=>'Base Relacional'];

            $diff = [];
            if ($old_field['field_name'] !== $new_name) $diff['Nombre Variable'] = ['old' => $old_field['field_name'], 'new' => $new_name];
            if ($old_field['field_slug'] !== $new_slug) $diff['Slug SQL'] = ['old' => $old_field['field_slug'], 'new' => $new_slug];
            if ($old_field['field_type'] !== $new_type) {
                $old_t = isset($human_types[$old_field['field_type']]) ? $human_types[$old_field['field_type']] : $old_field['field_type'];
                $new_t = isset($human_types[$new_type]) ? $human_types[$new_type] : $new_type;
                $diff['Tipo de Dato'] = ['old' => $old_t, 'new' => $new_t];
            }
            if ($old_field['is_required'] != $new_req) $diff['Dato Obligatorio'] = ['old' => $old_field['is_required'] ? 'Sí' : 'No', 'new' => $new_req ? 'Sí' : 'No'];
            
            $old_conf_arr = json_decode($old_field['config'], true) ?: [];
            $all_keys = array_unique(array_merge(array_keys($old_conf_arr), array_keys($config)));
            
            foreach($all_keys as $k) {
                $v_old = isset($old_conf_arr[$k]) ? $old_conf_arr[$k] : '';
                $v_new = isset($config[$k]) ? $config[$k] : '';
                
                if (is_array($v_old)) $v_old = empty($v_old) ? 'Ninguna' : implode(", ", $v_old);
                if (is_array($v_new)) $v_new = empty($v_new) ? 'Ninguna' : implode(", ", $v_new);
                
                $v_old = str_replace("\n", ", ", (string)$v_old);
                $v_new = str_replace("\n", ", ", (string)$v_new);
                
                if ($v_old !== $v_new) {
                    $lbl = isset($config_labels[$k]) ? $config_labels[$k] : ucwords(str_replace('_', ' ', $k));
                    
                    if ($k === 'is_filterable') {
                        $v_old = ($v_old == 1) ? 'Sí (Habilitado)' : 'No (Deshabilitado)';
                        $v_new = ($v_new == 1) ? 'Sí (Habilitado)' : 'No (Deshabilitado)';
                    }
                    
                    $diff[$lbl] = ['old' => ($v_old === '') ? 'Vacío' : $v_old, 'new' => ($v_new === '') ? 'Vacío' : $v_new];
                }
            }

            if (!empty($diff)) {
                if ($count_rows == 0) {
                    $old_id_type = isset($old_conf_arr['id_type']) ? $old_conf_arr['id_type'] : 'none';
                    $new_id_type = isset($config['id_type']) ? $config['id_type'] : 'none';

                    $sql_type = $this->tipo_sql( $new_type, $config );

                    if ($old_field['field_slug'] !== $new_slug || $old_field['field_type'] !== $new_type || $old_field['config'] !== $new_config_json) {
                        CREA_Consultas::quitar_indice( $physical_table, $var_id );
                        if ( false === $wpdb->query("ALTER TABLE `$physical_table` CHANGE COLUMN `{$old_field['field_slug']}` `$new_slug` $sql_type") ) {
                            error_log( '[CREA] No se pudo cambiar la columna ' . $old_field['field_slug'] . ': ' . $wpdb->last_error );
                            wp_die( 'La base de datos no permitió cambiar la variable. No se guardó ningún cambio.', '', array( 'back_link' => true ) );
                        }
                    }

                    $twin_slug_old = 'id_' . $old_field['field_slug'];
                    $twin_slug_new = 'id_' . $new_slug;
                    $twin_name_new = 'ID ' . $new_name;

                    if ($new_id_type === 'none' && in_array($old_id_type, ['auto', 'manual'])) {
                        $wpdb->query("ALTER TABLE `$physical_table` DROP COLUMN `$twin_slug_old`");
                        $wpdb->delete($table_fields, ['parent_slug' => $old_field['field_slug'], 'form_id' => $base_id]);
                        $diff['Columna de Sistema (ID)'] = ['old' => 'Activa ('.$twin_slug_old.')', 'new' => 'Eliminada permanentemente por cambio de codificación'];
                    } 
                    elseif ($old_id_type === 'none' && in_array($new_id_type, ['auto', 'manual'])) {
                        $twin_sql_type = ($new_id_type === 'auto' && $new_type !== 'checkbox') ? 'DECIMAL(20,0)' : 'VARCHAR(255)';
                        $twin_type_str = ($new_id_type === 'auto' && $new_type !== 'checkbox') ? 'num_discrete' : 'text_short';
                        $twin_conf_str = ($new_id_type === 'auto' && $new_type !== 'checkbox') ? wp_json_encode(['digits'=>20]) : wp_json_encode(['max_length'=>255]);
                        
                        $wpdb->query("ALTER TABLE `$physical_table` ADD COLUMN `$twin_slug_new` $twin_sql_type");
                        $wpdb->insert($table_fields, [
                            'form_id' => $base_id, 'field_name' => $twin_name_new, 'field_slug' => $twin_slug_new,
                            'field_type' => $twin_type_str, 'config' => $twin_conf_str, 'is_system' => 1, 'parent_slug' => $new_slug,
                            'field_order' => $old_field['field_order'] + 1, 'created_by' => $current_user_id, 'updated_by' => $current_user_id,
                            'created_at' => $current_time, 'updated_at' => $current_time
                        ]);
                        $diff['Columna de Sistema (ID)'] = ['old' => 'N/A', 'new' => 'Generada automáticamente ('.$twin_slug_new.')'];
                    }
                    elseif (in_array($old_id_type, ['auto', 'manual']) && in_array($new_id_type, ['auto', 'manual'])) {
                        $twin_sql_type = ($new_id_type === 'auto' && $new_type !== 'checkbox') ? 'DECIMAL(20,0)' : 'VARCHAR(255)';
                        $twin_type_str = ($new_id_type === 'auto' && $new_type !== 'checkbox') ? 'num_discrete' : 'text_short';
                        $twin_conf_str = ($new_id_type === 'auto' && $new_type !== 'checkbox') ? wp_json_encode(['digits'=>20]) : wp_json_encode(['max_length'=>255]);
                        
                        $wpdb->query("ALTER TABLE `$physical_table` CHANGE COLUMN `$twin_slug_old` `$twin_slug_new` $twin_sql_type");
                        $wpdb->update($table_fields, [
                            'field_name' => $twin_name_new, 'field_slug' => $twin_slug_new, 'field_type' => $twin_type_str,
                            'config' => $twin_conf_str, 'parent_slug' => $new_slug
                        ], ['parent_slug' => $old_field['field_slug'], 'form_id' => $base_id]);
                    }
                }

                $wpdb->update($table_fields, [
                    'field_name' => $new_name, 'field_slug' => $new_slug, 'field_type' => $new_type,
                    'is_required' => $new_req, 'config' => $new_config_json,
                    'updated_by' => $current_user_id, 'updated_at' => $current_time
                ], ['id' => $var_id]);
                
                $log_payload = array('user' => $user_snapshot, 'base_slug' => $base_info->form_slug, 'base_name' => $base_info->form_name, 'diff' => $diff);
                $wpdb->insert( $table_audit, array('form_id' => $base_id, 'action_type' => 'edit_col', 'changes_json' => wp_json_encode($log_payload), 'user_id' => $current_user_id, 'created_at' => $current_time) );
            }
            
            CREA_Consultas::indices( $base_id );
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=variables&base_id=' . $base_id . '&msg=var_updated' ) );
            exit;
        }

        if ( isset( $post['delete_variable'] ) && isset( $post['crea_delete_var_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_delete_var_nonce'], 'crea_delete_var_action' ) ) wp_die( 'Error de seguridad.' );
            
            $var_id = intval($post['delete_var_id']);
            
            $old_field = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_fields WHERE id = %d", $var_id), ARRAY_A);
            if (!$old_field || $old_field['is_system'] == 1) wp_die('Variable protegida o no encontrada.');
            
            // La base es la de la variable, no la que diga el formulario
            $base_id = (int) $old_field['form_id'];
            $base_info = $wpdb->get_row($wpdb->prepare("SELECT form_name, form_slug FROM $table_forms WHERE id = %d", $base_id));
            if (!$base_info) wp_die('Base de datos no encontrada.');
            $physical_table = $wpdb->prefix . "crea_data_" . $base_info->form_slug;
            $field_slug = $old_field['field_slug'];
            $usos = CREA_Relaciones::en_uso( $base_info->form_slug, $field_slug );
            if ( $usos ) wp_die( esc_html( 'No se puede eliminar: la usan otras bases (' . implode( '; ', $usos ) . '). Cambia antes esas relaciones.' ), '', array( 'back_link' => true ) );
            
            $diff = [ 'Destrucción de Estructura' => ['old' => 'Columna Activa (' . $old_field['field_name'] . ')', 'new' => 'Columna SQL Eliminada Permanentemente'] ];

            if ( CREA_DB::columna_existe( $physical_table, $field_slug ) ) {
                $wpdb->query("ALTER TABLE `$physical_table` DROP COLUMN `$field_slug`");
                
                if ( CREA_DB::columna_existe( $physical_table, 'id_' . $field_slug ) ) {
                    $wpdb->query("ALTER TABLE `$physical_table` DROP COLUMN `id_$field_slug`");
                    $diff['Columna de Sistema (ID)'] = ['old' => 'Activa (id_'.$field_slug.')', 'new' => 'Eliminada permanentemente en conjunto con la principal'];
                }
            }
            
            $wpdb->delete($table_fields, ['id' => $var_id], ['%d']);
            $wpdb->delete($table_fields, ['parent_slug' => $field_slug, 'form_id' => $base_id]);
            
            $log_payload = array('user' => $user_snapshot, 'base_slug' => $base_info->form_slug, 'base_name' => $base_info->form_name, 'diff' => $diff);
            
            $wpdb->insert( $table_audit, array('form_id' => $base_id, 'action_type' => 'delete_col', 'changes_json' => wp_json_encode($log_payload), 'user_id' => $current_user_id, 'created_at' => $current_time) );
            
            CREA_Consultas::indices( $base_id );
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=variables&base_id=' . $base_id . '&msg=var_deleted' ) );
            exit;
        }

        if ( isset( $post['save_permissions'], $post['crea_perms_nonce'] ) ) {
            $base_id = isset( $post['base_id'] ) ? intval( $post['base_id'] ) : 0;
            if ( ! wp_verify_nonce( $post['crea_perms_nonce'], 'crea_save_perms_' . $base_id ) ) wp_die( 'Error de seguridad.' );
            $base = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_forms WHERE id = %d", $base_id ), ARRAY_A );
            if ( ! $base ) wp_die( 'Base de datos no encontrada.' );

            $antes  = CREA_Permisos::de_base( $base_id );
            $nuevos = isset( $post['permisos_modo'] ) && $post['permisos_modo'] === 'propio'
                ? CREA_Permisos::limpiar( isset( $post['permisos'] ) ? $post['permisos'] : array() )
                : null;
            $diff = [];
            foreach ( CREA_Permisos::ETIQUETAS as $accion => $etiqueta ) {
                $viejo = CREA_Permisos::describir( $antes, $accion );
                $nuevo = CREA_Permisos::describir( $nuevos, $accion );
                if ( $viejo !== $nuevo ) $diff[ $etiqueta ] = array( 'old' => $viejo, 'new' => $nuevo );
            }

            if ( $diff ) {
                if ( ! CREA_Permisos::guardar( $base_id, $nuevos, $current_user_id ) ) wp_die( 'No se pudieron guardar los permisos. Inténtalo de nuevo.', '', array( 'back_link' => true ) );
                $log_payload = array( 'user' => $user_snapshot, 'base_slug' => $base['form_slug'], 'base_name' => $base['form_name'], 'diff' => $diff );
                $wpdb->insert( $table_audit, array( 'form_id' => $base_id, 'action_type' => 'update_perms', 'changes_json' => wp_json_encode( $log_payload ), 'user_id' => $current_user_id, 'created_at' => $current_time ) );
            }
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-builder&tab=permisos&base_id=' . $base_id . '&msg=perms_saved' ) );
            exit;
        }

        if ( isset( $post['crea_save_appearance'] ) && isset( $post['crea_save_appearance_nonce'] ) ) {
            if ( ! wp_verify_nonce( $post['crea_save_appearance_nonce'], 'crea_save_appearance_action' ) ) wp_die( 'Error de seguridad.' );
            $admin_colors = array(
                'th_bg' => sanitize_hex_color( $post['admin_th_bg'] ), 'th_text' => sanitize_hex_color( $post['admin_th_text'] ),
                'odd_bg' => sanitize_hex_color( $post['admin_odd_bg'] ), 'odd_text' => sanitize_hex_color( $post['admin_odd_text'] ),
                'even_bg' => sanitize_hex_color( $post['admin_even_bg'] ), 'even_text' => sanitize_hex_color( $post['admin_even_text'] ),
            );
            $front_colors = array(
                'primary'   => sanitize_hex_color( $post['front_primary'] ), 
                'th_bg'     => sanitize_hex_color( $post['front_th_bg'] ), 
                'th_text'   => sanitize_hex_color( $post['front_th_text'] ),
                'odd_bg'    => sanitize_hex_color( $post['front_odd_bg'] ), 
                'odd_text'  => sanitize_hex_color( $post['front_odd_text'] ),
                'even_bg'   => sanitize_hex_color( $post['front_even_bg'] ), 
                'even_text' => sanitize_hex_color( $post['front_even_text'] ),
            );
            // Un color no válido se descarta y se usa el de fábrica
            $admin_colors = array_filter( $admin_colors ); $front_colors = array_filter( $front_colors );
            update_option( 'crea_admin_colors', $admin_colors ); update_option( 'crea_front_colors', $front_colors );
            wp_redirect( admin_url( 'admin.php?page=' . $this->plugin_name . '-settings&tab=apariencia&msg=appearance_saved' ) );
            exit;
        }
    }

    public function add_menu() {
        $h1 = add_menu_page( 'CREA Builder', 'CREA Builder', 'manage_options', $this->plugin_name, array( $this, 'display_dashboard' ), 'dashicons-database', 30 );
        $h2 = add_submenu_page( $this->plugin_name, 'Mis Bases', 'Mis Bases', 'manage_options', $this->plugin_name . '-builder', array( $this, 'display_builder' ) );
        $h4 = add_submenu_page( $this->plugin_name, 'Tableros', 'Tableros', 'manage_options', CREA_Tableros_Admin::PAGINA, array( $this->tableros, 'mostrar' ) );
        $h3 = add_submenu_page( $this->plugin_name, 'Configuración', 'Configuración', 'manage_options', $this->plugin_name . '-settings', array( $this, 'display_settings' ) );

        add_action( "admin_print_scripts-{$h1}", array( $this, 'enqueue_admin_assets' ) );
        add_action( "admin_print_scripts-{$h2}", array( $this, 'enqueue_admin_assets' ) );
        add_action( "admin_print_scripts-{$h3}", array( $this, 'enqueue_admin_assets' ) );
        add_action( "admin_print_scripts-{$h4}", array( $this, 'enqueue_admin_assets' ) );
    }

    public function enqueue_admin_assets() {
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_style( 'select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', array(), '4.1.0' );
        wp_enqueue_script( 'select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array('jquery'), '4.1.0', true );
        wp_enqueue_script( 'jquery-ui-sortable' );
        wp_enqueue_style( $this->plugin_name . '-admin-css', CREA_URL . 'admin/assets/css/crea-admin.css', array(), CREA_VERSION, 'all' );
        
        $default_admin_colors = [ 'th_bg' => '#F8FAFC', 'th_text' => '#0F172A', 'odd_bg' => '#FFFFFF', 'odd_text' => '#475569', 'even_bg' => '#F1F5F9', 'even_text' => '#475569' ];
        $admin_colors = wp_parse_args( get_option( 'crea_admin_colors', [] ), $default_admin_colors );
        
        $custom_css = "
            :root {
                --crea-th-bg: {$admin_colors['th_bg']}; --crea-th-text: {$admin_colors['th_text']};
                --crea-tr-odd-bg: {$admin_colors['odd_bg']}; --crea-tr-odd-text: {$admin_colors['odd_text']};
                --crea-tr-even-bg: {$admin_colors['even_bg']}; --crea-tr-even-text: {$admin_colors['even_text']};
            }
            .select2-container .select2-selection--single { height: 30px; border-color: #8c8f94; }
            .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 30px; color: #2c3338; }
            .select2-container--default .select2-selection--single .select2-selection__arrow { height: 30px; }
        ";
        wp_add_inline_style( $this->plugin_name . '-admin-css', $custom_css );
        wp_enqueue_script( $this->plugin_name . '-admin-js', CREA_URL . 'admin/assets/js/crea-admin.js', array('jquery', 'wp-color-picker', 'select2'), CREA_VERSION, true );
        wp_localize_script( $this->plugin_name . '-admin-js', 'crea_ajax_obj', array( 'ajax_url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'crea_ajax_nonce' ) ));
    }

    public function display_dashboard() { echo '<div class="wrap"><h2>Dashboard</h2></div>'; }
    public function display_builder() { include_once CREA_PATH . 'admin/partials/crea-builder.php'; }
    public function display_settings() { 
        $partial_file = CREA_PATH . 'admin/partials/crea-settings.php';
        if ( file_exists( $partial_file ) ) include_once $partial_file;
    }
}