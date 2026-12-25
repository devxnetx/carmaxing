<?php

namespace App\Console\Commands;

use App\Support\VehicleCatalog;
use Illuminate\Console\Command;

class SyncVehicleCatalog extends Command
{
    protected $signature = 'catalog:sync';

    protected $description = 'Add the brands and models from database/data/vehicle_catalog.json that are missing';

    public function handle(): int
    {
        $added = VehicleCatalog::sync();

        $this->info("Added {$added['brands']} brand(s) and {$added['models']} model(s).");

        return self::SUCCESS;
    }
}
