import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { setUpPlacesMap } from '../../resources/js/places-map.js';

// The map of the home page: it asks the server for the approved places inside the window the person looks at, each
// time the window changes, and draws them. Leaflet, fetch and the document are replaced by small objects, so the
// behaviour is checked without a browser; that the real Leaflet draws it is something to see in the browser.

const options = {
    endpoint: 'https://lupaway.test/map/places',
    tiles: 'https://tiles.example/{z}/{x}/{y}.png',
    attribution: '&copy; Somebody',
    center: [-39.5, -72.5],
    zoom: 7,
    maxZoom: 19,
    messages: { error: 'It did not load', truncated: 'There are more', empty: 'There are none', view: 'View place', noTypes: 'Choose a type' },
};

const BOUNDS = { south: -40, west: -73, north: -38, east: -71 };

function fakeLeaflet(bounds = BOUNDS) {
    const L = { maps: [], layers: [], markers: [], groups: [], bounds: { ...bounds } };

    L.map = (element) => {
        const map = {
            element,
            views: [],
            handlers: {},
            setView(center, zoom) { map.views.push([center, zoom]); return map; },
            getBounds: () => ({
                getSouth: () => L.bounds.south,
                getWest: () => L.bounds.west,
                getNorth: () => L.bounds.north,
                getEast: () => L.bounds.east,
            }),
            on(type, handler) { map.handlers[type] = handler; return map; },
            // What Leaflet does when the person stops moving the map.
            moveEnd() { map.handlers.moveend?.(); },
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

    L.layerGroup = () => {
        const group = {
            map: null,
            markers: [],
            addTo(map) { group.map = map; return group; },
            addLayer(marker) { group.markers.push(marker); marker.group = group; return group; },
            clearLayers() { group.markers.forEach((marker) => { marker.removed = true; }); group.markers = []; return group; },
        };
        L.groups.push(group);

        return group;
    };

    L.marker = (latlng, markerOptions) => {
        const marker = {
            latlng,
            markerOptions,
            popup: null,
            removed: false,
            addTo(target) { (target.addLayer ? target.addLayer(marker) : (marker.map = target)); return marker; },
            bindPopup(content) { marker.popup = content; return marker; },
        };
        L.markers.push(marker);

        return marker;
    };

    return L;
}

// A document that only knows how to build the little tree of a popup.
const fakeDocument = {
    created: 0,
    createElement(tag) {
        fakeDocument.created += 1;

        return {
            tag,
            children: [],
            textContent: '',
            append(...nodes) { this.children.push(...nodes); },
        };
    },
};

// The text of a tree of fake elements, the way a person would read it.
// The popup is built when it is opened, not before: Leaflet calls the function then.
const popupOf = (marker) => (typeof marker.popup === 'function' ? marker.popup() : marker.popup);

// Every element of a tree of fake elements, the first one included.
const walkOf = (node) => [node, ...(node.children ?? []).flatMap(walkOf)].filter((item) => typeof item === 'object');

const textOf = (node) => (typeof node === 'string' ? node : [node.textContent, ...node.children.map(textOf)].join(' ').trim());

const place = (name, extra = {}) => ({
    name, type: 'campsite', type_label: 'Camping', services: [], latitude: -39.28, longitude: -72.22,
    url: 'https://lupaway.test/places/los-coihues', photo: null, ...extra,
});

// A fetch that answers, when the test says so, with what the test says.
function fakeFetch({ obeysAbort = true } = {}) {
    const calls = [];
    const fetch = (url, init) => new Promise((resolve, reject) => {
        const call = {
            url,
            init,
            answer: (body, { ok = true, status = 200 } = {}) => resolve({ ok, status, json: async () => body }),
            fail: (error = new TypeError('network')) => reject(error),
        };
        if (obeysAbort) init.signal?.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' })));
        calls.push(call);
    });
    fetch.calls = calls;

    return fetch;
}

const tick = () => new Promise((resolve) => setImmediate(resolve));

function setUp(given = {}) {
    // A browser where Leaflet did not load is passed as undefined, which a default value would replace.
    const L = 'L' in given ? given.L : fakeLeaflet();
    const fetch = given.fetch ?? fakeFetch();
    const status = given.status ?? { textContent: '' };
    const root = { hidden: true };
    const element = {};

    setUpPlacesMap({ root, element, status, L, fetch, document: fakeDocument, options: { ...options, ...given.options }, filters: given.filters, history: given.history, location: given.location, storage: given.storage });

    return { root, element, status, L, fetch, map: L?.maps[0] };
}

const answer = async (fetch, body, which = fetch.calls.length - 1) => {
    fetch.calls[which].answer(body);
    await tick();
};

describe('the map of the places', () => {
    it('is shown when Leaflet is there', () => {
        assert.equal(setUp().root.hidden, false);
    });

    it('stays hidden when Leaflet did not load, and asks for nothing', () => {
        const { root, fetch } = setUp({ L: undefined });

        assert.equal(root.hidden, true);
        assert.equal(fetch.calls.length, 0);
    });

    it('is drawn in its element, with the tiles and the attribution that the server says', () => {
        const { L, element, map } = setUp();

        assert.equal(map.element, element);
        assert.equal(L.layers[0].url, options.tiles);
        assert.equal(L.layers[0].layerOptions.attribution, options.attribution);
        assert.equal(L.layers[0].layerOptions.maxZoom, options.maxZoom);
        assert.equal(L.layers[0].map, map);
    });

    it('starts over the south of Chile', () => {
        assert.deepEqual(setUp().map.views.at(-1), [options.center, options.zoom]);
    });
});

describe('asking for the places', () => {
    it('is done at the start, for the window that the map shows, to the address of the server', () => {
        const { fetch } = setUp();

        assert.equal(fetch.calls.length, 1);
        assert.equal(fetch.calls[0].url, 'https://lupaway.test/map/places?south=-40&west=-73&north=-38&east=-71');
        assert.equal(fetch.calls[0].init.headers.Accept, 'application/json');
    });

    it('is done again each time the person stops moving the map, for the new window', () => {
        const { L, fetch, map } = setUp();

        L.bounds = { south: -41, west: -74, north: -39, east: -72 };
        map.moveEnd();

        assert.equal(fetch.calls.length, 2);
        assert.equal(fetch.calls[1].url, 'https://lupaway.test/map/places?south=-41&west=-74&north=-39&east=-72');
    });

    it('never goes out of the world when the map is zoomed out, which Leaflet shows repeated', () => {
        const { L, fetch, map } = setUp();

        L.bounds = { south: -95, west: -300, north: 95, east: 400 };
        map.moveEnd();

        assert.equal(fetch.calls[1].url, 'https://lupaway.test/map/places?south=-90&west=-180&north=90&east=180');
    });

    it('cancels the question that is still waiting when the window changes again', () => {
        const { fetch, map } = setUp();

        map.moveEnd();

        assert.equal(fetch.calls[0].init.signal.aborted, true);
        assert.equal(fetch.calls[1].init.signal.aborted, false);
    });

    it('does not draw a late answer to a question that was cancelled, even if the network did not stop it', async () => {
        const { L, fetch, map, status } = setUp({ fetch: fakeFetch({ obeysAbort: false }) });

        map.moveEnd();
        await answer(fetch, { data: [place('Old')], truncated: false }, 0);

        assert.equal(L.markers.length, 0);
        assert.equal(status.textContent, '');

        await answer(fetch, { data: [place('New')], truncated: false }, 1);

        assert.equal(L.markers.length, 1);
    });

    it('does not draw the answer to a question that was cancelled, nor complains about it', async () => {
        const { L, fetch, map, status } = setUp();

        map.moveEnd();
        await tick();
        await answer(fetch, { data: [place('Old')], truncated: false }, 0);

        assert.equal(L.markers.length, 0);
        assert.equal(status.textContent, '');
    });
});

describe('drawing the places', () => {
    it('puts a marker where each place is, with its name for who uses the keyboard or a reader', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues', { latitude: -39.1, longitude: -72.1 }), place('El Bosque')], truncated: false });

        assert.equal(L.markers.length, 2);
        assert.deepEqual(L.markers[0].latlng, [-39.1, -72.1]);
        assert.equal(L.markers[0].markerOptions.title, 'Los Coihues');
        assert.equal(L.markers[0].markerOptions.keyboard, true);
    });

    it('draws the pin that the form draws, and it cannot be dragged', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues')], truncated: false });

        const { iconOptions } = L.markers[0].markerOptions.icon;

        assert.equal(iconOptions.className, 'lupaway-pin');
        assert.match(iconOptions.html, /^<svg\b/);
        assert.notEqual(L.markers[0].markerOptions.draggable, true);
    });

    it('opens a popup with the name, the type and the services', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues', { services: ['Agua potable', 'Electricidad'] })], truncated: false });

        const text = textOf(popupOf(L.markers[0]));

        assert.match(text, /Los Coihues/);
        assert.match(text, /Camping/);
        assert.match(text, /Agua potable, Electricidad/);
    });

    it('says nothing of services when there are none', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues')], truncated: false });

        assert.doesNotMatch(textOf(popupOf(L.markers[0])), /Agua|Electricidad/);
    });

    it('writes the popup as text, never as markup, because the name was written by a stranger', async () => {
        const { L, fetch } = setUp();
        const attack = '<img src=x onerror=alert(1)>';

        await answer(fetch, { data: [place(attack, { type_label: attack, services: [attack] })], truncated: false });

        const popup = popupOf(L.markers[0]);

        assert.ok(walkOf(popup).every((node) => !('innerHTML' in node)));
        assert.equal(typeof popup, 'object', 'an element and not a string, which Leaflet would read as HTML');
        assert.ok(textOf(popup).includes(attack));
    });

    it('replaces the places of the last window with the ones of the new window', async () => {
        const { L, fetch, map } = setUp();

        await answer(fetch, { data: [place('Old')], truncated: false });
        map.moveEnd();
        await answer(fetch, { data: [place('New')], truncated: false });

        const alive = L.markers.filter((marker) => !marker.removed);

        assert.equal(alive.length, 1);
        assert.equal(alive[0].markerOptions.title, 'New');
    });

    it('draws all the markers in one group over the map, so they are cleared together', async () => {
        const { L, fetch, map } = setUp();

        await answer(fetch, { data: [place('A'), place('B')], truncated: false });

        assert.equal(L.groups.length, 1);
        assert.equal(L.groups[0].map, map);
        assert.equal(L.groups[0].markers.length, 2);
    });
});

describe('the popup of a place', () => {
    it('is built when it is opened, so a photo is not asked for by each of the markers that are on the map', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('A', { photo: 'https://lupaway.test/places/a/photo?v=1' }), place('B')], truncated: false });

        assert.equal(typeof L.markers[0].popup, 'function');

        const before = fakeDocument.created;
        popupOf(L.markers[0]);

        assert.ok(fakeDocument.created > before, 'the elements of the popup are made when it opens');
    });

    it('leads to the page of the place from the name, with a link that says it', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues')], truncated: false });

        const links = walkOf(popupOf(L.markers[0])).filter((node) => node.tag === 'a');

        assert.ok(links.length >= 2, 'the name and the words to see the place');
        assert.ok(links.every((link) => link.href === 'https://lupaway.test/places/los-coihues'));
        assert.ok(links.some((link) => textOf(link).includes('Los Coihues')));
        assert.ok(links.some((link) => textOf(link) === 'View place'));
    });

    it('shows the photo, which is also a way into the page, with the name of the place for those who do not see it', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues', { photo: 'https://lupaway.test/places/los-coihues/photo?v=abc' })], truncated: false });

        const nodes = walkOf(popupOf(L.markers[0]));
        const image = nodes.find((node) => node.tag === 'img');
        const link = nodes.find((node) => node.tag === 'a' && (node.children ?? []).includes(image));

        assert.equal(image.src, 'https://lupaway.test/places/los-coihues/photo?v=abc');
        assert.equal(image.alt, 'Los Coihues');
        assert.equal(image.loading, 'lazy');
        assert.equal(link.href, 'https://lupaway.test/places/los-coihues');
    });

    it('has no photo when the place has none', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues')], truncated: false });

        assert.equal(walkOf(popupOf(L.markers[0])).some((node) => node.tag === 'img'), false);
    });

    it('does not use an address that is not of the web, which would run a script when touched', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues', { url: 'javascript:alert(1)', photo: 'javascript:alert(2)' })], truncated: false });

        const nodes = walkOf(popupOf(L.markers[0]));

        assert.equal(nodes.some((node) => String(node.href ?? '').startsWith('javascript:')), false);
        assert.equal(nodes.some((node) => String(node.src ?? '').startsWith('javascript:')), false);
        assert.ok(textOf(popupOf(L.markers[0])).includes('Los Coihues'), 'the name is still there, as text');
    });

    it('does not use an address that begins with two bars, which the browser takes for another site', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues', { url: '//evil.example/places/x', photo: '//evil.example/photo.webp' })], truncated: false });

        const nodes = walkOf(popupOf(L.markers[0]));

        assert.equal(nodes.some((node) => String(node.href ?? '').startsWith('//')), false);
        assert.equal(nodes.some((node) => String(node.src ?? '').startsWith('//')), false);
    });

    it('takes an address of this site written without the name of the site', async () => {
        const { L, fetch } = setUp();

        await answer(fetch, { data: [place('Los Coihues', { url: '/places/los-coihues', photo: '/places/los-coihues/photo?v=1' })], truncated: false });

        const nodes = walkOf(popupOf(L.markers[0]));

        assert.ok(nodes.some((node) => node.tag === 'a' && node.href === '/places/los-coihues'));
        assert.ok(nodes.some((node) => node.tag === 'img' && node.src === '/places/los-coihues/photo?v=1'));
    });
});

describe('what the person is told', () => {
    it('is nothing when there are places and they all fit', async () => {
        const { fetch, status } = setUp();

        await answer(fetch, { data: [place('A')], truncated: false });

        assert.equal(status.textContent, '');
    });

    it('is that there are more, when the server cut the list', async () => {
        const { fetch, status } = setUp();

        await answer(fetch, { data: [place('A')], truncated: true });

        assert.equal(status.textContent, options.messages.truncated);
    });

    it('is that there are none, when the window is empty', async () => {
        const { fetch, status } = setUp();

        await answer(fetch, { data: [], truncated: false });

        assert.equal(status.textContent, options.messages.empty);
    });

    it('is that it failed, when the network fails, and the map stays usable', async () => {
        const { fetch, status, map } = setUp();

        fetch.calls[0].fail();
        await tick();

        assert.equal(status.textContent, options.messages.error);

        map.moveEnd();
        assert.equal(fetch.calls.length, 2);
    });

    it('is that it failed, when the server says so, and nothing is drawn', async () => {
        const { L, fetch, status } = setUp();

        fetch.calls[0].answer({ message: 'Too many' }, { ok: false, status: 429 });
        await tick();

        assert.equal(status.textContent, options.messages.error);
        assert.equal(L.markers.length, 0);
    });

    it('is that it failed, when the server says so even with a good body, and nothing is drawn', async () => {
        const { L, fetch, status } = setUp();

        fetch.calls[0].answer({ data: [place('A')], truncated: false }, { ok: false, status: 500 });
        await tick();

        assert.equal(status.textContent, options.messages.error);
        assert.equal(L.markers.length, 0);
    });

    it('keeps the places that were drawn when the answer is not what was agreed', async () => {
        const { L, fetch, map } = setUp();

        await answer(fetch, { data: [place('A')], truncated: false });
        map.moveEnd();
        await answer(fetch, { surprise: true });

        assert.equal(L.markers.filter((marker) => !marker.removed).length, 1);
    });

    it('is that it failed, when the answer is not what was agreed', async () => {
        const { L, fetch, status } = setUp();

        await answer(fetch, { surprise: true });

        assert.equal(status.textContent, options.messages.error);
        assert.equal(L.markers.length, 0);
    });

    it('is forgotten once a question is answered well, so an old failure does not stay', async () => {
        const { fetch, status, map } = setUp();

        fetch.calls[0].fail();
        await tick();
        map.moveEnd();
        await answer(fetch, { data: [place('A')], truncated: false });

        assert.equal(status.textContent, '');
    });

    it('keeps the places that were drawn when a later question fails', async () => {
        const { L, fetch, map } = setUp();

        await answer(fetch, { data: [place('A')], truncated: false });
        map.moveEnd();
        fetch.calls[1].fail();
        await tick();

        assert.equal(L.markers.filter((marker) => !marker.removed).length, 1);
    });
});

describe('the icon of each type of place', () => {
    const icons = { campsite: '<svg id="camp"></svg>', wild_spot: '<svg id="wild"></svg>' };
    const htmlOf = (marker) => marker.markerOptions.icon.iconOptions.html;

    const draw = async (places, given = { icons }) => {
        const map = setUp({ options: given });
        await answer(map.fetch, { data: places, truncated: false });

        return map.L;
    };

    it('is drawn inside the pin of its place, and each type has its own', async () => {
        const L = await draw([place('A', { type: 'campsite' }), place('B', { type: 'wild_spot' })]);

        assert.match(htmlOf(L.markers[0]), /<svg id="camp">/);
        assert.doesNotMatch(htmlOf(L.markers[0]), /id="wild"/);
        assert.match(htmlOf(L.markers[1]), /<svg id="wild">/);
        assert.match(htmlOf(L.markers[0]), /class="lupaway-pin-icon"/);
    });

    it('has the colour of its type, the one of the switch, taken from the variable of the stylesheet', async () => {
        const L = await draw([place('A', { type: 'campsite' }), place('B', { type: 'wild_spot' })]);

        assert.match(htmlOf(L.markers[0]), /class="lupaway-pin-type"[^>]*style="[^"]*--type: var\(--type-campsite\)/);
        assert.match(htmlOf(L.markers[1]), /style="[^"]*--type: var\(--type-wild_spot\)/);
    });

    it('leaves the colour of the drawing to the stylesheet, so it is the same dark one in every type', async () => {
        const L = await draw([place('A', { type: 'campsite' })]);

        assert.doesNotMatch(htmlOf(L.markers[0]), /--on-type/);
    });

    it('keeps the pin of the map, with its shape, around the icon', async () => {
        const L = await draw([place('A', { type: 'campsite' })]);

        assert.match(htmlOf(L.markers[0]), /<path[^>]*d="M12 1C6/);
        assert.equal(L.markers[0].markerOptions.icon.iconOptions.className, 'lupaway-pin');
    });

    it('has no white dot in the head of the pin, because the icon is drawn there and would not be seen over it', async () => {
        const L = await draw([place('A', { type: 'campsite' })]);

        assert.doesNotMatch(htmlOf(L.markers[0]), /<circle/);
    });

    it('is the plain pin when the type has no icon, or there are none', async () => {
        const unknown = await draw([place('A', { type: 'service_area' })]);
        const none = await draw([place('A', { type: 'campsite' })], {});

        for (const L of [unknown, none]) {
            assert.doesNotMatch(htmlOf(L.markers[0]), /lupaway-pin-icon|lupaway-pin-type/);
            assert.match(htmlOf(L.markers[0]), /<path[^>]*d="M12 1C6/);
            assert.match(htmlOf(L.markers[0]), /<circle/);
        }
    });

    it('is looked for as an own name of the list and never as what the object inherits', async () => {
        const L = await draw([place('A', { type: 'constructor' }), place('B', { type: '__proto__' }), place('C', { type: 'toString' })]);

        for (const marker of L.markers) {
            assert.doesNotMatch(htmlOf(marker), /lupaway-pin-icon/);
        }
    });
});

// A switch of the page: a checkbox that tells when the person changes it.
function fakeSwitch(value, checked = true) {
    const item = {
        value,
        checked,
        listeners: [],
        addEventListener(type, listener) { if (type === 'change') item.listeners.push(listener); },
        // What the person does: it changes and says so.
        toggle() { item.checked = !item.checked; item.listeners.forEach((listener) => listener()); },
    };

    return item;
}

const fakeHistory = () => ({ replaced: [], replaceState(...args) { this.replaced.push(args); } });

const typesOf = (call) => new URL(call.url).searchParams.get('types');

describe('the switches of the types of place', () => {
    const three = (...checked) => ['campsite', 'wild_spot', 'service_area'].map((type, index) => fakeSwitch(type, checked[index] ?? true));
    const withSwitches = (filters, extra = {}) => setUp({ filters, history: fakeHistory(), location: { pathname: '/' }, ...extra });

    it('asks for no type in particular while all of them are on', () => {
        const { fetch } = withSwitches(three());

        assert.equal(typesOf(fetch.calls[0]), null);
    });

    it('asks for the types that are on, in the order of the switches, when the page begins with some of them off', () => {
        const { fetch } = withSwitches(three(true, false, true));

        assert.equal(fetch.calls[0].url.includes('types=campsite,service_area'), true);
        assert.equal(typesOf(fetch.calls[0]), 'campsite,service_area');
    });

    it('asks again at once when a switch changes, and cancels the question that was waiting', async () => {
        const filters = three();
        const { fetch } = withSwitches(filters);
        const first = fetch.calls[0];
        let aborted = false;
        first.init.signal.addEventListener('abort', () => { aborted = true; });

        filters[1].toggle();

        assert.equal(fetch.calls.length, 2);
        assert.equal(typesOf(fetch.calls[1]), 'campsite,service_area');
        assert.equal(aborted, true);
    });

    it('draws only what the last question answered, not an older one that came late', async () => {
        const filters = three();
        const { L, fetch } = withSwitches(filters);

        filters[0].toggle();
        await answer(fetch, { data: [place('Old')], truncated: false }, 0);
        await answer(fetch, { data: [place('New', { type: 'wild_spot' })], truncated: false }, 1);

        assert.deepEqual(L.groups[0].markers.map((marker) => marker.markerOptions.title), ['New']);
    });

    it('writes the choice in the address of the page, so it can be shared, and writes nothing while all are on', () => {
        const filters = three();
        const history = fakeHistory();
        withSwitches(filters, { history });

        filters[2].toggle();
        filters[2].toggle();

        assert.deepEqual(history.replaced.map((call) => call[2]), ['/?types=campsite,wild_spot', '/']);
        assert.ok(history.replaced.every((call) => call[0] === null && call[1] === ''));
    });

    it('does not ask when none is on: the places are cleared and the person is told to choose one', async () => {
        const filters = three();
        const { L, fetch, status } = withSwitches(filters);
        await answer(fetch, { data: [place('Here')], truncated: false });

        filters[0].toggle();
        filters[1].toggle();
        filters[2].toggle();

        assert.equal(fetch.calls.length, 3, 'one at the start and one for each of the first two: the last one off asks nothing');
        assert.deepEqual(L.groups[0].markers, []);
        assert.equal(status.textContent, 'Choose a type');
    });

    it('asks again, and drops the message, when a type is turned back on', async () => {
        const filters = three(false, false, false);
        const { fetch, status } = withSwitches(filters);

        assert.equal(fetch.calls.length, 0, 'nothing is on at the start of the page, so nothing is asked');
        assert.equal(status.textContent, 'Choose a type');

        filters[1].toggle();
        await answer(fetch, { data: [], truncated: false });

        assert.equal(typesOf(fetch.calls[0]), 'wild_spot');
        assert.notEqual(status.textContent, 'Choose a type');
    });

    it('cancels the question that is waiting when the last switch is turned off', () => {
        const filters = three(false, false, true);
        const { fetch } = withSwitches(filters);
        let aborted = false;
        fetch.calls[0].init.signal.addEventListener('abort', () => { aborted = true; });

        filters[2].toggle();

        assert.equal(aborted, true);
    });

    it('works as before when the page has no switches', () => {
        const { fetch } = setUp();

        assert.equal(fetch.calls.length, 1);
        assert.equal(typesOf(fetch.calls[0]), null);
    });
});

// What the browser keeps between visits: a list of names, or nothing. It can also refuse, as a private window does.
const fakeStorage = (stored = {}) => ({
    stored,
    getItem(key) { return Object.hasOwn(this.stored, key) ? this.stored[key] : null; },
    setItem(key, value) { this.stored[key] = String(value); },
    removeItem(key) { delete this.stored[key]; },
});

const refusingStorage = () => ({
    getItem() { throw new Error('blocked'); },
    setItem() { throw new Error('blocked'); },
    removeItem() { throw new Error('blocked'); },
});

describe('the memory of the switches', () => {
    const KEY = 'lupaway.map.types';
    const three = (...checked) => ['campsite', 'wild_spot', 'service_area'].map((type, index) => fakeSwitch(type, checked[index] ?? true));
    const withMemory = (filters, storage, location = { pathname: '/', search: '' }, history = fakeHistory()) => ({ history, ...setUp({ filters, history, location, storage }) });

    it('keeps the types that are on each time a switch changes', () => {
        const filters = three();
        const storage = fakeStorage();
        withMemory(filters, storage);

        filters[1].toggle();

        assert.equal(storage.stored[KEY], 'campsite,service_area');
    });

    it('keeps nothing while all are on, and forgets what was kept when all are turned on again', () => {
        const filters = three();
        const storage = fakeStorage();
        withMemory(filters, storage);

        filters[1].toggle();
        filters[1].toggle();

        assert.equal(Object.hasOwn(storage.stored, KEY), false);
    });

    it('does not keep the moment when none is on, so the last real choice is the one that comes back', () => {
        const filters = three();
        const storage = fakeStorage({ [KEY]: 'campsite' });
        withMemory(filters, storage);

        filters.forEach((filter) => { if (filter.checked) filter.toggle(); });

        assert.equal(storage.stored[KEY], 'campsite');
    });

    it('brings the choice back when the address says nothing: the switches and the question are the kept ones', () => {
        const filters = three();
        const { fetch, history } = withMemory(filters, fakeStorage({ [KEY]: 'wild_spot' }));

        assert.deepEqual(filters.map((filter) => filter.checked), [false, true, false]);
        assert.equal(fetch.calls.length, 1);
        assert.equal(typesOf(fetch.calls[0]), 'wild_spot');
        assert.deepEqual(history.replaced.map((call) => call[2]), ['/?types=wild_spot']);
    });

    it('brings back the types in the order of the switches, not the order in which they were kept', () => {
        const filters = three();
        const { fetch } = withMemory(filters, fakeStorage({ [KEY]: 'service_area,campsite' }));

        assert.equal(typesOf(fetch.calls[0]), 'campsite,service_area');
    });

    it('lets the address win when it has types, and leaves what was kept as it was', () => {
        const filters = three(false, true, false);
        const storage = fakeStorage({ [KEY]: 'campsite' });
        const { fetch, history } = withMemory(filters, storage, { pathname: '/', search: '?types=wild_spot' });

        assert.deepEqual(filters.map((filter) => filter.checked), [false, true, false]);
        assert.equal(typesOf(fetch.calls[0]), 'wild_spot');
        assert.deepEqual(history.replaced, []);
        assert.equal(storage.stored[KEY], 'campsite');
    });

    it('keeps what a person chooses after the choice came back', () => {
        const filters = three();
        const storage = fakeStorage({ [KEY]: 'wild_spot' });
        withMemory(filters, storage);

        filters[0].toggle();

        assert.equal(storage.stored[KEY], 'campsite,wild_spot');
    });

    it('ignores what is kept when it names no type that exists, and uses only the ones that do', () => {
        for (const stored of ['nope', '', 'constructor,__proto__', ',,']) {
            const filters = three();
            const { fetch } = withMemory(filters, fakeStorage({ [KEY]: stored }));

            assert.deepEqual(filters.map((filter) => filter.checked), [true, true, true], stored);
            assert.equal(typesOf(fetch.calls[0]), null, stored);
        }

        const filters = three();
        const { fetch } = withMemory(filters, fakeStorage({ [KEY]: 'campsite,nope' }));

        assert.equal(typesOf(fetch.calls[0]), 'campsite');
    });

    it('ignores what is kept when it names every type, because that is no filter', () => {
        const filters = three();
        const { fetch, history } = withMemory(filters, fakeStorage({ [KEY]: 'campsite,wild_spot,service_area' }));

        assert.equal(typesOf(fetch.calls[0]), null);
        assert.deepEqual(history.replaced, []);
    });

    it('works when the browser refuses to keep anything, or when there is no place to keep it', () => {
        for (const storage of [refusingStorage(), undefined]) {
            const filters = three();
            const { fetch } = withMemory(filters, storage);

            assert.equal(typesOf(fetch.calls[0]), null);
            assert.doesNotThrow(() => filters[1].toggle());
            assert.equal(typesOf(fetch.calls[1]), 'campsite,service_area');
        }
    });

    it('is not used when the page has no switches', () => {
        const storage = fakeStorage({ [KEY]: 'campsite' });
        const { fetch } = setUp({ storage, history: fakeHistory(), location: { pathname: '/', search: '' } });

        assert.equal(typesOf(fetch.calls[0]), null);
    });
});
