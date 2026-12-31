<?php

namespace Database\Seeders;

use App\Services\LobbyDisplay\DisplayPolicy;
use Illuminate\Database\Seeder;

/** Turns the lobby display on. What it shows comes from the other seeders. */
class LobbyDisplaySeeder extends Seeder
{
    public function run(): void
    {
        // It has an address once it has been turned on. What was chosen since then stands, even turning it off.
        if (DisplayPolicy::token() !== null) {
            return;
        }

        DisplayPolicy::save(
            enabled: true,
            layout: DisplayPolicy::layout(),
            panels: DisplayPolicy::panels(),
            seconds: DisplayPolicy::seconds(),
            locale: DisplayPolicy::locale(),
        );
    }
}
