<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * The slug never changes: filters and links rely on it. What people read comes from
     * lang/{locale}/services.php, keyed by the same slug.
     *
     * @var list<string>
     */
    private const CATALOG = [
        'water',
        'electricity',
        'grey_water_disposal',
        'black_water_disposal',
        'showers',
        'toilets',
        'wifi',
        'pets_allowed',
        'laundry',
        'fire_pit',
        'trash_bins',
    ];

    /**
     * Safe to run on every deploy: it only adds what is missing.
     */
    public function run(): void
    {
        foreach (self::CATALOG as $slug) {
            Service::firstOrCreate(['slug' => $slug]);
        }
    }
}
