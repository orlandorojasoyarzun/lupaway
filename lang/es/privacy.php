<?php

// {controller}, {email}, {session_cookie}, {terms} and {privacy} are filled in by resources/views/legal/document.blade.php.
return [
    'title' => 'Política de privacidad',
    'sections' => [
        'who' => [
            'heading' => 'Quién es el responsable',
            'paragraphs' => [
                '{controller} decide qué se hace con tus datos en LupaWay, un directorio colaborativo de lugares para viajeros en autocaravana, camper y van. Puedes escribir a {email}.',
            ],
        ],
        'data' => [
            'heading' => 'Qué datos guardamos y para qué',
            'paragraphs' => [
                'Cuando creas una cuenta guardamos tu nombre, tu correo electrónico y tu contraseña, además del idioma y del tema que elegiste. Los usamos para que puedas entrar, para enviarte los correos de confirmación, de bienvenida y de cambio de contraseña, y un correo sobre cada lugar que propones, cuando lo revisamos y se aprueba o se rechaza, y para mostrar tu nombre en tu cuenta.',
                'Tu contraseña nunca se guarda tal como la escribes: se guarda cifrada, y nadie, ni quien administra el sitio, puede leerla.',
                'Cuando propones un lugar guardamos su nombre, su descripción, su tipo, su ubicación en el mapa y la foto, si subes una, junto con la cuenta que lo propuso. Un lugar solo se muestra a los demás cuando se aprueba, y la página pública del lugar no muestra quién lo propuso.',
                'Las fotos se reescriben al subirlas: se reducen si son grandes y se guardan de nuevo como WebP, así que se pierde todo lo que el teléfono escribió en ellas, como los datos EXIF y el sitio donde se tomó la foto.',
            ],
        ],
        'retention' => [
            'heading' => 'Cuánto tiempo los guardamos',
            'paragraphs' => [
                'Guardamos tus datos mientras tu cuenta exista. Si quieres cerrarla, puedes borrarla tú mismo en Ajustes.',
                'Los lugares que propusiste no se borran con ella: quedan publicados sin dueño, es decir, sin ninguna cuenta asociada, a no ser que nos pidas retirarlos.',
            ],
        ],
        'cookies' => [
            'heading' => 'Cookies y datos del navegador',
            'paragraphs' => [
                'LupaWay usa solo las cookies que necesita para funcionar y para recordar tus preferencias. No usamos publicidad ni analítica, y ninguna cookie te sigue por otros sitios. Estas son todas:',
            ],
            'list' => [
                '{session_cookie}: mantiene tu sesión iniciada. Es necesaria.',
                'XSRF-TOKEN: protege los formularios contra envíos falsos. Es necesaria.',
                'locale: recuerda el idioma que elegiste.',
                'theme: recuerda si prefieres el modo claro o el oscuro.',
            ],
            'after' => [
                'Además, tu navegador guarda en tu dispositivo, con la clave lupaway.map.types, los tipos de lugar que elegiste ver en el mapa, para que al volver al inicio sigan igual. Ese dato no sale de tu dispositivo.',
            ],
        ],
        'services' => [
            'heading' => 'Servicios que intervienen',
            'paragraphs' => [
                'Mapa: para dibujar el mapa, tu navegador pide los mosaicos a OpenStreetMap, que ve tu dirección IP y la zona que miras, y nada más de LupaWay. OpenStreetMap tiene su propia política de privacidad.',
                'Cómo llegar: los botones de la página de un lugar abren Google Maps, Apple Maps o Waze en otra pestaña, solo cuando tú los pulsas. Esa empresa recibe las coordenadas del lugar y tu dirección IP, y tiene su propia política de privacidad.',
                'Alojamiento: la aplicación, la base de datos y las fotos están en Railway, en centros de datos de Estados Unidos. Por eso tus datos se tratan fuera de Chile.',
                'Correo: los correos de confirmación, de bienvenida, de aviso sobre tus lugares y de cambio de contraseña los envía Resend, que recibe tu correo electrónico y el contenido del mensaje.',
                'Tus datos no se venden ni se ceden a nadie más.',
            ],
        ],
        'logs' => [
            'heading' => 'Direcciones IP y registros',
            'paragraphs' => [
                'Como en cualquier sitio web, el servidor recibe tu dirección IP en cada visita. Queda en los registros del servidor y en la tabla de sesiones mientras dura tu sesión, y se usa para que el sitio funcione y para su seguridad, por ejemplo para limitar los envíos repetidos, no para seguirte. Los registros los conserva Railway durante el tiempo que ofrece su servicio.',
            ],
        ],
        'rights' => [
            'heading' => 'Tus derechos',
            'paragraphs' => [
                'Puedes pedirnos acceder a tus datos, rectificarlos si están equivocados o eliminarlos. Tu nombre, tu correo y tu contraseña los puedes cambiar tú mismo en Ajustes, y allí también puedes borrar tu cuenta con tu contraseña: se borra al momento y no se puede deshacer. Para lo demás, escribe a {email} desde el correo con el que te registraste y te respondemos lo antes posible.',
                'Si crees que no tratamos bien tus datos, puedes reclamar ante la autoridad de protección de datos de Chile.',
            ],
        ],
        'changes' => [
            'heading' => 'Cambios en esta política',
            'paragraphs' => [
                'Si cambiamos esta política, publicaremos aquí la nueva versión con su fecha. Los términos de uso están en {terms}.',
            ],
        ],
    ],
];
