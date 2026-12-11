<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AutomationRun extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['configuration' => 'array', 'details' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function rule()
    {
        return $this->belongsTo(AutomationRule::class, 'automation_rule_id');
    }

    public function examination()
    {
        return $this->belongsTo(Examination::class);
    }
}
