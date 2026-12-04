<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->double('latitude')->after('type');
            $table->double('longitude')->after('latitude');
        });

        // Impossible coordinates would break the map, so the database itself refuses them.
        DB::statement('ALTER TABLE places ADD CONSTRAINT places_latitude_range CHECK (latitude BETWEEN -90 AND 90)');
        DB::statement('ALTER TABLE places ADD CONSTRAINT places_longitude_range CHECK (longitude BETWEEN -180 AND 180)');

        // The point is derived from latitude and longitude, never written by hand,
        // so the two can not drift apart.
        DB::statement('
            ALTER TABLE places ADD COLUMN location geography(Point, 4326)
            GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)::geography) STORED
        ');
        DB::statement('CREATE INDEX places_location_gist ON places USING GIST (location)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS places_location_gist');

        Schema::table('places', function (Blueprint $table) {
            $table->dropColumn(['location', 'latitude', 'longitude']);
        });
    }
};
