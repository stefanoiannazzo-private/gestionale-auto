<?php

namespace App\Models;

use App\Enums\VehicleType;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleMake extends Model
{
    use BelongsToTenant;

    protected $fillable = ['category', 'name'];

    protected function casts(): array
    {
        return ['category' => VehicleType::class];
    }

    public function models(): HasMany
    {
        return $this->hasMany(VehicleModel::class, 'make_id');
    }
}
