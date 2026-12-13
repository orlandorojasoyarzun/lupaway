// The map of the home page: it asks the server for the approved places inside the window the person looks at, each
// time the window changes, and draws them. Leaflet, fetch and the document come from outside, so the behaviour can be
// checked without a browser (see tests/js).

import { PIN } from './pin.js';

const clamp = (value, limit) => Math.min(limit, Math.max(-limit, value));

// What the person reads when they touch a place. It is built with text and never with markup: the name was written
// by a stranger.
function popupOf(document, place) {
    const root = document.createElement('div');

    const name = document.createElement('strong');
    name.textContent = place.name;

    const type = document.createElement('p');
    type.textContent = place.type_label;

    root.append(name, type);

    if (place.services.length > 0) {
        const services = document.createElement('p');
        services.textContent = place.services.join(', ');
        root.append(services);
    }

    return root;
}

export function setUpPlacesMap({ root, element, status, L, fetch, document, options }) {
    // Without Leaflet the panel stays hidden: nobody is shown an empty box.
    if (!L) {
        return;
    }

    root.hidden = false;

    const map = L.map(element);

    L.tileLayer(options.tiles, { attribution: options.attribution, maxZoom: options.maxZoom }).addTo(map);
    map.setView(options.center, options.zoom);

    // All the markers live in one group, so the places of the last window are cleared together.
    const markers = L.layerGroup().addTo(map);

    const icon = L.divIcon({ html: PIN, className: 'lupaway-pin', iconSize: [32, 42], iconAnchor: [16, 42], popupAnchor: [0, -40] });

    const draw = (places) => {
        markers.clearLayers();

        for (const place of places) {
            L.marker([place.latitude, place.longitude], { title: place.name, keyboard: true, icon })
                .bindPopup(popupOf(document, place))
                .addTo(markers);
        }
    };

    const addressOf = () => {
        const bounds = map.getBounds();

        // Zoomed out, Leaflet shows the world repeated and its edges go past what exists.
        return `${options.endpoint}?${new URLSearchParams({
            south: clamp(bounds.getSouth(), 90),
            west: clamp(bounds.getWest(), 180),
            north: clamp(bounds.getNorth(), 90),
            east: clamp(bounds.getEast(), 180),
        })}`;
    };

    let pending = null;

    const load = async () => {
        // Only the last window matters: the question that is still waiting for an older one is cancelled.
        pending?.abort();

        const controller = new AbortController();
        pending = controller;

        try {
            const response = await fetch(addressOf(), { headers: { Accept: 'application/json' }, signal: controller.signal });

            if (!response.ok) {
                throw new Error(`The server answered ${response.status}`);
            }

            const body = await response.json();

            if (controller.signal.aborted) {
                return;
            }

            if (!Array.isArray(body?.data)) {
                throw new Error('The answer is not what was agreed');
            }

            draw(body.data);

            if (body.truncated) {
                status.textContent = options.messages.truncated;
            } else {
                status.textContent = body.data.length === 0 ? options.messages.empty : '';
            }
        } catch {
            // A cancelled question is not a failure. A failed one keeps the places that are drawn and says so.
            if (!controller.signal.aborted) {
                status.textContent = options.messages.error;
            }
        }
    };

    // "moveend" and not "move": the question is asked when the person stops, not on every pixel of the drag.
    map.on('moveend', load);

    load();
}
