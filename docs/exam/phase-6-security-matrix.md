# Evently: security matrix (end of Phase 6)

One row per route group. "Guards" are listed in the order they run. "Tests" names test classes, not single methods. "Not proven" is what no automated test shows.

Test classes taken from the project notes and not re-read in this phase: LoginTest, RegistrationTest, AccessControlTest, OutputEscapingTest, EventListingTest, EventDetailPageTest, DraftVisibilityTest, HomePageTest, ProfilePageTest, ReserveTicketsTest, ReservationVoterTest, ReservationServiceTest, ReservationRaceTest, EventCrudTest, EventPosterUploadTest, TicketTypeCrudTest, VenueCrudTest, TicketTypeCapacityFloorTest, TicketTypeServiceTest, PosterStorageTest. Read them before quoting them in an answer.

## 1. Routes

| Route | Who | Guards | Tests | Not proven |
|---|---|---|---|---|
| `app_home` `app_event_index` `app_event_show` | anyone | id requirement `\d{1,9}`; drafts answer the same 404 as missing events; filters come from a GET form and invalid values are ignored with a 200; bound parameters, LIKE escaping, enum-whitelisted sort; Twig auto-escaping | HomePageTest, EventListingTest, EventDetailPageTest, DraftVisibilityTest, OutputEscapingTest, PublicRoutesSmokeTest | Sequential ids reveal roughly how many events exist; no rate limit on reads (Nginx `limit_req` is planned for Phase 8) |
| `app_register` | anyone | rate limit 10 POST per hour per IP (before hashing); form CSRF; only declared fields; shared password rules; UNIQUE constraint as backstop | RegistrationTest, RateLimitTest, PasswordConstraintsTest | Email enumeration ("already registered"): accepted trade-off, no mail in the project; the breached-password check is off in tests (external service) |
| `app_login` `app_logout` | anyone | form CSRF; login throttling 5 per 15 min; generic error; session fixation protection; inactive accounts refused by the user checker | LoginTest, SessionInvalidationTest | No dedicated logout-CSRF test is known |
| `app_profile` | ROLE_USER | access_control plus IsGranted; the form edits a DTO copy; CSRF; only the name can be bound | ProfilePageTest, AccessControlTest | |
| `app_profile_password` | ROLE_USER | access_control; rate limit 5 POST per 15 min per user; current password checked; same rules as registration and the new password must differ; CSRF; no extra fields; the hash change ends every session and the explicit logout ends this one | PasswordChangeTest, SessionInvalidationTest, UserTest, PasswordConstraintsTest | The explicit logout is redundant (removing only it fails no test: the session check is the other layer); no email warns the owner |
| `app_event_reserve` | ROLE_USER | access_control plus IsGranted; rate limit 20 per 10 min per user (forged requests count too); 404 for missing or draft events; per-object CSRF; ticket type looked up only among the event's own; defensive integer parsing; service: quantity 1 to 10, event open, capacity checked under a row lock in one transaction | ReserveTicketsTest, ReservationServiceTest, ReservationServiceQuantityTest, ReservationRaceTest, RateLimitTest | A double click creates two reservations; no per-user cap per ticket type |
| `app_reservation_index` `app_reservation_cancel` | ROLE_USER | reference requirement `[0-9A-F]{16}` (random, no numeric id); 404; owner-only voter (IDOR) gives 403; per-object CSRF; the service refuses already cancelled and already started | MyReservationsTest, ReservationVoterTest, ReservationServiceTest | A functional 403 cannot tell the voter from the CSRF check (the voter is pinned by its unit test); no rate limit on cancel |
| `admin_*` (dashboard, clients, venues, events, ticket types, reservations) | ROLE_ADMIN | access_control on `^/admin` plus IsGranted on every controller (two locks); CSRF on every POST; requirements `\d{1,9}` and `[0-9A-F]{16}`; admin cancel has its own CSRF token and shares the service's "not after the start" rule; GET filters ignore invalid values; audit log with ids only | AdminRoutesAccessTest, AdminIdHandlingTest, ClientManagementTest, EventCrudTest, EventPosterUploadTest, TicketTypeCrudTest, TicketTypeCapacityFloorTest, VenueCrudTest, ReservationListTest, ReservationDetailAndCancelTest, DashboardTest | AdminIdHandlingTest covers `{id}` routes only (reference routes have their own tests); the admin capacity lock in TicketTypeService has no two-connection test; every admin sees every client email (by design) |
| poster upload (event forms) | ROLE_ADMIN | size and type checks on the server; random file name; stored outside executable paths; Nginx serves only random image names | EventPosterUploadTest, PosterStorageTest | EXIF is not stripped; a polyglot image is harmless only because Nginx never executes uploads |

## 2. Response headers

| Header | Set by | Tests |
|---|---|---|
| Content-Security-Policy: nonce per response, no unsafe-inline, no data: scripts, frame-ancestors none | SecurityHeadersListener | ContentSecurityPolicyTest, SecurityHeadersTest, ImportMapCspTest |
| X-Content-Type-Options: nosniff | Symfony (pages), Nginx (uploads and static files) | SecurityHeadersTest, scripts/check-headers.sh |
| X-Frame-Options, Referrer-Policy, Permissions-Policy, Cross-Origin-Opener-Policy, Cross-Origin-Resource-Policy | SecurityHeadersListener | SecurityHeadersTest |

Not set: Cross-Origin-Embedder-Policy (could break a future cross-origin image) and HSTS (needs HTTPS, Phase 8).

## 3. Server layer

- Only `index.php` is executed. Any other `.php` path is a 404 (ZAP probed `/vendor/autoload_runtime.php` and got a 404).
- `/uploads/` serves only random image names, with nosniff. Request bodies are limited to 3 MB.
- `server_tokens off` hides the Nginx version. `expose_php = 0` and `fastcgi_hide_header` both hide `X-Powered-By`, and each was shown sufficient alone.
- Checked by `scripts/check-headers.sh` against the running stack. CI does not start the containers yet.
- Dev only: in debug mode Symfony removes the CSP from error pages, and the AssetMapper dev server skips every response listener. Asset headers must be checked against compiled files in Phase 8.

## 4. Threats and controls

| Threat | Controls |
|---|---|
| XSS | Twig auto-escaping with a test per output; nonce-based CSP; nosniff; ZAP found no XSS on normal pages |
| SQL injection | Doctrine bound parameters; enum values; LIKE escaping; garbage ids, pages and filters never reach SQL |
| CSRF | A token on every form, logout and state change; per-object tokens for reserve, cancel and delete; POST-only state changes; SameSite lax |
| Broken access control and IDOR | access_control plus IsGranted; owner-only voter; random references in URLs; a route guard that discovers every admin route |
| Sessions | Fixation protection; HttpOnly and SameSite; sessions end on deactivation, role change and password change |
| Brute force and abuse | Login throttling; rate limits on registration, reservation and password change |
| Information disclosure | Hidden versions; drafts look like missing events; vague rejection messages; ids only in logs |
| Supply chain | Composer and npm audit on every push and weekly; Actions pinned to commit SHAs; Dependabot with Symfony held on 7.4 |

## 5. Accepted limitations

- Email enumeration through the registration message.
- No email notices (password change, cancellation).
- CSRF tokens are per session, not one-time.
- Limiter counters live in the application cache. Behind a proxy the client IP needs `trusted_proxies` (Phase 8).
- The ZAP baseline was passive and ran against the dev stack only. No active scan was run.
- The COOP and CORP assertions were mutation-checked (5 failures when removed). These headers come from the Symfony listener, so they cover HTML pages only. Files that Nginx serves itself (posters and compiled assets) are expected not to carry them (inferred from the architecture, not measured).

## 6. Re-verify

    docker compose exec php composer quality
    docker compose exec php composer test
    scripts/check-headers.sh
