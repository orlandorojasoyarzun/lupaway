<?php

return [
    'create' => [
        'title' => 'Proponer un lugar',
        'name' => 'Nombre del lugar',
        'description' => 'Descripción',
        'type' => 'Tipo de lugar',
        'type_placeholder' => 'Elige un tipo',
        'services' => 'Servicios',
        'latitude' => 'Latitud',
        'longitude' => 'Longitud',
        'submit' => 'Enviar para revisión',
        'locate' => 'Usar mi ubicación',
        'locating' => 'Buscando tu ubicación…',
        'located' => 'Listo: rellenamos la latitud y la longitud con tu ubicación. Puedes corregirlas si hace falta.',
        'location_denied' => 'No pudimos usar tu ubicación porque el navegador no dio permiso. Puedes permitirlo en los ajustes del sitio o escribir las coordenadas a mano.',
        'location_unavailable' => 'No pudimos encontrar tu ubicación. Prueba otra vez al aire libre o escribe la latitud y la longitud a mano.',
        'location_timeout' => 'Tu ubicación tardó demasiado en llegar. Prueba otra vez o escribe las coordenadas a mano.',
        'map_label' => 'Mapa para elegir la ubicación del lugar',
        'map_hint' => 'Toca el mapa o arrastra el marcador para elegir dónde está el lugar. La latitud y la longitud se rellenan solas.',
        'map_marker' => 'Ubicación del lugar',
        'limit_reached' => 'Ya tienes :max lugares esperando revisión. Espera a que revisemos alguno para proponer otro.',
        'latitude_outside' => 'La latitud debe estar en Chile, entre :min y :max. Revisa que no la hayas intercambiado con la longitud y que lleve su signo.',
        'longitude_outside' => 'La longitud debe estar en Chile, entre :min y :max. Revisa que no la hayas intercambiado con la latitud y que lleve su signo.',
    ],
    'mine' => [
        'title' => 'Mis lugares',
        'empty' => 'Todavía no has propuesto ningún lugar.',
        'propose' => 'Proponer un lugar',
        'submitted' => 'Gracias. Recibimos tu propuesta y un moderador la revisará antes de publicarla.',
    ],
];
