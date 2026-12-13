// The button to choose a photo is the label of the field, in the language of the page, because the text of the browser
// speaks the language of the browser. This only says which file was chosen. The elements come from outside, so the
// behaviour can be checked without a browser (see tests/js).

export function setUpFilePicker({ input, status, none }) {
    if (!input || !status) {
        return;
    }

    const show = () => {
        // The name of a file can be anything: it is written as text, never as markup.
        status.textContent = input.files?.[0]?.name ?? none;
    };

    show();

    // Hidden until here: without the script it would say "none" even after a choice.
    status.hidden = false;

    input.addEventListener('change', show);
}
