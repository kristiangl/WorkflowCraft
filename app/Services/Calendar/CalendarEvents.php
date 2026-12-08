<?php

namespace App\Services\Calendar;

use App\Models\Organisation;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Sabre\VObject\Reader;

/** A person's calendar events for one timesheet week, with repeating events expanded. */
class CalendarEvents
{
    private const CACHE_SECONDS = 600;

    public function __construct(private CalendarFeed $feed) {}

    /** @return array{events: list<array>, error: ?string} */
    public function week(User $user, CarbonImmutable $start, bool $refresh = false): array
    {
        if (! $user->calendar_url) {
            return ['events' => [], 'error' => null];
        }
        $key = 'calendar-week:'.$user->id.':'.sha1($user->calendar_url).':'.Organisation::timezone().':'.$start->toDateString();
        if ($refresh) {
            Cache::forget($key);
        }
        try {
            return ['events' => Cache::remember($key, self::CACHE_SECONDS, fn () => $this->parse($this->feed->fetch($user->calendar_url), $start)), 'error' => null];
        } catch (CalendarException $exception) {
            return ['events' => [], 'error' => $exception->getMessage()];
        }
    }

    /**
     * Timed events starting in the week of $start, in the organisation's timezone. All-day and cancelled events are left
     * out because they are not time worked.
     *
     * @return list<array{key: string, title: string, description: string, date: string, start: string, end: string, minutes: int}>
     */
    public function parse(string $ics, CarbonImmutable $start): array
    {
        $zone = new DateTimeZone(Organisation::timezone());
        $from = new \DateTimeImmutable($start->toDateString().' 00:00:00', $zone);
        $until = $from->modify('+7 days');
        try {
            $calendar = Reader::read($ics, Reader::OPTION_FORGIVING | Reader::OPTION_IGNORE_INVALID_LINES);
            $expanded = $calendar->expand($from, $until, $zone);
        } catch (\Throwable) {
            throw new CalendarException('The calendar could not be read. Check the link is an iCal (.ics) address.');
        }

        $events = [];
        foreach ($expanded->select('VEVENT') as $event) {
            if (! isset($event->DTSTART) || ! $event->DTSTART->hasTime() || strtoupper((string) ($event->STATUS ?? '')) === 'CANCELLED') {
                continue;
            }
            $begins = CarbonImmutable::instance($event->DTSTART->getDateTime())->setTimezone($zone);
            $ends = isset($event->DTEND) ? CarbonImmutable::instance($event->DTEND->getDateTime())->setTimezone($zone)
                : (isset($event->DURATION) ? $begins->add($event->DURATION->getDateInterval()) : $begins);
            $minutes = min(24 * 60, (int) round(($ends->getTimestamp() - $begins->getTimestamp()) / 60));
            if ($minutes <= 0 || $begins < $from || $begins >= $until) {
                continue;
            }
            $events[] = [
                'key' => sha1((string) ($event->UID ?? '').'|'.$begins->utc()->format('Ymd\THis\Z')),
                'title' => trim((string) ($event->SUMMARY ?? '')) ?: '(No title)',
                'description' => trim(str_replace("\r\n", "\n", (string) ($event->DESCRIPTION ?? ''))),
                'date' => $begins->toDateString(), 'start' => $begins->format('g:i a'), 'end' => $ends->format('g:i a'),
                'sort' => $begins->getTimestamp(), 'minutes' => $minutes,
            ];
        }
        usort($events, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return $events;
    }
}
