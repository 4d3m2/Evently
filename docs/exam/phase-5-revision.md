# Phase 5 revision notes (reservation engine)

Model answers written by the mentor, not marked student answers. Diagrams are Mermaid.
Diagrams 3 to 5 are based on the project notes, not a fresh read of the code.

## Rule of thumb for test classification
Ask: **what has to be booted?**
- Nothing, or only test doubles: **unit**.
- The kernel and the real database, but no HTTP request: **integration**.
- A full HTTP request through the whole stack: **functional**.

## Answers to the eight questions

**1. Why is "check capacity, then insert" unsafe, and how does `FOR UPDATE` fix it?**
The check and the insert are two separate steps. Two requests can both read "1 place left" before either one writes, and then both insert: 6 sold for a capacity of 5 (a race condition, check-then-act). `SELECT ... FOR UPDATE` on the `ticket_type` row makes concurrent reservations for the same ticket type queue up. The second one waits until the first commits. PostgreSQL's READ COMMITTED level gives each statement the data committed before that statement started. The second request's `SUM` therefore runs after it got the lock, and it sees the first reservation. Order: lock first, then read. The lock is per row, so other ticket types are not blocked.

**2. Why does `ReservationService` return a rejection from inside `wrapInTransaction()` instead of throwing it?**
If the closure throws, `wrapInTransaction()` rolls back **and closes the EntityManager**, so every later use of it in the same request fails. "Sold out" is a normal outcome, not a bug. The closure therefore returns either a `Reservation` or a `ReservationRejection`, and the exception is thrown after the transaction has ended. A test checks that the EntityManager is still open after a rejection.

**3. Why 403 for a foreign reservation reference but 404 for a draft event?**
Draft events have sequential integer ids, so a visitor can try ids. A 403 would confirm "this draft exists", and the 404 hides that. A reservation reference has 64 random bits and cannot be enumerated, so confirming that one exists leaks nothing useful, and 403 is more accurate. Trade-off: a 404 would be stricter, and this is documented.

**4. Why must the admin capacity edit take the same lock as the reservation service?**
A validator would check before the flush, which is check-then-act again. Timeline: the admin's check sees 50 sold and accepts capacity 60, a buyer commits 20 more (70 sold), and the admin's flush writes 60. The ticket type is now oversold. If both writers lock the same row, whoever comes second waits and sees the first one's committed result. Admin first: the buyer's `refresh` reads the new capacity. Buyer first: the admin's recount sees the buyer.

**5. Why `lock()` and not `refresh()` in `TicketTypeService`?**
`refresh()` reloads the row from the database and overwrites the entity. In the admin edit, the form has already bound the new values onto the entity, so a refresh would throw them away. `lock()` only takes the `FOR UPDATE` lock and keeps the edits. `ReservationService` wants the opposite: fresh committed values, so it uses `refresh`. `TicketTypeServiceTest` is green with the edited capacity saved, which supports this. The service also avoids `wrapInTransaction()`, because that always flushes and a refused change must not be saved.

**6. Three ways the reserve endpoint resists tampering, and the test for each.**
- **Per-event CSRF token** (`reserve_<id>`): `testAMissingCsrfTokenIsForbidden`, `testATokenIssuedForAnotherEventIsForbidden`.
- **Ticket type looked up only among the event's own ticket types**: `testATicketTypeOfAnotherEventIsRefused`.
- **Defensive parsing plus server-side rules**: `filter_var` and exactly two read fields, then the service re-checks quantity 1..10 and event state. `testTamperedInputIsRefusedWithoutCreatingAnything` (18 cases), `ReservationServiceQuantityTest`.
- Also: mass assignment is ignored (`testForgedExtraFieldsAreIgnored`), and drafts give 404 before the CSRF check (`testADraftEventIsA404EvenWithoutAValidToken`).

**7. What did the first race test get wrong, and how was it found?**
The buyers never overlapped. `InputStream::write()` only queues data, and the parent released and waited for the children one by one with `wait()`, so each buyer started after the previous one finished. The test passed with and without the lock. The mutation check exposed it (lock removed, still green), and a timestamp log showed the buyers started in sequence. The fix: release all of them, then poll all processes in one loop. After that the unlocked version fails with 8, 12 and 6 winners, and the locked version passes. Run time is not evidence: the locked run is slower because the winners queue.

**8. Classify, with a "what is booted" reason.**
- `ReservationRaceTest`: **integration**. It boots the kernel and the real database and **commits** rows, then starts separate PHP processes with their own connections. There is no HTTP request. Unlike `DatabaseTestCase`, nothing is rolled back.
- `CapacityFitsVenueTest`: **integration**. It lives in `tests/Integration/Validator` and boots the kernel and the database for the validator (based on its folder, not re-read).
- `AdminRoutesAccessTest`: **functional**. It sends real HTTP requests through the client to every admin route as an anonymous visitor and as an ordinary user.

**Bonus (IDOR test):** in `testAnotherUsersReservationCannotBeCancelled`, 403 can come from the voter or from the object-bound CSRF token (Alice's token is for `cancel_<her reference>`). The functional test can't tell which check refused, so `ReservationVoterTest` pins the voter. Controller order: 404, voter, CSRF, service.

## Diagram 1: two buyers racing for the last place

Without the lock (capacity 5, 4 already sold):

```mermaid
sequenceDiagram
    participant A as Buyer A
    participant B as Buyer B
    participant DB as PostgreSQL
    A->>DB: SUM confirmed = 4, so 1 place left
    B->>DB: SUM confirmed = 4, so 1 place left
    A->>DB: INSERT reservation (qty 1)
    B->>DB: INSERT reservation (qty 1)
    A->>DB: COMMIT
    B->>DB: COMMIT
    Note over DB: 6 sold, capacity 5: OVERSOLD
```

With `SELECT ... FOR UPDATE`:

```mermaid
sequenceDiagram
    participant A as Buyer A
    participant B as Buyer B
    participant DB as PostgreSQL
    A->>DB: BEGIN, SELECT ticket_type FOR UPDATE
    DB-->>A: lock granted
    B->>DB: BEGIN, SELECT ticket_type FOR UPDATE
    Note over B,DB: B waits
    A->>DB: SUM = 4, INSERT qty 1
    A->>DB: COMMIT (lock released)
    DB-->>B: lock granted, row re-read
    B->>DB: SUM = 5, so 0 left
    Note over B: rejected: NotEnoughPlaces, nothing inserted
    B->>DB: COMMIT
```

## Diagram 2: request path of `POST /reservations/{ref}/cancel`

```mermaid
flowchart TD
    A[Browser: POST /reservations/REF/cancel with _token] --> B[Nginx, then PHP-FPM, then Symfony kernel]
    B --> C{Router: path matches REF as 16 uppercase hex and method is POST?}
    C -- no --> C1[404 or 405]
    C -- yes --> D{Firewall and access_control ^/reservations: logged in?}
    D -- no --> D1[302 to /login]
    D -- yes --> E[IsGranted ROLE_USER]
    E --> F{Reservation with this reference exists?}
    F -- no --> F1[404]
    F -- yes --> G{Voter RESERVATION_CANCEL: is the user the owner?}
    G -- no --> G1[403 and security log]
    G -- yes --> H{CSRF token cancel_REF valid?}
    H -- no --> H1[403]
    H -- yes --> I[ReservationService::cancel]
    I --> J{Already cancelled, or event started?}
    J -- yes --> J1[flash error, 302 to /reservations]
    J -- no --> K[status Cancelled, cancelledAt set, flush]
    K --> L[flash success, 302 to /reservations]
```

Router before firewall is from my knowledge of Symfony's listener priorities, not verified in this repo.

## Diagram 3: entity-relationship diagram

```mermaid
erDiagram
    VENUE ||--o{ EVENT : hosts
    EVENT ||--o{ TICKET_TYPE : offers
    APP_USER ||--o{ RESERVATION : makes
    TICKET_TYPE ||--o{ RESERVATION : "is reserved in"

    VENUE {
        int id PK
        string name
        string address
        string city
        int capacity
        text description
    }
    EVENT {
        int id PK
        string title
        text description
        string posterFilename
        datetime startAt
        datetime endAt
        string status
        string category
        datetime createdAt
        int venue_id FK
    }
    TICKET_TYPE {
        int id PK
        string name
        string description
        int priceInCents
        int capacity
        int event_id FK
    }
    APP_USER {
        int id PK
        string email UK
        string fullName
        json roles
        string password
        bool isActive
        datetime createdAt
    }
    RESERVATION {
        int id PK
        string reference UK
        int quantity
        string status
        int unitPriceInCents
        datetime createdAt
        datetime cancelledAt
        int user_id FK
        int ticket_type_id FK
    }
```

Foreign keys: `Event.venue` RESTRICT, `TicketType.event` CASCADE, `Reservation.user` RESTRICT, `Reservation.ticketType` RESTRICT. Unique: `(event_id, name)` on ticket type. Reservation resolves the many-to-many between users and ticket types and carries its own attributes (quantity, price snapshot, status).

## Diagram 4: poster upload (from the project notes)

```mermaid
sequenceDiagram
    participant Ad as Admin browser
    participant N as Nginx
    participant S as Symfony
    participant P as PosterStorage
    participant FS as public/uploads/posters
    Ad->>N: POST /admin/events/ID/edit (multipart, _token, file)
    Note over N: body over 3 MB gives 413
    N->>S: PHP-FPM
    S->>S: firewall, ROLE_ADMIN, form CSRF check
    S->>S: file constraints: max 2 MB, sniffed type jpeg/png/webp, max 6000 px
    S->>P: store(file)
    P->>P: sniff real type from content, ignore client name
    P->>FS: save as random 32-hex name, extension from sniffed type, chmod 0644
    S->>S: set posterFilename, flush, delete old file only if its name matches the own pattern
    S-->>Ad: flash and redirect
    Ad->>N: GET /uploads/posters/NAME.png
    Note over N: only ^/uploads/posters/[0-9a-f]{32}\.(jpg|png|webp)$ is served, static, nosniff. Everything else under /uploads/ is 404. PHP never runs there.
```

## Diagram 5: search request path (from the project notes)

```mermaid
flowchart TD
    A[GET /events?q=...&category=...&page=2] --> B[EventController::index]
    B --> C[EventFilterType: GET form with empty name, no CSRF]
    C --> D{Valid options?}
    D -- no --> D1[ignore the filter, show unfiltered, still 200]
    D -- yes --> E[EventFilter DTO]
    D1 --> F[PageNumber::fromRequest: never throws, capped at 100000]
    E --> F
    F --> G[EventRepository::paginatePublic]
    G --> G1[visibleToVisitors: published AND startAt > now UTC]
    G --> G2[LikeEscaper plus bound parameters for q]
    G --> G3[sort chosen through the EventSort enum whitelist]
    G1 --> H[Doctrine Paginator: count query plus page query]
    G2 --> H
    G3 --> H
    H --> I{page greater than total pages?}
    I -- yes --> I1[clamp the page and query again]
    I -- no --> J[render event/index.html.twig]
    I1 --> J
    J --> K[Twig auto-escaping, pagination links keep the filters]
```

Filter field names other than `q` and `category` are not confirmed.
