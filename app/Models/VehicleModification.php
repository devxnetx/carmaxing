<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One exact version of a car, such as "320d xDrive (184 hp)". */
class VehicleModification extends Model
{
    /** What picking a modification fills in. */
    public const FACTS = ['body_type', 'fuel_type', 'transmission', 'drivetrain', 'engine_power_hp', 'engine_displacement_cc'];

    protected $guarded = ['id'];

    public function model(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'model_id');
    }
}
