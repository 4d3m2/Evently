# Phase 6 revision notes (security consolidation)

Model answers written by the mentor, not marked student answers. The diagrams are Mermaid, based on code read in this phase (listeners, `User::isEqualTo`, the Symfony ErrorListener and AssetMapper subscribers). Facts about browser behaviour come from the CSP specification as the mentor remembers it, and are marked "as far as I know".

## Rule of thumb for test classification
Ask: **what has to be booted?**
- Nothing, or only test doubles: **unit**.
- The kernel and the real database, but no HTTP request: **integration**.
- A full HTTP request through the whole stack: **functional**.

## Definitions
- **XSS**: an attacker's script runs in a victim's browser, in the origin of our site. Stored (saved then shown), reflected (echoed from the URL) or DOM-based.
- **CSP**: a response header listing where scripts, styles, images and forms may come from. The browser enforces it.
- **Nonce**: a random value placed in the CSP header and on each allowed inline script. Inline code without the value is refused.
- **`nosniff`**: the browser must trust the declared content type and not guess one.
- **Clickjacking**: our page is framed by another site and the victim clicks unknowingly. Blocked by `frame-ancestors 'none'` and `X-Frame-Options: DENY`.
- **CSRF**: a foreign site makes the victim's browser send a state-changing request with their cookies. Stopped by an unguessable token the foreign site cannot read.
- **IDOR**: using someone else's object id. Stopped by an object-level check (the voter).
- **Rate limiting**: counting attempts per key and refusing above a limit (HTTP 429 with `Retry-After`).
- **Defence in depth**: several independent layers, so one failure is not a breach.
- **Information disclosure**: free hints for an attacker (versions, stack traces). Hiding them is not real protection, it removes a convenience.
- **Supply chain attack**: the attacker changes something you depend on (a package or a CI action) instead of attacking you.
- **Mutation check**: remove a protection on purpose and confirm that a test fails. A test never shown to fail proves nothing.

## Answers to the eight questions

**1. A script is injected through a comment field. Which two layers stop it, and why do we need both?**
Layer 1 is Twig auto-escaping: `<` becomes `&lt;`, so the input is displayed as text. Layer 2 is the nonce-based CSP: if one template ever forgets to escape (for example with `|raw`), the injected inline script has no nonce and the browser refuses it. The same applies to injected inline event handlers (`onerror=`), because the policy has no `'unsafe-inline'`. Escaping prevents the injection, and the CSP limits the damage when prevention fails. Limits: CSP does not stop HTML injection itself (defacement), and it only works in browsers that enforce it. Tests: `OutputEscapingTest` and the escaping assertions per output, `SecurityHeadersTest`, `testPagesUseNoInlineStylesOrHandlers`.

**2. Why must the nonce change with every response, and where is it created?**
A fixed nonce is a password printed in every page. The attacker reads it once from the page source or the header, then injects `<script nonce="thatvalue">` and the browser runs it. We create it with `random_bytes(16)` (base64), once per main request, in a `kernel.request` listener at priority 256, so it exists before routing and security. The Twig function `csp_nonce()` puts it on the inline import map scripts, and a `kernel.response` listener writes the same value into the header. Limitation: a page cached publicly would replay its nonce, so such pages must not be shared-cached. Tests: `testTheNonceChangesWithEveryResponse`, `testEveryInlineScriptCarriesTheNonceOfTheResponse`.

**3. Why no `'unsafe-inline'` and no `data:` in `script-src`?**
`'unsafe-inline'` allows every inline script, including the attacker's. As far as I know, browsers ignore it when a nonce is present, but we never rely on that fallback. `data:` in `script-src` lets an attacker inject `<script src="data:...">`. We met this for real: AssetMapper turns a CSS `import` in JavaScript into a `data:` JavaScript module, and the browser blocked it with a console message. The fix was to remove the CSS imports from `app.js` and link the two stylesheets in the template. `ImportMapCspTest` fails if a script imports a stylesheet again (shown by mutation: two failures).

**4. How does rate limiting work here, and why do the keys differ?**
`symfony/rate-limiter` with the `sliding_window` policy counts attempts in the cache pool `cache.rate_limiter`. A fixed window allows a double burst at the boundary, and the sliding window smooths that. Registration is limited to 10 POST per hour per client IP, because the visitor is anonymous. Reservation is limited to 20 per 10 minutes per user id, and password change to 5 per 15 minutes per user id. Only submissions count (opening a form is free), and the check runs before the expensive work (password hashing, lookups), so a refused request costs almost nothing. Over the limit the answer is 429 with a `Retry-After` header. The key matters: with one shared key every request drained one bucket and ten tests failed (mutation M3). Limitations: behind a proxy all visitors may share one IP (Phase 8 needs `trusted_proxies`, and never an unchecked `X-Forwarded-For`), and an attacker with many accounts gets many buckets.

**5. Why does changing the password require the current one, and why does every session end?**
A stolen or unattended session must not be enough to take over the account, so the form checks the current password with the `UserPassword` constraint. That field is also a guessing oracle for anyone holding a session, so it has its own limiter. The new password follows the same rules as registration (one shared `PasswordConstraints` class) and must differ from the current one. Sessions end because `User::isEqualTo()` compares the session copy with the database user on every request. The session stores only a crc32c checksum of the hash (`__serialize`), so after a change the comparison fails and the session is dropped. The explicit `logout()` is a second layer: removing only it fails no test (M2), and removing both fails four tests (M3). Limitation: there is no email to warn the owner.

**6. Why does the dev site behave differently from production for headers?**
Symfony's `ErrorListener::removeCspHeader` removes the CSP from error pages when debug is on, so the debug error page can render. The AssetMapper dev server answers at priority 2048, marks the response `X-Assets-Dev` and stops propagation, so none of our response listeners run on dev assets. PHPUnit runs with debug off, which is why the 404 header test passes while the dev stack differs. Consequences: test production behaviour with debug off, check asset headers against compiled files in Phase 8, and assert `APP_DEBUG=0` in the production checklist. Our `check-headers.sh` skips those two dev-only cases and does not hide other failures.

**7. Why pin Actions to commit SHAs, and what does Dependabot add?**
A tag such as `v6` can be moved by the author, or by an attacker who steals the account, and our CI would run the new code with repository access. A commit SHA cannot be moved. The mutation showed GitHub checks the hash: a one-character change gave "unable to find version" in all three jobs. The `# 2.40.0` comment is not checked, and Dependabot reads it to know what to bump. Dependabot version updates propose newer releases, while Dependabot security updates react to known vulnerabilities, and `composer audit` plus `npm audit` check the lockfile on every push and weekly. We hold Symfony on the 7.4 LTS line with an `ignore` rule for major versions.

**8. Why did the admin route guard fail, and what is a double lock?**
`AdminRoutesAccessTest` built each URL by replacing every placeholder with `1`. The new reference routes require `[0-9A-F]{16}`, so `/admin/reservations/1` matched no route, and the router answered 404 before the firewall ran. The test went red for the wrong reason. The fix fills each placeholder from a sample value and asserts that the sample matches the route's own requirement. A double lock means two independent layers (`access_control` on `^/admin` plus `#[IsGranted]` on every controller). Removing one changes nothing visible, so a mutation must remove both before you can claim the property is tested. For non-admins the role check runs first, so even an unknown reference gives 403 and never reveals which references exist.

## Diagram 1: the nonce, from request to browser

```mermaid
sequenceDiagram
    participant B as Browser
    participant N as Nginx
    participant S as Symfony
    B->>N: GET /
    N->>S: forward to index.php
    S->>S: kernel.request at priority 256 creates nonce X
    S->>S: Twig csp_nonce puts X on the import map scripts
    S->>S: kernel.response writes the CSP header with nonce X
    S-->>B: HTML and CSP header
    B->>B: runs scripts from the own origin or carrying X
    B->>B: refuses an injected inline script without X
```

## Diagram 2: the layers a request crosses

```mermaid
flowchart TD
    A["Browser"] --> B["Nginx: only index.php executes, 3 MB body limit, no version, nosniff on static files"]
    B --> C["Router: the URL must match the route requirements, else 404"]
    C --> D["Firewall and access_control: login or 403"]
    D --> E["Controller: IsGranted"]
    E --> F["Rate limiter: 429 with Retry-After"]
    F --> G["Route specific checks: 404, voter, CSRF"]
    G --> H["Service: business rules and the row lock"]
    H --> I["Response listener: CSP and the other security headers"]
    I --> A
```

## Diagram 3: one rate limited request

```mermaid
flowchart TD
    A["POST arrives"] --> B{"Which key?"}
    B -->|"anonymous"| C["client IP"]
    B -->|"logged in"| D["user id"]
    C --> E["consume one token from the bucket"]
    D --> E
    E --> F{"accepted?"}
    F -->|"yes"| G["continue: hash, validate, save"]
    F -->|"no"| H["429 Too Many Requests with Retry-After"]
```

## Diagram 4: a password change seen from two browsers

```mermaid
sequenceDiagram
    participant A as Browser A
    participant S as Symfony
    participant D as Database
    participant B as Browser B
    A->>S: POST /profile/password with current and new password
    S->>S: rate limit, UserPassword check, shared strength rules
    S->>D: store the new hash
    S-->>A: log out, flash message, redirect to login
    B->>S: any request with the old session
    S->>D: reload the user
    S->>S: isEqualTo compares the session checksum with the new hash
    S-->>B: not equal, session dropped, redirect to login
```

## Lessons of Phase 6
20. A route discovery test must build URLs that match the route requirements.
21. `nginx -t` through `docker compose run` tests a new container. Use `exec nginx nginx -T` or `--force-recreate`.
22. In debug mode Symfony removes the CSP from error pages.
23. `git ls-remote` sorts tags alphabetically (use `sort -V`), and a SHA pin must be the commit, not the tag object.
24. Add Dependabot `ignore` rules for the major lines you stay on before enabling it.
25. A scheduled workflow runs only from the default branch. A manual `workflow_dispatch` run is the proof.
26. Threshold mutations need a test input between the old and the new value.
27. A property protected by two layers needs a double-removal mutation.
28. Static files served by Nginx need their headers set in Nginx.
29. A passive scan still crawls and may submit forms: check the data and reset the limiter afterwards.
30. The AssetMapper dev server bypasses every response listener.
31. To claim a double lock, switch each layer off in turn with the other on. A directive in the wrong place proves nothing.
32. Restoring a file does not rebuild an image or recreate a container.
33. Commit messages must not contain commas (our hook refuses them).
34. PHPStan does not treat a PHPUnit assertion as proof: use `if (...) { self::fail(...); }`.
35. A nullable entity getter needs `?->` or an explicit check, even when the date is always set in practice.

## Pen-and-paper exercises
Answer keys are added after marking.
1. Four requests reach `POST /admin/reservations/0123456789ABCDEF/cancel`, and no reservation with that reference exists. For each, give the status code and the check that answers: (a) an anonymous visitor, (b) an ordinary logged-in user, (c) an administrator with no CSRF token, (d) an administrator with a valid token for another reservation.
2. Write a Content-Security-Policy header for a page that runs its own scripts and one inline script, shows images from its own origin and one `data:` icon, submits forms only to itself and must never be framed. Explain each directive in one phrase.

## Answer keys for the pen-and-paper exercises

**Exercise 1: POST /admin/reservations/0123456789ABCDEF/cancel, no such reservation**
- (a) Anonymous visitor: 302 to /login. The access_control rule on `^/admin` refuses an unauthenticated user, and the form_login entry point redirects. The controller never runs.
- (b) Ordinary logged-in user: 403. access_control wants ROLE_ADMIN and the user lacks it. The controller never runs, so the lookup never happens and the answer does not reveal whether the reference exists.
- (c) Administrator, no CSRF token: 404. The controller looks the reference up first, finds nothing and throws not found before the CSRF check.
- (d) Administrator, a valid token for another reservation: 404, for the same reason.
- The order is role, then lookup, then CSRF, then service. If the reservation existed, (c) and (d) would both be 403.

**Exercise 2: a CSP for a page with its own scripts and one inline script, own images and one data: icon, forms to itself only, never framed**

    Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-RANDOM'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'

- `default-src 'self'`: anything not listed below may come only from our own origin.
- `script-src 'self' 'nonce-RANDOM'`: our own script files, plus the one inline script that carries this response's nonce.
- `img-src 'self' data:`: our own images, plus the data: icon.
- `form-action 'self'`: forms may be submitted only to our own site.
- `frame-ancestors 'none'`: no site may frame this page (clickjacking).
- Extras that Evently also sets: `object-src 'none'` (no plugins) and `base-uri 'self'` (no hijacked base tag).
