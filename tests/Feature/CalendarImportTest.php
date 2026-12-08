<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organisation;
use App\Models\Task;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Models\WorkJob;
use App\Services\Calendar\CalendarEvents;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\CalendarFeed;
use App\Services\Calendar\EventMatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalendarImportTest extends TestCase
{
    use RefreshDatabase;

    private const ICS = <<<'ICS'
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//Example//EN
BEGIN:VTIMEZONE
TZID:Australia/Perth
BEGIN:STANDARD
DTSTART:19700101T000000
TZOFFSETFROM:+0800
TZOFFSETTO:+0800
END:STANDARD
END:VTIMEZONE
BEGIN:VEVENT
UID:design-review@example
DTSTART;TZID=Australia/Perth:20261124T090000
DTEND;TZID=Australia/Perth:20261124T103000
SUMMARY:367 design review
DESCRIPTION:Walk through the façade options\nwith the client
END:VEVENT
BEGIN:VEVENT
UID:standup@example
DTSTART:20261123T003000Z
DTEND:20261123T004500Z
RRULE:FREQ=DAILY;COUNT=10
EXDATE:20261125T003000Z
SUMMARY:Studio stand-up
END:VEVENT
BEGIN:VEVENT
UID:holiday@example
DTSTART;VALUE=DATE:20261126
DTEND;VALUE=DATE:20261127
SUMMARY:Public holiday
END:VEVENT
BEGIN:VEVENT
UID:cancelled@example
DTSTART:20261126T010000Z
DTEND:20261126T020000Z
STATUS:CANCELLED
SUMMARY:WC-1042 cancelled meeting
END:VEVENT
BEGIN:VEVENT
UID:next-week@example
DTSTART:20261201T010000Z
DTEND:20261201T020000Z
SUMMARY:367 next week
END:VEVENT
END:VCALENDAR
ICS;

    public function test_a_week_of_events_is_read_with_repeats_expanded(): void
    {
        Organisation::whereKey(1)->update(['name' => 'Example studio', 'timezone' => 'Australia/Perth']);
        Organisation::useByDefault(1);
        $events = app(CalendarEvents::class)->parse(self::ICS, CarbonImmutable::parse('2026-11-23'));

        // Daily stand-up on six days (one excluded), the design review; no all-day, cancelled or next-week events.
        $this->assertCount(7, $events);
        $review = collect($events)->firstWhere('title', '367 design review');
        $this->assertSame(['2026-11-24', '9:00 am', '10:30 am', 90], [$review['date'], $review['start'], $review['end'], $review['minutes']]);
        $this->assertSame("Walk through the façade options\nwith the client", $review['description']);
        $standups = collect($events)->where('title', 'Studio stand-up');
        $this->assertSame(['2026-11-23', '2026-11-24', '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29'], $standups->pluck('date')->values()->all());
        $this->assertSame('8:30 am', $standups->first()['start']);
        $this->assertCount(7, array_unique(array_column($events, 'key')));
    }

    public function test_job_numbers_are_found_and_the_default_task_chosen(): void
    {
        $client = Client::create(['name' => 'Harbour Co']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => '367', 'name' => 'Fit-out']);
        $other = WorkJob::create(['client_id' => $client->id, 'job_number' => 'WC-1042', 'name' => 'Survey']);
        $design = Task::create(['name' => 'Design']);
        $meetings = Task::create(['name' => 'Meetings']);
        $job->jobTasks()->create(['task_id' => $design->id]);
        $meeting = $job->jobTasks()->create(['task_id' => $meetings->id]);
        $survey = $other->jobTasks()->create(['task_id' => $design->id]);
        $assignments = $job->jobTasks->merge($other->jobTasks)->load('job');

        $matcher = new EventMatcher($assignments, $meetings->id);
        foreach (['367 design review' => $job->id, 'Re: #367' => $job->id, 'Call about 367-stage2' => $job->id, 'wc-1042: site visit' => $other->id,
            'Lunch' => null, '3670 is not a job' => null] as $text => $expected) {
            $this->assertSame($expected, $matcher->findJob($text), $text);
        }

        $event = ['title' => 'Design review', 'description' => 'Job 367, bring samples', 'date' => '2026-11-24', 'minutes' => 75];
        $this->assertSame(['job' => $job->id, 'task' => $meeting->id, 'date' => '2026-11-24', 'hours' => '1.25',
            'notes' => "Design review\nJob 367, bring samples"], $matcher->suggest($event));
        // No default on the job: its only open task is used; several and no default: left for the person to choose.
        $this->assertSame($survey->id, $matcher->suggest(['title' => 'WC-1042', 'description' => '', 'date' => '2026-11-24', 'minutes' => 60])['task']);
        $this->assertNull((new EventMatcher($assignments, null))->suggest($event)['task']);
    }

    public function test_only_public_https_calendars_are_fetched(): void
    {
        foreach (['10.0.0.5', '127.0.0.1', '169.254.169.254', '192.168.1.2', '100.64.1.1', '::1', 'fd00::1', '::ffff:127.0.0.1'] as $address) {
            $this->assertFalse(CalendarFeed::isPublic($address), $address);
        }
        $this->assertTrue(CalendarFeed::isPublic('142.250.70.206'));
        $this->assertSame('https://example.com/cal.ics', CalendarFeed::normalise(' webcal://example.com/cal.ics'));

        $feed = $this->feed(['calendar.example' => ['93.184.216.34'], 'inside.example' => ['10.1.2.3']]);
        Http::fake([
            'https://calendar.example/ok.ics' => Http::response(self::ICS, 200, ['Content-Type' => 'text/calendar']),
            'https://calendar.example/moved.ics' => Http::response('', 302, ['Location' => 'https://inside.example/secret.ics']),
            'https://calendar.example/page' => Http::response('<html>Sign in</html>', 200),
        ]);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $feed->fetch('webcal://calendar.example/ok.ics'));
        foreach (['http://calendar.example/ok.ics' => 'https://', 'https://inside.example/x.ics' => 'private network', 'https://10.0.0.1/x.ics' => 'private network',
            'https://calendar.example/moved.ics' => 'private network', 'https://calendar.example/page' => 'did not return a calendar'] as $url => $message) {
            try {
                $feed->fetch($url);
                $this->fail("{$url} was fetched");
            } catch (CalendarException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage(), $url);
            }
        }
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'inside.example') || str_contains($request->url(), '10.0.0.1'));
    }

    public function test_events_are_previewed_and_added_one_at_a_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 12:00', 'Australia/Perth'));
        Organisation::whereKey(1)->update(['name' => 'Example studio', 'timezone' => 'Australia/Perth']);
        $staff = User::factory()->create(['is_active' => true, 'base_pay_rate' => 40]);
        $client = Client::create(['name' => 'Harbour Co']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => '367', 'name' => 'Fit-out']);
        $design = Task::create(['name' => 'Design', 'default_billable_rate' => 180]);
        $assignment = $job->jobTasks()->create(['task_id' => $design->id]);
        $job->jobTasks()->create(['task_id' => Task::create(['name' => 'Admin'])->id]);
        $this->feed(['calendar.example' => ['93.184.216.34']]);
        $failing = false;
        Http::fake(['https://calendar.example/*' => function () use (&$failing) {
            return $failing ? Http::response('nope', 500) : Http::response(self::ICS, 200);
        }]);

        $this->actingAs($staff)->get(route('account.index'))->assertOk()->assertSee('Calendar address');
        $this->put(route('account.calendar'), ['calendar_url' => 'https://10.0.0.1/cal.ics'])->assertSessionHasErrors('calendar_url');
        $this->put(route('account.calendar'), ['calendar_url' => 'webcal://calendar.example/me.ics', 'default_task_id' => $design->id])->assertSessionHasNoErrors();
        $this->assertSame('https://calendar.example/me.ics', $staff->fresh()->calendar_url);
        $this->assertNotSame('https://calendar.example/me.ics', \DB::table('users')->where('id', $staff->id)->value('calendar_url'));
        $this->get(route('account.index'))->assertSee('Linked to a calendar at calendar.example');

        $page = $this->get(route('timesheets.index', ['week' => '2026-11-23']))->assertOk()->assertSee('From your calendar')->assertSee('367 design review');
        $review = collect($page->viewData('calendar')['events'])->firstWhere('title', '367 design review');
        $this->assertSame(['job' => $job->id, 'task' => $assignment->id, 'date' => '2026-11-24', 'hours' => '1.50'], array_intersect_key($review['suggestion'], array_flip(['job', 'task', 'date', 'hours'])));
        // Future events can be added unless the organisation turns future time off.
        $this->assertFalse(collect($page->viewData('calendar')['events'])->firstWhere('date', '2026-11-28')['future']);
        \App\Models\Organisation::whereKey(1)->update(['settings' => ['future_time' => false]]);
        $this->assertTrue(collect($this->get(route('timesheets.index', ['week' => '2026-11-23']))->viewData('calendar')['events'])->firstWhere('date', '2026-11-28')['future']);
        \App\Models\Organisation::whereKey(1)->update(['settings' => null]);

        $add = ['job_id' => $job->id, 'job_task_id' => $assignment->id, 'entry_date' => '2026-11-24', 'hours' => '1.50',
            'notes' => $review['suggestion']['notes'], 'calendar_event' => $review['key']];
        $this->post(route('timesheets.store'), $add)->assertRedirect();
        $entry = TimesheetEntry::sole();
        $this->assertSame([$review['key'], "367 design review\nWalk through the façade options\nwith the client"], [$entry->calendar_event, $entry->notes]);
        $this->post(route('timesheets.store'), $add)->assertSessionHasErrors('calendar_event');
        $this->assertTrue(collect($this->get(route('timesheets.index', ['week' => '2026-11-23']))->viewData('calendar')['events'])->firstWhere('key', $review['key'])['added']);

        // A calendar that stops answering shows a message instead of breaking the timesheet.
        $failing = true;
        $this->get(route('timesheets.index', ['week' => '2026-11-30', 'refresh_calendar' => 1]))->assertOk()->assertSee('answered with error 500');
        $this->put(route('account.calendar'), ['remove_calendar' => 1])->assertSessionHasNoErrors();
        $this->assertNull($staff->fresh()->calendar_url);
        $this->get(route('timesheets.index'))->assertDontSee('From your calendar');
    }

    /** @param array<string, list<string>> $dns */
    private function feed(array $dns): CalendarFeed
    {
        $feed = new class($dns) extends CalendarFeed
        {
            public function __construct(private array $dns) {}

            protected function lookup(string $host): array
            {
                return $this->dns[$host] ?? [];
            }
        };
        $this->app->instance(CalendarFeed::class, $feed);

        return $feed;
    }
}
