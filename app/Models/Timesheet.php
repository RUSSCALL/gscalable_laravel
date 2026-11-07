<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Timesheet extends Model
{
    // status => [label, status-badge tone]
    public const STATUSES = [
        'draft' => ['Draft', 'neutral'],
        'submitted' => ['Submitted', 'info'],
        'returned' => ['Returned', 'danger'],
        'approved' => ['Approved', 'positive'],
    ];

    protected $fillable = [
        'week_start',
    ];

    // Eloquent does not read column defaults back, and an unsaved week is still shown as a draft.
    protected $attributes = [
        'status' => 'draft',
        'total_hours' => 0,
    ];

    protected $casts = [
        'week_start' => 'immutable_date',
        'total_hours' => 'decimal:2',
        'certified_at' => 'datetime',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function entries()
    {
        return $this->hasMany(TimesheetEntry::class)->orderBy('work_date');
    }

    public function activities()
    {
        return $this->hasMany(TimesheetActivity::class)->latest('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    /** @return array<string, float> work date (Y-m-d) => hours */
    public function hoursByDate(): array
    {
        return $this->entries->mapWithKeys(fn ($entry) => [$entry->work_date->toDateString() => (float) $entry->hours])->all();
    }

    public function logActivity(string $action, ?User $user, ?string $note = null): void
    {
        $this->activities()->create(['action' => $action, 'user_id' => $user?->id, 'note' => $note]);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function getStatusToneAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? 'neutral';
    }

    // 40 -> "40", 7.5 -> "7.5", 7.75 -> "7.75"
    public static function formatHours(float|string|null $hours): string
    {
        return rtrim(rtrim(number_format((float) $hours, 2, '.', ''), '0'), '.');
    }
}
