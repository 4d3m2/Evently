# Docker and continuous delivery

[Local setup](../README.md) · [Architecture](architecture.md) · [Release procedure](deployment.md)

An **image** packages a filesystem and startup instructions. A **container** runs an instance of it. The development PHP container reads the live checkout. The production container runs a tested snapshot of the application. Rebuilding an image alone does not replace a running container.

## Development and production

| Concern  | [Development Compose](../docker-compose.yml)                                                                                           | [Production image](../Dockerfile)                                                                                     |
| -------- | -------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| HTTP     | Nginx listens at `127.0.0.1:8080` and forwards PHP to `php:9000`                                                                       | Render terminates HTTPS. Nginx listens on `PORT` and forwards to `127.0.0.1:9000`                                     |
| PHP      | PHP-FPM runs as a user mapped to the host UID and GID. Composer and developer tools are available.                                     | Supervisord manages Nginx and PHP-FPM. PHP workers run as `app`. Startup order alone cannot guarantee readiness.      |
| Files    | PHP mounts the project at `/app`. Nginx mounts `public/` read-only. AssetMapper serves development assets.                             | Nginx serves compiled files. PHP can write uploaded posters. Runtime file changes are ephemeral on Render.            |
| Database | PostgreSQL 17 is reachable as `database:5432` inside Compose. A named volume holds both databases. No host database port is published. | Neon persists data separately from the web container. Release approval and migration approval are separate decisions. |

The [Dockerfile](../Dockerfile) has four stages:

- **base** installs the PHP extensions for PostgreSQL, internationalization, OPcache and ZIP, and disables PHP version disclosure.
- **dev** adds Composer, Git and an unprivileged user. Compose selects this target.
- **build** installs locked production packages before copying application code so unchanged dependencies can use cached layers. It generates an authoritative autoloader, compiles AssetMapper files, warms Symfony's cache and creates demo posters.
- **prod** copies runtime files from `build` and adds [the web server, PHP pool, supervisor and entrypoint](../.docker/prod/). It omits PHPUnit, the test tree and the seed scripts. OPcache timestamp validation is off because code changes ship as new images.

For PHP image changes, export the host IDs as in the README and run `docker compose up -d --build php`. Recreate Nginx after changing its mounted configuration with `docker compose up -d --force-recreate nginx`. Inspect the running server using `docker compose exec nginx nginx -T`.

## Feedback before a merge

[Lefthook](../lefthook.yml) runs lint, PHP style and frontend formatting according to staged file patterns. The commit message hook checks the Conventional Commit form with a subject of up to 72 characters after the prefix, or a merge message. Before pushing, it runs the full Composer quality and PHPUnit scripts through the running PHP container.

[CI](../.github/workflows/ci.yml) runs on pull requests targeting `main`, pushes to `main`, `feature/**` and `fix/**`, and manual dispatch. A push to a `docs/` branch alone does not launch CI. A new run for the same ref can cancel an older CI run. The main ruleset requires these four jobs.

| Job              | What it exercises                                                                                                                      |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| Code quality     | Composer validation, PHP and YAML lint, Symfony container wiring, PHP-CS-Fixer, PHPStan level 8 and Prettier                           |
| PHPUnit          | A new PostgreSQL service, test database creation, migrations, schema validation and the complete suite                                 |
| Dependency audit | `composer audit --locked` and `npm audit --audit-level=high`                                                                           |
| Production image | Offline deployment safeguards, a `prod` build and [container smoke tests](../scripts/test-prod-image.sh) against disposable PostgreSQL |

[PHPStan](../phpstan.dist.neon) loads the Doctrine extension. The configuration does not establish comprehensive DQL validation. [PHPUnit](../phpunit.dist.xml) enables failure on warnings, notices and deprecations within its configured scope. Functional tests boot Symfony. They do not inspect Nginx or execute browser JavaScript.

[Dependabot](../.github/dependabot.yml) checks Composer, npm and GitHub Actions weekly. A [scheduled audit](../.github/workflows/audit.yml) checks dependencies on Mondays at 05:17 UTC. Workflow actions are pinned to commit SHAs with version comments.

## From a merge to a running release

```mermaid
flowchart TD
    PR["Pull request"] --> Checks["Four required checks"]
    Checks -->|Pass and merge| Main["main"]
    Main --> CI["CI on main"]
    Main --> Build["Build the release image"]
    Build --> Smoke["Smoke-test that image"]
    Smoke -->|Pass| Registry["Push to GHCR and capture digest"]
    Registry --> Review{"Approve production?"}
    Review -->|No| Stop["No hook request"]
    Review -->|Yes| Head{"Still the main commit?"}
    Head -->|No| Stop
    Head -->|Yes| Hook["Request that digest on Render"]
    Hook --> Verify["Wait for build ID, then check pages and headers"]
```

[Publish image](../.github/workflows/publish-image.yml) runs independently of the post-merge CI run. It builds a release for the actual merge commit. The PR image was a separate validation build. The publish job verifies the revision label, smoke-tests the release, pushes that same image and exports the digest and build ID. A failed build, test or push prevents the deployment job from running.

A Git commit identifies source. A GHCR tag names an image and can move on a rebuild. The digest selects the published content. The public build ID identifies which run and attempt the web server is serving. The [deployment guide](deployment.md) explains how to compare them.

Only publication gets package write permission. Only the approved deployment job receives the environment hook. Separate concurrency groups allow newer builds while a review is pending. The [deployment script](../scripts/deploy-render.sh) treats Render's HTTP 200 or 202 as acceptance and waits for the release to appear. It never runs production migrations.

## Reproduce the container checks

Use a free localhost port 18081 and run one smoke suite at a time. The suite starts its own database, checks startup refusals, schema, routes, logs, posters and headers, then removes its temporary containers and network.

```bash
bash scripts/test-deploy-render.sh
docker build --target prod --tag evently:ci .
bash scripts/test-prod-image.sh evently:ci local
```

The first command simulates the deployment using fake credentials and disabled network protocols for the URL check. The container build may download packages. Prepare the local demo before going offline.

## Installation notes

- With npm 12.2.3, installation reported that Lefthook's dependency postinstall script was blocked. The project's own `prepare` script still installed all three hooks. Check for the executable hooks under `.git/hooks/` and run `node_modules/.bin/lefthook version` before diagnosing a failed install.
- On the tested lockfile, development-mode `doctrine:schema:validate` passed with two deprecations. Doctrine flagged the string `ASC` in the [ticket collection mapping](../src/Entity/Event.php) and the legacy schema editor API. Review both before upgrading Doctrine. Neither warning indicated a mismatch between the migrated database and the entities.
