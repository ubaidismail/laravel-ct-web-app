# Email marketing workflow

## Goal

Help a salesperson move from an audience idea to a well-targeted email, then quickly check whether it reached people. Keep the main actions visible and use language that describes the work rather than implementation details.

## Main navigation

1. **Overview** — a quick start page with campaign activity and links to the next useful task.
2. **Campaigns** — the one campaign history and reporting page. Use **Create campaign** here to begin a new send.
3. **Contacts** — search and review individual records and subscription status.
4. **Import contacts** — add or update contacts from a spreadsheet, with consent confirmation.
5. **Segments** — define reusable audiences.
6. **Templates** — prepare reusable email content and preview it.
7. **SMTP channel / Access settings** — admin setup and permissions.

The dedicated send screen remains available as the campaign creation workflow, but is not a second campaign destination in the navigation. The list page no longer exposes a separate generic create/edit flow that could bypass the intended send process.

## Create and send a campaign

1. Open **Create campaign** from Overview or Campaigns.
2. Name the campaign and choose a saved segment, subscribed contacts, or direct email addresses. When selecting contacts, **To** can add extra addresses or send to those addresses alone. Addresses do not need to be created as contacts first. Ask users to confirm that direct recipients opted in; exclude any address already suppressed or unsubscribed.
3. Pick an email template and preview the content before delivery.
4. Confirm the sender and reply-to details. The active SMTP channel's global signature is appended to each campaign from that sender. Optionally send a test email.
5. Leave send time blank to queue now, or choose a future time to schedule.
6. Queue the campaign and return to Campaigns to follow its status and delivery results.

The send screen now sends directly to the campaign detail page after starting or scheduling. For a send-now campaign, the page shows preparation/sending status while the background worker processes recipients. The preview displays inbox sender, subject, and snippet alongside desktop and phone-sized email views, using the first eligible contact in the selected audience when one is available.

Opted-out and suppressed contacts must remain excluded, including when entered in **To**. The recipient estimate is a planning aid; final eligibility is resolved when the campaign audience is prepared. Direct recipients stay campaign recipients and are not added to Contacts.

## Campaign list and follow-up

Keep the list focused on campaign name, audience, send time, status, sent, delivered, and issues. Open **Analytics** for delivery detail. Scheduled campaigns can be cancelled; paused or failed campaigns can be resumed where supported. Use concise labels: “Sent” is easier to scan than “Provider accepted,” and “Issues” groups bounces and failures for a quick health check.

## UX decisions implemented

- Removed the duplicate campaign navigation destination; the campaign list is the single history page.
- Replaced the list’s generic create button with **Create campaign**, linked to the guided send screen.
- Removed generic create/edit campaign routes from the campaign resource so a second form cannot compete with the guided send workflow.
- Replaced the overview placeholder with a primary campaign action, useful campaign stats, and three task-oriented steps with direct links.
- Made audience and email setup explicit and described schedule behavior in plain language.
- Send-now submission redirects straight to campaign details; a future send time is scheduled and shown there.
- `{{first_name}}` falls back to the first word of `name` for older or manually entered contacts without a separate first-name field.
- Email preview includes inbox metadata and desktop/mobile device frames, and uses the current sender and selected audience’s sample contact.

## Sending worker requirement

Campaign preparation and recipient delivery use the `marketing_database` connection and the `email-marketing` queue. Keep a worker running with:

```sh
php artisan queue:work marketing_database --queue=email-marketing --sleep=3 --tries=3 --timeout=300
```

The local `composer dev` script already starts a listener for this queue. For production, install [the Supervisor example](../deploy/supervisor/marketing-queue-worker.conf.example), change its app path and service user, then run:

```sh
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status ct-app-marketing-worker
```

Supervisor starts the worker at boot and restarts it if it exits. Without a worker, send-now campaigns remain in preparation/sending status and queued messages are not delivered. The SMTP settings page includes these worker instructions for admins.
