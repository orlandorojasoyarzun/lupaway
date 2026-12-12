import { setUpLocate } from './locate.js';

const locate = document.getElementById('locate');

if (locate) {
    setUpLocate({
        root: locate,
        button: document.getElementById('locate-button'),
        status: document.getElementById('locate-status'),
        latitude: document.getElementById('latitude'),
        longitude: document.getElementById('longitude'),
        geolocation: navigator.geolocation,
        // The texts come from the server, in the language of the person, as data-searching, data-found...
        messages: { ...locate.dataset },
    });
}
