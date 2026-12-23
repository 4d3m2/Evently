# Deploy and roll back Evently

[Evently on Render](https://eventlyatsha256.onrender.com) runs a single production container with Nginx and PHP-FPM under Supervisord. Neon holds the PostgreSQL data. GitHub Actions publishes the tested image to `ghcr.io/4d3m2/evently`. **Only approve a release after reviewing its commit, digest and database compatibility.**

## Configure once

1. In GitHub **Settings → Rules → Rulesets**, protect `main` with a pull request and the GitHub Actions checks **Code quality**, **PHPUnit**, **Dependency audit** and **Production image**.
2. Under **Settings → Environments**, create [`production`](https://github.com/4d3m2/Evently/settings/environments). Require reviewer `4d3m2`, leave **Prevent self-review** unchecked and disable administrator bypass. Select **Selected branches and tags** and add only the branch `main`. This gives a solo maintainer an explicit approval step. [GitHub environment rules](https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/manage-environments)
3. In Render, use an image-backed web service with a verified digest from the same GHCR repository. Set the health check path to `/`. Check **Workspace settings → Overlapping Deploy Policy**. Prefer **Wait** to let a running release finish. This policy affects the workspace. [Render deployment behavior](https://render.com/docs/deploys#handling-overlapping-deploys)
4. Copy the service's **Settings → Deploy → Deploy Hook** URL directly into the GitHub **environment secret** `RENDER_DEPLOY_HOOK`. Use the unmodified URL. Anyone with it can trigger a deployment. If exposed, regenerate it on Render and replace the secret. Keep it out of logs, files and chat. [Render deploy hooks](https://render.com/docs/deploy-hooks)

### Render runtime configuration

| Name                      | Value or source                                                                                                                                   |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_ENV`, `APP_DEBUG`    | `prod` and `0` respectively, already set in the image                                                                                             |
| `APP_SECRET`              | Stable random secret of at least 32 characters                                                                                                    |
| `DATABASE_URL`            | Production PostgreSQL connection string from [Neon Connect](https://neon.com/docs/connect/connect-from-any-app), with TLS enabled                 |
| `SYMFONY_TRUSTED_PROXIES` | For the verified Render and Cloudflare path, review the output of `scripts/trusted-proxies-value.sh` and refresh when the published ranges change |
| `PORT`                    | Numeric service port, default `10000`                                                                                                             |
| `DEFAULT_URI`             | Set to the public HTTPS origin for URL generation outside HTTP requests                                                                           |

Only Render and authorized maintenance sessions need the production application secrets. The workflow has no Neon credentials. The [entrypoint](../.docker/prod/entrypoint.sh) checks settings, prepares Nginx and starts the requested process. It never migrates or seeds the database.

## Release from main

1. Merge a reviewed PR after all four checks pass. [Publish image](../.github/workflows/publish-image.yml) runs separately from CI. Manual dispatch on `main` also builds a new image. The publication job builds once, checks the revision label, runs [the smoke suite](../scripts/test-prod-image.sh) against disposable PostgreSQL and pushes that same image with a commit tag.
2. In [Actions → Publish image](https://github.com/4d3m2/Evently/actions/workflows/publish-image.yml), compare the summary's commit with current `main`. Record the full `ghcr.io/4d3m2/evently@sha256:…` reference and build ID. A tag can move during a rebuild. The digest identifies the published image. Keep the previous verified digest available in GHCR.
3. Inspect pending migrations and complete any separately authorized database work below. Check Render for ongoing deployments. Reject superseded requests, including older rebuilds of the same commit.
4. Open the waiting run, click **Review deployments**, select **production**, then **Approve and deploy**. This button appears when the protected job is waiting. [GitHub deployment review](https://docs.github.com/en/actions/how-tos/deploy/configure-and-manage-deployments/review-deployments)
5. The deployment job reads the current head of `main` after approval and rejects a changed SHA. It has read-only repository access. Separate concurrency groups allow publishing while approval is pending and serialize deployments through verification. A push after the head check cannot recall a request already sent.
6. [The deployment script](../scripts/deploy-render.sh) posts once with the full digest reference URL-encoded in `imgURL`. HTTP 200 means started and 202 means queued. It polls for the expected public `/build.txt` for about ten minutes, requires HTTP 200 from `/`, `/login` and `/events`, then runs the live header checks. The marker combines commit, run ID and build attempt so two builds of one commit are distinguishable.
7. **Check Render's deployment details manually.** Confirm the intended deployment reached Live, compare its image with the recorded digest and check startup logs. The marker identifies the served build. It cannot prove the status of a second request for an already-live image. Record the verified digest and migration version for rollback.

## Controlled database maintenance

Use the release image by digest from a trusted machine. Check the Neon project, branch, database and recovery plan first. Supply `DATABASE_URL` and `APP_SECRET` through a private session. Avoid putting their values in shell history. Set `IMAGE_REF` to the recorded full image reference.

```bash
docker pull "$IMAGE_REF"
docker run --rm -e APP_SECRET -e DATABASE_URL -e SYMFONY_TRUSTED_PROXIES=none \
  "$IMAGE_REF" php bin/console doctrine:migrations:status
docker run --rm -e APP_SECRET -e DATABASE_URL -e SYMFONY_TRUSTED_PROXIES=none \
  "$IMAGE_REF" php bin/console doctrine:migrations:migrate --dry-run --no-interaction --query-time
```

The `--query-time` option makes the SQL visible at the default console verbosity. Review it against both the currently serving release and its replacement. If the schema change would break the running version, plan a compatible migration or a maintenance window before continuing. With explicit production authorization, run the interactive migration and validate the schema.

```bash
docker run --rm -it -e APP_SECRET -e DATABASE_URL -e SYMFONY_TRUSTED_PROXIES=none \
  "$IMAGE_REF" php bin/console doctrine:migrations:migrate
docker run --rm -e APP_SECRET -e DATABASE_URL -e SYMFONY_TRUSTED_PROXIES=none \
  "$IMAGE_REF" php bin/console doctrine:schema:validate
```

`none` is for these one-off CLI containers only. The web service needs the reviewed proxy list. For initial provisioning, use the interactive container command above with `php bin/console app:create-admin EMAIL "Full Name"` instead of the migration command. Follow [the demo instructions](../demo/README.md) only for a fresh demo catalog. The one-off seed runs from a matching source checkout with `docker compose exec -e DATABASE_URL php php demo/seed.php`. Confirm the displayed destination. Never reseed during a routine release. Clear temporary credentials when finished.

## Manual fallback and rollback

- **Manual release** — Cancel pending approvals and check for active or queued Render deployments. In the service's **Settings → Image**, set the full verified digest reference, save and trigger a manual deployment if needed. A hook's [`imgURL` override](https://render.com/docs/deploying-an-image) applies to that deployment only. Check the configured default before any manual deployment or configuration change that redeploys the service.
- **Rollback** — Confirm the previous application can read and write the current Neon schema. Use [Render's Rollback button](https://render.com/docs/rollbacks) on the verified deployment if available, or use the manual procedure with the previous digest. Keep that image in GHCR. Rolling back the container leaves the database unchanged. Review recovery separately if the schema is incompatible.
- **Verify either path** — Inspect the Render deployment, compare `/build.txt` with the recorded build ID when available, open the home page, login and catalog, then run the following command. Releases predating the marker require dashboard confirmation.

```bash
scripts/check-headers.sh https://eventlyatsha256.onrender.com
```

## Troubleshooting

- **Render says Auto-Deploy is disabled** — Evently uses a prebuilt GHCR image. GitHub Actions triggers the hook after approval. Render's [native auto-deploy setting](https://render.com/docs/deploys#automatic-deploys) requires a connected Git provider and may be absent here. Leave the settings alone and verify the deployment event and live build ID.
- **No review button** — Check the branch, publication result and pending job. A failed smoke test or push blocks deployment. Only future runs using the protected job can request review.
- **Hook rejected or timed out** — Verify the environment secret and repository name. Inspect Render before retrying. A timeout can follow a successful request. Cancelling Actions does not cancel a Render deployment.
- **Old build or 502** — Check deploy events, PHP-FPM readiness, proxy settings and Neon connectivity. A free service may take time to wake up. A working old homepage alone does not confirm a release. If verification fails, inspect the service before deciding to roll back.
- **Missing posters** — [Render free services](https://render.com/docs/free) lose runtime files on spin-down, restart or redeployment. Demo posters are baked into the image. New uploads can disappear while their database records survive.
- **Local validation** — Run `bash scripts/test-deploy-render.sh` for offline simulations. It replaces service requests and uses synthetic credentials. Run `docker build --target prod -t evently:ci .` followed by `bash scripts/test-prod-image.sh evently:ci local` to check the real container.
