<?php

// {controller}, {email}, {terms} and {privacy} are filled in by resources/views/legal/document.blade.php.
return [
    'title' => 'Términos de uso',
    'sections' => [
        'service' => [
            'heading' => 'Qué es LupaWay',
            'paragraphs' => [
                'LupaWay es un directorio colaborativo de lugares para viajeros en autocaravana, camper y van: un mapa donde cualquiera puede mirar los lugares y, con una cuenta, proponer otros. Lo hace {controller}.',
            ],
        ],
        'content' => [
            'heading' => 'Lo que envías',
            'paragraphs' => [
                'Si propones un lugar te comprometes a que lo que escribes sea veraz y lo más exacto posible. La foto que subas debe ser tuya, o debes tener permiso de quien la hizo para publicarla. No incluyas datos personales de otras personas, como nombres, teléfonos o patentes, ni fotos donde se pueda reconocer a alguien.',
                'No se permite enviar lugares que infrinjan la ley, que inviten a entrar o acampar en propiedad privada sin permiso de su dueño, ni lugares falsos o que sean publicidad.',
            ],
        ],
        'moderation' => [
            'heading' => 'Revisión de los lugares',
            'paragraphs' => [
                'Cada lugar se revisa antes de mostrarse. Quien modera puede aprobarlo, rechazarlo indicando el motivo, o retirarlo más tarde si deja de cumplir estos términos.',
            ],
        ],
        'license' => [
            'heading' => 'Qué nos permites hacer con lo que envías',
            'paragraphs' => [
                'Lo que envías sigue siendo tuyo. Al enviarlo nos das una licencia no exclusiva y gratuita para mostrarlo en LupaWay, en el mapa y en las páginas del sitio, mientras el lugar esté publicado. No lo usaremos para otra cosa ni lo venderemos.',
            ],
        ],
        'responsibility' => [
            'heading' => 'Responsabilidad',
            'paragraphs' => [
                'Los lugares los envían personas y pueden ser inexactos, estar equivocados o haber cambiado desde que se publicaron. Antes de ir, comprueba que puedes estar allí: cada lugar tiene sus normas, y rigen las leyes y ordenanzas de Chile, la señalización del sitio y las indicaciones de la autoridad.',
                'Quien viaja es responsable de dónde se detiene y de lo que hace. LupaWay no se hace responsable de los daños, multas o pérdidas que se produzcan por usar la información del sitio, salvo lo que la ley no permita excluir.',
            ],
        ],
        'accounts' => [
            'heading' => 'Cuentas',
            'paragraphs' => [
                'Para proponer lugares necesitas una cuenta con el correo verificado. Guarda tu contraseña y no la compartas: eres responsable de lo que se haga con tu cuenta.',
                'Podemos suspender o cerrar una cuenta que incumpla estos términos, por ejemplo si envía lugares falsos o abusa del sitio. Puedes pedir que cerremos la tuya escribiendo a {email}. Lo que pasa con tus datos está en la {privacy}.',
            ],
        ],
        'law' => [
            'heading' => 'Ley aplicable y contacto',
            'paragraphs' => [
                'Estos términos se rigen por las leyes de Chile. Para cualquier duda o reclamo escribe a {email}.',
            ],
        ],
        'changes' => [
            'heading' => 'Cambios en los términos',
            'paragraphs' => [
                'Podemos cambiar estos términos. Publicaremos aquí la nueva versión con su fecha, y si sigues usando LupaWay después se entiende que la aceptas.',
            ],
        ],
    ],
];
