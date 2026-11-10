<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Timesheet;
use App\Models\TimesheetActivity;
use App\Models\TimesheetEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Staff timesheets: the time zone prompt, saving and submitting a week, the
 * deadline on each person's own clock, and who can reach the pages. Runs
 * against the seeded database (MyISAM, no cascades), so tearDown removes
 * every row it made.
 */
class TimesheetTest extends TestCase
{
    private const WEEK = '2026-11-09';

    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Friday of WEEK at 20:00 UTC: 8 PM in Accra, 3 PM in New York, either side of the 5 PM deadline.
        $this->travelTo(Carbon::parse('2026-11-13 20:00:00', 'UTC'));
        config(['timesheets.first_week' => self::WEEK]);
        // Submitting rings every approver's bell, including approvers already in the database.
        Notification::fake();
    }

    protected function tearDown(): void
    {
        $timesheetIds = Timesheet::whereIn('user_id', $this->userIds)->pluck('id');
        TimesheetEntry::whereIn('timesheet_id', $timesheetIds)->delete();
        TimesheetActivity::whereIn('timesheet_id', $timesheetIds)->delete();
        Timesheet::whereIn('id', $timesheetIds)->delete();
        User::whereIn('id', $this->userIds)->delete();

        parent::tearDown();
    }

    private function makeUser(string $role, ?string $timezone = 'Africa/Accra'): User
    {
        $user = new User();
        $user->name = 'Timesheet Test ' . $role;
        $user->email = 'timesheet-' . bin2hex(random_bytes(4)) . '@example.test';
        $user->password = Hash::make('a-sufficiently-long-password');
        $user->role_id = Role::idFor($role);
        $user->email_verified_at = now();
        $user->timezone = $timezone;
        $user->save();
        $this->userIds[] = $user->id;

        return $user;
    }

    private function saveWeek(User $user, array $payload)
    {
        return $this->actingAs($user)
            ->from(route('timesheets.week', self::WEEK))
            ->put(route('timesheets.update', self::WEEK), $payload);
    }

    public function test_staff_pick_a_time_zone_before_their_first_timesheet_page(): void
    {
        $employee = $this->makeUser(Role::EMPLOYEE, timezone: null);

        $this->actingAs($employee)->get(route('timesheets.current'))->assertRedirect(route('timesheets.timezone'));
        $this->actingAs($employee)->get(route('timesheets.timezone'))->assertOk()->assertSee('Ghana (Accra)');

        $this->actingAs($employee)
            ->put(route('admin.profile.timezone'), ['timezone' => 'Mars/Olympus_Mons', 'first_time' => '1'])
            ->assertSessionHasErrors('timezone');

        // Carries on to the page that sent them to the prompt.
        $this->actingAs($employee)
            ->put(route('admin.profile.timezone'), ['timezone' => 'Africa/Accra', 'first_time' => '1'])
            ->assertRedirect(route('timesheets.current'));

        $this->assertSame('Africa/Accra', $employee->refresh()->timezone);
        $this->actingAs($employee)->get(route('timesheets.current'))->assertRedirect(route('timesheets.week', self::WEEK));
    }

    public function test_an_employee_saves_submits_and_withdraws_their_week(): void
    {
        $employee = $this->makeUser(Role::EMPLOYEE);

        $this->saveWeek($employee, ['action' => 'save', 'hours' => ['8', '8', '7.5'], 'employee_note' => 'Half day Wednesday'])
            ->assertRedirect(route('timesheets.week', self::WEEK))
            ->assertSessionHas('success');

        $timesheet = $employee->timesheets()->sole();
        $this->assertSame('draft', $timesheet->status);
        $this->assertSame('23.50', $timesheet->total_hours);
        $this->assertSame('Africa/Accra', $timesheet->timezone);
        $this->assertSame(['2026-11-09' => 8.0, '2026-11-10' => 8.0, '2026-11-11' => 7.5], $timesheet->hoursByDate());

        $this->actingAs($employee)->get(route('timesheets.week', self::WEEK))
            ->assertOk()
            ->assertSee('value="7.5"', false)
            ->assertSee('Half day Wednesday');

        // Submitting needs the certification tick.
        $this->saveWeek($employee, ['action' => 'submit', 'hours' => ['8', '8', '7.5']])->assertSessionHasErrors('certify');
        $this->assertSame('draft', $timesheet->refresh()->status);

        $this->saveWeek($employee, ['action' => 'submit', 'hours' => ['8', '8', '8', '8', '8'], 'certify' => '1'])
            ->assertRedirect(route('timesheets.index'));

        $timesheet->refresh();
        $this->assertSame('submitted', $timesheet->status);
        $this->assertSame('40.00', $timesheet->total_hours);
        $this->assertNotNull($timesheet->submitted_at);
        $this->assertNotNull($timesheet->certified_at);

        // Locked while submitted; withdrawing opens it again.
        $this->saveWeek($employee, ['action' => 'save', 'hours' => ['1']])->assertSessionHas('error');
        $this->assertSame('40.00', $timesheet->refresh()->total_hours);

        $this->actingAs($employee)->post(route('timesheets.withdraw', self::WEEK))->assertSessionHas('success');
        $this->assertSame('draft', $timesheet->refresh()->status);
        $this->assertNull($timesheet->submitted_at);

        $this->assertSame(['saved', 'submitted', 'withdrawn'],
            TimesheetActivity::where('timesheet_id', $timesheet->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_bad_hours_approved_weeks_and_future_weeks_are_refused(): void
    {
        $employee = $this->makeUser(Role::EMPLOYEE);

        $this->saveWeek($employee, ['action' => 'save', 'hours' => ['25', '7.3', '-1']])
            ->assertSessionHasErrors(['hours.0', 'hours.1', 'hours.2']);
        $this->saveWeek($employee, ['action' => 'submit', 'hours' => [], 'certify' => '1'])
            ->assertSessionHasErrors('hours');
        $this->assertFalse($employee->timesheets()->exists());

        $timesheet = $employee->timesheets()->make(['week_start' => self::WEEK]);
        $timesheet->forceFill(['status' => 'approved', 'total_hours' => 40, 'timezone' => 'Africa/Accra'])->save();

        $this->saveWeek($employee, ['action' => 'save', 'hours' => ['1']])->assertSessionHas('error');
        $this->assertSame(['approved', '40.00'], [$timesheet->refresh()->status, $timesheet->total_hours]);

        $this->actingAs($employee)->get(route('timesheets.week', '2026-11-16'))->assertNotFound();
        $this->actingAs($employee)->put(route('timesheets.update', '2026-11-16'), ['action' => 'save'])->assertNotFound();
        // Any day of a week opens that week's Monday.
        $this->actingAs($employee)->get(route('timesheets.week', '2026-11-12'))->assertRedirect(route('timesheets.week', self::WEEK));
    }

    public function test_the_deadline_follows_each_persons_time_zone(): void
    {
        $accra = $this->makeUser(Role::EMPLOYEE, 'Africa/Accra');
        $newYork = $this->makeUser(Role::ADMIN, 'America/New_York');

        $this->actingAs($accra)->get(route('timesheets.index'))
            ->assertOk()
            ->assertSee('Your timesheet for Nov 9 – 15, 2026 is overdue. It was due Friday, Nov 13 at 5:00 PM Accra time.');

        $this->actingAs($newYork)->get(route('AdminDashboard'))
            ->assertOk()
            ->assertSee('Your timesheet for Nov 9 – 15, 2026 is due Friday, Nov 13 at 5:00 PM New York time.')
            ->assertDontSee('is overdue');
    }

    public function test_only_staff_reach_timesheets_and_each_sees_only_their_own(): void
    {
        $this->get(route('timesheets.index'))->assertRedirect(route('login'));
        $this->actingAs($this->makeUser(Role::APPLICANT))->get(route('timesheets.index'))->assertForbidden();

        $employee = $this->makeUser(Role::EMPLOYEE);
        $this->actingAs($employee)->get(route('auth.redirect'))->assertRedirect(route('timesheets.index'));
        $this->actingAs($employee)->get(route('AdminDashboard'))->assertForbidden();
        $this->actingAs($employee)->get(route('timesheets.index'))
            ->assertOk()
            ->assertSee('GST Portal')
            ->assertSee('Submit Timesheet')
            ->assertDontSee(route('jobListings'), false);
        $this->actingAs($employee)->get(route('admin.profile'))->assertOk();

        $admin = $this->makeUser(Role::ADMIN);
        $this->actingAs($admin)->get(route('AdminDashboard'))
            ->assertOk()
            ->assertSee(route('timesheets.index'), false)
            ->assertSee('My Timesheets');

        // The admin's week is invisible to the employee, whose page for the same week starts empty.
        $this->saveWeek($admin, ['action' => 'save', 'hours' => ['6.25'], 'employee_note' => 'Admin private note']);
        $this->actingAs($employee)->get(route('timesheets.week', self::WEEK))
            ->assertOk()
            ->assertSee('Not started')
            ->assertDontSee('Admin private note');
        $this->actingAs($employee)->post(route('timesheets.withdraw', self::WEEK))->assertNotFound();
    }
}
