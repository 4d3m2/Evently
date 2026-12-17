# Phase 7 revision: polish and small hardening

State at the end of the phase: 621 tests, 3445 assertions, quality clean (133 files).
Merged: PR 55 (robots.txt, favicon, meta description), PR 56 (array CSRF token), PR 57 (double-submit guard), the cancel confirmation, PR 59 (phpstan-doctrine).

## Reference box: classifying a test (rule: what has to be booted?)
- Nothing or doubles: unit.
- Kernel and real database, no HTTP: integration.
- A full HTTP request: functional.
- Files served by Nginx never reach Symfony: a shell check against the real stack (`scripts/check-headers.sh`).

## Definitions
- **Mutation check**: remove the protection on purpose and watch the test fail. A test that stays green protects nothing.
- **CSRF token**: a secret value tied to the session and to an action, sent with a state-changing request, so a forged cross-site request cannot supply it.
- **Idempotency**: repeating the same request has the same effect as sending it once. A disabled button is NOT idempotency.
- **Static analysis, level 8**: PHPStan checks types without running the code. An "ignore that was not matched" is a finding: the suppression is no longer needed.
- **Unmatched ignore**: a suppressed error that no longer occurs. It is the red step when removing a suppression.
- **X-Robots-Tag**: an HTTP header that tells crawlers not to index a response.
- **CSP and inline handlers**: our policy has no unsafe-inline for scripts, so an inline `onsubmit` attribute is blocked. Behaviour lives in a script loaded from our own origin.

## Model answers

### 1. Why does a test of a security property need a mutation check?
A green test only shows that the code passes it. It does not show the test can fail. Removing the protection and seeing the test go red proves the test actually watches the property. In this phase the double-submit marker test stayed GREEN on the first mutation, which exposed a stale Twig cache. After `cache:clear --env=test` the same mutation gave exactly one failure. Without the check we would have believed an unproven test. Limitation: a mutation proves the test notices one specific removal, not that it covers every way the property can break.

### 2. A tampered form sends `_token[]=x`. What happened before and after the change, and was security loosened?
Before: `getPayload()->getString('_token')` answered 400 (observed in five red tests). The action never ran, so it was a refusal, but it broke our convention that a bad token is always 403 and it depended on framework exception handling. After: `CsrfInput::token()` returns an empty string for anything that is not a string, so our own check refuses with 403, and nothing runs. Security was not loosened: no input that was refused before is accepted now, and the empty string is the value a missing token already produced. A number or boolean in a JSON body is now refused where it used to be cast to a string, which is stricter. Evidence: the diff touched one line plus one import in each of four controllers. Limitation: three older places keep their own copy of the same logic.

### 3. Why are robots.txt and the favicon checked in a shell script and not in PHPUnit?
They are plain files served by Nginx. The request never reaches Symfony, so a functional test cannot see the status, the content type or the nosniff header. `scripts/check-headers.sh` queries the real stack with curl. The favicon LINK in the page is rendered by Twig, so PHPUnit does test that. Limitation: the script is manual and not yet run in CI (planned for Phase 8).

### 4. Why is `Disallow: /admin` not in robots.txt?
robots.txt is public and only advisory. Listing `/admin` would advertise the path to an attacker and would not stop anyone. The real protection is authentication and `access_control`. The file lists only private client areas that should stay out of search results (login, register, profile, reservations).

### 5. Lighthouse reported "blocked from indexing" with X-Robots-Tag: noindex. Where does it come from?
It comes from Symfony's `DisallowRobotsIndexingListener` in the HttpKernel component. The framework option `disallow_search_engine_index` defaults to the debug flag, so it is on in the dev stack (`APP_ENV=dev`, debug true). Our code and our Nginx config never set it. Production runs with `APP_DEBUG=0` and should not send it, but that is a PREDICTION until we measure the production image (Phase 8). A Lighthouse score taken on the dev stack is not a production score.

### 6. What does a double-submit guard do and what does it not do?
It stops an accidental double click from sending two POSTs: on the first `submit` event it sets a flag and disables the submit button, and a `pageshow` handler resets both when the browser restores the page from its back/forward cache. It is client side only. Two tabs, a replayed request or a script still create two reservations, because the server has no one-time token and no per-user cap per ticket type (backlog). It is a usability fix and must not be presented as idempotency.

## Diagram: an array instead of a CSRF token

```mermaid
flowchart TD
  A["POST /admin/clients/ID/deactivate with _token[]=x"] --> B{"Firewall and ROLE_ADMIN"}
  B -- "no" --> C["Refused: login redirect or 403"]
  B -- "yes" --> D{"User with this id exists"}
  D -- "no" --> E["404"]
  D -- "yes" --> F["CsrfInput::token returns an empty string"]
  F --> G{"isCsrfTokenValid"}
  G -- "no" --> H["403 and nothing changes"]
  G -- "yes" --> I["Action runs"]
```

## Mutation record for this phase
| Change | Mutation | Result |
|---|---|---|
| robots.txt and favicon checks | checks added before the files | red on status and content type, then green (reported by me from the terminal) |
| Array CSRF token | tests written first, old code | 5 failures, all 400, then green with the helper |
| Double-submit marker | marker removed | first run GREEN (stale cache), second run after cache clear: 1 failure |
| Cancel confirmation | attribute renamed | 1 failure of 24 |
| phpstan-doctrine | ignore left in place | "ignore not matched" (red), then clean after removing it |

## Lessons 36 to 41
36. A mechanical `sed` that leaves the code broken until a manual step belongs in one command.
37. With a hook that runs the suite, plan commits only after the whole suite is green.
38. A template mutation needs `cache:clear --env=test` after the change AND after the restore.
39. Grep for existing behaviour before building: `data-confirm` already existed.
40. `getPayload()->getString()` answers 400 on an array token. Our convention is 403, so read the token through `CsrfInput::token()`.
41. `disallow_search_engine_index` defaults to debug. A dev-stack Lighthouse score or header is not the production result.

## Limits not to overclaim
The JavaScript (double-submit guard and the confirmation popup) is checked by a marker test and a manual browser run, not by automated browser tests. The array-token fix is applied to four admin controllers. The older copies in the client reserve, client cancel and admin cancel code were left as they are.

## Answer keys and marking (Phase 7)

### Q1: stale cache, the mechanism
Only `cache:clear --env=test` differed between the green and the red run. The test env runs with APP_DEBUG=false, so (hypothesis, never inspected) Twig did not recheck the template file and served the compiled copy in var/cache/test. The evidence is the pair of runs.

### Q4: why the confirmation step was tiny
`assets/app.js` already handled `data-confirm` and five admin forms used it. A grep showed only the client cancel form lacked the attribute (lesson 39). The test checks the attribute EXISTS on the right form. It does not check the wording, and it does not run the popup.

### Exercise: POST /admin/venues/{id}/delete
Order of checks:
1. Router: wrong method 405, id not matching `\d{1,9}` 404 (before the firewall, lesson 20).
2. Firewall: anonymous user redirected (302) to login.
3. Role check (`access_control ^/admin` and `#[IsGranted]`): ordinary user 403.
4. Venue lookup: unknown id 404.
5. CSRF check (`CsrfInput::token` then `isCsrfTokenValid`): 403.
6. Business rule: a venue that hosts events is not deleted (friendly message).
7. Delete and redirect.

| Case | Status | Refused by |
|---|---|---|
| Anonymous | 302 | firewall (redirect to login) |
| Ordinary user | 403 | role check |
| Admin, missing token | 403 | our CSRF check |
| Admin, `_token[]=x` before CsrfInput | 400 | framework input handling (observed) |
| Admin, `_token[]=x` after CsrfInput | 403 | our CSRF check |

### Marking
| Item | Mark |
|---|---|
| Q1 | partial (cause right, no mechanism) |
| Q2 | solid |
| Q3 | solid (nuance: a known path is not itself an exploit, authentication is the defence) |
| Q4 | partial (answered an adjacent question, second half right) |
| Exercise | partial (statuses right, order of checks missing) |
Progress: mechanisms are named more often. Next step: answer the question that was asked, and give the ORDER when asked for an order.
