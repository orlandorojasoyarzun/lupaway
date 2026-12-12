import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { setUpMenu } from '../../resources/js/menu.js';

// The menu of the account is a <details>: it opens and closes by itself with the mouse and the keyboard. The script
// only adds what it does not do: closing with Escape, with a click outside and when the focus leaves it. The page
// and its elements are replaced by small objects, so the behaviour is checked without a browser and without a library.

function setUp({ open = true } = {}) {
    const summary = { focused: false, focus() { this.focused = true; } };
    const inside = {};
    const outside = {};
    const menu = {
        open,
        contains: (node) => node === menu || node === inside || node === summary,
        querySelector: (selector) => (selector === 'summary' ? summary : null),
    };
    const document = new EventTarget();

    setUpMenu({ menu, document });

    // Events from the page always say where they came from (target) and, for the keyboard, which key.
    const fire = (type, target, extra = {}) => {
        const event = new Event(type);
        Object.defineProperty(event, 'target', { value: target });
        Object.assign(event, extra);
        document.dispatchEvent(event);
    };

    return { menu, summary, inside, outside, fire };
}

describe('closing with the keyboard', () => {
    it('closes with Escape and gives the focus back to the name, so nobody loses their place', () => {
        const { menu, summary, inside, fire } = setUp();

        fire('keydown', inside, { key: 'Escape' });

        assert.equal(menu.open, false);
        assert.equal(summary.focused, true);
    });

    it('does nothing with Escape when it is closed, so it does not take the focus away from somewhere else', () => {
        const { menu, summary, outside, fire } = setUp({ open: false });

        fire('keydown', outside, { key: 'Escape' });

        assert.equal(menu.open, false);
        assert.equal(summary.focused, false);
    });

    it('stays open with any other key', () => {
        const { menu, inside, fire } = setUp();

        for (const key of ['Enter', 'ArrowDown', 'Tab', 'a', 'Esc']) {
            fire('keydown', inside, { key });
        }

        assert.equal(menu.open, true);
    });
});

describe('closing with the mouse or the finger', () => {
    it('closes with a click outside, without taking the focus from what was clicked', () => {
        const { menu, summary, outside, fire } = setUp();

        fire('click', outside);

        assert.equal(menu.open, false);
        assert.equal(summary.focused, false);
    });

    it('stays open with a click inside, on the name or on a page of the menu', () => {
        const { menu, summary, inside, fire } = setUp();

        fire('click', inside);
        fire('click', summary);

        assert.equal(menu.open, true);
    });

    it('has nothing to close when it is already closed', () => {
        const { menu, outside, fire } = setUp({ open: false });

        fire('click', outside);

        assert.equal(menu.open, false);
    });
});

describe('closing when the focus leaves', () => {
    it('closes when the focus goes to something outside, as with Tab', () => {
        const { menu, outside, fire } = setUp();

        fire('focusin', outside);

        assert.equal(menu.open, false);
    });

    it('stays open while the focus moves inside', () => {
        const { menu, inside, summary, fire } = setUp();

        fire('focusin', inside);
        fire('focusin', summary);

        assert.equal(menu.open, true);
    });
});

describe('what it needs', () => {
    it('does nothing without a menu, as in a page of someone who is not logged in', () => {
        const document = new EventTarget();

        assert.doesNotThrow(() => setUpMenu({ menu: null, document }));
        assert.doesNotThrow(() => document.dispatchEvent(new Event('click')));
    });
});
