<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Timesheet;
use App\Models\TimesheetActivity;
use App\Models\TimesheetEntry;
use App\Models\TimesheetReminder;
use App\Models\User;
use App\Notifications\SubmitTimesheetReminder;
use App\Notifications\TimesheetReviewed;
use App\Notifications\TimesheetSubmitted;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Approver and HR pages: reviewing timesheets and reminding people, by hand and
 * on the hourly schedule. Runs against the seeded database (MyISAM, no
 * cascades), so tearDown removes every row it made.
 */
class ApprovalTest extends TestCase
{
    private const WEEK = '2026-11-09';

    private array $userIds = [];

    private int $lastReminderId;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        // Friday of WEEK at 12:00 UTC: noon in Accra, 7 AM in New York.
        $this->travelTo(Carbon::parse('2026-11-13 12:00:00', 'UTC'));
        config(['timesheets.first_week' => self::WEEK]);
        // Reminding everyone also reaches staff already in the database, so tearDown removes every new reminder row.
        $this->lastReminderId = (int) TimesheetReminder::max('id');
    }

    protected function tearDown(): void
    {
        TimesheetReminder::where('id', '>', $this->lastReminderId)->delete();
        $timesheetIds = Timesheet::whereIn('user_id', $this->userIds)->pluck('id');
        TimesheetEntry::whereIn('timesheet_id', $timesheetIds)->delete();
        TimesheetActivity::whereIn('timesheet_id', $timesheetIds)->delete();
        Timesheet::whereIn('id', $timesheetIds)->delete();
        User::whereIn('id', $this->userIds)->delete();

        parent::tearDown();
    }

    private function makeUser(string $role, string $timezone = 'Africa/Accra'): User
    {
        $user = new User();
        $user->name = 'Approval Test ' . $role . ' ' . bin2hex(random_bytes(2));
        $user->email = 'approval-' . bin2hex(random_bytes(4)) . '@example.test';
        $user->password = Hash::make('a-sufficiently-long-password');
        $user->role_id = Role::idFor($role);
        $user->email_verified_at = now();
        $user->timezone = $timezone;
        $user->save();
        $this->userIds[] = $user->id;

        return $user;
    }

    private function submittedWeek(User $user, string $status = 'submitted'): Timesheet
    {
        $timesheet = $user->timesheets()->make(['week_start' => self::WEEK]);
        $timesheet->forceFill([
            'status' => $status,
            'total_hours' => 40,
            'timezone' => $user->timezone,
            'submitted_at' => $status === 'draft' ? null : now(),
        ])->save();

        return $timesheet;
    }

    private function submitThroughThePage(User $user)
    {
        return $this->actingAs($user)->put(route('timesheets.update', self::WEEK), [
            'action' => 'submit', 'hours' => ['8', '8', '8', '8', '8'], 'certify' => '1',
        ]);
    }

    public function test_only_approvers_and_hr_reach_the_approval_pages(): void
    {
        $this->get(route('approvals.index'))->assertRedirect(route('login'));

        foreach ([Role::EMPLOYEE, Role::ADMIN, Role::SUPER_ADMIN] as $role) {
            $this->actingAs($this->makeUser($role))->get(route('approvals.index'))->assertForbidden();
        }

        foreach ([Role::APPROVER, Role::HR] as $role) {
            $approver = $this->makeUser($role);
            $this->actingAs($approver)->get(route('auth.redirect'))->assertRedirect(route('approvals.index'));
            $this->actingAs($approver)->get(route('approvals.index'))
                ->assertOk()
                ->assertSee('Timesheet approvals')
                ->assertSee(route('approvals.timesheets.index'), false);
            // They fill in their own timesheets too.
            $this->actingAs($approver)->get(route('timesheets.index'))->assertOk();
        }
    }

    public function test_an_approver_returns_a_timesheet_with_a_reason_then_approves_the_fixed_one(): void
    {
        $employee = $this->makeUser(Role::EMPLOYEE);
        $approver = $this->makeUser(Role::APPROVER);

        $this->submitThroughThePage($employee)->assertRedirect(route('timesheets.index'));
        $timesheet = $employee->timesheets()->sole();
        Notification::assertSentTo($approver, TimesheetSubmitted::class);
        Notification::assertNotSentTo($employee, TimesheetSubmitted::class);

        $this->actingAs($approver)->get(route('approvals.index'))
            ->assertSee(route('approvals.timesheets.show', $timesheet), false);
        $this->actingAs($approver)->get(route('approvals.timesheets.show', $timesheet))->assertOk()->assertSee($employee->name);

        $showUrl = route('approvals.timesheets.show', $timesheet);
        $this->actingAs($approver)->from($showUrl)->put(route('approvals.timesheets.return', $timesheet), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->actingAs($approver)->put(route('approvals.timesheets.return', $timesheet), ['reason' => 'Friday hours are missing.'])
            ->assertRedirect(route('approvals.index'));

        $timesheet->refresh();
        $this->assertSame(['returned', 'Friday hours are missing.', $approver->id], [$timesheet->status, $timesheet->review_note, $timesheet->reviewed_by]);
        Notification::assertSentTo($employee, TimesheetReviewed::class, fn ($notification) => $notification->timesheet->status === 'returned');

        // The employee sees the reason, fixes the week and submits again.
        $this->actingAs($employee)->get(route('timesheets.week', self::WEEK))->assertSee('Friday hours are missing.');
        $this->submitThroughThePage($employee);

        $this->actingAs($approver)->put(route('approvals.timesheets.approve', $timesheet))->assertRedirect(route('approvals.index'));
        $timesheet->refresh();
        $this->assertSame(['approved', null], [$timesheet->status, $timesheet->review_note]);
        Notification::assertSentTo($employee, TimesheetReviewed::class, fn ($notification) => $notification->timesheet->status === 'approved');

        // Approved weeks cannot be approved or returned again.
        $this->actingAs($approver)->from($showUrl)->put(route('approvals.timesheets.approve', $timesheet))->assertSessionHas('error');
        $this->actingAs($approver)->from($showUrl)->put(route('approvals.timesheets.return', $timesheet), ['reason' => 'x'])->assertSessionHas('error');

        $this->assertSame(['submitted', 'returned', 'submitted', 'approved'],
            TimesheetActivity::where('timesheet_id', $timesheet->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_approvers_can_approve_their_own_week_and_several_at_once(): void
    {
        $approver = $this->makeUser(Role::APPROVER);
        $employee = $this->makeUser(Role::EMPLOYEE);
        $draftOwner = $this->makeUser(Role::EMPLOYEE);

        $own = $this->submittedWeek($approver);
        $other = $this->submittedWeek($employee);
        $draft = $this->submittedWeek($draftOwner, 'draft');

        $this->actingAs($approver)->from(route('approvals.index'))
            ->post(route('approvals.timesheets.approve-many'), ['timesheets' => [$own->id, $other->id, $draft->id]])
            ->assertSessionHas('success', 'Approved 2 timesheets.');

        $this->assertSame(['approved', $approver->id], [$own->refresh()->status, $own->reviewed_by]);
        $this->assertSame('approved', $other->refresh()->status);
        $this->assertSame('draft', $draft->refresh()->status);
        // No email about approving your own week.
        Notification::assertNotSentTo($approver, TimesheetReviewed::class);
        Notification::assertSentTo($employee, TimesheetReviewed::class);

        // Everyone is in the Person dropdown, so the rows are checked by their review links.
        $this->actingAs($this->makeUser(Role::HR))->get(route('approvals.timesheets.index', ['status' => 'approved', 'person' => $approver->id]))
            ->assertOk()
            ->assertSee(route('approvals.timesheets.show', $own), false)
            ->assertDontSee(route('approvals.timesheets.show', $other), false);
    }

    public function test_reminding_by_hand_emails_once_an_hour(): void
    {
        $approver = $this->makeUser(Role::APPROVER, 'America/New_York');
        $late = $this->makeUser(Role::EMPLOYEE);
        $done = $this->makeUser(Role::EMPLOYEE);
        $this->submittedWeek($done);

        $html = $this->actingAs($approver)->get(route('approvals.index'))->assertOk()->getContent();
        $this->assertStringContainsString('name="user" value="' . $late->id . '"', $html);
        $this->assertStringNotContainsString('name="user" value="' . $done->id . '"', $html);

        $remind = fn () => $this->actingAs($approver)->from(route('approvals.index'))
            ->post(route('approvals.reminders.store'), ['user' => $late->id, 'week' => self::WEEK]);

        $remind()->assertSessionHas('success');
        Notification::assertSentToTimes($late, SubmitTimesheetReminder::class, 1);
        $reminder = TimesheetReminder::where('user_id', $late->id)->sole();
        $this->assertSame(['due', $approver->id], [$reminder->kind, $reminder->sent_by]);

        // Within the hour, by hand or through Remind all, they are skipped.
        $remind()->assertSessionHas('info');
        $this->travel(30)->minutes();
        $this->actingAs($approver)->from(route('approvals.index'))->post(route('approvals.reminders.all'));
        Notification::assertSentToTimes($late, SubmitTimesheetReminder::class, 1);

        $this->travel(31)->minutes();
        $this->actingAs($approver)->from(route('approvals.index'))->post(route('approvals.reminders.all'));
        Notification::assertSentToTimes($late, SubmitTimesheetReminder::class, 2);

        // Only weeks still owed can be reminded about.
        $this->actingAs($approver)->post(route('approvals.reminders.store'), ['user' => $done->id, 'week' => self::WEEK])->assertNotFound();
    }

    public function test_automatic_reminders_go_out_once_at_each_persons_local_hour(): void
    {
        $accra = $this->makeUser(Role::EMPLOYEE, 'Africa/Accra');
        $newYork = $this->makeUser(Role::EMPLOYEE, 'America/New_York');

        // Friday 12:00 UTC is noon in Accra and 7 AM in New York.
        $this->artisan('timesheets:send-reminders')->assertSuccessful();
        Notification::assertSentToTimes($accra, SubmitTimesheetReminder::class, 1);
        Notification::assertNotSentTo($newYork, SubmitTimesheetReminder::class);

        $this->travel(10)->minutes();
        $this->artisan('timesheets:send-reminders');
        Notification::assertSentToTimes($accra, SubmitTimesheetReminder::class, 1);

        // 17:00 UTC is noon in New York.
        $this->travelTo(Carbon::parse('2026-11-13 17:00:00', 'UTC'));
        $this->artisan('timesheets:send-reminders');
        Notification::assertSentToTimes($newYork, SubmitTimesheetReminder::class, 1);
        Notification::assertSentToTimes($accra, SubmitTimesheetReminder::class, 1);

        // Monday 9 AM in Accra: last week is now overdue.
        $this->travelTo(Carbon::parse('2026-11-16 09:00:00', 'UTC'));
        $this->artisan('timesheets:send-reminders');
        Notification::assertSentToTimes($accra, SubmitTimesheetReminder::class, 2);
        $this->assertTrue(TimesheetReminder::where('user_id', $accra->id)->where('kind', 'overdue')->whereNull('sent_by')->exists());
        Notification::assertSentToTimes($newYork, SubmitTimesheetReminder::class, 1);
    }
}
