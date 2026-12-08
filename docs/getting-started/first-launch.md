# First launch

A fresh installation opens a setup wizard. It runs once.

## Step 1: create the organisation and administrator

1. Open the site. If no account exists you are redirected to `/setup`.
2. Outside the `local` environment, enter the **setup code**. WorkflowCraft writes it to `storage/app/private/setup-code.txt` inside the private application directory the first time the setup page opens. Read it with the host's file manager (turn on hidden files) or over SSH. The code stops a stranger who finds the site first from claiming it. It is deleted once the administrator exists.
3. Enter the organisation name, your name, email and a password of at least 12 characters.
4. You are signed in as the organisation's first administrator. The browser setup route then closes for good.

The first organisation is the **installation's main organisation**. Its administrators can use the in-app updater and set installation-wide options (see [Settings](../admin/settings.md#installation-wide-options)).

## Step 2: add your team

The wizard moves to the team page (**Settings → Organisation**).

- Add staff and managers by name, email and password. Each new person gets an account in this organisation.
- Set each person's **base pay rate**. It is captured on every timesheet entry and drives labour cost and payroll gross.
- Invite someone who already has an account in another organisation by email. They accept from their organisation switcher.

## Step 3: import from WorkflowMax (optional)

If you are moving from WorkflowMax by BlueRock, go to **Settings → Import** and follow [WorkflowMax import](../admin/workflowmax-import.md). Do this before staff start logging time, so imported records and new work sit together cleanly.

## Step 4: configure the organisation

Open **Settings → General** and set, at minimum:

- ABN, address and timezone. The timezone decides "today" and which week a date falls in.
- Invoice numbering (prefix, padding, next number) and payment terms.
- Payment instructions printed on invoices.
- Whether to require an authenticator app or passkey for everyone.

See the [Settings reference](../admin/settings.md) for every option.

## Step 5: set up the work catalogue

1. **Settings → Task catalogue**: create the kinds of work you bill, each with a default charge-out rate.
2. **Clients**: add clients, or rely on the import.
3. **Jobs → New job**: create the first job and add tasks to it.

## Step 6: set leave entitlements (if you use payroll)

Locking a payroll period needs each staff member to have a leave entitlement effective on or before the dates they worked. Set these under **Payroll** before your first lock. See [Leave and payroll](../guides/leave-and-payroll.md).

## If you get locked out

If no administrator can sign in and mail is not configured, create or reset one from the server:

```sh
php artisan workflow:admin you@example.com --name="Your Name"
php artisan workflow:password you@example.com
```

See [Command-line tools](../reference/command-line.md).
