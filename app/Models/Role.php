<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasFactory;

    public const SUPER_ADMIN = 'SuperAdmin';

    public const ADMIN = 'Admin';

    public const APPLICANT = 'job_applicant';

    public const EMPLOYEE = 'Employee';

    public const APPROVER = 'Approver';

    public const HR = 'HR';

    // Everyone who fills in a weekly timesheet.
    public const STAFF = [self::SUPER_ADMIN, self::ADMIN, self::EMPLOYEE, self::APPROVER, self::HR];

    // Who reviews timesheets; they may approve their own.
    public const APPROVERS = [self::APPROVER, self::HR];

    protected $fillable = [
        'role_name',
    ];

    // Looked up by name: ids differ between environments.
    public static function idFor(string $name): ?int
    {
        return static::where('role_name', $name)->orderBy('id')->value('id');
    }

    public function user() {
        return $this->belongsTo(user::class);
    }
}
