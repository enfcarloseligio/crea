/**
 * Ruta del archivo: wp-content/plugins/crea/admin/assets/js/crea-importar.js
 *
 * Lee un CSV o Excel en el navegador, propone a qué variable va cada columna y envía los renglones por
 * partes: primero para revisarlos y después para guardarlos.
 */
document.addEventListener('DOMContentLoaded', function() {
    const zona = document.getElementById('crea-importador');
    if (!zona) return;

    const POR_PARTE = 200;
    const ERRORES_VISIBLES = 100;
    const $ = id => document.getElementById(id);
    const variables = JSON.parse(zona.dataset.variables);
    const simple = t => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();

    let libro = null, columnas = [], renglones = [], nombre = '';

    // ------------------------------------------------------------
    // 1. LECTURA
    // ------------------------------------------------------------
    $('crea-archivo').addEventListener('change', async function() {
        const archivo = this.files[0];
        $('crea-paso-columnas').hidden = true;
        $('crea-resultado').textContent = '';
        if (!archivo) return;
        nombre = archivo.name;
        try {
            const datos = await archivo.arrayBuffer();
            if (/\.csv$/i.test(nombre)) {
                // Excel suele guardar los CSV en Windows-1252; si no es UTF-8 válido, se lee así
                let texto;
                try { texto = new TextDecoder('utf-8', { fatal: true }).decode(datos); } catch (err) { texto = new TextDecoder('windows-1252').decode(datos); }
                // Con raw no se interpretan fechas ni números: 05/11/2026 se leería como 11 de mayo
                libro = XLSX.read(texto, { type: 'string', raw: true });
            } else {
                libro = XLSX.read(datos, { cellDates: true });
            }
        } catch (err) {
            avisar('No se pudo leer el archivo. Revisa que sea un CSV o Excel sin contraseña.', true);
            return;
        }
        $('crea-hoja').replaceChildren(...libro.SheetNames.map(h => new Option(h, h)));
        $('crea-hoja-grupo').hidden = libro.SheetNames.length < 2;
        leerHoja();
    });
    $('crea-hoja').addEventListener('change', leerHoja);

    function comoTexto(v) {
        if (v === null || v === undefined) return '';
        if (v instanceof Date) {
            const iso = v.toISOString();
            // Excel guarda una hora sola como fecha de 1899 o 1900
            return v.getUTCFullYear() < 1901 ? iso.slice(11, 19) : (iso.slice(11, 19) === '00:00:00' ? iso.slice(0, 10) : iso.slice(0, 19));
        }
        return String(v).trim();
    }

    function leerHoja() {
        const filas = XLSX.utils.sheet_to_json(libro.Sheets[$('crea-hoja').value], { header: 1, raw: true, defval: '', blankrows: true, UTC: true });
        const inicio = filas.findIndex(f => f.some(c => comoTexto(c) !== ''));
        if (inicio < 0 || filas.length < inicio + 2) { avisar('La hoja no tiene renglones.', true); return; }

        columnas = filas[inicio].map((c, i) => comoTexto(c) || `Columna ${i + 1}`);
        // El número de renglón es el que se ve en Excel
        renglones = filas.slice(inicio + 1).map((f, i) => ({ n: inicio + i + 2, c: columnas.map((_, j) => comoTexto(f[j])) })).filter(r => r.c.some(v => v !== ''));

        const usadas = new Set();
        $('crea-columnas').tBodies[0].replaceChildren(...columnas.map((columna, i) => {
            const elegida = variables.find(v => !usadas.has(v.field_slug) && (simple(v.field_name) === simple(columna) || simple(v.field_slug) === simple(columna)));
            if (elegida) usadas.add(elegida.field_slug);
            const lista = document.createElement('select');
            lista.dataset.columna = i;
            lista.setAttribute('aria-label', `Variable para ${columna}`);
            lista.append(new Option('No importar', ''), ...variables.map(v => new Option(v.field_name + (v.is_required === '1' ? ' *' : ''), v.field_slug)));
            lista.value = elegida ? elegida.field_slug : '';
            lista.addEventListener('change', cambiaron);
            const fila = document.createElement('tr');
            const ejemplo = renglones.find(r => r.c[i] !== '');
            [columna, ejemplo ? ejemplo.c[i].slice(0, 60) : '(vacía)'].forEach(t => { const td = document.createElement('td'); td.textContent = t; fila.append(td); });
            const td = document.createElement('td'); td.append(lista); fila.append(td);
            return fila;
        }));
        $('crea-paso-columnas').hidden = false;
        cambiaron();
        avisar(`${renglones.length.toLocaleString('es-MX')} renglones leídos de «${nombre}».`);
    }

    function mapa() {
        return [...$('crea-columnas').querySelectorAll('select')].filter(s => s.value).map(s => ({ i: Number(s.dataset.columna), slug: s.value }));
    }

    // Un cambio en las columnas u opciones obliga a revisar otra vez
    function cambiaron() {
        const elegidas = mapa().map(m => m.slug);
        const repetidas = elegidas.filter((s, i) => elegidas.indexOf(s) !== i);
        const nombreDe = s => variables.find(v => v.field_slug === s).field_name;
        const faltan = variables.filter(v => !elegidas.includes(v.field_slug)).map(v => v.field_name + (v.is_required === '1' ? ' (obligatoria)' : ''));
        $('crea-sin-columna').textContent = repetidas.length ? `Hay dos columnas para la misma variable: ${[...new Set(repetidas)].map(nombreDe).join(', ')}.` : (faltan.length ? `Variables sin columna: ${faltan.join(', ')}.` : 'Todas las variables tienen columna.');
        const anterior = $('crea-clave').value;
        $('crea-clave').replaceChildren(new Option('Ninguno', ''), ...elegidas.filter(s => ['text_short', 'num_discrete'].includes(variables.find(v => v.field_slug === s).field_type)).map(s => new Option(nombreDe(s), s)));
        $('crea-clave').value = [...$('crea-clave').options].some(o => o.value === anterior) ? anterior : '';
        $('crea-revisar').disabled = !elegidas.length || repetidas.length > 0;
        $('crea-importar').disabled = true;
    }
    ['crea-clave', 'crea-con-errores'].forEach(id => $(id).addEventListener('change', () => { $('crea-importar').disabled = true; }));

    // ------------------------------------------------------------
    // 2. ENVÍO
    // ------------------------------------------------------------
    async function pedir(accion, datos) {
        const cuerpo = new FormData();
        Object.entries({ action: accion, security: crea_ajax_obj.nonce, base_id: zona.dataset.base, ...datos }).forEach(([k, v]) => cuerpo.append(k, v));
        const respuesta = await fetch(crea_ajax_obj.ajax_url, { method: 'POST', body: cuerpo, credentials: 'same-origin' });
        let json;
        try { json = await respuesta.json(); } catch (err) { throw new Error('El servidor no respondió bien. Recarga la página e inténtalo de nuevo.'); }
        if (!json.success) throw new Error(typeof json.data === 'string' ? json.data : 'La petición fue rechazada.');
        return json.data;
    }

    async function recorrer(lote) {
        const columnasElegidas = mapa(), clave = $('crea-clave').value;
        const total = { guardadas: 0, por_revisar: 0, omitidas: [], errores: {}, leidas: 0 };
        const vistas = new Set(), pendientes = [];
        for (const r of renglones) {
            const v = Object.fromEntries(columnasElegidas.map(m => [m.slug, r.c[m.i]]));
            // Folios repetidos dentro del mismo archivo: al revisar, el servidor aún no los tiene guardados
            if (clave && v[clave] !== '') {
                if (vistas.has(v[clave])) { total.omitidas.push(r.n); continue; }
                vistas.add(v[clave]);
            }
            pendientes.push({ n: r.n, v });
        }
        $('crea-avance').hidden = false;
        for (let i = 0; i < pendientes.length; i += POR_PARTE) {
            const parte = pendientes.slice(i, i + POR_PARTE);
            const d = await pedir('crea_importar_parte', { lote, clave, con_errores: $('crea-con-errores').checked ? 1 : '', filas: JSON.stringify(parte) });
            total.guardadas += d.guardadas; total.por_revisar += d.por_revisar; total.omitidas.push(...d.omitidas);
            Object.assign(total.errores, Array.isArray(d.errores) ? {} : d.errores);
            total.leidas = i + parte.length;
            $('crea-avance').value = 100 * total.leidas / pendientes.length;
        }
        return total;
    }

    function ocupado(si) {
        zona.querySelectorAll('button, select, input').forEach(c => { c.disabled = si; });
        if (!si) { $('crea-avance').hidden = true; $('crea-avance').value = 0; }
    }

    $('crea-revisar').addEventListener('click', async function() {
        ocupado(true);
        let total = null;
        try { total = await recorrer(0); } catch (err) { avisar(err.message, true); }
        ocupado(false);
        if (!total) { $('crea-importar').disabled = true; return; }
        mostrar(total, false);
        $('crea-importar').disabled = total.guardadas + total.por_revisar === 0;
    });

    $('crea-importar').addEventListener('click', async function() {
        ocupado(true);
        let lote = 0;
        try {
            lote = (await pedir('crea_importar_iniciar', { archivo: nombre })).lote;
            mostrar(await recorrer(lote), true);
        } catch (err) {
            avisar(err.message + (lote ? ' Lo guardado antes del error aparece en «Importaciones anteriores» y se puede deshacer.' : ''), true);
        }
        ocupado(false);
        $('crea-importar').disabled = true;
    });

    document.querySelectorAll('.crea-deshacer').forEach(boton => boton.addEventListener('click', async function() {
        if (!confirm(`Se eliminarán los registros de esta importación (hasta ${this.dataset.total}). Los que alguien ya corrigió se conservan. ¿Continuar?`)) return;
        this.disabled = true;
        try {
            const d = await pedir('crea_importar_deshacer', { lote: this.dataset.lote });
            alert(`Se eliminaron ${d.borrados} registros.` + (d.conservados ? ` Se conservaron ${d.conservados} que ya se habían corregido.` : ''));
            window.location.reload();
        } catch (err) { alert(err.message); this.disabled = false; }
    }));

    // ------------------------------------------------------------
    // 3. RESULTADO
    // ------------------------------------------------------------
    function avisar(texto, error) {
        const p = document.createElement('p');
        p.textContent = texto;
        if (error) p.style.color = '#B91C1C';
        $('crea-resultado').replaceChildren(p);
    }

    function mostrar(total, guardado) {
        const filas = Object.entries(total.errores);
        const n = v => v.toLocaleString('es-MX');
        const partes = [];
        const titulo = document.createElement('h4');
        titulo.textContent = guardado ? 'Importación terminada' : 'Revisión terminada: todavía no se guarda nada';
        partes.push(titulo);

        const lista = document.createElement('ul');
        const con = $('crea-con-errores').checked;
        [[total.guardadas, guardado ? 'registros guardados sin errores' : 'renglones listos para importar'],
            [total.por_revisar, guardado ? 'guardados y marcados «por revisar»' : 'se importarán marcados «por revisar»'],
            [con ? 0 : filas.length, guardado ? 'renglones con errores que no se importaron' : 'renglones con errores que no se importarán'],
            [total.omitidas.length, 'renglones omitidos porque su folio ya existe o se repite']
        ].filter(([v], i) => v || i === 0).forEach(([v, t]) => { const li = document.createElement('li'); li.textContent = `${n(v)} ${t}`; lista.append(li); });
        partes.push(lista);

        if (filas.length) {
            const cuenta = {};
            filas.forEach(([, e]) => Object.entries(e).forEach(([c, m]) => { const k = `${c}: ${m.replace(/«[^»]*»|: [^:]*\.$/g, '').replace(/\d+/g, '#')}`; cuenta[k] = (cuenta[k] || 0) + 1; }));
            const resumen = document.createElement('details');
            const s = document.createElement('summary'); s.textContent = `Ver los ${n(filas.length)} renglones con errores`; resumen.append(s);
            const u = document.createElement('ul');
            Object.entries(cuenta).sort((a, b) => b[1] - a[1]).slice(0, 30).forEach(([k, v]) => { const li = document.createElement('li'); li.textContent = `${n(v)} · ${k}`; u.append(li); });
            resumen.append(u);
            const tabla = document.createElement('table'); tabla.className = 'widefat striped';
            filas.slice(0, ERRORES_VISIBLES).forEach(([r, e]) => { const tr = tabla.insertRow(); tr.insertCell().textContent = `Renglón ${r}`; tr.insertCell().textContent = Object.entries(e).map(([c, m]) => `${c}: ${m}`).join(' '); });
            resumen.append(tabla);
            if (filas.length > ERRORES_VISIBLES) { const p = document.createElement('p'); p.textContent = `Se muestran los primeros ${ERRORES_VISIBLES}. Descarga la lista completa.`; resumen.append(p); }
            const boton = document.createElement('button'); boton.type = 'button'; boton.className = 'button'; boton.textContent = 'Descargar errores (Excel)';
            boton.addEventListener('click', () => {
                const hoja = XLSX.utils.aoa_to_sheet([['Problema', 'Renglón', ...columnas], ...filas.map(([r, e]) => [Object.entries(e).map(([c, m]) => `${c}: ${m}`).join('\n'), Number(r), ...renglones.find(x => x.n === Number(r)).c])]);
                const nuevo = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(nuevo, hoja, 'Errores'); XLSX.writeFile(nuevo, 'errores_importacion.xlsx');
            });
            partes.push(resumen, boton);
        }
        if (guardado) {
            const p = document.createElement('p'); const a = document.createElement('a'); a.href = window.location.href; a.textContent = 'Recargar la página'; p.append(a, ' para ver la importación en la lista y poder deshacerla.'); partes.push(p);
        }
        $('crea-resultado').replaceChildren(...partes);
    }
});
