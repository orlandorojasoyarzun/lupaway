import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { setUpCopy } from '../../resources/js/copy-coordinates.js';

// The button that copies the coordinates of a place. The clipboard and the elements of the page are replaced by small
// objects, so the behaviour is checked without a browser.

const messages = { copied: 'Coordinates copied.', failed: 'Could not copy them.' };

function setUp({ clipboard, text = '-39.28191, -72.22791' } = {}) {
    const button = new EventTarget();
    button.hidden = true;
    const status = {
        textContent: '',
        set innerHTML(html) {
            throw new Error('The text of the status must never be written as HTML.');
        },
    };

    setUpCopy({ button, status, clipboard, text, messages });

    return { button, status };
}

const press = (button) => button.dispatchEvent(new Event('click'));
const settle = () => new Promise((resolve) => setImmediate(resolve));

describe('the button', () => {
    it('shows itself when the browser can copy', () => {
        const { button } = setUp({ clipboard: { writeText: async () => {} } });

        assert.equal(button.hidden, false);
    });

    it('stays hidden when the browser has no clipboard, so nobody sees a button that does nothing', () => {
        assert.equal(setUp({ clipboard: undefined }).button.hidden, true);
        assert.equal(setUp({ clipboard: {} }).button.hidden, true);
    });
});

describe('copying', () => {
    it('writes the coordinates and says so', async () => {
        const written = [];
        const { button, status } = setUp({ clipboard: { writeText: async (text) => written.push(text) } });

        press(button);
        await settle();

        assert.deepEqual(written, ['-39.28191, -72.22791']);
        assert.equal(status.textContent, messages.copied);
    });

    it('says it could not when the browser refuses', async () => {
        const { button, status } = setUp({ clipboard: { writeText: async () => { throw new Error('denied'); } } });

        press(button);
        await settle();

        assert.equal(status.textContent, messages.failed);
    });

    it('says it could not when the clipboard throws at once and not later', async () => {
        const { button, status } = setUp({ clipboard: { writeText: () => { throw new Error('blocked'); } } });

        press(button);
        await settle();

        assert.equal(status.textContent, messages.failed);
    });

    it('does not say it copied before it did', async () => {
        let finish;
        const { button, status } = setUp({ clipboard: { writeText: () => new Promise((resolve) => { finish = resolve; }) } });

        press(button);
        assert.equal(status.textContent, '');

        finish();
        await settle();
        assert.equal(status.textContent, messages.copied);
    });
});
