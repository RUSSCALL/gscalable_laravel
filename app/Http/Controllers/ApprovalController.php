<?php

namespace App\Http\Controllers;

use App\Actions\SendTimesheetReminder;
use App\Models\Timesheet;
use App\Models\User;
use App\Notifications\TimesheetReviewed;
use App\Support\StaffTimesheets;
use App\Support\TimesheetNotices;
use App\Support\TimesheetWeek;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Approver and HR pages: everyone's timesheets, reviewing them, and reminding
 * people who have not submitted. Approvers may approve their own timesheet.
 */
class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $weeks = StaffTimesheets::recentWeeks();
        $currentWeeks = $weeks->where('current', true);

        return view('approvals.index', [
            'outstanding' => StaffTimesheets::outstanding(),
            'waiting' => Timesheet::with('user:id,name,timezone')->where('status', 'submitted')->orderBy('submitted_at')->get(),
            'stats' => [
                'staff' => User::staff()->count(),
                'submitted' => $currentWeeks->where('submitted', true)->count(),
                'expected' => $currentWeeks->count(),
                'waiting' => Timesheet::where('status', 'submitted')->count(),
            ],
            'timesheetNotices' => TimesheetNotices::for($request->user()),
            'viewerTimezone' => $request->user()->timesheetTimezone(),
        ]);
    }

    public function timesheets(Request $request)
    {
        $query = Timesheet::with(['user:id,name', 'reviewer:id,name'])->latest('week_start')->orderBy('id');

        $week = $request->filled('week') ? TimesheetWeek::containing((string) $request->query('week'), 'UTC') : null;
        if ($week) {
            $query->where('week_start', $week->toDateString());
        }
        if ($request->filled('person')) {
            $query->where('user_id', (int) $request->query('person'));
        }
        if (array_key_exists($status = (string) $request->query('status'), Timesheet::STATUSES)) {
            $query->where('status', $status);
        }

        return view('approvals.timesheets', [
            'timesheets' => $query->paginate(25)->withQueryString(),
            'staff' => User::staff()->orderBy('name')->get(['id', 'name']),
            'filters' => ['week' => $week?->toDateString(), 'person' => $request->query('person'), 'status' => $status],
            'viewerTimezone' => $request->user()->timesheetTimezone(),
        ]);
    }

    public function show(Request $request, Timesheet $timesheet)
    {
        $timesheet->load(['user', 'entries', 'activities.user:id,name', 'reviewer:id,name']);

        return view('approvals.show', [
            'timesheet' => $timesheet,
            'days' => TimesheetWeek::days($timesheet->week_start),
            'hours' => $timesheet->hoursByDate(),
            'viewerTimezone' => $request->user()->timesheetTimezone(),
        ]);
    }

    public function approve(Request $request, Timesheet $timesheet)
    {
        if ($timesheet->status !== 'submitted') {
            return back()->with('error', 'Only a submitted timesheet can be approved.');
        }

        $this->review($timesheet, $request->user(), 'approved');

        return redirect()->route('approvals.index')
            ->with('success', "Approved {$timesheet->user->name}'s timesheet for " . TimesheetWeek::label($timesheet->week_start) . '.');
    }

    public function returnToEmployee(Request $request, Timesheet $timesheet)
    {
        $validated = $request->validate(
            ['reason' => ['required', 'string', 'max:1000']],
            ['reason.required' => 'Say what needs fixing so they can correct it.'],
        );

        if ($timesheet->status !== 'submitted') {
            return back()->with('error', 'Only a submitted timesheet can be returned.');
        }

        $this->review($timesheet, $request->user(), 'returned', $validated['reason']);

        return redirect()->route('approvals.index')
            ->with('success', "Returned {$timesheet->user->name}'s timesheet for " . TimesheetWeek::label($timesheet->week_start) . '.');
    }

    public function approveMany(Request $request)
    {
        $validated = $request->validate(
            ['timesheets' => ['required', 'array'], 'timesheets.*' => ['integer']],
            ['timesheets.required' => 'Tick at least one timesheet to approve.'],
        );

        $timesheets = Timesheet::with('user')->whereIn('id', $validated['timesheets'])->where('status', 'submitted')->get();
        foreach ($timesheets as $timesheet) {
            $this->review($timesheet, $request->user(), 'approved');
        }

        return back()->with('success', 'Approved ' . $timesheets->count() . ' ' . Str::plural('timesheet', $timesheets->count()) . '.');
    }

    public function remind(Request $request, SendTimesheetReminder $sendReminder)
    {
        $validated = $request->validate([
            'user' => ['required', 'integer'],
            'week' => ['required', 'date_format:Y-m-d'],
        ]);

        // Only weeks the dashboard lists as still owed can be reminded about.
        $entry = StaffTimesheets::outstanding()->first(fn ($entry) => $entry['user']->id === (int) $validated['user']
            && $entry['week']->toDateString() === $validated['week']);
        abort_unless($entry, 404);

        return back()->with(...$this->sendReminders(collect([$entry]), $request->user(), $sendReminder));
    }

    public function remindAll(Request $request, SendTimesheetReminder $sendReminder)
    {
        return back()->with(...$this->sendReminders(StaffTimesheets::outstanding(), $request->user(), $sendReminder));
    }

    private function review(Timesheet $timesheet, User $reviewer, string $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($timesheet, $reviewer, $status, $reason) {
            $timesheet->status = $status;
            $timesheet->reviewed_by = $reviewer->id;
            $timesheet->reviewed_at = now();
            $timesheet->review_note = $reason;
            $timesheet->save();
            $timesheet->logActivity($status, $reviewer, $reason);
        });

        $timesheet->setRelation('reviewer', $reviewer);

        // Nobody needs an email about approving their own week.
        if ($timesheet->user_id !== $reviewer->id) {
            try {
                $timesheet->user->notify(new TimesheetReviewed($timesheet));
            } catch (Throwable $e) {
                Log::error("Failed to notify user {$timesheet->user_id} about timesheet {$timesheet->id}: " . $e->getMessage());
            }
        }
    }

    /** @return array{0: string, 1: string} flash key and message */
    private function sendReminders($entries, User $sender, SendTimesheetReminder $sendReminder): array
    {
        $sent = $skipped = $failed = 0;

        foreach ($entries as $entry) {
            try {
                $sendReminder->handle($entry['user'], $entry['week'], $sender) ? $sent++ : $skipped++;
            } catch (Throwable $e) {
                $failed++;
                Log::error("Failed to send a timesheet reminder to user {$entry['user']->id}: " . $e->getMessage());
            }
        }

        $parts = array_filter([
            $sent ? 'Reminder sent to ' . $sent . ' ' . Str::plural('person', $sent) . '.' : null,
            $skipped ? $skipped . ' already reminded in the last hour, so skipped.' : null,
            $failed ? $failed . ' could not be sent; the error is in the log.' : null,
        ]);

        return [$failed ? 'error' : ($sent ? 'success' : 'info'), implode(' ', $parts) ?: 'Nobody needs a reminder right now.'];
    }
}
