<?php

declare(strict_types=1);

return [
    'greeting' => 'Hello, :name',
    'review' => 'Review the place',
    'queue' => 'The places that wait for a review are in [the moderation queue](:url).',
    'to_review' => [
        'subject' => 'New place to review: :place',
        'line' => ':owner proposed the place «:place» and it waits for you to review it.',
    ],
    'changed' => [
        'subject' => 'A place changed and waits for review: :place',
        'line' => ':owner changed the place «:place» and it waits for a review again.',
        'before' => [
            'approved' => 'It was approved before, so it is not shown on the map until you review it again.',
            'rejected' => 'It was rejected before.',
        ],
    ],
    'published' => [
        'subject' => 'Your place is now published: :place',
        'line' => '«:place» is now on the map. Thank you for helping other travellers.',
        'action' => 'See the place',
    ],
    'rejected' => [
        'subject' => 'We could not publish your place: :place',
        'line' => 'We reviewed «:place» and we can not publish it for now.',
        'reason' => 'Reason: :reason',
        'comment' => 'Note from the reviewer: :comment',
        'again' => 'If you change the place to fix it, it goes back to review.',
        'action' => 'Change the place',
    ],
];
