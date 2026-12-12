import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { setUpMap } from '../../resources/js/map.js';

// The map where the person sees the place, touches it or drags the marker, and the latitude and the longitude
// follow. Leaflet and the elements of the page are replaced by small objects, so the behaviour is checked without
// a browser; that the real Leaflet draws it is something to see in the browser.

const options = {
    tiles: 'https://tiles.example/{z}/{x}/{y}.png',
    attribution: '&copy; Somebody',
    center: [-39.5, -72.5],
    zoom: 7,
    maxZoom: 19,
    markerLabel: 'The place',
};

function field(value = '') {
    const target = new EventTarget();
    target.value = value;
    target.events = [];
    for (const type of ['input', 'change']) {
        target.addEventListener(type, () => target.events.push(type));
    }

    return target;
}

function fakeLeaflet() {
    const L = { maps: [], layers: [], markers: [] };

    L.map = (element, mapOptions) => {
        const map = {
            element,
            mapOptions,
            views: [],
            zoom: mapOptions?.zoom ?? 7,
            handlers: {},
            setView(center, zoom) {
                map.views.push([center, zoom]);
                map.zoom = zoom;

                return map;
            },
            getZoom: () => map.zoom,
            on(type, handler) {
                map.handlers[type] = handler;

                return map;
            },
        };
        L.maps.push(map);

        return map;
    };

    L.tileLayer = (url, layerOptions) => {
        const layer = { url, layerOptions, map: null, addTo(map) { layer.map = map; return layer; } };
        L.layers.push(layer);

        return layer;
    };

    L.divIcon = (iconOptions) => ({ iconOptions });

    L.marker = (latlng, markerOptions) => {
        const marker = {
            latlng,
            markerOptions,
            map: null,
            removed: false,
            handlers: {},
            addTo(map) { marker.map = map; return marker; },
            setLatLng(value) { marker.latlng = value; return marker; },
            getLatLng: () => ({ lat: marker.latlng[0] ?? marker.latlng.lat, lng: marker.latlng[1] ?? marker.latlng.lng }),
            remove() { marker.removed = true; marker.map = null; return marker; },
            on(type, handler) { marker.handlers[type] = handler; return marker; },
        };
        L.markers.push(marker);

        return marker;
    };

    return L;
}

function setUp({ latitude = field(), longitude = field(), ...rest } = {}) {
    const root = { hidden: true };
    const element = {};
    // A browser where Leaflet did not load is passed as undefined, which a default value would replace.
    const L = 'L' in rest ? rest.L : fakeLeaflet();

    setUpMap({ root, element, L, latitude, longitude, options });

    return { root, element, L, latitude, longitude, map: L?.maps[0] };
}

// What Leaflet gives when the map is touched: a point that can be beyond the 180th meridian when zoomed out.
const clicked = (lat, lng) => ({ latlng: { lat, lng, wrap: () => ({ lat, lng: ((((lng + 180) % 360) + 360) % 360) - 180 }) } });

const currentMarker = (L) => L.markers.findLast((marker) => !marker.removed);

describe('the map', () => {
    it('is shown when Leaflet is there', () => {
        assert.equal(setUp().root.hidden, false);
    });

    it('stays hidden when Leaflet did not load, so nobody sees an empty box', () => {
        assert.equal(setUp({ L: undefined }).root.hidden, true);
    });

    it('is drawn in its element, with the tiles and the attribution that the server says', () => {
        const { L, element, map } = setUp();

        assert.equal(L.maps.length, 1);
        assert.equal(map.element, element);
        assert.equal(L.layers.length, 1);
        assert.equal(L.layers[0].url, options.tiles);
        assert.equal(L.layers[0].layerOptions.attribution, options.attribution);
        assert.equal(L.layers[0].layerOptions.maxZoom, options.maxZoom);
        assert.equal(L.layers[0].map, map);
    });

    it('starts over the south of Chile, without a marker, when the fields are empty', () => {
        const { L, map } = setUp();

        assert.deepEqual(map.views.at(-1), [options.center, options.zoom]);
        assert.equal(L.markers.length, 0);
    });

    it('starts on the place, with its marker, when the fields already have one, as after a refused form', () => {
        const { L, map } = setUp({ latitude: field('-39.28191'), longitude: field('-71.97551') });

        assert.equal(L.markers.length, 1);
        assert.deepEqual(L.markers[0].getLatLng(), { lat: -39.28191, lng: -71.97551 });
        assert.equal(map.views.at(-1)[0][0], -39.28191);
        assert.equal(map.views.at(-1)[0][1], -71.97551);
        assert.ok(map.views.at(-1)[1] >= 13, 'close enough to see where it is');
    });
});

describe('the marker', () => {
    it('can be dragged and reached with the keyboard, and has a name for screen readers', () => {
        const { L } = setUp({ latitude: field('-39.28191'), longitude: field('-71.97551') });

        const { markerOptions } = L.markers[0];

        assert.equal(markerOptions.draggable, true);
        assert.equal(markerOptions.keyboard, true);
        assert.equal(markerOptions.title, options.markerLabel);
    });

    it('is drawn by us and not with the images of Leaflet, which a bundler does not find', () => {
        const { L } = setUp({ latitude: field('-39.28191'), longitude: field('-71.97551') });

        assert.ok(L.markers[0].markerOptions.icon.iconOptions.html.includes('<svg'));
    });
});

describe('touching the map', () => {
    it('puts the marker there and writes the latitude and the longitude with five decimals', () => {
        const { L, map, latitude, longitude } = setUp();

        map.handlers.click(clicked(-39.281912345, -71.975512345));

        assert.equal(latitude.value, '-39.28191');
        assert.equal(longitude.value, '-71.97551');
        assert.deepEqual(currentMarker(L).getLatLng(), { lat: -39.28191, lng: -71.97551 });
    });

    it('moves the marker that was already there, instead of adding another', () => {
        const { L, map } = setUp({ latitude: field('-39.2'), longitude: field('-71.9') });

        map.handlers.click(clicked(-40.1, -72.2));

        assert.equal(L.markers.filter((marker) => !marker.removed).length, 1);
    });

    it('does not move the view, because the person is looking where they touched', () => {
        const { map } = setUp({ latitude: field('-39.2'), longitude: field('-71.9') });
        const before = map.views.length;

        map.handlers.click(clicked(-40.1, -72.2));

        assert.equal(map.views.length, before);
    });

    it('writes a longitude between -180 and 180 when the map was turned around the world', () => {
        const { map, longitude } = setUp();

        map.handlers.click(clicked(-39.2, -190));

        assert.equal(longitude.value, '170.00000');
    });

    it('tells the page that the fields changed', () => {
        const { map, latitude, longitude } = setUp();

        map.handlers.click(clicked(-39.2, -71.9));

        for (const target of [latitude, longitude]) {
            assert.deepEqual([...target.events].sort(), ['change', 'input']);
        }
    });
});

describe('dragging the marker', () => {
    it('writes the place where it was dropped', () => {
        const { L, latitude, longitude } = setUp({ latitude: field('-39.2'), longitude: field('-71.9') });
        const marker = L.markers[0];

        marker.setLatLng({ lat: -40.123456, lng: -72.654321 });
        marker.handlers.dragend();

        assert.equal(latitude.value, '-40.12346');
        assert.equal(longitude.value, '-72.65432');
    });
});

describe('writing the numbers, or using the button of the location', () => {
    it('moves the marker, creating it if there was none, and shows the place', () => {
        const { L, map, latitude, longitude } = setUp();

        latitude.value = '-41.4689';
        longitude.value = '-72.9411';
        longitude.dispatchEvent(new Event('change'));

        assert.deepEqual(currentMarker(L).getLatLng(), { lat: -41.4689, lng: -72.9411 });
        assert.deepEqual(map.views.at(-1)[0], [-41.4689, -72.9411]);
        assert.ok(map.views.at(-1)[1] >= 13);
    });

    it('does not zoom out of a map that the person is already looking at closely', () => {
        const { map, latitude, longitude } = setUp({ latitude: field('-39.2'), longitude: field('-71.9') });
        map.zoom = 17;

        latitude.value = '-41.4689';
        latitude.dispatchEvent(new Event('change'));

        assert.equal(map.views.at(-1)[1], 17);
    });

    it('waits until both are numbers, so a half written place does not move the marker', () => {
        const { L, latitude } = setUp();

        latitude.value = '-41.4689';
        latitude.dispatchEvent(new Event('change'));

        assert.equal(L.markers.length, 0);
    });

    it('takes the marker away when a field is emptied, so the map does not show a place that is not in the form', () => {
        const { L, latitude } = setUp({ latitude: field('-39.2'), longitude: field('-71.9') });

        latitude.value = '';
        latitude.dispatchEvent(new Event('change'));

        assert.equal(L.markers.filter((marker) => !marker.removed).length, 0);
    });

    it('follows a point outside Chile as well: the server is the one that refuses it, with its message', () => {
        const { L, longitude, latitude } = setUp();

        latitude.value = '-34.6037';
        longitude.value = '-58.3816';
        longitude.dispatchEvent(new Event('change'));

        assert.deepEqual(currentMarker(L).getLatLng(), { lat: -34.6037, lng: -58.3816 });
    });
});
