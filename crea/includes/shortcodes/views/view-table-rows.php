<?php
/**
 * Archivo: wp-content/plugins/crea/includes/shortcodes/views/view-table-rows.php
 * Descripción: Renglones de una página de la tabla. Los usa la carga inicial y cada consulta posterior.
 *
 * Recibe $form, $fields, $records e $is_editor_mode.
 */
if ( ! defined( 'WPINC' ) ) { die; }

$is_logged_in = is_user_logged_in();
$capturistas  = $is_logged_in ? CREA_Consultas::capturistas( array_values( array_unique( array_filter( array_map( 'intval', array_column( $records, 'created_by' ) ) ) ) ) ) : [];

// Atributos con datos capturados: codifica también las entidades ya escritas (esc_attr() las respeta y
// el navegador las convertiría en etiquetas al leer el atributo)
$attr_dato = function( $valor ) {
    return htmlspecialchars( (string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true );
};

// Los registros guardados pasan por la misma limpieza de HTML que los nuevos
$campos_html = [];
foreach ( $fields as $f ) {
    if ( $f['field_type'] === 'text_html' ) $campos_html[] = $f['field_slug'];
}

$relaciones = [];
foreach ( $fields as $f ) {
    $config_rel = $f['field_type'] === 'relation' ? ( json_decode( (string) $f['config'], true ) ?: [] ) : [];
    if ( CREA_Relaciones::es_clave( $config_rel ) ) $relaciones[ $f['field_slug'] ] = $config_rel;
}

// Al navegador solo llega lo que la persona puede ver; el motivo de «por revisar», solo a quien corrige
$datos_visibles = array_flip( array_merge( [ 'id', 'created_at', 'updated_at', '#claves' ], $is_editor_mode ? [ 'crea_revision' ] : [], array_column( $fields, 'field_slug' ) ) );
?>
<?php foreach ( $records as $row ) : 
    foreach ( $campos_html as $campo_html ) {
        if ( ! empty( $row[$campo_html] ) ) $row[$campo_html] = $this->sanitize_rich_html( $row[$campo_html] );
    }
    // En una relación se muestra el texto actual; el identificador viaja aparte para poder corregirla
    $claves = [];
    foreach ( $relaciones as $slug_rel => $config_rel ) {
        if ( ! isset( $row[$slug_rel] ) || $row[$slug_rel] === '' ) continue;
        $claves[$slug_rel] = (string) $row[$slug_rel];
        $row[$slug_rel]    = CREA_Relaciones::etiqueta( $config_rel, $row[$slug_rel] );
    }
    if ( $claves ) $row['#claves'] = $claves;
    $visible = array_intersect_key( $row, $datos_visibles );
    $json_attr = ' data-json="'.$attr_dato( wp_json_encode( $visible ) ).'"';
?>
<tr class="crea-data-row"<?php echo $json_attr; ?>>
    
    <?php if ($is_editor_mode) : ?>
    <td class="crea-column-sticky-left" style="text-align: center;">
        <button type="button" class="crea-btn-action crea-btn-edit" data-id="<?php echo esc_attr($row['id']); ?>" title="Editar Registro">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
            Editar
        </button>
        <?php if ( ! empty( $row['crea_revision'] ) ) : ?><span class="crea-por-revisar">Por revisar</span><?php endif; ?>
        <?php if ( CREA_Registros::lleva_historial( $form ) ) : ?>
        <button type="button" class="crea-btn-cell crea-btn-historial" data-id="<?php echo esc_attr($row['id']); ?>" aria-label="Historial del registro <?php echo esc_attr($row['id']); ?>">Historial</button>
        <?php endif; ?>
    </td>
    <?php endif; ?>

    <?php if ($is_logged_in) : ?>
        <td class="crea-cell-sys" data-val="<?php echo esc_attr($row['id']); ?>"><?php echo esc_html( $row['id'] ); ?></td>
        <?php $timestamp_utc = (int) strtotime( (string) $row['created_at'] . ' UTC' ); ?>
        <td class="crea-cell-date" data-val="<?php echo $timestamp_utc; ?>" data-timestamp="<?php echo $timestamp_utc; ?>"></td>
        <td class="crea-cell-user crea-cell-sys" data-val="<?php echo esc_attr($row['created_by']); ?>">
            <?php echo isset( $capturistas[ (int) $row['created_by'] ] ) ? esc_html( $capturistas[ (int) $row['created_by'] ] ) : 'Desconocido'; ?>
        </td>
    <?php endif; ?>
    
    <?php 
    foreach ( $fields as $field ) {
        $slug = $field['field_slug'];
        $value = isset($row[$slug]) ? $row[$slug] : '';
        $conf = json_decode($field['config'], true) ?: [];
        $cell_class = in_array($field['field_type'], ['text_long', 'text_html']) ? 'crea-cell-longtext' : '';
        
        if ($field['field_type'] === 'time') {
            $cell_class .= ' crea-cell-time';
            $sys_tz = isset($conf['time_zone']) ? $conf['time_zone'] : 'UTC';
            $sys_format = isset($conf['time_format']) ? $conf['time_format'] : '24h';
            echo '<td class="'.trim($cell_class).'" data-slug="'.esc_attr($slug).'" data-val="'.$attr_dato($value).'" data-raw="'.$attr_dato($value).'" data-tz="'.esc_attr($sys_tz).'" data-format="'.esc_attr($sys_format).'"></td>';
        } else {
            $is_html = ($field['field_type'] === 'text_html');
            $display_val = $value;
            
            if ($is_html) {
                $display_val = '<button type="button" class="crea-btn-cell crea-btn-view-html" data-slug="'.esc_attr($slug).'">Ver Diseño</button>';
            } elseif (mb_strlen($value) > 255) {
                $display_val = esc_html( mb_substr( wp_strip_all_tags( $value ), 0, 255 ) ) . ' [...]';
            } else {
                $display_val = nl2br(esc_html($value));
            }

            echo '<td class="'.trim($cell_class).'" data-slug="'.esc_attr($slug).'" data-type="'.esc_attr($field['field_type']).'" data-val="'.$attr_dato($value).'">' . $display_val . '</td>';
        }
    }
    ?>

    <td class="crea-column-sticky-right" style="text-align: center;">
        <button type="button" class="crea-btn-cell crea-btn-view-full">Ver</button>
    </td>
</tr>
<?php endforeach; ?>
