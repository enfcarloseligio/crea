<?php
/**
 * Archivo: wp-content/plugins/crea/includes/shortcodes/views/view-table-editor.php
 * Descripción: Interfaz para la edición y actualización de registros en la matriz de datos.
 */
if ( ! defined( 'WPINC' ) ) { die; }
?>

<?php if ( isset($_GET['crea_msg']) &&$_GET['crea_msg'] === 'edit_success' ) : ?>
    <style>
        .crea-success-banner { 
            background-color: #dcfce7; 
            border-left: 4px solid #22c55e; 
            color: #166534; 
            padding: 15px 20px; 
            margin-bottom: 20px; 
            font-size: 0.95em; 
            border-radius: 4px; 
            font-family: inherit;
        }
    </style>
    <div class="crea-success-banner">
        <strong>Actualización Exitosa:</strong> El registro fue corregido y guardado de forma segura en la base de datos.
    </div>
<?php endif; ?>

<?php if ( isset($_GET['crea_msg']) && $_GET['crea_msg'] === 'no_change' ) : ?>
    <p class="crea-aviso-permiso" role="status">No había cambios que guardar: el registro quedó igual.</p>
<?php endif; ?>

<?php
$is_editor_mode = true;
include plugin_dir_path( __FILE__ ) . 'view-table.php'; 
?>

<style>
    /* El modal vive fuera de la tabla: necesita su propio color principal */
    #crea-modal-form-<?php echo $base_id; ?> { --crea-front-primary: <?php echo esc_attr( $front_colors['primary'] ); ?>; }

    /* Superposición y contenedor maestro del modal de edición */
    .crea-modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15,23,42,0.7); z-index: 999999; display: none; align-items: center; justify-content: center; backdrop-filter: blur(2px); font-family: inherit; }
    
    /* ☀️ Delimitación estructural del modal con contención de alto y flexbox estricto */
    .crea-modal-box { 
        background: #fff; 
        width: 90%; 
        max-width: 800px; 
        height: 85vh;
        max-height: 85vh; 
        border-radius: 8px; 
        box-shadow: 0 10px 25px rgba(0,0,0,0.2); 
        display: flex; 
        flex-direction: column; 
        overflow: hidden; 
    }
    
    /* ☀️ Encapsulación flexbox en formulario para propagar cálculo de desbordamiento */
    .crea-modal-box form {
        display: flex;
        flex-direction: column;
        flex: 1;
        min-height: 0;
        margin: 0;
        overflow: hidden;
    }

    .crea-nota-revision { background: #FEF3C7; color: #78350F; border-left: 4px solid #F59E0B; border-radius: 4px; padding: 12px 16px; margin: 0 0 15px; white-space: pre-line; }
    .crea-modal-header { padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc; flex-shrink: 0; }
    .crea-modal-header h3 { margin: 0; font-size: 1.2em; color: #0f172a; }
    
    /* ☀️ Botón de cierre vectorial con dimensiones explícitas y centrado simétrico */
    .crea-btn-close { 
        background: transparent; 
        border: none; 
        cursor: pointer; 
        color: #64748b; 
        width: 32px; 
        height: 32px; 
        border-radius: 4px; 
        padding: 0; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        transition: background-color 0.2s, color 0.2s; 
    }
    .crea-btn-close:hover { color: #e11d48; background-color: #f1f5f9; }
    .crea-btn-close svg { width: 18px; height: 18px; }
    
    /* ☀️ Activación de desplazamiento vertical en el cuerpo del formulario */
    .crea-modal-body { 
        padding: 25px; 
        overflow-y: auto; 
        flex: 1; 
        min-height: 0; 
    }
    
    .crea-form-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px 25px; }
    .crea-col-span-full { grid-column: 1 / -1; }
    .crea-field-group { display: flex; flex-direction: column; }
    .crea-main-label { font-weight: 600; margin-bottom: 6px; font-size: 0.95em; display: flex; align-items: center; color: #334155; }
    .crea-req-mark { color: #e11d48; margin-left: 4px; font-weight: bold; }
    
    .crea-field-group input[type="text"], .crea-field-group input[type="number"], .crea-field-group input[type="date"],
    .crea-field-group input[type="time"], .crea-field-group select, .crea-field-group textarea { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 4px; outline: none; transition: border-color 0.2s; font-family: inherit; font-size: 1em; box-sizing: border-box; }
    .crea-field-group input:focus, .crea-field-group select:focus, .crea-field-group textarea:focus { border-color: var(--crea-front-primary); }
    
    .crea-cat-group { display: flex; flex-direction: column; gap: 8px; margin-top: 4px; }
    .crea-cat-group label { font-weight: normal; font-size: 0.95em; display: flex; align-items: center; gap: 8px; cursor: pointer; color: #334155; }
    
    /* ☀️ Normalización sin !important gobernada por jerarquía DOM del ID maestro */
    #crea-modal-form-<?php echo $base_id; ?> .crea-cat-group input { margin: 0; cursor: pointer; }

    .crea-modal-footer { padding: 16px 25px; border-top: 1px solid #e2e8f0; background: #f8fafc; text-align: right; flex-shrink: 0; }
    .crea-btn-save { background: var(--crea-front-primary); color: #fff; border: none; padding: 10px 24px; border-radius: 4px; font-weight: 600; cursor: pointer; font-size: 1em; transition: opacity 0.2s; }
    .crea-btn-save:hover { opacity: 0.85; }
    
    @media (max-width: 992px) { .crea-form-grid { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 600px) { .crea-form-grid { grid-template-columns: 1fr; } }
</style>

<div id="crea-modal-form-<?php echo $base_id; ?>" class="crea-modal-overlay">
    <div class="crea-modal-box">
        <div class="crea-modal-header">
            <h3>Corrección de Datos - Folio #<span id="crea-display-folio"></span></h3>
            <!-- ☀️ Botón de cierre vectorial simétrico -->
            <button type="button" class="crea-btn-close" aria-label="Cerrar modal">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>
        
        <form action="" method="POST" id="crea-form-edit-<?php echo esc_attr($form['form_slug']); ?>">
            <?php wp_nonce_field( 'crea_edit_record_' . $form['id'], 'crea_record_nonce' ); ?>
            <input type="hidden" name="crea_action" value="edit_existing_record">
            <input type="hidden" name="base_id" value="<?php echo esc_attr($form['id']); ?>">
            <input type="hidden" name="record_id" id="crea-input-record-id" value="">
            <input type="hidden" name="crea_version" id="crea-input-version" value="">
            <?php
            $pendiente = $this->pendiente_de( $base_id, true );
            echo $this->bloque_pendiente( $pendiente, $fields, 'crea-pendiente-edicion-' . $base_id );
            $registro_pendiente = $pendiente ? CREA_Consultas::registro( $origen, $pendiente['registro'] ) : null;
            if ( $registro_pendiente ) echo '<template id="crea-pendiente-fila-' . intval( $base_id ) . '"><table><tbody>' . $this->filas_html( $origen, [ $registro_pendiente ], true ) . '</tbody></table></template>';
            ?>

            <div class="crea-modal-body">
                <div id="crea-nota-revision" class="crea-nota-revision" hidden></div>
                <div class="crea-form-grid">
                    <?php 
                    foreach ( $fields as$field ) : 
                        $config = json_decode($field['config'], true) ?: [];
                        $is_req =$field['is_required'] ? 'required' : '';
                        $req_mark =$field['is_required'] ? '<span class="crea-req-mark" title="Obligatorio">*</span>' : '';
                        $name_attr = 'crea_data[' . esc_attr($field['field_slug']) . ']';$wrapper_class = 'crea-field-group';
                        if ( in_array($field['field_type'], ['text_long', 'text_html']) )$wrapper_class .= ' crea-col-span-full';
                    ?>
                    <div class="<?php echo $wrapper_class; ?>">
                        <label class="crea-main-label" for="edit_<?php echo esc_attr($field['field_slug']); ?>">
                            <?php echo esc_html($field['field_name']) .$req_mark; ?>
                        </label>
                        <?php 
                        switch ( $field['field_type'] ) {
                            case 'text_short':
                                $max = isset($config['max_length']) ? 'maxlength="'.esc_attr($config['max_length']).'"' : '';
                                echo '<input type="text" name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" '.$max.' '.$is_req.'>';
                                break;
                            case 'num_discrete':
                                echo '<input type="number" step="1" name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" '.$is_req.'>';
                                break;
                            case 'num_continuous':
                                $step = 'any';
                                if(isset($config['decimals']) && intval($config['decimals']) > 0) $step = '0.' . str_repeat('0', intval($config['decimals']) - 1) . '1';
                                echo '<input type="number" step="'.$step.'" name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" '.$is_req.'>';
                                break;
                            case 'date':
                                echo '<input type="date" name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" '.$is_req.'>';
                                break;
                            case 'time':
                                echo '<input type="time" name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" '.$is_req.'>';
                                break;
                            case 'text_long':
                            case 'text_html':
                                $rows =$field['field_type'] === 'text_html' ? '8' : '4';
                                echo '<textarea name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" rows="'.$rows.'" '.$is_req.'></textarea>';
                                break;
                            case 'select':
                            case 'relation':
                                $options = $field['field_type'] === 'relation'
                                    ? CREA_Relaciones::opciones( $config, $base_id )
                                    : ( isset($config['options']) ? array_map( 'trim', explode("\n", $config['options']) ) : [] );
                                if ( $field['field_type'] !== 'relation' ) $options = $options ? array_combine( $options, $options ) : [];
                                echo '<select name="'.$name_attr.'" id="edit_'.esc_attr($field['field_slug']).'" '.$is_req.'>';
                                echo '<option value="">-- Seleccionar --</option>';
                                foreach ( $options as $valor_op => $texto_op ) {
                                    if ( (string) $valor_op !== '' ) echo '<option value="'.esc_attr($valor_op).'">'.esc_html($texto_op).'</option>';
                                }
                                echo '</select>';
                                break;
                            case 'radio':
                                $options = isset($config['options']) ? explode("\n", $config['options']) : [];
                                echo '<div class="crea-cat-group">';
                                foreach($options as $index =>$opt) {
                                    $opt = trim($opt);
                                    if($opt === '') continue;
                                    $radio_id = 'edit_' . esc_attr($field['field_slug']) . '_' .$index;
                                    echo '<label for="'.$radio_id.'"><input type="radio" name="'.$name_attr.'" id="'.$radio_id.'" value="'.esc_attr($opt).'" '.$is_req.'> '.esc_html($opt).'</label>';
                                }
                                echo '</div>';
                                break;
                            case 'checkbox':
                                $options = isset($config['options']) ? explode("\n", $config['options']) : [];
                                echo '<div class="crea-cat-group">';
                                foreach($options as $index =>$opt) {
                                    $opt = trim($opt);
                                    if($opt === '') continue;
                                    $chk_id = 'edit_' . esc_attr($field['field_slug']) . '_' .$index;
                                    echo '<label for="'.$chk_id.'"><input type="checkbox" name="'.$name_attr.'[]" id="'.$chk_id.'" value="'.esc_attr($opt).'"> '.esc_html($opt).'</label>';
                                }
                                echo '</div>';
                                break;
                        }
                        ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="crea-modal-footer">
                <button type="submit" class="crea-btn-save">Guardar Cambios</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tableWrapper = document.getElementById('crea-visor-<?php echo $base_id; ?>');
    const modal = document.getElementById('crea-modal-form-<?php echo $base_id; ?>');
    if (!tableWrapper || !modal) return;

    const btnClose = modal.querySelector('.crea-btn-close');
    const formEdit = modal.querySelector('form');
    const displayFolio = document.getElementById('crea-display-folio');
    const inputRecordId = document.getElementById('crea-input-record-id');

    // Motor de asignación de valores para edición
    // «etiquetas» trae el texto visible de cada dato: en una relación, lo guardado es un identificador
    function openEditModal(recordId, rowData, etiquetas = rowData) {
        displayFolio.textContent = recordId;
        inputRecordId.value = recordId;
        document.getElementById('crea-input-version').value = rowData.updated_at || '';
        const nota = document.getElementById('crea-nota-revision');
        nota.hidden = !rowData.crea_revision;
        nota.textContent = rowData.crea_revision ? 'Por revisar. Al guardar se dará por revisado:\n' + rowData.crea_revision : '';
        
        for (const [key, value] of Object.entries(rowData)) {
            const inputs = formEdit.querySelectorAll(`[name="crea_data[${key}]"], [name="crea_data[${key}][]"]`);
            if (inputs.length === 0) continue;

            const type = inputs[0].type;
            
            if (type === 'radio' || type === 'checkbox') {
                const arrValues = Array.isArray(value) ? value.map(String) : (value ? String(value).split(',').map(s => s.trim()) : []);
                inputs.forEach(inp => { inp.checked = arrValues.includes(inp.value); });
            } else {
                // Un valor que ya no está en el catálogo se conserva como opción para no perderlo al guardar
                const texto = value === null || value === undefined ? '' : String(value);
                if (inputs[0].tagName === 'SELECT' && texto !== '' && !Array.from(inputs[0].options).some(o => o.value === texto)) {
                    inputs[0].add(new Option(etiquetas[key] || texto, texto));
                }
                inputs[0].value = texto;
            }
        }
        
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden'; 
    }

    btnClose.addEventListener('click', () => { 
        modal.style.display = 'none'; 
        document.body.style.overflow = 'auto'; 
    });
    
    modal.addEventListener('click', (e) => {
        if (e.target === modal) { 
            modal.style.display = 'none'; 
            document.body.style.overflow = 'auto'; 
        }
    });

    tableWrapper.addEventListener('click', function(e) {
        const btn = e.target.closest('.crea-btn-edit');
        if (btn) {
            const row = btn.closest('.crea-data-row');
            const recordId = btn.getAttribute('data-id');
            let rowData;
            try { rowData = JSON.parse(row.getAttribute('data-json')); } catch (err) { console.error('CREA: registro no válido', err); return; }
            // Quita los avisos de un envío anterior
            modal.querySelectorAll('.crea-aviso-errores, .crea-error-campo').forEach(aviso => aviso.remove());
            modal.querySelectorAll('[aria-invalid]').forEach(campo => { campo.removeAttribute('aria-invalid'); campo.removeAttribute('aria-describedby'); });
            openEditModal(recordId, { ...rowData, ...(rowData['#claves'] || {}) }, rowData);
        }
    });

    // Vuelve a abrir la corrección que tuvo errores, con lo que la persona escribió
    const envio = document.getElementById('crea-pendiente-edicion-<?php echo $base_id; ?>-datos');
    if (envio) {
        const { registro, valores, errores } = JSON.parse(envio.textContent);
        // El registro puede estar en otra página: viene aparte, en un renglón que no se muestra
        const molde = document.getElementById('crea-pendiente-fila-<?php echo $base_id; ?>');
        const renglon = molde && molde.content.querySelector('.crea-data-row');
        const fila = renglon ? JSON.parse(renglon.getAttribute('data-json')) : null;
        if (fila) {
            openEditModal(registro, { ...fila, ...(fila['#claves'] || {}), ...valores }, fila);
            for (const [slug, mensaje] of Object.entries(errores)) {
                const campo = formEdit.querySelector(`[name="crea_data[${slug}]"], [name="crea_data[${slug}][]"]`);
                if (!campo) continue;
                const aviso = document.createElement('p');
                aviso.className = 'crea-error-campo';
                aviso.id = `crea-error-edicion-${slug}`;
                aviso.textContent = mensaje;
                campo.setAttribute('aria-invalid', 'true');
                campo.setAttribute('aria-describedby', aviso.id);
                campo.closest('.crea-field-group').appendChild(aviso);
            }
            document.getElementById('crea-pendiente-edicion-<?php echo $base_id; ?>').focus();
        }
    }
});
</script>