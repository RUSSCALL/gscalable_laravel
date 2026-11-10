<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TimesheetReminder extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'week_start',
        'kind',
        'sent_by',
    ];

    protected $casts = [
        'week_start' => 'immutable_date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
