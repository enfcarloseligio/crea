/**
 * Ruta del archivo: wp-content/plugins/crea/admin/assets/js/crea-tableros-editor.js
 *
 * Editor de tableros: arma los controles, pide la vista previa y guarda.
 */
(function () {
	'use strict';

	const { nodo, montar, pedir } = window.CREATablero;
	const inicio = JSON.parse(window.crea_tableros_editor.datos);
	const { variables, tipos, calculos, periodos } = inicio;
	const config = inicio.config;
	const el = id => document.getElementById(id);
	const deTipo = (...lista) => variables.filter(v => lista.includes(v.tipo));
	const fechas = deTipo('date');
	const categorias = deTipo('select', 'radio', 'checkbox', 'relation', 'text_short', 'num_discrete');
	const numericas = deTipo('num_discrete', 'num_continuous');
	const anchos = { cuarto: 'Un cuarto', tercio: 'Un tercio', mitad: 'La mitad', completo: 'Completo' };

	let version = inicio.version, guardado = '', valores = {}, abierta = null, serie = 0, espera = 0, vista = null;
	config.tarjetas.forEach(t => { t.llave = ++serie; });

	// =========================================================
	// 1. CONTROLES
	// =========================================================

	function opciones(lista, elegido, vacio) {
		const salida = vacio === undefined ? [] : [nodo('option', { value: '' }, vacio)];
		lista.forEach(([valor, texto]) => salida.push(nodo('option', { value: valor }, texto)));
		if (elegido !== '' && !lista.some(([valor]) => String(valor) === String(elegido))) salida.push(nodo('option', { value: elegido }, 'Ya no disponible'));
		return salida;
	}
	const deVariables = lista => lista.map(v => [v.id, v.nombre]);
	const esFecha = id => fechas.some(v => v.id === id);

	function campo(etiqueta, control) {
		control.id = 'crea-c-' + (++serie);
		return nodo('p', {}, nodo('label', { for: control.id }, etiqueta), control);
	}

	function lista(t, clave, etiqueta, elementos, vacio, redibuja) {
		const control = nodo('select', { onchange: () => {
			t[clave] = clave === 'limite' ? +control.value : control.value;
			if (redibuja) redibuja();
			cambio();
			if (redibuja) pintarTarjetas(clave);
		} }, ...opciones(elementos, t[clave], vacio));
		control.value = t[clave];
		control.dataset.clave = clave;
		return campo(etiqueta, control);
	}

	function descripcion(t) {
		const nombre = id => { const v = variables.find(x => x.id === id); return v ? v.nombre : ''; };
		if (t.titulo) return t.titulo;
		return [tipos[t.tipo].replace(/ \(.*/, ''), nombre(t.variable), t.tipo === 'cruzada' ? nombre(t.variable2) : '', t.tipo === 'indicador' ? nombre(t.cond_variable) : ''].filter(Boolean).join(' · ');
	}

	function editorDe(t, i) {
		const partes = [];
		partes.push(lista(t, 'tipo', 'Tipo', Object.entries(tipos), undefined, () => {
			// Cada tipo admite unas variables: se conserva la elegida solo si le sirve
			if (t.tipo === 'linea' && !esFecha(t.variable)) t.variable = fechas[0].id;
			if (t.tipo === 'mapa' && esFecha(t.variable)) t.variable = '';
			if (t.tipo !== 'indicador') t.cond_variable = t.cond_valor = '';
			else t.variable = '';
		}));
		const titulo = nodo('input', { type: 'text', maxlength: 150, value: t.titulo, placeholder: 'Se escribe solo si lo dejas vacío', oninput: () => { t.titulo = titulo.value; cambio(); } });
		partes.push(campo('Título', titulo));
		if (t.tipo !== 'indicador') {
			const lista1 = t.tipo === 'linea' ? fechas : t.tipo === 'mapa' ? categorias : [...categorias, ...fechas];
			partes.push(lista(t, 'variable', { linea: 'Fecha', mapa: 'Variable con la entidad', barras: 'Agrupar por', cruzada: 'Renglones' }[t.tipo], deVariables(lista1), 'Elige una variable', () => {}));
			if (esFecha(t.variable)) partes.push(lista(t, 'periodo', 'Periodo', Object.entries(periodos)));
		}
		if (t.tipo === 'cruzada') {
			partes.push(lista(t, 'variable2', 'Columnas', deVariables([...categorias, ...fechas]), 'Elige una variable', () => {}));
			if (esFecha(t.variable2)) partes.push(lista(t, 'periodo2', 'Periodo de las columnas', Object.entries(periodos)));
		}
		const permitidos = Object.entries(calculos).filter(([c]) => c !== 'suma' || !+config.minimo || t.calculo === 'suma');
		partes.push(lista(t, 'calculo', 'Cálculo', permitidos, undefined, () => {}));
		if (['suma', 'promedio', 'mediana'].includes(t.calculo)) partes.push(lista(t, 'medida', 'De la variable', deVariables(numericas), 'Elige una variable numérica'));
		if (t.tipo === 'indicador') {
			partes.push(lista(t, 'cond_variable', t.calculo === 'porcentaje' ? 'Porcentaje de' : 'Solo cuando', deVariables(categorias), t.calculo === 'porcentaje' ? 'Elige una variable' : 'Sin condición', () => { t.cond_valor = ''; }));
			if (t.cond_variable) partes.push(lista(t, 'cond_valor', 'Es igual a', (valores[t.cond_variable] || []).map(v => [v.valor, v.texto]), valores[t.cond_variable] ? 'Elige un valor' : 'Cargando…'));
		}
		if (t.tipo === 'barras' && !esFecha(t.variable)) {
			partes.push(lista(t, 'orden', 'Orden', [['valor', 'De mayor a menor'], ['natural', 'El de las opciones']]), lista(t, 'limite', 'Barras que se muestran', inicio.limites.map(n => [n, String(n)])));
		}
		partes.push(lista(t, 'ancho', 'Ancho', Object.entries(anchos)));

		const mover = paso => { const [x] = config.tarjetas.splice(i, 1); config.tarjetas.splice(i + paso, 0, x); cambio(); pintarTarjetas(); };
		partes.push(nodo('p', { class: 'crea-editor-acciones' },
			nodo('button', { type: 'button', class: 'button button-small', disabled: i === 0, onclick: () => mover(-1) }, 'Subir'),
			nodo('button', { type: 'button', class: 'button button-small', disabled: i === config.tarjetas.length - 1, onclick: () => mover(1) }, 'Bajar'),
			nodo('button', { type: 'button', class: 'button button-small', disabled: config.tarjetas.length >= inicio.max_tarjetas, onclick: () => { const x = { ...t, llave: ++serie }; config.tarjetas.splice(i + 1, 0, x); abierta = x.llave; cambio(); pintarTarjetas(); } }, 'Duplicar'),
			nodo('button', { type: 'button', class: 'button button-small button-link-delete', onclick: () => { config.tarjetas.splice(i, 1); cambio(); pintarTarjetas(); el('crea-t-agregar').focus(); } }, 'Quitar')));
		return partes;
	}

	/** Vuelve a armar las tarjetas; `clave` devuelve el foco al control que se estaba usando. */
	function pintarTarjetas(clave) {
		el('crea-t-tarjetas').replaceChildren(...config.tarjetas.map((t, i) => {
			const caja = nodo('details', { class: 'crea-editor-tarjeta', open: t.llave === abierta, ontoggle: () => {
				if (caja.open && abierta !== t.llave) { abierta = t.llave; pintarTarjetas(); } else if (!caja.open && abierta === t.llave) abierta = null;
			} }, nodo('summary', {}, (i + 1) + '. ' + descripcion(t)));
			if (t.llave === abierta) caja.append(...editorDe(t, i));
			return caja;
		}));
		el('crea-t-agregar').disabled = config.tarjetas.length >= inicio.max_tarjetas;
		const control = clave && el('crea-t-tarjetas').querySelector('details[open] [data-clave="' + clave + '"]');
		if (control) control.focus();
	}

	function pintarFiltros() {
		el('crea-t-filtros').replaceChildren(...categorias.map(v => {
			const casilla = nodo('input', { type: 'checkbox', checked: config.filtros.includes(v.id), disabled: !config.filtros.includes(v.id) && config.filtros.length >= inicio.max_filtros, onchange: () => {
				config.filtros = casilla.checked ? [...config.filtros, v.id] : config.filtros.filter(id => id !== v.id);
				cambio(); pintarFiltros();
			} });
			return nodo('label', { class: 'crea-en-linea' }, casilla, ' ' + v.nombre);
		}));
		if (!categorias.length) el('crea-t-filtros').textContent = 'La base no tiene variables para filtrar.';
	}

	// =========================================================
	// 2. VISTA PREVIA Y GUARDADO
	// =========================================================

	function estado() {
		const modo = document.querySelector('[name="crea-t-modo"]:checked').value;
		return {
			nombre: el('crea-t-nombre').value, descripcion: el('crea-t-descripcion').value,
			config: { ...config, tarjetas: config.tarjetas.map(({ llave, ...t }) => t) },
			permisos: modo === 'base' ? null : { usuarios: [...el('crea-t-usuarios').selectedOptions].map(o => +o.value), roles: [...document.querySelectorAll('.crea-t-rol:checked')].map(c => c.value) }
		};
	}

	function enviar(accion, extra) {
		return pedir({ action: accion, tablero: inicio.tablero, security: inicio.token, datos: JSON.stringify({ ...estado(), ...extra }) });
	}

	function mostrarErrores(errores) {
		el('crea-t-errores').hidden = !errores.length;
		el('crea-t-errores').replaceChildren(...errores.map(e => nodo('li', {}, e)));
	}

	const sinGuardar = () => JSON.stringify(estado()) !== guardado;
	function aviso() { el('crea-t-aviso').textContent = sinGuardar() ? 'Cambios sin guardar' : ''; }

	function cambio() {
		aviso();
		clearTimeout(espera);
		espera = setTimeout(() => vista.actualizar(), 500);
	}

	async function previa(filtros) {
		const r = await enviar('crea_tablero_previa', { filtros });
		mostrarErrores(r.errores);
		const nuevas = JSON.stringify(r.valores) !== JSON.stringify(valores);
		valores = r.valores;
		if (nuevas) {
			const activo = document.activeElement;
			pintarTarjetas(activo && activo.closest('#crea-t-tarjetas') ? activo.dataset.clave : undefined);
		}
		return r.datos;
	}

	async function guardar() {
		const boton = el('crea-t-guardar'), enviado = JSON.stringify(estado());
		boton.disabled = true;
		try {
			const r = await enviar('crea_tablero_guardar', { version });
			version = r.version;
			guardado = enviado;
			mostrarErrores([]);
			el('crea-t-aviso').textContent = sinGuardar() ? 'Cambios sin guardar' : 'Guardado';
		} catch (e) {
			mostrarErrores(e.lista || [e.mensaje || 'No se pudo guardar. Revisa tu conexión: tus cambios siguen aquí.']);
			el('crea-t-aviso').textContent = 'No se guardó';
		} finally {
			boton.disabled = false;
		}
	}

	// =========================================================
	// 3. ARRANQUE
	// =========================================================

	el('crea-t-fecha').append(...opciones(deVariables(fechas), config.fecha, 'Sin este filtro'));
	el('crea-t-fecha').value = config.fecha;
	el('crea-t-fecha').addEventListener('change', e => { config.fecha = e.target.value; cambio(); });
	el('crea-t-minimo').value = config.minimo;
	el('crea-t-minimo').addEventListener('change', e => { config.minimo = +e.target.value; cambio(); pintarTarjetas(); });
	el('crea-t-descargas').checked = config.descargas;
	el('crea-t-descargas').addEventListener('change', e => { config.descargas = e.target.checked; aviso(); });
	['crea-t-nombre', 'crea-t-descripcion'].forEach(id => el(id).addEventListener('input', aviso));
	document.querySelectorAll('[name="crea-t-modo"]').forEach(o => o.addEventListener('change', () => { el('crea-t-propios').hidden = o.value !== 'propio'; aviso(); }));
	document.querySelectorAll('.crea-t-rol').forEach(c => c.addEventListener('change', aviso));
	el('crea-t-guardar').addEventListener('click', guardar);
	el('crea-t-agregar').addEventListener('click', () => {
		const nueva = { llave: ++serie, tipo: 'barras', titulo: '', ancho: 'mitad', calculo: 'conteo', medida: '', variable: '', periodo: 'mes', variable2: '', periodo2: 'anio', orden: 'valor', limite: 10, cond_variable: '', cond_valor: '' };
		config.tarjetas.push(nueva);
		abierta = nueva.llave;
		cambio(); pintarTarjetas('variable');
	});
	window.addEventListener('beforeunload', e => { if (sinGuardar()) e.preventDefault(); });

	if (window.jQuery && jQuery.fn.select2) {
		jQuery('#crea-t-usuarios').select2({
			width: '100%', placeholder: 'Escribe un nombre, usuario o correo', minimumInputLength: 2,
			language: { inputTooShort: () => 'Escribe al menos 2 letras', noResults: () => 'Sin resultados', searching: () => 'Buscando…', errorLoading: () => 'No se pudo buscar' },
			ajax: {
				url: crea_ajax_obj.ajax_url, type: 'POST', delay: 250, dataType: 'json',
				data: p => ({ action: 'crea_buscar_usuarios', security: crea_ajax_obj.nonce, termino: p.term }),
				processResults: r => ({ results: r.success ? r.data : [] })
			}
		}).on('change', aviso);
	}

	pintarFiltros();
	pintarTarjetas();
	guardado = JSON.stringify(estado());
	// Las descargas se prueban en la página publicada: aquí estorbarían
	vista = montar(el('crea-t-previa'), { descargas: false, pedir: previa });
})();
