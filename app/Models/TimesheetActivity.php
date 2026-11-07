<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TimesheetActivity extends Model
{
    public const UPDATED_AT = null;

    // Read after the person's name: "Ama Mensah saved a draft".
    public const ACTIONS = [
        'saved' => 'saved a draft',
        'submitted' => 'submitted it',
        'withdrawn' => 'withdrew the submission',
        'returned' => 'returned it',
        'approved' => 'approved it',
    ];

    protected $fillable = [
        'action',
        'user_id',
        'note',
    ];

    public function timesheet()
    {
        return $this->belongsTo(Timesheet::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
