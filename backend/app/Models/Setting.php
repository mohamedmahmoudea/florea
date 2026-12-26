<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['governorates' => 'array', 'theme' => 'array', 'ambience' => 'array', 'popup' => 'array', 'mail' => 'array', 'alerts' => 'array', 'monthly' => 'array', 'deposit_percent' => 'int', 'family_enabled' => 'bool', 'promo_on' => 'bool', 'promo_closable' => 'bool'];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::create([
            'governorates' => [],
            'theme' => config('florea.theme.default'),
        ]);
    }
}
