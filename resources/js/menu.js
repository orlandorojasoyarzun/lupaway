// The menu of the account is a <details>, which opens and closes by itself. This adds what it does not do:
// closing with Escape, with a click outside and when the focus leaves it.
export function setUpMenu({ menu, document }) {
    if (!menu) {
        return;
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            // The focus goes back to the name, so a person who uses the keyboard does not lose their place.
            menu.querySelector('summary').focus();
        }
    });

    // A click or a focus inside is not a reason to close it; the click that closes it is not given the focus either.
    const closeWhenOutside = (event) => {
        if (menu.open && !menu.contains(event.target)) {
            menu.open = false;
        }
    };

    document.addEventListener('click', closeWhenOutside);
    document.addEventListener('focusin', closeWhenOutside);
}
