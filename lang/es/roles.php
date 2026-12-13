<?php

// Keyed by the value of each App\Enums\UserRole case.
return [
    'user' => 'Viajero',
    'moderator' => 'Moderador',
    'admin' => 'Administrador',

    // What each one can do, in a line, for whoever gives the role.
    'descriptions' => [
        'user' => 'Propone y edita sus propios lugares.',
        'moderator' => 'Además, revisa los lugares de las demás personas: los aprueba, los rechaza y los devuelve a la cola.',
        'admin' => 'Además, decide sobre sus propios lugares y gestiona a los usuarios y sus roles.',
    ],
];
