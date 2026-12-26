<?php

// {controller}, {email}, {session_cookie}, {terms} and {privacy} are filled in by resources/views/legal/document.blade.php.
return [
    'title' => 'Privacy policy',
    'sections' => [
        'who' => [
            'heading' => 'Who is responsible',
            'paragraphs' => [
                '{controller} decides what is done with your data on LupaWay, a collaborative directory of places for motorhome, camper and van travellers. You can write to {email}.',
            ],
        ],
        'data' => [
            'heading' => 'What data we keep and what for',
            'paragraphs' => [
                'When you create an account we keep your name, your email and your password, plus the language and the theme you chose. We use them so you can log in, so we can send you the confirmation, welcome and password-change emails, and an email about each place you propose, when it is reviewed and approved or rejected, and to show your name in your account.',
                'Your password is never stored as you typed it: it is hashed, and nobody, not even whoever runs the site, can read it.',
                'When you propose a place we keep its name, its description, its type, its location on the map and the photo, if you upload one, together with the account that proposed it. A place is shown to others only once it is approved, and the public page of a place does not show who proposed it.',
                'The photos you upload are rewritten: they are made smaller if they are big and saved again as WebP, so everything the phone wrote in them, such as the EXIF data and where the picture was taken, is lost.',
            ],
        ],
        'retention' => [
            'heading' => 'How long we keep it',
            'paragraphs' => [
                'We keep your data while your account exists. If you want to close it, you can delete it yourself in Settings.',
                'The places you proposed are not deleted with it: they stay published without an owner, that is, without any account attached, unless you ask us to remove them.',
            ],
        ],
        'cookies' => [
            'heading' => 'Cookies and data in the browser',
            'paragraphs' => [
                'LupaWay only uses the cookies it needs to work and to remember your preferences. It uses no advertising and no analytics, and no cookie follows you to other sites. These are all of them:',
            ],
            'list' => [
                '{session_cookie}: keeps your session open. It is needed.',
                'XSRF-TOKEN: protects the forms against forged requests. It is needed.',
                'locale: remembers the language you chose.',
                'theme: remembers whether you prefer the light or the dark mode.',
            ],
            'after' => [
                'Your browser also keeps on your device, under the key lupaway.map.types, the types of place you chose to see on the map, so that when you come back to the home page they are still the same. That data does not leave your device.',
            ],
        ],
        'services' => [
            'heading' => 'Services involved',
            'paragraphs' => [
                'Map: to draw the map your browser asks OpenStreetMap for the map tiles, and OpenStreetMap sees your IP address and the area you look at, and nothing else from LupaWay. OpenStreetMap has its own privacy policy.',
                'Directions: the buttons on the page of a place open Google Maps, Apple Maps or Waze in another tab, only when you press them. That company receives the coordinates of the place and your IP address, and has its own privacy policy.',
                'Hosting: the application, the database and the photos are on Railway, in data centres in the United States. So your data is processed outside Chile.',
                'Email: the confirmation, welcome, place and password-change emails are sent by Resend, which receives your email and the content of the message.',
                'Your data is not sold or given to anyone else.',
            ],
        ],
        'logs' => [
            'heading' => 'IP addresses and logs',
            'paragraphs' => [
                'As on any website, the server receives your IP address on every visit. It stays in the logs of the server and in the sessions table while your session lasts, and it is used so the site works and for its security, for example to limit repeated requests, not to follow you. Railway keeps the logs for as long as its service offers.',
            ],
        ],
        'rights' => [
            'heading' => 'Your rights',
            'paragraphs' => [
                'You can ask us for access to your data, to have it rectified if it is wrong, or to have it deleted. You can change your name, your email and your password yourself in Settings, and there you can also delete your account with your password: it is deleted at once and this can not be undone. For the rest, write to {email} from the email you registered with and we will answer as soon as we can.',
                'If you think we do not treat your data properly, you can complain to the data protection authority of Chile.',
            ],
        ],
        'changes' => [
            'heading' => 'Changes to this policy',
            'paragraphs' => [
                'If we change this policy we will publish the new version here with its date. The terms of use are in {terms}.',
            ],
        ],
    ],
];
