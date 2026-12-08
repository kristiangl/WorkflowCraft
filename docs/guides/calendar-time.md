# Adding time from your calendar

If you track your day in a calendar, you can link it to WorkflowCraft and turn events into time entries one at a time. Nothing syncs on its own: an event only becomes a time entry when you choose it and add it.

## Linking your calendar

1. Click your name at the bottom of the sidebar to open **My account**. The **Calendar** section is on the **Profile** tab.
2. Paste your calendar's private iCal (.ics) address:
   - **Google Calendar**: Settings → your calendar → **Secret address in iCal format**.
   - **Outlook**: Settings → Calendar → Shared calendars → **Publish a calendar**, then copy the ICS link.

   `https://` and `webcal://` addresses both work.
3. Optionally pick a **Default task** (see [How an entry is filled in](#how-an-entry-is-filled-in)).
4. Choose **Save calendar settings**.

WorkflowCraft fetches the calendar once when you save. If it can't read it, the link is not saved and the error says why (see [Problems](#problems)).

The private address lets anyone who has it read your calendar, so treat it like a password. WorkflowCraft stores it encrypted and never shows it again; the Calendar section only shows which host it points to. To change it, paste a new address. To stop using it, tick **Unlink this calendar** and save.

The link belongs to your account and follows you between organisations. The default task is set separately in each organisation.

## Adding events to your timesheet

Open **Timesheets → My timesheet**. While the week can be edited (Draft or Returned), a **From your calendar** panel shows that week's events as faded cards, one column per day.

1. Click an event. The **Add time or leave** form fills in and shows **Preview from your calendar** with the event's title.
2. Check the job, task, date, hours and notes. Change anything that's wrong.
3. Choose **Add entry**.
4. Click the next event and repeat.

Choose **Clear** on the preview to empty the form without adding anything.

Each card shows the time, hours, title and the job it matched, or "No job number found". Some cards can't be clicked:

- **✓ Added**: you have already added this event. Each event occurrence can only be added once.
- If your organisation has turned off future time entries, events later than today stay greyed out until their day.

All-day events, cancelled events and events with no length don't appear. Repeating events show each occurrence in the week, including any moved or skipped occurrences.

The events are cached for ten minutes. If you've just changed your calendar, choose **Refresh** to fetch it again.

## How an entry is filled in

| Field | Filled with |
| --- | --- |
| Job | The first job number found in the event's title, or if the title has none, its description. Only Active and On hold jobs with an open task can match. Matching ignores case, and a number followed by `-`, `/`, `_` or `.` and more text still matches, so `WC-1042/02` or `367-stage2` names job `WC-1042` or `367`. |
| Task | Your default task on that job, if the job has it. Otherwise, if the job has only one open task, that task. Otherwise left for you to choose. |
| Date | The event's start date, in the organisation's timezone. |
| Hours | The event's length, to two decimal places (capped at 24). The organisation's rounding still applies when you save. |
| Notes | The event title, then the description on the next line, including the job number (up to 2,000 characters). |

If no job matches, the job is left empty and you pick it yourself. The rest of the form is still filled in.

All the usual [timesheet rules](timesheets.md#logging-time) apply when you add the entry: locked dates, 24 hours a day, open tasks and so on.

## Problems

| Message | Meaning |
| --- | --- |
| "Use the calendar's https:// or webcal:// address." | The address isn't a web address. Copy the iCal link again. |
| "That address did not return a calendar. Use the private iCal (.ics) address." | The link is to a web page, often the public calendar view, not the iCal feed. |
| "The calendar address answered with error …" | The calendar service refused the request. The private address may have been reset; copy it again. |
| "The calendar address could not be reached." or "The calendar host … could not be found." | The server couldn't connect. Check the link, or try again later. |
| "That calendar address points to a private network, which WorkflowCraft does not connect to." | WorkflowCraft only fetches calendars from public internet addresses, so it can't be pointed at the server's own network. Use a calendar published on the internet. |
| "The calendar is larger than 5 MB." | The calendar has too much history. Link a calendar with fewer events, or publish a smaller one. |
| "That calendar event is already on your timesheet." | The event was added already, possibly in another tab. Refresh the page. |

If the calendar link stops working after it was saved, the timesheet shows the error in the **From your calendar** panel with a link back to the settings.
