// The pin of the maps, shared by the form and the home page.

// A pin drawn here, so the images of Leaflet, which a bundler does not find, are not needed. It takes the colour of
// the text around it, which app.css sets for each theme.
const SHAPE = '<path fill="currentColor" stroke="#fff" stroke-width="1.5" d="M12 1C6 1 1.5 5.6 1.5 11.5 1.5 19 12 31 12 31s10.5-12 10.5-19.5C22.5 5.6 18 1 12 1z"/>';

const pinWith = (inside) => `<svg viewBox="0 0 24 32" width="32" height="42" aria-hidden="true" focusable="false">${SHAPE}${inside}</svg>`;

export const PIN = pinWith('<circle cx="12" cy="11.5" r="4" fill="#fff"/>');

// The pin with the icon of a type of place inside it. The icons are files of the project, put into the page by the
// build, so they are markup we wrote and not text of anybody; the type is looked for as an own name of the list, so
// nothing a stranger wrote, such as "constructor", is taken for an icon. Without an icon it is the plain pin.
export function pinOf(icons, type) {
    const icon = icons && Object.hasOwn(icons, type) && typeof icons[type] === 'string' ? icons[type] : null;

    // The white dot of the plain pin is where the drawing goes, so the pin that has one is drawn without it.
    // The colour is the variable of the type, the same one that its switch uses; the type is an own name of the list.
    return icon ? `<span class="lupaway-pin-type" style="--type: var(--type-${type})">${pinWith('')}<span class="lupaway-pin-icon">${icon}</span></span>` : PIN;
}
