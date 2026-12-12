// Fills the latitude and the longitude with the position of the device. Everything it needs comes from outside
// (the elements, the geolocation, the messages), so it can be checked without a browser (see tests/js).

const OPTIONS = {
    // The phone is asked for the GPS and not for the position of the antenna, which can be kilometres away.
    enableHighAccuracy: true,
    timeout: 15000,
    // A position of a minute ago is good enough, and answering at once is better than turning on the GPS again.
    maximumAge: 60000,
};

// The codes of GeolocationPositionError: 1 permission denied, 2 position unavailable, 3 timeout.
const FAILURES = { 1: 'denied', 3: 'timeout' };

// Five decimals are about a metre, more than any place needs.
const DECIMALS = 5;

export function setUpLocate({ root, button, status, latitude, longitude, geolocation, messages }) {
    // The control starts hidden: a browser that can not locate, or a page without this script, never shows it.
    if (!geolocation) {
        return;
    }

    root.hidden = false;

    const finish = (message) => {
        status.textContent = message;
        button.disabled = false;
    };

    const fill = (field, value) => {
        field.value = value.toFixed(DECIMALS);

        // What the person types fires these events; the map that comes later will listen to them.
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const found = ({ coords }) => {
        if (!Number.isFinite(coords.latitude) || !Number.isFinite(coords.longitude)) {
            finish(messages.unavailable);

            return;
        }

        fill(latitude, coords.latitude);
        fill(longitude, coords.longitude);
        finish(messages.found);
    };

    const failed = ({ code }) => finish(messages[FAILURES[code] ?? 'unavailable']);

    button.addEventListener('click', () => {
        if (button.disabled) {
            return;
        }

        button.disabled = true;
        status.textContent = messages.searching;

        geolocation.getCurrentPosition(found, failed, OPTIONS);
    });
}
