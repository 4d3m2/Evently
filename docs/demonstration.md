# Demonstrate Evently in ten minutes

[Setup](../README.md) · [Security evidence](security.md) · [Release procedure](deployment.md)

Use the local stack for changes. Show [the hosted application](https://eventlyatsha256.onrender.com) briefly to establish that the same project runs on Render. A cold start can take time. If Render, Neon or the network is unavailable, stay on localhost.

## Before the demonstration

- [ ] While online, complete the [installation and demo setup](../README.md). Verify both logins and at least one published future event. Demo dates are relative to the original seed date. Create another future event if needed.
- [ ] Prepare a JPEG, PNG or WebP image under 2 MB, at most 6,000 pixels on either side. A generated PNG from `public/uploads/posters/` works. Use a copy outside that directory for the file picker.
- [ ] Save the latest green CI and approved release summaries for offline use. Exclude credentials, cookies and private logs. Keep an administrator in one browser profile and a customer in another.
- [ ] Run the commands below from the repository root. Rehearse once with Wi-Fi disabled and reload the catalog to check styles, scripts and posters. Keep Docker running. Avoid fresh builds, dependency installs or live audits during an outage.

```bash
docker compose up -d --no-build --pull never
docker compose ps
scripts/check-headers.sh
docker compose exec php composer test
```

On localhost use [the home page](http://127.0.0.1:8080/), [events](http://127.0.0.1:8080/events) and [administration](http://127.0.0.1:8080/admin). The database should be healthy and all three services running. Pre-created accounts let you continue if the external breached-password service slows registration.

## Live walkthrough

| Time     | Action                                                                                                                                                                                                                                   | What the audience should see                                                                                                                               |
| -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0–1 min  | Open the public catalog, narrow the window, search for an event and combine city, category or date filters. Clear them.                                                                                                                  | Responsive navigation and relevant upcoming events. Open a details page to show prices and availability.                                                   |
| 1–2 min  | Register a fresh local customer with an unused example address. Log in and edit the name under `/profile`. Show `/profile/password`.                                                                                                     | Registration leads to login. The updated name persists. A completed password change requires signing in again.                                             |
| 2–4 min  | As admin, open Venues. Select an existing venue with capacity of at least 10 or create one. Create **Campus Workshop** with a description, a future UTC start, a later end, the Workshop category, venue and poster. Save and reopen it. | The event is a draft. Publish is disabled until a ticket type exists. The client cannot find it in the catalog.                                            |
| 4–5 min  | Add a **Standard** ticket type priced at 25.00 with capacity 10. Publish. As the client, search for **Campus Workshop** and reserve two.                                                                                                 | A reference appears immediately. The event has eight places left. The customer can see the confirmed reservation under `/reservations`.                    |
| 5–6 min  | Record the dashboard totals. As the client, cancel the new reservation and confirm. Reload the event and dashboard.                                                                                                                      | Capacity returns to ten. Confirmed reservations drop by one, cancelled reservations increase by one and tickets sold drop by two. The history row remains. |
| 6–7 min  | Reserve one more ticket. In admin Reservations, filter by event and confirmed status, open the new reference and cancel it.                                                                                                              | The admin can manage another customer's booking. The client's history reflects the cancellation.                                                           |
| 7–8 min  | Open `/admin` as the client. Then deactivate that client in the administrator's Clients page. Refresh `/profile` as the client. Reactivate and log in again.                                                                             | The client receives 403 on the admin route. Deactivation ends access on the next request. The account can be used again after reactivation.                |
| 8–10 min | Show one focused test, the concurrency example below and a successful release summary.                                                                                                                                                   | Explain what the checks prove, where the human approval occurs and how to verify the deployed build.                                                       |

Use a distinct event title for a second rehearsal. Unpublish the previous demo event to keep the catalog clear. Cancelled reservations still reference their original ticket types, so deletion can be refused.

## Evidence to keep ready

Pick the tests that answer the professor's questions. Each runs locally against the configured test environment.

```bash
docker compose exec php php bin/phpunit tests/Functional/Security/OutputEscapingTest.php
docker compose exec php php bin/phpunit tests/Integration/Repository/EventRepositoryFilterTest.php
docker compose exec php php bin/phpunit tests/Functional/Reservation/MyReservationsTest.php
docker compose exec php php bin/phpunit tests/Concurrency/ReservationRaceTest.php
```

- **XSS and injection.** Point to the escaped name in the output test and the bound keyword in `EventRepository`. The filter tests check literal wildcard characters and injection-shaped text.
- **CSRF and ownership.** Show separate cases for a missing token and another user's reference. A valid token alone does not authorize cancellation.
- **Concurrency.** For one remaining place and eight buyers, expect one confirmed ticket. The test synchronizes separate PHP processes and checks the committed rows. Show the [sequence diagram](architecture.md).
- **Delivery.** Explain the four PR checks, then show the [first approved release](https://github.com/4d3m2/Evently/actions/runs/51420251920). Compare the **current** successful release's build ID with [the hosted marker](https://eventlyatsha256.onrender.com/build.txt) when online. No release or database change is needed during the presentation.
