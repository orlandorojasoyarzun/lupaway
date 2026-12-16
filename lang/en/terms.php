<?php

// {controller}, {email}, {terms} and {privacy} are filled in by resources/views/legal/document.blade.php.
return [
    'title' => 'Terms of use',
    'sections' => [
        'service' => [
            'heading' => 'What LupaWay is',
            'paragraphs' => [
                'LupaWay is a collaborative directory of places for motorhome, camper and van travellers: a map where anyone can look at the places and, with an account, propose others. It is made by {controller}.',
            ],
        ],
        'content' => [
            'heading' => 'What you send',
            'paragraphs' => [
                'If you propose a place you promise that what you write is true and as accurate as you can make it. The photo you upload must be your own, or you must have permission from whoever took it to publish it. Do not include personal data of other people, such as names, phone numbers or number plates, or photos in which someone can be recognised.',
                'You must not send places that break the law, that invite people to enter or camp on private property without the permission of its owner, or places that are false or are advertising.',
            ],
        ],
        'moderation' => [
            'heading' => 'Review of the places',
            'paragraphs' => [
                'Every place is reviewed before it is shown. Whoever moderates can approve it, reject it with a reason, or remove it later if it stops meeting these terms.',
            ],
        ],
        'license' => [
            'heading' => 'What you let us do with what you send',
            'paragraphs' => [
                'What you send stays yours. By sending it you give us a non-exclusive, free licence to show it on LupaWay, on the map and on the pages of the site, for as long as the place is published. We will not use it for anything else or sell it.',
            ],
        ],
        'responsibility' => [
            'heading' => 'Responsibility',
            'paragraphs' => [
                'The places are sent by people and may be inaccurate, wrong or out of date since they were published. Before you go, check that you may be there: every place has its own rules, and the laws and regulations of Chile, the signs on the spot and the instructions of the authorities apply.',
                'Whoever travels is responsible for where they stop and for what they do. LupaWay is not liable for damage, fines or losses that come from using the information on the site, except what the law does not allow to be excluded.',
            ],
        ],
        'accounts' => [
            'heading' => 'Accounts',
            'paragraphs' => [
                'To propose places you need an account with a verified email. Keep your password and do not share it: you are responsible for what is done with your account.',
                'We may suspend or close an account that breaks these terms, for example if it sends false places or abuses the site. You can ask us to close yours by writing to {email}. What happens to your data is in the {privacy}.',
            ],
        ],
        'law' => [
            'heading' => 'Applicable law and contact',
            'paragraphs' => [
                'These terms are governed by the laws of Chile. For any question or complaint write to {email}.',
            ],
        ],
        'changes' => [
            'heading' => 'Changes to the terms',
            'paragraphs' => [
                'We may change these terms. We will publish the new version here with its date, and if you keep using LupaWay afterwards it is understood that you accept it.',
            ],
        ],
    ],
];
