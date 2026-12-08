# Office wallboard

The wallboard is a large, read-only view of live jobs for a screen in the office. Each job shows its client, location, lead, hours budget and latest status note.

There are two versions.

## Signed-in wallboard

Open **Overview → Wallboard**. It updates itself about every 60 seconds and has a **Full screen** button. Use it on a computer where someone is signed in.

## Public wallboard (no sign-in)

For a TV or kiosk where nobody should sign in:

1. As an administrator, open **Settings → General → Office wallboard**.
2. Turn it on and set a **password** (at least 8 characters).
3. Choose a **refresh interval**: 1, 2, 5, 10, 15 or 30 minutes (default 5).
4. Save, then open the address shown on that page on the screen. It looks like `https://your-site/wallboard/<organisation number>`.
5. The screen asks for the password once and remembers it for about 400 days.

### How it behaves

- It reloads only when the server answers, so a dropped connection leaves the last view up.
- It asks the browser to keep the display awake where that is supported.
- It shows only that organisation's jobs that are on the dashboard and Active or On hold. It has no links into the app and cannot post updates.
- Pages are marked `noindex` and not cached.
- Unlock attempts are rate limited.

### Changing or revoking access

**Changing the password locks every screen**, including ones that remembered the old one. Turning the wallboard off makes the address return "not found".

Anyone who knows the address and password can see job names, client names, locations and status notes. Use a strong password and do not post the address in public.

## What the wallboard shows

Only jobs with **Show on dashboard** ticked, in Active or On hold state. Hide a job from the wallboard by clearing that box on the job. See [Jobs and tasks](jobs-and-tasks.md).
