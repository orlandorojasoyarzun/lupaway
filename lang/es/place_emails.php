<?php

declare(strict_types=1);

return [
    'greeting' => 'Hola, :name',
    'review' => 'Revisar el lugar',
    'queue' => 'Los lugares que esperan revisión están en [la cola de moderación](:url).',
    'to_review' => [
        'subject' => 'Nuevo lugar para revisar: :place',
        'line' => ':owner propuso el lugar «:place» y espera que lo revises.',
    ],
    'changed' => [
        'subject' => 'Un lugar cambió y espera revisión: :place',
        'line' => ':owner cambió el lugar «:place» y vuelve a esperar revisión.',
        'before' => [
            'approved' => 'Antes estaba aprobado, así que no se muestra en el mapa hasta que lo revises de nuevo.',
            'rejected' => 'Antes estaba rechazado.',
        ],
    ],
    'published' => [
        'subject' => 'Tu lugar ya está publicado: :place',
        'line' => '«:place» ya aparece en el mapa. Gracias por ayudar a otros viajeros.',
        'action' => 'Ver el lugar',
    ],
    'rejected' => [
        'subject' => 'No pudimos publicar tu lugar: :place',
        'line' => 'Revisamos «:place» y por ahora no lo podemos publicar.',
        'reason' => 'Motivo: :reason',
        'comment' => 'Nota de quien lo revisó: :comment',
        'again' => 'Si cambias el lugar para corregirlo, vuelve a revisarse.',
        'action' => 'Cambiar el lugar',
    ],
];
