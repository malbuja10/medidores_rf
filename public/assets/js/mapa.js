/* Mapa de medidores RF (Leaflet) */
(function () {
    'use strict';

    var COLORES = { ok: '#16a34a', mal: '#dc2626', inactivo: '#9ca3af' };
    var REFRESCO_MS = 5 * 60 * 1000; // recargar datos cada 5 minutos

    var div = document.getElementById('mapa');
    var centro = JSON.parse(div.dataset.centro);
    var mapa = L.map('mapa', { preferCanvas: true }).setView([centro.lat, centro.lon], centro.zoom);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    }).addTo(mapa);

    var capaActivos = L.featureGroup().addTo(mapa);
    var capaInactivos = L.featureGroup();
    var marcadores = {};
    var primeraCarga = true;

    var chkInactivos = document.getElementById('ver-inactivos');
    var txtEstado = document.getElementById('estado-mapa');

    function esc(t) {
        var d = document.createElement('div');
        d.textContent = t == null ? '' : String(t);
        return d.innerHTML;
    }

    function formatoKwh(v) {
        if (v == null) return '—';
        return v.toLocaleString('es', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    }

    function popup(m) {
        var lectura = m.fecha
            ? '<b>' + formatoKwh(m.kwh) + ' kWh</b><br><small>' + esc(m.fecha) + '</small>'
            : '<i>Sin lecturas registradas</i>';
        return '<div class="popup-medidor">' +
            '<div class="popup-titulo">Medidor ' + esc(m.numero) + '</div>' +
            '<table>' +
            '<tr><th>Número</th><td>' + esc(m.numero) + '</td></tr>' +
            '<tr><th>Marca</th><td>' + esc(m.marca) + '</td></tr>' +
            '<tr><th>Última lectura</th><td>' + lectura + '</td></tr>' +
            (m.estado === 'inactivo' ? '<tr><th>Estado</th><td>inactivo</td></tr>' : '') +
            '</table>' +
            '<a href="consumos.php?numero=' + encodeURIComponent(m.numero) + '">Ver historial →</a>' +
            '</div>';
    }

    function cargar() {
        txtEstado.textContent = 'Cargando…';
        fetch('api/mapa.php', { cache: 'no-store' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(dibujar)
            .catch(function (e) {
                txtEstado.textContent = 'No se pudieron cargar los medidores (' + e.message + ').';
            });
    }

    function dibujar(datos) {
        capaActivos.clearLayers();
        capaInactivos.clearLayers();
        marcadores = {};
        var cnt = { ok: 0, mal: 0, inactivo: 0 };
        var lista = document.getElementById('lista-medidores');
        lista.innerHTML = '';

        datos.medidores.forEach(function (m) {
            var tipo = m.estado === 'inactivo' ? 'inactivo' : (m.reciente ? 'ok' : 'mal');
            cnt[tipo]++;
            var mk = L.circleMarker([m.lat, m.lon], {
                radius: 8,
                color: '#ffffff',
                weight: 2,
                fillColor: COLORES[tipo],
                fillOpacity: 0.95
            }).bindPopup(popup(m))
              .bindTooltip(esc(m.numero), { direction: 'top', offset: [0, -6] });
            (tipo === 'inactivo' ? capaInactivos : capaActivos).addLayer(mk);
            marcadores[m.numero.toLowerCase()] = { mk: mk, tipo: tipo };

            var op = document.createElement('option');
            op.value = m.numero;
            lista.appendChild(op);
        });

        document.getElementById('cnt-ok').textContent = cnt.ok;
        document.getElementById('cnt-mal').textContent = cnt.mal;
        document.getElementById('cnt-inactivo').textContent = cnt.inactivo;
        txtEstado.textContent = datos.medidores.length + ' medidores con coordenadas · actualizado ' + datos.generado;

        if (primeraCarga) {
            primeraCarga = false;
            var limites = capaActivos.getBounds();
            if (chkInactivos.checked) limites.extend(capaInactivos.getBounds());
            if (limites.isValid()) mapa.fitBounds(limites, { padding: [30, 30], maxZoom: 17 });
        }
    }

    chkInactivos.addEventListener('change', function () {
        if (chkInactivos.checked) capaInactivos.addTo(mapa);
        else mapa.removeLayer(capaInactivos);
    });

    function buscar() {
        var t = document.getElementById('buscar-medidor').value.trim().toLowerCase();
        if (!t) return;
        var e = marcadores[t];
        if (!e) {
            alert('No se encontró el medidor "' + t + '" con coordenadas.');
            return;
        }
        if (e.tipo === 'inactivo' && !chkInactivos.checked) {
            chkInactivos.checked = true;
            capaInactivos.addTo(mapa);
        }
        mapa.setView(e.mk.getLatLng(), Math.max(mapa.getZoom(), 17));
        e.mk.openPopup();
    }

    document.getElementById('btn-buscar').addEventListener('click', buscar);
    document.getElementById('buscar-medidor').addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); buscar(); }
    });
    document.getElementById('btn-actualizar').addEventListener('click', cargar);

    cargar();
    setInterval(cargar, REFRESCO_MS);
})();
