// Copies the coordinates of a place. Everything it needs comes from outside (the elements, the clipboard, the messages),
// so it can be checked without a browser (see tests/js).

export function setUpCopy({ button, status, clipboard, text, messages }) {
    // The button starts hidden: a browser without a clipboard, or a page without this script, never shows it.
    if (typeof clipboard?.writeText !== 'function') {
        return;
    }

    button.hidden = false;

    button.addEventListener('click', async () => {
        try {
            await clipboard.writeText(text);
            status.textContent = messages.copied;
        } catch {
            // Denied, or not a secure page: the coordinates are written on the page, and the person is told to select them.
            status.textContent = messages.failed;
        }
    });
}
