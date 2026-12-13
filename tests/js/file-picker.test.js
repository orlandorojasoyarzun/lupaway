import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { setUpFilePicker } from '../../resources/js/file-picker.js';

// The button to choose a photo is ours, in the language of the page, so the text of the browser (which speaks the
// language of the browser) is not seen. What is left to do is to say which file was chosen.

function input(files = []) {
    const target = new EventTarget();
    target.files = files;

    return target;
}

function setUp(files = []) {
    const field = input(files);
    const status = { hidden: true, textContent: '' };

    setUpFilePicker({ input: field, status, none: 'No photo chosen' });

    const choose = (chosen) => {
        field.files = chosen;
        field.dispatchEvent(new Event('change'));
    };

    return { field, status, choose };
}

describe('the photo that was chosen', () => {
    it('is said at the start that there is none, and the line is shown, because without the script it would say nothing true', () => {
        const { status } = setUp();

        assert.equal(status.textContent, 'No photo chosen');
        assert.equal(status.hidden, false);
    });

    it('is named when the person chooses one', () => {
        const { status, choose } = setUp();

        choose([{ name: 'my-camp.jpg' }]);

        assert.equal(status.textContent, 'my-camp.jpg');
    });

    it('is another name when the person chooses again', () => {
        const { status, choose } = setUp();

        choose([{ name: 'first.jpg' }]);
        choose([{ name: 'second.jpg' }]);

        assert.equal(status.textContent, 'second.jpg');
    });

    it('is said again that there is none when the person cancels the choice', () => {
        const { status, choose } = setUp();

        choose([{ name: 'first.jpg' }]);
        choose([]);

        assert.equal(status.textContent, 'No photo chosen');
    });

    it('is written as text and never as markup, because the name of a file can be anything', () => {
        const { status, choose } = setUp();

        choose([{ name: '<img src=x onerror=alert(1)>.jpg' }]);

        assert.equal(status.textContent, '<img src=x onerror=alert(1)>.jpg');
        assert.equal('innerHTML' in status, false);
    });

    it('is the one that the browser already has when the page comes back after a refused send', () => {
        const { status } = setUp([{ name: 'kept.jpg' }]);

        assert.equal(status.textContent, 'kept.jpg');
    });

    it('does nothing, and breaks nothing, when the field or the line is not in the page', () => {
        assert.doesNotThrow(() => setUpFilePicker({ input: null, status: { hidden: true }, none: 'x' }));
        assert.doesNotThrow(() => setUpFilePicker({ input: input(), status: null, none: 'x' }));
    });
});
