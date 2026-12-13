// The map where the person sees the place, touches it or drags the marker, and the latitude and the longitude follow.
// Leaflet and the elements come from outside, so the behaviour can be checked without a browser (see tests/js).

import { PIN } from './pin.js';

// Close enough to see where a place is: a town and its streets, not the whole region.
const CLOSE_ZOOM = 13;

// Five decimals are about a metre, more than any place needs.
const DECIMALS = 5;

const toNumber = (field) => (field.value.trim() === '' ? Number.NaN : Number(field.value));

export function setUpMap({ root, element, L, latitude, longitude, options }) {
    // Without Leaflet the panel stays hidden: nobody is shown an empty box.
    if (!L) {
        return;
    }

    root.hidden = false;

    const map = L.map(element);

    L.tileLayer(options.tiles, { attribution: options.attribution, maxZoom: options.maxZoom }).addTo(map);

    let marker = null;
    // The fields are written by this script too, and that must not move the view under the finger of the person.
    let writing = false;

    const write = (latlng) => {
        const { lat, lng } = latlng.wrap ? latlng.wrap() : latlng;

        writing = true;

        for (const [field, value] of [[latitude, lat], [longitude, lng]]) {
            field.value = value.toFixed(DECIMALS);

            // What the person types fires these events, so anything that listens to the fields can follow.
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }

        writing = false;

        return [Number(lat.toFixed(DECIMALS)), Number(lng.toFixed(DECIMALS))];
    };

    const place = (lat, lng) => {
        if (marker) {
            marker.setLatLng([lat, lng]);

            return;
        }

        marker = L.marker([lat, lng], {
            draggable: true,
            keyboard: true,
            title: options.markerLabel,
            icon: L.divIcon({ html: PIN, className: 'lupaway-pin', iconSize: [32, 42], iconAnchor: [16, 42] }),
        }).addTo(map);

        marker.on('dragend', () => write(marker.getLatLng()));
    };

    const follow = () => {
        if (writing) {
            return;
        }

        const lat = toNumber(latitude);
        const lng = toNumber(longitude);

        // A half written place does not move anything. An emptied field takes the marker away, so the map does
        // not show a place that is not in the form. A point outside Chile is followed too: the server refuses it.
        if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
            marker?.remove();
            marker = null;

            return;
        }

        place(lat, lng);
        map.setView([lat, lng], Math.max(map.getZoom(), CLOSE_ZOOM));
    };

    const lat = toNumber(latitude);
    const lng = toNumber(longitude);

    if (Number.isFinite(lat) && Number.isFinite(lng)) {
        place(lat, lng);
        map.setView([lat, lng], CLOSE_ZOOM);
    } else {
        map.setView(options.center, options.zoom);
    }

    // The marker goes where the numbers say, which are rounded, so what is drawn is what will be sent.
    map.on('click', ({ latlng }) => place(...write(latlng)));

    // "change" and not "input": a number that is still being written must not move the marker.
    latitude.addEventListener('change', follow);
    longitude.addEventListener('change', follow);
}
