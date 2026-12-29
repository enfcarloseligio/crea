/**
 * Ruta del archivo: wp-content/plugins/crea/assets/js/crea-tablero.js
 *
 * Dibuja los tableros con D3. Recibe resultados ya calculados; nunca registros.
 * La usan la página pública y la vista previa del editor.
 */
window.CREATablero = (function () {
	'use strict';

	const TINTA = '#0F172A', TEXTO = '#475569', LINEA = '#E2E8F0', VACIO = '#E2E8F0', FONDO = '#FFFFFF', OTROS = '#64748B';
	const ajustes = window.crea_tablero || {};
	let mapaPedido = null;

	// =========================================================
	// 1. APOYOS
	// =========================================================

	function nodo(etiqueta, atributos, ...hijos) {
		const el = document.createElement(etiqueta);
		Object.entries(atributos || {}).forEach(([clave, valor]) => {
			if (clave.startsWith('on')) el.addEventListener(clave.slice(2), valor);
			else if (valor === true) el.setAttribute(clave, '');
			else if (valor !== false && valor !== null && valor !== undefined) el.setAttribute(clave, valor);
		});
		el.append(...hijos.filter(h => h !== null && h !== undefined));
		return el;
	}

	const entero = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 0 });
	const decimal = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 2 });
	const uno = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 1 });

	function cifra(valor, calculo, minimo) {
		if (valor === null || valor === undefined) return minimo && calculo === 'conteo' ? '< ' + minimo : '—';
		if (calculo === 'porcentaje') return uno.format(valor) + ' %';
		return (calculo === 'conteo' ? entero : decimal).format(valor);
	}

	function medidaDe(calculo) {
		return { conteo: 'Registros', porcentaje: 'Porcentaje', suma: 'Suma', promedio: 'Promedio', mediana: 'Mediana' }[calculo];
	}

	const color = () => ajustes.color || '#2563EB';

	/** Tonos de un mismo color, de claro a oscuro. */
	function tonos(cuantos) {
		const claro = d3.interpolateRgb('#FFFFFF', color())(0.5), oscuro = d3.interpolateRgb(color(), '#000000')(0.45);
		const escala = d3.piecewise(d3.interpolateRgb, [claro, color(), oscuro]);
		return cuantos === 1 ? [color()] : d3.range(cuantos).map(i => escala(i / (cuantos - 1)));
	}

	function descargar(contenido, tipo, nombre) {
		const enlace = nodo('a', { href: URL.createObjectURL(new Blob([contenido], { type: tipo })), download: nombre });
		document.body.append(enlace);
		enlace.click();
		enlace.remove();
		setTimeout(() => URL.revokeObjectURL(enlace.href), 5000);
	}

	function nombreArchivo(titulo, extension) {
		const plano = titulo.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 80);
		return (plano || 'tarjeta') + '.' + extension;
	}

	// =========================================================
	// 2. TABLA Y CSV DE UNA TARJETA
	// =========================================================

	function matriz(t, minimo) {
		const f = v => cifra(v, t.calculo, minimo);
		if (t.tipo === 'indicador') return [['Dato', medidaDe(t.calculo)], [t.titulo, f(t.valor)]];
		if (t.tipo === 'cruzada') {
			const pie = ['Total', ...t.totales.map(f), f(t.total)];
			return [[t.variable, ...t.columnas, 'Total'], ...t.filas.map(r => [r.nombre, ...r.valores.map(f), f(r.total)]), pie];
		}
		const conCasos = t.calculo !== 'conteo';
		return [[t.variable, medidaDe(t.calculo), ...(conCasos ? ['Registros'] : [])],
			...t.filas.map(r => [r.nombre, f(r.valor), ...(conCasos ? [cifra(r.casos, 'conteo', minimo)] : [])])];
	}

	function tabla(t, minimo) {
		const [encabezado, ...filas] = matriz(t, minimo);
		const cruzada = t.tipo === 'cruzada';
		const valores = cruzada ? t.filas.flatMap(r => r.valores).filter(v => v !== null) : [];
		const tope = Math.max(0, ...valores);
		return nodo('div', { class: 'crea-tab-desliza', tabindex: 0, role: 'region', 'aria-label': 'Tabla: ' + t.titulo },
			nodo('table', { class: 'crea-tab-tabla' },
				nodo('thead', {}, nodo('tr', {}, ...encabezado.map(x => nodo('th', { scope: 'col' }, x)))),
				nodo('tbody', {}, ...filas.map((fila, i) => {
					const total = cruzada && i === filas.length - 1;
					return nodo('tr', { class: total ? 'crea-tab-total' : null }, ...fila.map((x, j) => {
						if (j === 0) return nodo('th', { scope: 'row' }, x);
						const celda = nodo('td', {}, x);
						const valor = cruzada && !total && j <= t.columnas.length ? t.filas[i].valores[j - 1] : null;
						// El tono ayuda a encontrar los valores altos; el número siempre está escrito
						if (valor && tope > 0) celda.style.backgroundColor = d3.interpolateRgb('#FFFFFF', color())(0.35 * valor / tope);
						return celda;
					}));
				}))));
	}

	function csv(t, minimo) {
		const crudo = (v, calculo) => v === null || v === undefined ? (minimo && calculo === 'conteo' ? '<' + minimo : '') : String(v);
		const valor = v => crudo(v, t.calculo);
		let filas = matriz(t, minimo);
		if (t.tipo === 'indicador') filas[1][1] = valor(t.valor);
		else if (t.tipo === 'cruzada') filas = [filas[0], ...t.filas.map(r => [r.nombre, ...r.valores.map(valor), valor(r.total)]), ['Total', ...t.totales.map(valor), valor(t.total)]];
		else filas = [filas[0], ...t.filas.map(r => [r.nombre, valor(r.valor), ...(t.calculo !== 'conteo' ? [crudo(r.casos, 'conteo')] : [])])];
		// Un texto que empieza como fórmula se neutraliza para que la hoja de cálculo no lo ejecute
		const celda = x => {
			let texto = String(x);
			if (/^[=+\-@\t\r]/.test(texto) && isNaN(texto)) texto = "'" + texto;
			return '"' + texto.replace(/"/g, '""') + '"';
		};
		return '\uFEFF' + filas.map(f => f.map(celda).join(',')).join('\r\n');
	}

	// =========================================================
	// 3. GRÁFICAS
	// =========================================================

	function lienzo(caja, ancho, alto, titulo) {
		const fuente = getComputedStyle(caja).fontFamily;
		return d3.select(caja).append('svg')
			.attr('viewBox', `0 0 ${ancho} ${alto}`).attr('width', ancho).attr('height', alto).attr('font-family', fuente).attr('font-size', 12)
			.attr('role', 'img').attr('tabindex', 0).attr('aria-label', titulo + '. Usa las flechas para recorrer los datos o «Ver tabla» para leerlos.');
	}

	let regla = null;
	function anchoTexto(texto, fuente) {
		regla = regla || document.createElement('canvas').getContext('2d');
		regla.font = '12px ' + fuente;
		return regla.measureText(texto).width;
	}

	function recortar(texto, maximo, fuente) {
		if (anchoTexto(texto, fuente) <= maximo) return texto;
		let largo = texto.length;
		while (largo > 1 && anchoTexto(texto.slice(0, largo) + '…', fuente) > maximo) largo--;
		return texto.slice(0, largo).trimEnd() + '…';
	}

	/**
	 * Muestra el detalle de una marca con el puntero, el dedo o las flechas del teclado.
	 * `marcas` da de cada una: x, y (en el lienzo), nombre, valor y detalle.
	 */
	function detalle(caja, svg, marcas, resaltar) {
		const globo = nodo('div', { class: 'crea-tab-globo', role: 'status', hidden: true });
		caja.append(globo);
		let actual = -1;
		const ocultar = () => { actual = -1; globo.hidden = true; resaltar(-1); };
		const mostrar = i => {
			if (i === actual || !marcas[i]) return;
			actual = i;
			const m = marcas[i];
			globo.replaceChildren(nodo('strong', {}, m.valor), nodo('span', {}, m.nombre), m.detalle ? nodo('small', {}, m.detalle) : '');
			globo.hidden = false;
			resaltar(i);
			const izquierda = Math.max(0, Math.min(m.x - globo.offsetWidth / 2, caja.clientWidth - globo.offsetWidth));
			const arriba = m.y - globo.offsetHeight - 10;
			globo.style.left = izquierda + 'px';
			globo.style.top = (arriba < 0 ? m.y + 14 : arriba) + 'px';
		};
		svg.on('pointerleave', ocultar).on('blur', ocultar).on('focus', () => { if (svg.node().matches(':focus-visible')) mostrar(0); })
			.on('keydown', evento => {
				const paso = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[evento.key];
				if (evento.key === 'Escape') return ocultar();
				if (!paso || !marcas.length) return;
				evento.preventDefault();
				mostrar(actual < 0 ? 0 : (actual + paso + marcas.length) % marcas.length);
			});
		return mostrar;
	}

	function marcaDe(t, fila, minimo, x, y) {
		const casos = t.calculo !== 'conteo' && fila.casos !== null ? entero.format(fila.casos) + ' registros' : '';
		return { x, y, nombre: fila.nombre, valor: cifra(fila.valor, t.calculo, minimo), detalle: casos };
	}

	function barras(caja, t, minimo) {
		const ancho = caja.clientWidth, fuente = getComputedStyle(caja).fontFamily, filas = t.filas;
		const angosto = ancho < 420, alto = angosto ? 44 : 30, grosor = 18;
		const textoValor = f => cifra(f.valor, t.calculo, minimo);
		const etiquetas = angosto ? 0 : Math.min(ancho * 0.4, 12 + Math.max(...filas.map(f => anchoTexto(f.nombre, fuente))));
		const margen = 10 + Math.max(...filas.map(f => anchoTexto(textoValor(f), fuente)));
		const minimoEje = Math.min(0, d3.min(filas, f => f.valor || 0));
		const x = d3.scaleLinear([minimoEje, d3.max(filas, f => f.valor || 0) || 1], [etiquetas, Math.max(etiquetas + 20, ancho - margen)]);
		const svg = lienzo(caja, ancho, filas.length * alto + 4, t.titulo);
		const grupos = svg.selectAll('g').data(filas).join('g').attr('transform', (f, i) => `translate(0,${i * alto})`);
		const arriba = angosto ? 20 : (alto - grosor) / 2;
		grupos.append('text').attr('x', angosto ? 0 : etiquetas - 8).attr('y', angosto ? 14 : alto / 2).attr('dy', angosto ? 0 : '0.35em').attr('text-anchor', angosto ? 'start' : 'end').attr('fill', TEXTO)
			.text(f => recortar(f.nombre, angosto ? ancho : etiquetas - 10, fuente));
		const barra = f => {
			const a = x(0), b = x(f.valor || 0), largo = Math.abs(b - a), r = Math.min(4, largo), s = b >= a ? 1 : -1;
			return `M${a},${arriba}H${b - s * r}Q${b},${arriba} ${b},${arriba + r}V${arriba + grosor - r}Q${b},${arriba + grosor} ${b - s * r},${arriba + grosor}H${a}Z`;
		};
		const marcas = grupos.append('path').attr('d', barra).attr('fill', f => f.resto ? OTROS : color());
		grupos.append('text').attr('x', f => Math.max(x(0), x(f.valor || 0)) + 6).attr('y', arriba + grosor / 2).attr('dy', '0.35em').attr('fill', TINTA).text(textoValor);
		const mostrar = detalle(caja, svg, filas.map((f, i) => marcaDe(t, f, minimo, Math.max(x(0), x(f.valor || 0)), i * alto + arriba)), i => marcas.attr('opacity', (f, j) => i < 0 || i === j ? 1 : 0.55));
		grupos.append('rect').attr('width', ancho).attr('height', alto).attr('fill', 'transparent').on('pointerenter pointerdown', (e, f) => mostrar(filas.indexOf(f)));
	}

	function etiquetaPeriodo(clave, periodo) {
		if (periodo === 'anio') return clave;
		const meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
		return periodo === 'mes_del_anio' ? meses[+clave - 1] : meses[+clave.slice(5) - 1] + ' ' + clave.slice(0, 4);
	}

	function tiempo(caja, t, minimo) {
		const ancho = caja.clientWidth, alto = 260, fuente = getComputedStyle(caja).fontFamily, filas = t.filas, enLinea = t.tipo === 'linea';
		const valores = filas.map(f => f.valor).filter(v => v !== null);
		const y = d3.scaleLinear([Math.min(0, d3.min(valores) || 0), d3.max(valores) || 1], [alto - 28, 14]).nice(5);
		const marcasY = y.ticks(5).filter(v => t.calculo !== 'conteo' || Number.isInteger(v));
		const izquierda = 10 + Math.max(...marcasY.map(v => anchoTexto(cifra(v, t.calculo, 0), fuente)));
		const x = d3.scaleBand(filas.map(f => f.clave), [izquierda, ancho - 6]).paddingInner(enLinea ? 0 : 0.25);
		const centro = f => x(f.clave) + x.bandwidth() / 2;
		const svg = lienzo(caja, ancho, alto, t.titulo);
		const ejeY = svg.append('g').selectAll('g').data(marcasY).join('g').attr('transform', v => `translate(0,${y(v)})`);
		ejeY.append('line').attr('x1', izquierda).attr('x2', ancho).attr('stroke', v => v === 0 ? '#94A3B8' : LINEA);
		ejeY.append('text').attr('x', izquierda - 6).attr('dy', '0.32em').attr('text-anchor', 'end').attr('fill', TEXTO).text(v => cifra(v, t.calculo, 0));
		const cabe = Math.max(1, Math.ceil(filas.length * (t.periodo === 'mes' ? 90 : 40) / (ancho - izquierda)));
		svg.append('g').selectAll('text').data(filas.filter((f, i) => i % cabe === 0)).join('text').attr('x', centro).attr('y', alto - 8).attr('fill', TEXTO)
			.attr('text-anchor', f => centro(f) < izquierda + 26 ? 'start' : centro(f) > ancho - 30 ? 'end' : 'middle').text(f => etiquetaPeriodo(f.clave, t.periodo));

		const guia = svg.append('line').attr('y1', 14).attr('y2', alto - 28).attr('stroke', '#94A3B8').attr('visibility', 'hidden');
		let resaltar;
		if (enLinea) {
			svg.append('path').datum(filas).attr('fill', 'none').attr('stroke', color()).attr('stroke-width', 2).attr('stroke-linejoin', 'round').attr('stroke-linecap', 'round')
				.attr('d', d3.line().defined(f => f.valor !== null).x(centro).y(f => y(f.valor)));
			// Un punto sin vecinos no forma línea: se marca para que no desaparezca
			const solo = (f, i) => f.valor !== null && (!filas[i - 1] || filas[i - 1].valor === null) && (!filas[i + 1] || filas[i + 1].valor === null);
			svg.append('g').selectAll('circle').data(filas.filter(solo)).join('circle').attr('cx', centro).attr('cy', f => y(f.valor)).attr('r', 4).attr('fill', color());
			const punto = svg.append('circle').attr('r', 5).attr('fill', color()).attr('stroke', FONDO).attr('stroke-width', 2).attr('visibility', 'hidden');
			resaltar = i => {
				const f = filas[i];
				guia.attr('visibility', f ? 'visible' : 'hidden');
				if (f) guia.attr('x1', centro(f)).attr('x2', centro(f));
				punto.attr('visibility', f && f.valor !== null ? 'visible' : 'hidden');
				if (f && f.valor !== null) punto.attr('cx', centro(f)).attr('cy', y(f.valor));
			};
		} else {
			const grosor = Math.min(24, x.bandwidth());
			const columna = f => {
				const a = y(0), b = y(f.valor), r = Math.min(4, grosor / 2, Math.abs(a - b)), s = b <= a ? 1 : -1, i = centro(f) - grosor / 2, d = i + grosor;
				return `M${i},${a}V${b + s * r}Q${i},${b} ${i + r},${b}H${d - r}Q${d},${b} ${d},${b + s * r}V${a}Z`;
			};
			const columnas = svg.append('g').selectAll('path').data(filas).join('path').attr('d', f => f.valor === null ? null : columna(f)).attr('fill', color());
			resaltar = i => columnas.attr('opacity', (f, j) => i < 0 || i === j ? 1 : 0.55);
		}
		const mostrar = detalle(caja, svg, filas.map(f => marcaDe(t, f, minimo, centro(f), f.valor === null ? alto - 40 : y(f.valor))), resaltar);
		svg.on('pointermove pointerdown', evento => {
			const px = d3.pointer(evento)[0];
			mostrar(Math.max(0, Math.min(filas.length - 1, Math.floor((px - izquierda) / x.step()))));
		});
	}

	function pedirMapa() {
		mapaPedido = mapaPedido || fetch(ajustes.mapa).then(r => { if (!r.ok) throw new Error('mapa'); return r.json(); }).catch(e => { mapaPedido = null; throw e; });
		return mapaPedido;
	}

	async function mapa(caja, t, minimo) {
		let geo;
		try { geo = await pedirMapa(); } catch (e) { caja.replaceChildren(nodo('p', { class: 'crea-tab-vacio' }, 'No se pudo cargar el mapa. Usa «Ver tabla» o recarga la página.')); return; }
		caja.replaceChildren();
		const ancho = caja.clientWidth, altoMapa = Math.min(440, Math.round(ancho * 0.66));
		const filas = new Map(t.filas.map(f => [f.clave, f]));
		const valores = t.filas.map(f => f.valor).filter(v => v !== null && v !== 0);
		const distintos = [...new Set(valores)].sort(d3.ascending), cuantos = Math.min(5, distintos.length), paleta = tonos(cuantos || 1);
		const cortes = distintos.length <= 5 ? distintos.slice(1) : [...new Set(d3.scaleQuantile(valores, d3.range(cuantos)).quantiles())];
		const clase = v => d3.bisectRight(cortes, v);
		const relleno = f => !f || !f.valor ? VACIO : paleta[clase(f.valor)];
		const proyeccion = d3.geoMercator().fitExtent([[4, 4], [ancho - 4, altoMapa - 4]], geo), trazo = d3.geoPath(proyeccion);

		const clases = d3.range(cortes.length + 1).map(i => valores.filter(v => clase(v) === i)).map((v, i) => v.length ? { tono: paleta[i], texto: d3.min(v) === d3.max(v) ? cifra(v[0], t.calculo, 0) : cifra(d3.min(v), t.calculo, 0) + ' a ' + cifra(d3.max(v), t.calculo, 0) } : null).filter(Boolean);
		if (valores.length < 32) clases.unshift({ tono: VACIO, texto: minimo ? (t.calculo === 'conteo' ? 'Menos de ' + minimo : 'Sin dato o con pocos registros') : t.calculo === 'conteo' ? 'Sin registros' : 'Cero o sin dato' });
		const fuente = getComputedStyle(caja).fontFamily;
		let cx = 0, cy = altoMapa + 18;
		clases.forEach(c => {
			const largo = 34 + anchoTexto(c.texto, fuente);
			if (cx + largo > ancho && cx > 0) { cx = 0; cy += 20; }
			c.x = cx; c.y = cy; cx += largo;
		});

		const svg = lienzo(caja, ancho, cy + 10, t.titulo);
		const entidades = svg.append('g').selectAll('path').data(geo.features).join('path').attr('d', trazo).attr('fill', d => relleno(filas.get(d.properties.c))).attr('stroke', FONDO).attr('stroke-width', 1);
		const leyenda = svg.append('g').selectAll('g').data(clases).join('g').attr('transform', c => `translate(${c.x},${c.y})`);
		leyenda.append('rect').attr('y', -10).attr('width', 12).attr('height', 12).attr('rx', 3).attr('fill', c => c.tono);
		leyenda.append('text').attr('x', 17).attr('fill', TEXTO).text(c => c.texto);
		const marcas = geo.features.map(d => { const [mx, my] = trazo.centroid(d); return marcaDe(t, filas.get(d.properties.c) || { nombre: d.properties.n, valor: null, casos: null }, minimo, mx, my); });
		const mostrar = detalle(caja, svg, marcas, i => {
			entidades.attr('stroke', (d, j) => i === j ? TINTA : FONDO).attr('stroke-width', (d, j) => i === j ? 1.5 : 1);
			if (i >= 0) entidades.filter((d, j) => i === j).raise();
		});
		entidades.on('pointerenter pointerdown', (evento, d) => mostrar(geo.features.indexOf(d)));
	}

	/** Imagen de la gráfica con su título y sus notas. */
	function imagen(tarjeta, t) {
		const svg = tarjeta.querySelector('svg');
		if (!svg) return;
		const ancho = +svg.getAttribute('width'), alto = +svg.getAttribute('height'), fuente = svg.getAttribute('font-family');
		const copia = svg.cloneNode(true), escala = 2, borde = 20;
		copia.querySelectorAll('[visibility="hidden"]').forEach(x => x.remove());
		const foto = new Image();
		foto.onload = () => {
			const lona = document.createElement('canvas'), c = lona.getContext('2d');
			const renglones = (texto, letra) => {
				c.font = letra;
				return texto.split(' ').reduce((lista, palabra) => {
					const junto = lista.length ? lista[lista.length - 1] + ' ' + palabra : palabra;
					if (lista.length && c.measureText(junto).width <= ancho) lista[lista.length - 1] = junto; else lista.push(palabra);
					return lista;
				}, []);
			};
			const titulo = renglones(t.titulo, '600 16px ' + fuente), notas = t.notas.flatMap(n => renglones(n, '11px ' + fuente));
			lona.width = (ancho + borde * 2) * escala;
			lona.height = (alto + borde * 2 + titulo.length * 22 + notas.length * 15 + 16) * escala;
			c.scale(escala, escala);
			c.fillStyle = FONDO; c.fillRect(0, 0, lona.width, lona.height);
			let y = borde + 14;
			c.fillStyle = TINTA; c.font = '600 16px ' + fuente; titulo.forEach(r => { c.fillText(r, borde, y); y += 22; });
			c.drawImage(foto, borde, y - 8, ancho, alto);
			y += alto + 10;
			c.fillStyle = TEXTO; c.font = '11px ' + fuente; notas.forEach(r => { c.fillText(r, borde, y); y += 15; });
			lona.toBlob(b => descargar(b, 'image/png', nombreArchivo(t.titulo, 'png')));
		};
		foto.onerror = () => window.alert('No se pudo crear la imagen. Usa el CSV o una captura de pantalla.');
		foto.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(copia));
	}

	// =========================================================
	// 4. TARJETAS
	// =========================================================

	function dibujar(caja, t, minimo) {
		caja.replaceChildren();
		const conDatos = t.filas && t.filas.some(f => t.tipo === 'cruzada' || f.valor !== null);
		if (!conDatos) { caja.append(nodo('p', { class: 'crea-tab-vacio' }, minimo ? 'No hay grupos con al menos ' + minimo + ' registros.' : 'No hay datos con estos filtros.')); return; }
		if (t.tipo === 'cruzada') caja.append(tabla(t, minimo));
		else if (!caja.clientWidth) return;
		else if (t.tipo === 'mapa') mapa(caja, t, minimo);
		else if (t.fecha) tiempo(caja, t, minimo);
		else barras(caja, t, minimo);
	}

	function tarjeta(t, minimo, descargas, comoTabla) {
		const cuerpo = nodo('div', { class: 'crea-tab-cuerpo' });
		const caja = nodo('section', { class: 'crea-tab-tarjeta crea-tab-' + t.ancho, 'aria-label': t.titulo }, nodo('h3', {}, t.titulo), cuerpo);
		if (t.error) { cuerpo.append(nodo('p', { class: 'crea-tab-vacio' }, t.error)); return { caja, pintar() {} }; }

		if (t.tipo === 'indicador') {
			cuerpo.append(nodo('p', { class: 'crea-tab-cifra' }, cifra(t.valor, t.calculo, minimo)));
			if (t.calculo !== 'conteo' && t.casos) cuerpo.append(nodo('p', { class: 'crea-tab-casos' }, entero.format(t.casos) + ' registros'));
		}
		const grafica = t.tipo === 'barras' || t.tipo === 'linea' || t.tipo === 'mapa';
		const pintar = () => {
			if (t.tipo === 'indicador') return;
			if (grafica && comoTabla.has(t.id)) cuerpo.replaceChildren(tabla(t, minimo)); else dibujar(cuerpo, t, minimo);
		};
		if (t.notas.length) caja.append(nodo('p', { class: 'crea-tab-notas' }, t.notas.join(' ')));

		const botones = [];
		const hay = t.filas && t.filas.length;
		if (grafica && hay) {
			const cambiar = nodo('button', { type: 'button', 'aria-pressed': comoTabla.has(t.id) ? 'true' : 'false', onclick: () => {
				if (!comoTabla.delete(t.id)) comoTabla.add(t.id);
				cambiar.setAttribute('aria-pressed', comoTabla.has(t.id) ? 'true' : 'false');
				png && (png.disabled = comoTabla.has(t.id));
				pintar();
			} }, 'Ver tabla');
			botones.push(cambiar);
		}
		const png = grafica && hay && descargas ? nodo('button', { type: 'button', disabled: comoTabla.has(t.id), onclick: () => imagen(caja, t) }, 'Imagen') : null;
		if (descargas && (hay || t.tipo === 'indicador')) botones.push(...(png ? [png] : []), nodo('button', { type: 'button', onclick: () => descargar(csv(t, minimo), 'text/csv;charset=utf-8', nombreArchivo(t.titulo, 'csv')) }, 'CSV'));
		if (botones.length) caja.append(nodo('div', { class: 'crea-tab-botones' }, ...botones));
		return { caja, pintar };
	}

	// =========================================================
	// 5. TABLERO
	// =========================================================

	/**
	 * Monta un tablero dentro de un elemento.
	 *
	 * @param {HTMLElement} raiz
	 * @param {Object} opciones pedir(filtros) => Promise con los datos; descargas.
	 * @returns {Object} actualizar(): vuelve a pedir los datos.
	 */
	function montar(raiz, opciones) {
		const barra = nodo('div', { class: 'crea-tab-filtros', role: 'group', 'aria-label': 'Filtros' });
		const estado = nodo('p', { class: 'crea-tab-estado', role: 'status' }, 'Cargando…');
		const rejilla = nodo('div', { class: 'crea-tab-rejilla' });
		raiz.append(barra, estado, rejilla);
		const filtros = {}, comoTabla = new Set();
		let turno = 0, tarjetas = [], anchoPrevio = 0;

		function selector(nombre, clave, lista, textoTodos, desactivado) {
			const id = 'crea-f-' + Math.random().toString(36).slice(2);
			const campo = nodo('select', { id, disabled: desactivado, onchange: () => {
				if (campo.value === '') delete filtros[clave]; else filtros[clave] = campo.value;
				if (clave === 'anio' && !filtros.anio) delete filtros.mes;
				actualizar();
			} }, nodo('option', { value: '' }, textoTodos), ...lista.map(o => nodo('option', { value: o.valor }, o.texto)));
			// Un filtro que ya no se ofrece no se quita en silencio: las cifras siguen filtradas
			if (filtros[clave] && !lista.some(o => o.valor === filtros[clave])) campo.append(nodo('option', { value: filtros[clave] }, filtros[clave]));
			campo.value = filtros[clave] || '';
			return nodo('div', { class: 'crea-tab-filtro' }, nodo('label', { for: id }, nombre), campo);
		}

		function pintarFiltros(f) {
			const activo = document.activeElement && barra.contains(document.activeElement) ? [...barra.querySelectorAll('select, button')].indexOf(document.activeElement) : -1;
			const campos = [];
			if (f.fecha) {
				const meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
				campos.push(selector('Año (' + f.fecha + ')', 'anio', f.anios.map(a => ({ valor: a, texto: a })), 'Todos'),
					selector('Mes', 'mes', meses.map((m, i) => ({ valor: String(i + 1).padStart(2, '0'), texto: m })), 'Todos', !filtros.anio));
			}
			f.variables.forEach(v => campos.push(selector(v.nombre, 'v' + v.id, v.opciones, 'Todos')));
			if (campos.length) campos.push(nodo('button', { type: 'button', class: 'crea-tab-quitar', disabled: !Object.keys(filtros).length, onclick: () => { Object.keys(filtros).forEach(k => delete filtros[k]); actualizar(); } }, 'Quitar filtros'));
			barra.replaceChildren(...campos);
			barra.hidden = !campos.length;
			const elementos = barra.querySelectorAll('select, button');
			if (activo >= 0 && elementos[activo]) elementos[activo].focus();
		}

		async function actualizar() {
			const mio = ++turno;
			raiz.setAttribute('aria-busy', 'true');
			try {
				const datos = await opciones.pedir({ ...filtros });
				if (mio !== turno) return;
				pintarFiltros(datos.filtros);
				if (datos.oculto) {
					estado.textContent = 'Hay menos de ' + datos.minimo + ' registros con estos filtros. No se muestran para proteger a las personas.';
					rejilla.replaceChildren(); tarjetas = [];
					return;
				}
				estado.textContent = entero.format(datos.total) + (datos.total === 1 ? ' registro' : ' registros') + (Object.keys(filtros).length ? ' con estos filtros' : '') + '.'
					+ (datos.minimo ? ' Las cifras se redondean a múltiplos de ' + datos.minimo + ' y las menores no se muestran, para proteger a las personas: por eso los totales pueden no coincidir.' : '');
				tarjetas = datos.tarjetas.map(t => tarjeta(t, datos.minimo, opciones.descargas, comoTabla));
				rejilla.replaceChildren(...tarjetas.map(t => t.caja));
				tarjetas.forEach(t => t.pintar());
			} catch (error) {
				if (mio !== turno) return;
				// Las gráficas anteriores no corresponden a los filtros elegidos
				rejilla.replaceChildren(); tarjetas = [];
				estado.replaceChildren((error && error.mensaje) || 'No se pudieron cargar los datos. Revisa tu conexión.', ' ', nodo('button', { type: 'button', onclick: actualizar }, 'Reintentar'));
			} finally {
				if (mio === turno) raiz.removeAttribute('aria-busy');
			}
		}

		let espera = 0;
		new ResizeObserver(() => {
			if (rejilla.clientWidth === anchoPrevio) return;
			anchoPrevio = rejilla.clientWidth;
			cancelAnimationFrame(espera);
			espera = requestAnimationFrame(() => tarjetas.forEach(t => t.pintar()));
		}).observe(rejilla);

		actualizar();
		return { actualizar };
	}

	/**
	 * Envía una petición a WordPress y devuelve sus datos, o lanza un error con `mensaje`.
	 */
	async function pedir(datos) {
		const respuesta = await fetch(ajustes.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(datos) });
		let json = null;
		try { json = await respuesta.json(); } catch (e) { /* Sin JSON, se usa el mensaje general */ }
		if (json && json.success) return json.data;
		const mensaje = json && json.data ? json.data : null;
		throw Object.assign(new Error('respuesta'), { mensaje: Array.isArray(mensaje) ? mensaje.join(' ') : typeof mensaje === 'string' ? mensaje : null, lista: Array.isArray(mensaje) ? mensaje : null });
	}

	function iniciar() {
		document.querySelectorAll('.crea-tablero[data-tablero]').forEach(raiz => {
			montar(raiz, {
				descargas: raiz.dataset.descargas === '1',
				pedir: filtros => pedir({ action: 'crea_tablero_datos', tablero: raiz.dataset.tablero, security: raiz.dataset.token, filtros: JSON.stringify(filtros) })
			});
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();

	return { montar, pedir, nodo };
})();
