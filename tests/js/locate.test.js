import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { setUpLocate } from '../../resources/js/locate.js';

// The control that fills the latitude and the longitude with the position of the phone. Everything the browser
// gives (the geolocation, the elements of the page) is replaced by small objects, so the behaviour is checked
// without a browser and without a library.

const messages = {
    searching: 'Searching your location…',
    found: 'Location found.',
    denied: 'Denied.',
    unavailable: 'Unavailable.',
    timeout: 'Timed out.',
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

function setUp({ latitude = field(), longitude = field(), ...options } = {}) {
    // A browser without geolocation is passed as undefined, which a default value would replace.
    const geolocation = 'geolocation' in options ? options.geolocation : fakeGeolocation();
    const root = { hidden: true };
    const button = new EventTarget();
    button.disabled = false;
    const status = {
        textContent: '',
        set innerHTML(html) {
            throw new Error('The text of the status must never be written as HTML.');
        },
    };

    setUpLocate({ root, button, status, latitude, longitude, geolocation, messages });

    return { root, button, status, latitude, longitude, geolocation, click: () => button.dispatchEvent(new Event('click')) };
}

function fakeGeolocation() {
    const geolocation = {
        calls: [],
        getCurrentPosition(success, failure, options) {
            geolocation.calls.push({ success, failure, options });
        },
    };

    return geolocation;
}

const position = (latitude, longitude) => ({ coords: { latitude, longitude } });

describe('the control', () => {
    it('is shown when the browser can give a location', () => {
        assert.equal(setUp().root.hidden, false);
    });

    it('stays hidden when the browser can not, so nobody is offered a button that does nothing', () => {
        assert.equal(setUp({ geolocation: undefined }).root.hidden, true);
    });

    it('does not ask for the location until the button is pressed', () => {
        const { geolocation } = setUp();

        assert.equal(geolocation.calls.length, 0);
    });
});

describe('pressing the button', () => {
    it('asks once for a precise position, without waiting for ever and without an old one', () => {
        const { geolocation, click } = setUp();

        click();

        assert.equal(geolocation.calls.length, 1);

        const { options } = geolocation.calls[0];

        assert.equal(options.enableHighAccuracy, true);
        assert.ok(options.timeout >= 5000 && options.timeout <= 30000, 'a timeout between 5 and 30 seconds');
        assert.ok(options.maximumAge <= 60000, 'a position older than a minute is not good enough');
    });

    it('tells that it is searching and can not be pressed again meanwhile', () => {
        const { button, status, geolocation, click } = setUp();

        click();

        assert.equal(status.textContent, messages.searching);
        assert.equal(button.disabled, true);

        click();

        assert.equal(geolocation.calls.length, 1);
    });
});

describe('when the position arrives', () => {
    it('fills the latitude and the longitude with five decimals, about a metre', () => {
        const { latitude, longitude, geolocation, click } = setUp();

        click();
        geolocation.calls[0].success(position(-39.281912345, -71.975512345));

        assert.equal(latitude.value, '-39.28191');
        assert.equal(longitude.value, '-71.97551');
    });

    it('keeps the zeros, so the number is always written the same way', () => {
        const { latitude, longitude, geolocation, click } = setUp();

        click();
        geolocation.calls[0].success(position(-40.5, -72));

        assert.equal(latitude.value, '-40.50000');
        assert.equal(longitude.value, '-72.00000');
    });

    it('replaces what was written before', () => {
        const { latitude, longitude, geolocation, click } = setUp({ latitude: field('-10'), longitude: field('-20') });

        click();
        geolocation.calls[0].success(position(-39.28191, -71.97551));

        assert.equal(latitude.value, '-39.28191');
        assert.equal(longitude.value, '-71.97551');
    });

    it('tells the person with a message, and lets them press the button again', () => {
        const { button, status, geolocation, click } = setUp();

        click();
        geolocation.calls[0].success(position(-39.28191, -71.97551));

        assert.equal(status.textContent, messages.found);
        assert.equal(button.disabled, false);
    });

    it('tells the page that the fields changed, so anything that listens to them can follow', () => {
        const { latitude, longitude, geolocation, click } = setUp();

        click();
        geolocation.calls[0].success(position(-39.28191, -71.97551));

        for (const target of [latitude, longitude]) {
            assert.deepEqual([...target.events].sort(), ['change', 'input']);
        }
    });

    for (const [name, coords] of [['latitude', [Number.NaN, -71.97551]], ['longitude', [-39.28191, Number.NaN]]]) {
        it(`refuses a position whose ${name} is not a number, as if there was none`, () => {
            const { latitude, longitude, status, button, geolocation, click } = setUp({ latitude: field('-10'), longitude: field('-20') });

            click();
            geolocation.calls[0].success(position(...coords));

            assert.equal(latitude.value, '-10');
            assert.equal(longitude.value, '-20');
            assert.equal(status.textContent, messages.unavailable);
            assert.equal(button.disabled, false);
        });
    }
});

describe('when there is no position', () => {
    const codes = [
        ['the person says no (1)', 1, 'denied'],
        ['the device can not find it (2)', 2, 'unavailable'],
        ['it takes too long (3)', 3, 'timeout'],
        ['the browser gives a code that nobody knows', 99, 'unavailable'],
    ];

    for (const [name, code, message] of codes) {
        it(`says why when ${name}, and leaves the fields as they were`, () => {
            const { latitude, longitude, status, button, geolocation, click } = setUp({ latitude: field('-10'), longitude: field('-20') });

            click();
            geolocation.calls[0].failure({ code });

            assert.equal(status.textContent, messages[message]);
            assert.equal(latitude.value, '-10');
            assert.equal(longitude.value, '-20');
            assert.equal(button.disabled, false);
            assert.deepEqual(latitude.events, []);
        });
    }

    it('lets the person try again, and a good answer then replaces the failure', () => {
        const { latitude, status, geolocation, click } = setUp();

        click();
        geolocation.calls[0].failure({ code: 3 });
        click();

        assert.equal(geolocation.calls.length, 2);
        assert.equal(status.textContent, messages.searching);

        geolocation.calls[1].success(position(-39.28191, -71.97551));

        assert.equal(status.textContent, messages.found);
        assert.equal(latitude.value, '-39.28191');
    });
});
