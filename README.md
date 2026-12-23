# Evently

[Live application](https://eventlyatsha256.onrender.com) · [Local demonstration](docs/demonstration.md) · [Architecture](docs/architecture.md) · [Security](docs/security.md) · [Docker and CI/CD](docs/docker-ci.md) · [Deployment and rollback](docs/deployment.md)

Evently is a university project for discovering events and reserving tickets. A customer chooses a ticket type and quantity, receives an immediate confirmation with a reference and can cancel before the event starts. The platform records the price at booking time. There is no shopping cart or payment processing.

| Visitor       | What they can do                                                                                                                                |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Public        | Browse upcoming events, search by title or description, filter by category, city and date, register and log in                                  |
| Customer      | Edit their name, change their password, reserve tickets and review or cancel reservations                                                       |
| Administrator | Manage venues, draft and publish events, upload posters, set ticket prices and capacities, manage clients and reservations, and view statistics |

Symfony 7.4 LTS runs on PHP 8.4 with Doctrine ORM and PostgreSQL 17. Twig renders responsive Bootstrap 5 pages. AssetMapper serves the CSS and JavaScript. PostgreSQL row locks protect the final places when buyers reserve concurrently.

## Run locally

Install Git, Docker with Compose v2, Node.js 22 with npm, Bash and curl. Start Docker, leave TCP port 8080 free and use an internet connection for the initial downloads. Run the following in a Linux shell. PHP and Composer run inside Docker.

### 1. Start the services and install dependencies

```bash
git clone https://github.com/4d3m2/Evently.git evently
cd evently
export USER_ID=$(id -u) GROUP_ID=$(id -g)
docker compose up -d --build
docker compose exec php composer install
npm ci
```

The build uses the host user and group IDs for files written into the checkout. Composer installs the locked PHP packages and runs Symfony's asset and import map setup. npm installs Prettier and Lefthook. The committed development defaults only apply to local development. A fresh checkout needs no production credentials.

### 2. Initialize both databases

PostgreSQL creates `evently` when the named volume is first initialized. Doctrine migrations create the tables. PHPUnit uses a separate database named `evently_test`.

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php composer db:test:create
docker compose exec php php bin/console doctrine:migrations:migrate --env=test --no-interaction
docker compose exec php php bin/console doctrine:schema:validate --env=test
```

Open [http://127.0.0.1:8080](http://127.0.0.1:8080). An empty catalog is expected before the first event is published. After pulling new migrations, repeat the two migration commands before running tests.

### 3. Prepare a local demonstration

On a fresh catalog, create a local administrator, generate the poster files and load the [fictional demo data](demo/README.md). Choose unique demonstration passwords of at least 12 characters at the prompts. Keep them private.

```bash
docker compose exec -e APP_DEBUG=0 php php bin/console app:create-admin admin@example.com "Demo Admin"
docker compose exec php php demo/posters.php public/uploads/posters
docker compose exec php php demo/seed.php
```

Check that the seed reports host `database` and database `evently` before typing `evently` to confirm. Enter a password for `demo.client@example.com` to enable the client login. An empty password leaves that account without a usable demo login. The seed refuses an existing venue or event. Skip it on an existing installation.

Log in at [`/login`](http://127.0.0.1:8080/login) and open [the dashboard](http://127.0.0.1:8080/admin) as the administrator. Use a separate browser profile for the client. The hosted service uses its own accounts and database.

## Check the installation

```bash
docker compose exec php composer quality
docker compose exec php composer test
npm run format:check
scripts/check-headers.sh
```

Quality covers Composer validation, PHP and YAML syntax, container wiring, PHP-CS-Fixer and PHPStan level 8. PHPUnit exercises the application and PostgreSQL. The header script also reaches Nginx. It reports expected development skips for debug errors and AssetMapper.

## Everyday commands

Run from the repository root.

| Command                                                              | Purpose                                                               |
| -------------------------------------------------------------------- | --------------------------------------------------------------------- |
| `docker compose up -d`                                               | Start the existing stack                                              |
| `docker compose ps`                                                  | Check container health and published ports                            |
| `docker compose logs -f nginx php`                                   | Follow local web and PHP logs                                         |
| `docker compose exec php php bin/console debug:router`               | List routes, paths and methods                                        |
| `docker compose exec php php bin/console cache:clear --env=test`     | Refresh the test container after routing, service or template changes |
| `docker compose exec php php bin/console doctrine:migrations:status` | Compare applied migrations with the checkout                          |
| `docker compose exec php composer fix`                               | Apply PHP formatting                                                  |
| `npm run format`                                                     | Apply Prettier to its configured files                                |
| `docker compose stop`                                                | Stop services while keeping local data                                |

Keep the database volume. Removing it deletes local accounts, events and reservations. Keep `public/uploads/` as well if the demonstration uses custom posters.

## Contributing

Use a focused branch and a pull request to `main`. Run the checks above with the development containers running. Lefthook validates Conventional Commits and runs the local checks. The [pipeline guide](docs/docker-ci.md) explains the four required checks, image publishing and the production approval gate.
