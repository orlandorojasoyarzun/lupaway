import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { setUpCopy } from './copy-coordinates.js';
import { setUpFilePicker } from './file-picker.js';
import { setUpLocate } from './locate.js';
import { setUpMap } from './map.js';
import { setUpMenu } from './menu.js';
import { setUpPlacesMap } from './places-map.js';

// The drawing of each type of place, from resources/icons/places/<type>.svg, as the text of the file.
const placeIcons = Object.fromEntries(
    Object.entries(import.meta.glob('../icons/places/*.svg', { query: '?raw', import: 'default', eager: true }))
        .map(([path, svg]) => [path.split('/').pop().replace('.svg', ''), svg]),
);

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

// Reading it can throw when the browser blocks the data of the sites, so the map is told there is none.
const browserStorage = () => {
    try {
        return window.localStorage;
    } catch {
        return undefined;
    }
};

const placesMap = document.getElementById('places-map');

if (placesMap) {
    setUpPlacesMap({
        root: placesMap,
        element: document.getElementById('places-map-canvas'),
        status: document.getElementById('places-map-status'),
        L,
        fetch: window.fetch.bind(window),
        document,
        filters: [...document.querySelectorAll('#places-map-filters input[type=checkbox]')],
        history: window.history,
        location: window.location,
        storage: browserStorage(),
        options: {
            endpoint: placesMap.dataset.endpoint,
            tiles: placesMap.dataset.tiles,
            attribution: placesMap.dataset.attribution,
            center: [Number(placesMap.dataset.centerLatitude), Number(placesMap.dataset.centerLongitude)],
            zoom: Number(placesMap.dataset.zoom),
            maxZoom: Number(placesMap.dataset.maxZoom),
            icons: placeIcons,
            messages: { error: placesMap.dataset.error, truncated: placesMap.dataset.truncated, empty: placesMap.dataset.empty, view: placesMap.dataset.view, noTypes: placesMap.dataset.noTypes },
        },
    });
}

const copyCoordinates = document.getElementById('copy-coordinates');

if (copyCoordinates) {
    setUpCopy({
        button: copyCoordinates,
        status: document.getElementById('copy-status'),
        clipboard: navigator.clipboard,
        text: copyCoordinates.dataset.coordinates,
        messages: { copied: copyCoordinates.dataset.copied, failed: copyCoordinates.dataset.failed },
    });
}

const photoName = document.getElementById('photo-name');

if (photoName) {
    setUpFilePicker({ input: document.getElementById('photo'), status: photoName, none: photoName.dataset.none });
}
