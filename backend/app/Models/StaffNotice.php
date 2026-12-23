<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line in the bell (App\Support\Notices). One per thing it is about: `type` + `subject` are unique. */
class StaffNotice extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
