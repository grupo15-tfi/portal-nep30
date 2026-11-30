/**
 * #156: mapa de sedes y «sede más cercana» en el Inicio (la geolocalización, a la vista desde la portada).
 * Usa los mismos datos que la página de sedes (HU03, #48/#49):
 *   GET sedes.datos    → [{id, nombre, tipo, direccion, localidad, latitud, longitud, cursos}]
 *   GET sedes.cercanas → ?lat=..&lng=.. → {origen: {lat, lng}, sedes: [{id, nombre, distancia_km}]}
 * La ubicación no se guarda (Ley 25.326): solo viaja en el pedido.
 * En el celular el mapa no se arrastra con un dedo (así la página se puede seguir desplazando);
 * se acerca con los botones + y −.
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const raiz = document.getElementById('mapa-inicio');
if (raiz) iniciar(raiz);

function iniciar(raiz) {
    const url = raiz.dataset;
    const boton = document.getElementById('inicio-ubicacion');
    const resultado = document.getElementById('inicio-resultado');
    const marcadores = new Map();
    let origen = null;

    const tactil = window.matchMedia('(pointer: coarse)').matches;
    const mapa = L.map(raiz, { scrollWheelZoom: false, dragging: !tactil, tap: false }).setView([-26.1775, -58.1781], 13);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">colaboradores de OpenStreetMap</a>',
    }).addTo(mapa);
    mapa.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');

    cargarSedes();

    if ('geolocation' in navigator) {
        boton.hidden = false;
        boton.addEventListener('click', ubicar);
    }

    async function cargarSedes() {
        try {
            const sedes = await pedir(url.urlDatos);
            const puntos = [];
            for (const sede of sedes) {
                const tipo = sede.tipo === 'central' ? 'central' : 'sede';
                const m = L.marker([sede.latitud, sede.longitud], { icon: icono(tipo), tipo, title: sede.nombre, alt: sede.nombre, keyboard: true })
                    .bindPopup(() => ficha(sede), { maxWidth: 260 })
                    .addTo(mapa);
                marcadores.set(sede.id, m);
                puntos.push([sede.latitud, sede.longitud]);
            }
            if (puntos.length > 1) mapa.fitBounds(puntos, { padding: [30, 30], maxZoom: 15 });
        } catch {
            avisar('No pudimos cargar el mapa. Podés ver la lista en «Ver todas las sedes».');
        }
    }

    function ubicar() {
        avisar('Buscando tu ubicación…');
        boton.disabled = true;
        navigator.geolocation.getCurrentPosition(
            async (pos) => {
                try {
                    const r = await pedir(`${url.urlCercanas}?${new URLSearchParams({ lat: pos.coords.latitude.toFixed(6), lng: pos.coords.longitude.toFixed(6) })}`);
                    mostrar(r);
                } catch {
                    avisar('No pudimos buscar en este momento. Probá de nuevo en un rato.');
                } finally {
                    boton.disabled = false;
                }
            },
            () => {
                boton.disabled = false;
                avisar('No pudimos usar tu ubicación (no diste permiso o no se encontró). En «Ver todas las sedes» podés buscar por dirección.');
            },
            { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 },
        );
    }

    function mostrar({ origen: o, sedes }) {
        if (!sedes.length) return avisar('No hay sedes cargadas para comparar.');
        const cercana = sedes[0];

        origen?.remove();
        origen = L.circleMarker([o.lat, o.lng], { radius: 9, color: '#FFFFFF', weight: 3, fillColor: '#2F6FD6', fillOpacity: 1 })
            .addTo(mapa).bindTooltip('Vos estás acá', { direction: 'top', permanent: true });

        marcadores.forEach((m, id) => m.setIcon(icono(id === cercana.id ? 'cercana' : m.options.tipo)));
        const m = marcadores.get(cercana.id);
        if (m) {
            mapa.fitBounds([[o.lat, o.lng], m.getLatLng()], { padding: [50, 50], maxZoom: 16 });
        }

        // Resultado armado con nodos (textContent): no se inserta HTML de los datos
        resultado.replaceChildren();
        const p = document.createElement('p');
        p.className = 'm-0';
        p.append('Tu sede más cercana es ');
        const b = document.createElement('strong');
        b.textContent = cercana.nombre;
        p.append(b, `, a ${km(cercana.distancia_km)} en línea recta.`);
        const a = document.createElement('a');
        a.href = `${url.urlOferta}?sede=${cercana.id}`;
        a.textContent = 'Ver los cursos de esa sede →';
        a.className = 'mt-2 inline-block font-bold text-white underline';
        resultado.append(p, a);
    }

    function avisar(texto) {
        resultado.textContent = texto;
    }
}

async function pedir(direccion) {
    const r = await fetch(direccion, { headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    return r.json();
}

function km(valor) {
    return `${Number(valor).toLocaleString('es-AR', { maximumFractionDigits: 1 })} km`;
}

/** Gota azul (sede o anexo), más grande (central) o verde (la más cercana): el mismo dibujo que en Sedes */
function icono(clase) {
    const color = clase === 'cercana' ? '#24693F' : '#23358C';
    const [w, h] = clase === 'central' || clase === 'cercana' ? [36, 48] : [30, 40];
    return L.divIcon({
        className: `marcador-sede marcador-${clase}`,
        html: `<svg width="${w}" height="${h}" viewBox="0 0 30 40" aria-hidden="true"><path d="M15 1C7.3 1 1 7.2 1 14.9 1 25.3 15 39 15 39s14-13.7 14-24.1C29 7.2 22.7 1 15 1z" fill="${color}" stroke="#fff" stroke-width="2"/><circle cx="15" cy="15" r="5.5" fill="#fff"/></svg>`,
        iconSize: [w, h],
        iconAnchor: [w / 2, h - 1],
        popupAnchor: [0, -(h - 8)],
    });
}

function ficha(sede) {
    const div = document.createElement('div');
    const t = document.createElement('strong');
    t.className = 'block text-base';
    t.textContent = sede.nombre;
    const d = document.createElement('p');
    d.className = 'm-0';
    d.textContent = [sede.direccion, sede.localidad].filter(Boolean).join(', ');
    const c = document.createElement('p');
    c.className = 'm-0';
    c.textContent = sede.cursos.length === 1 ? '1 curso este año' : `${sede.cursos.length} cursos este año`;
    const a = document.createElement('a');
    a.href = `${document.getElementById('mapa-inicio').dataset.urlOferta}?sede=${sede.id}`;
    a.textContent = 'Ver la oferta de esta sede';
    a.className = 'mt-1 inline-block font-semibold';
    div.append(t, d, c, a);
    return div;
}
