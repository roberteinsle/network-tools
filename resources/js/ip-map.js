//
// Karte des Werkzeugs IP-Info: Leaflet mit OpenStreetMap-Kacheln (kein API-Schlüssel nötig).
// Wird von der Blade-Ansicht über window.NetworkToolsIpMap(element, punkte) aufgerufen.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

window.NetworkToolsIpMap = (element, points) => {
    if (element._ipMap) {
        element._ipMap.remove();
    }

    const map = L.map(element, { scrollWheelZoom: false });
    element._ipMap = map;

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>-Mitwirkende',
    }).addTo(map);

    // Als Element statt als Text: Leaflet würde Text als HTML einfügen (Ortsname kommt von ipinfo.io)
    const tooltip = (text) => {
        const span = document.createElement('span');
        span.textContent = text;
        return span;
    };

    const markers = points.map((p) =>
        L.circleMarker([p.lat, p.lng], { radius: 9, weight: 2, color: '#d97706', fillColor: '#f59e0b', fillOpacity: 0.6 })
            .bindTooltip(tooltip(p.label))
            .addTo(map),
    );

    if (markers.length === 1) {
        map.setView([points[0].lat, points[0].lng], 10);
    } else {
        map.fitBounds(L.featureGroup(markers).getBounds(), { padding: [30, 30], maxZoom: 10 });
    }
};

document.dispatchEvent(new Event('network-tools:ip-map'));
