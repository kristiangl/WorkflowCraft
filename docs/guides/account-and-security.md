# Your account and sign-in security

Click your name at the bottom of the sidebar to open **My account**. It has three tabs: **Profile**, **Sign-in security** and **Organisations**.

## Profile

Change your name, email and password.

## Signing in

- Enter your email and password.
- If you turned on an authenticator app, you are also asked for a code (or a recovery code).
- If you registered a passkey, you can sign in with it on its own.
- **Keep me signed in** lasts 30 days by default. An administrator of the main organisation can change that, or turn it off, under **Settings → General → Security**. Without it, sessions end after 8 hours idle (`SESSION_LIFETIME`, in minutes).
- If a form is submitted after the session expired, you return to the form with what you typed instead of seeing "Page expired".

## Authenticator app

On **Sign-in security** (you will be asked for your password first):

1. Scan the QR code with any authenticator app.
2. Enter a code to confirm.
3. Save the **recovery codes** somewhere safe. Each works once.

After it is confirmed, every password sign-in needs a code. No SMS or paid service is involved.

## Passkeys

Add a passkey on **Sign-in security**. A verified passkey can sign you in without a password. You can add several and remove any of them. Requirements:

- The site must be on HTTPS with `APP_URL` set to its exact origin.
- Keep the domain and application key stable, or existing passkeys stop working.
- The browser must support the native WebAuthn JSON API. If yours does not, use the password and authenticator route.

## When your organisation requires it

An administrator can require everyone to use an authenticator app or a passkey (**Settings → General → Security**). Members without one are sent to **Sign-in security** and cannot use the rest of the app until they set one up. They can still sign out or switch organisation.

## Forgotten password

Use **Forgot password** on the sign-in page. This needs mail to be configured (see [Configuration](../reference/configuration.md#mail)). If it is not, whoever runs the server can set a password over SSH. See [Command-line tools](../reference/command-line.md).

## Calendar

On the **Profile** tab, the **Calendar** section links a private iCal (.ics) calendar address and sets your default task, so you can add calendar events to your timesheet. See [Adding time from your calendar](calendar-time.md).

## Organisations

If you belong to more than one organisation, switch from this tab or by clicking the organisation name at the top of any page. Pending invitations appear here until you accept them. Your role and pay rate are separate in each organisation.
