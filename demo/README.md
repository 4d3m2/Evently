# Demo data

Fictional data for the live demo: 6 venues, 14 events (2 of them drafts), 25 clients and 75 reservations,
plus one generated poster per event. Nothing in `demo/` is used by the application itself.

| File | Purpose |
|---|---|
| `lib.php` | The catalog (venues, events, ticket types) and the poster generator. Plain PHP, no framework. |
| `posters.php` | Writes the posters. Runs during the image build and is not part of the image. |
| `seed.php`, `seed_data.php` | One-off script that fills an EMPTY database. Never runs inside the production container. |

## Create the data

1. Migrate the database.
2. Create the administrator with `app:create-admin` (the only way to get `ROLE_ADMIN`). Run it from the
   production image, so no SQL parameters or password hashes are printed.
3. Run the seed. It prints the host and database name and asks you to type the database name before it writes.
   It asks for a password for `demo.client@example.com` with hidden input. Leave it empty for no demo login.

        docker compose exec -e DATABASE_URL='postgresql://...' php php demo/seed.php

The seed refuses to run when any venue or event exists. Every address uses `example.com`. No password is stored in
the repository, and there is no password reset yet: write the demo passwords down when you type them.

## Posters

The Dockerfile `build` stage generates them (three lines under the comment `Demo posters`) and the image serves
them from `/uploads/posters/`. Uploads made through the admin are NOT durable on Render's free tier, because its
filesystem is erased on every restart, spin-down and redeploy. The baked posters come back each time.

## Remove it after the demo

1. Code: `git revert -m 1 <merge commit of the demo-data pull request>` removes the posters, the seed, the tests and
   the CI check in one commit. Or delete the three Dockerfile lines for the posters only.
2. Data, on a database that holds nothing but demo data (this deletes ALL reservations, events and venues, and every
   `@example.com` account that is not an administrator; use a real address for your own admin):

        BEGIN;
        DELETE FROM reservation;
        DELETE FROM ticket_type;
        DELETE FROM event;
        DELETE FROM venue;
        DELETE FROM app_user WHERE email LIKE '%@example.com' AND roles::text NOT LIKE '%ROLE_ADMIN%';
        COMMIT;

3. If events remain after the posters are removed from the image: `UPDATE event SET poster_filename = NULL;`
