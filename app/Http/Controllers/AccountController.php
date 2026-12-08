<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\Calendar\CalendarEvents;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\CalendarFeed;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $url = $request->user()->calendar_url;

        return view('account.index', [
            'calendarHost' => $url ? parse_url($url, PHP_URL_HOST) : null,
            'tasks' => Task::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'defaultTask' => $request->attributes->get('organisation_membership')?->default_task_id,
        ]);
    }

    /** Link or unlink the calendar whose events can be added to timesheets, and choose the task they default to. */
    public function calendar(Request $request, CalendarFeed $feed, CalendarEvents $events)
    {
        $data = $request->validate([
            'calendar_url' => 'nullable|string|max:2000',
            'remove_calendar' => 'nullable|boolean',
            'default_task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')->where('organisation_id', \App\Models\Organisation::currentId())],
        ]);
        $user = $request->user();
        if ($request->boolean('remove_calendar')) {
            $user->forceFill(['calendar_url' => null])->save();
        } elseif (filled($data['calendar_url'] ?? null)) {
            $url = CalendarFeed::normalise($data['calendar_url']);
            try {
                // Read it once now, so a wrong link is caught here rather than on the timesheet.
                $events->parse($feed->fetch($url), CarbonImmutable::now(\App\Models\Organisation::timezone())->startOfWeek(CarbonImmutable::MONDAY));
            } catch (CalendarException $exception) {
                throw ValidationException::withMessages(['calendar_url' => $exception->getMessage()]);
            }
            $user->forceFill(['calendar_url' => $url])->save();
        }
        $request->attributes->get('organisation_membership')?->forceFill(['default_task_id' => $data['default_task_id'] ?? null])->save();

        return redirect()->route('account.index')->with('notice', 'Calendar settings saved.');
    }
}
