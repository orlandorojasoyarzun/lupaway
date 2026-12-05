<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * The slug never changes: filters and links rely on it. The name is only what people read.
     *
     * @var array<string, string>
     */
    private const CATALOG = [
        'water' => 'Agua potable',
        'electricity' => 'Electricidad',
        'grey_water_disposal' => 'Vaciado de aguas grises',
        'black_water_disposal' => 'Vaciado de aguas negras',
        'showers' => 'Duchas',
        'toilets' => 'Baños',
        'wifi' => 'Wifi',
        'pets_allowed' => 'Admite mascotas',
        'laundry' => 'Lavandería',
        'fire_pit' => 'Fogón',
        'trash_bins' => 'Contenedores de basura',
    ];

    /**
     * Safe to run on every deploy: it only adds what is missing and never
     * overwrites a name that was changed on purpose.
     */
    public function run(): void
    {
        foreach (self::CATALOG as $slug => $name) {
            Service::firstOrCreate(['slug' => $slug], ['name' => $name]);
        }
    }
}
