<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRule extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['enabled' => 'boolean', 'settings' => 'array'];

    public function examination()
    {
        return $this->belongsTo(Examination::class);
    }
}
