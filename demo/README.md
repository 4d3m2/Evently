# Demo data

The fictional catalog contains 6 venues, 14 events (2 drafts), 30 ticket types, 25 clients and 75 reservations.
Each event has a generated poster. The application serves the results without loading the seed scripts.

| File                        | Purpose                                                                                                                 |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `lib.php`                   | The catalog (venues, events, ticket types) and the poster generator. Plain PHP, no framework.                           |
| `posters.php`               | Writes the posters. Runs during the image build and is not part of the image.                                           |
| `seed.php`, `seed_data.php` | Create the catalog and clients in a database with no venues or events. These scripts stay outside the production image. |

## Create the data

Use the [local setup](../README.md) for the laptop. For a separately authorized initial deployment, follow
[controlled database maintenance](../docs/deployment.md). The administrator is created separately.
Confirm the printed host and database before continuing. The seed refuses a catalog that already contains
a venue or event. Keep the chosen passwords in a password manager. There is no password reset flow.

Dates are calculated when the seed runs. If the events have started, they disappear from the upcoming
catalog. Publish a new future event for the [demonstration](../docs/demonstration.md).

## Posters

The Dockerfile `build` stage generates images for `/uploads/posters/`. Locally, rerun
`docker compose exec php php demo/posters.php public/uploads/posters` to restore missing demo PNGs.
This command leaves database records alone. Render restores baked posters after a restart, spin-down or
redeploy. New uploads made through the admin can disappear.

## Remove it after the demo

Unpublish demonstration events to hide them from the catalog and keep their reservation history. Removing
the poster generation step in the Dockerfile affects future builds only. Review the affected event records
before removing files. A shared database can contain real reservations and manually created events, so
back it up and review any permanent cleanup separately.
