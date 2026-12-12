import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { setUpLocate } from './locate.js';
import { setUpMap } from './map.js';
import { setUpMenu } from './menu.js';

setUpMenu({ menu: document.getElementById('account-menu'), document });

const latitude = document.getElementById('latitude');
const longitude = document.getElementById('longitude');

const locate = document.getElementById('locate');

if (locate) {
    setUpLocate({
        root: locate,
        button: document.getElementById('locate-button'),
        status: document.getElementById('locate-status'),
        latitude,
        longitude,
        geolocation: navigator.geolocation,
        // The texts come from the server, in the language of the person, as data-searching, data-found...
        messages: { ...locate.dataset },
    });
}

const panel = document.getElementById('map-panel');

if (panel) {
    setUpMap({
        root: panel,
        element: document.getElementById('map'),
        L,
        latitude,
        longitude,
        options: {
            tiles: panel.dataset.tiles,
            attribution: panel.dataset.attribution,
            center: [Number(panel.dataset.centerLatitude), Number(panel.dataset.centerLongitude)],
            zoom: Number(panel.dataset.zoom),
            maxZoom: Number(panel.dataset.maxZoom),
            markerLabel: panel.dataset.markerLabel,
        },
    });
}
