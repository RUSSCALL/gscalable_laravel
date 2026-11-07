<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TimesheetEntry extends Model
{
    protected $fillable = [
        'work_date',
        'hours',
    ];

    protected $casts = [
        'work_date' => 'immutable_date',
        'hours' => 'decimal:2',
    ];

    public function timesheet()
    {
        return $this->belongsTo(Timesheet::class);
    }
}
