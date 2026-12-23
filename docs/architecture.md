# How Evently handles a reservation

[Project overview](../README.md) · [Security evidence](security.md) · [Runtime and delivery](docker-ci.md)

A reservation belongs to one customer and one ticket type. The ticket type determines the event, price and available stock. A customer who needs two different types makes two reservations. Confirmation is immediate.

## From the browser to Symfony

```mermaid
flowchart TB
    subgraph Local["Development on the laptop"]
        L["Browser on port 8080"] --> N["Nginx container"]
        N -->|FastCGI| P["PHP-FPM container"]
        P --> D[("PostgreSQL 17 volume")]
    end
    subgraph Hosted["Hosted deployment"]
        B["Browser over HTTPS"] --> R["Render edge and proxy"]
        subgraph Image["One production container"]
            X["Nginx"] -->|FastCGI on loopback| F["PHP-FPM"]
        end
        R --> X
        F --> G[("Neon PostgreSQL")]
    end
```

In development, PHP reads the mounted checkout. In production, both processes read files copied into the same image. Nginx serves files such as posters directly. Application routes pass through [the front controller](../public/index.php), which boots the Symfony kernel using the Runtime component.

For a typical request to `GET /events`:

1. [SecurityHeadersListener](../src/EventListener/SecurityHeadersListener.php) generates a nonce early in `kernel.request`. Routing matches the path and method. The firewall handles authentication and path-based access rules where applicable.
2. Symfony resolves the controller and arguments. The [service configuration](../config/services.yaml) enables autowiring and autoconfiguration. For example, Symfony can supply an `EventRepository` by type. Named limiters use explicit service bindings.
3. [EventController](../src/Controller/EventController.php) binds query fields to an `EventFilter` through a Symfony form. [EventRepository](../src/Repository/EventRepository.php) builds a paginated Doctrine query. Its `visibleToVisitors()` rule restricts the catalog, home page and city choices to published events with a future start.
4. Twig renders HTML. [CspExtension](../src/Twig/CspExtension.php) makes the request nonce available to Twig. The response listener sets the matching policy and other headers before Nginx returns the response.

A direct event URL has different rules. Administrators can preview drafts. Other visitors get the same 404 for a draft and an unknown ID. A published event that has started can still have a details page, with booking closed.

## Persistence model

The diagram shows selected database columns from the [Doctrine mappings](../src/Entity/) and [migrations](../migrations/). Each child requires exactly one parent on each relationship. A parent can have zero or more children.

```mermaid
erDiagram
    venue ||--o{ event : hosts
    event ||--o{ ticket_type : offers
    ticket_type ||--o{ reservation : allocates
    app_user ||--o{ reservation : makes
    venue {
        int id PK
        string name
        string city
        int capacity
    }
    event {
        int id PK
        int venue_id FK
        string title
        string status
        string category
        datetime start_at
        datetime end_at
        string poster_filename
    }
    ticket_type {
        int id PK
        int event_id FK
        string name
        int price_in_cents
        int capacity
    }
    app_user {
        int id PK
        string email UK
        string password
        json roles
        boolean is_active
    }
    reservation {
        int id PK
        int user_id FK
        int ticket_type_id FK
        string reference UK
        int quantity
        int unit_price_in_cents
        string status
        datetime created_at
        datetime cancelled_at
    }
```

- `TicketType.event` owns its foreign key. `Event.ticketTypes` is the inverse collection. A ticket name must be unique within one event. An event starts as a draft and needs a ticket type to be published.
- PostgreSQL restricts deletion of a referenced venue, user or reserved ticket type. Deleting an event cascades to its types, subject to those restrictions. Cancelled reservations retain their links.
- [Reservation](../src/Entity/Reservation.php) generates a 16-character hexadecimal reference and copies the unit price into the reservation. Two tickets at 2,500 stored units still total 5,000 after an administrator changes the price. The application displays these amounts as 25.00 and 50.00 TND. Forms and templates use UTC for event times.
- The [dashboard](../src/Controller/Admin/DashboardController.php) counts accounts and published events. [ReservationRepository](../src/Repository/ReservationRepository.php) separately counts confirmed and cancelled reservations, sums confirmed ticket quantities and ranks up to five events by confirmed tickets.

## Booking the final place

The event page shows a snapshot. Two customers may both see one place left. The deciding count happens inside [ReservationService](../src/Service/ReservationService.php).

```mermaid
sequenceDiagram
    participant A as Buyer A
    participant B as Buyer B
    participant DB as PostgreSQL
    A->>DB: Begin and refresh ticket type FOR UPDATE
    DB-->>A: Row locked by A
    B->>DB: Begin and request the same row
    Note over B,DB: B waits while A holds the lock
    A->>DB: Sum confirmed quantities, insert one and commit
    DB-->>B: Lock acquired after A commits
    B->>DB: Sum confirmed quantities again
    DB-->>B: No places left
    B->>DB: End transaction without inserting
    Note over B: Show the capacity rejection
```

1. [ReservationController](../src/Controller/ReservationController.php) handles `POST /events/{id}/reserve`. It requires a signed-in user, consumes a rate-limit attempt, checks publication, validates an event-specific CSRF token and matches the ticket ID against that event's tickets. It gets the customer from the session.
2. The service checks quantity **1–10** and that the event is published and has yet to start. It opens a transaction, refreshes the ticket type with `PESSIMISTIC_WRITE` and subtracts **confirmed quantities** from capacity.
3. On success, the service persists a confirmed reservation. Doctrine's `wrapInTransaction()` flushes and commits. On insufficient capacity the closure returns a rejection value. The service raises the business exception after the transaction so this expected outcome leaves the entity manager usable.
4. The controller redirects back to the event with a reference or an error. The customer's history shows the newest 100 reservations, including cancellations.

[TicketTypeService](../src/Service/TicketTypeService.php) uses the same row lock when editing a capacity. It uses `lock()` to preserve form edits, then checks the confirmed total before flushing. [CapacityFitsVenueValidator](../src/Validator/CapacityFitsVenueValidator.php) separately checks the combined ticket allocation for one event against its venue. The [security guide](security.md) identifies the concurrency limits of these checks.

## Identity and cancellation

[Symfony Security](../config/packages/security.yaml) loads users by email, verifies passwords and runs [UserChecker](../src/Security/UserChecker.php) after authentication. The session carries identity between requests. [User::isEqualTo()](../src/Entity/User.php) lets Symfony reject a refreshed user after relevant account changes.

| Path                                          | Who can cancel                                                                                                                              | Shared rule                                                                  |
| --------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| `POST /reservations/{reference}/cancel`       | [ReservationVoter](../src/Security/ReservationVoter.php) compares the signed-in user's ID with the owner's ID, including for administrators | The reservation must still be confirmed and the event must have yet to start |
| `POST /admin/reservations/{reference}/cancel` | The [admin controller](../src/Controller/Admin/ReservationController.php) requires `ROLE_ADMIN` and its own CSRF token                      | Both controllers call `ReservationService::cancel()`                         |

Cancellation records a timestamp and changes the status. The next availability query excludes those tickets. There is no separate stock counter to increment.
