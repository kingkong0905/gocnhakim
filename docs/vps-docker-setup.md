# Hostinger VPS deploy with Docker

The site runs as Docker containers on a Hostinger VPS. A merge to `main` builds the WordPress image
and asks Hostinger to run the compose file. The workflow uses Hostinger's
[`hostinger/deploy-on-vps`](https://github.com/marketplace/actions/deploy-on-hostinger-vps) action.

## How a deploy works

1. **build-image** (GitHub Actions) builds `deploy/Dockerfile` with `wordpress/` as the build context.
   The image is the official WordPress 6 image plus `wordpress/wp-content`. It is pushed to
   `ghcr.io/kingkong0905/gocnhakim-wordpress`, tagged with the commit SHA and `latest`.
2. **deploy** (GitHub Actions) calls `hostinger/deploy-on-vps@v2`. The action sends Hostinger a
   GitHub link to `deploy/docker-compose.yml` at that commit, plus `DB_PASSWORD`, `DB_ROOT_PASSWORD`
   and `WP_IMAGE_TAG` (the commit SHA). Hostinger runs the compose file on the VPS.
3. **Containers:** the compose file starts MariaDB and WordPress. The WordPress container copies the
   theme and plugins from the image into place each time it starts. Uploads and the database live in
   named volumes (`uploads`, `db_data`), so they survive new deploys.

The action only confirms that Hostinger accepted the request. The containers start afterwards.

## One-time setup

**1. Check the VPS.** In hPanel, confirm the VPS was created from Hostinger's **Docker** template
(Docker Manager). The action calls `/api/vps/v1/virtual-machines/<id>/docker`, so it expects that kind
of VPS. A plain Ubuntu VPS with Docker installed by hand is not verified.

**2. Create the Hostinger API key.** In hPanel, open **API** and create a key. Store it as the
GitHub secret `HOSTINGER_API_KEY`.

**3. Get the VM ID.** For `srv123456.hstgr.cloud` the ID is `123456`. Store it as the GitHub
**variable** `HOSTINGER_VM_ID`. It is a variable, not a secret.

**4. Create the database passwords.** Use hex values only. The action puts these values into a shell
script, so quotes or `$` in a password would break it.

```sh
gh secret set HOSTINGER_API_KEY            # reads the key from the prompt
gh secret set DB_PASSWORD --body "$(openssl rand -hex 16)"
gh secret set DB_ROOT_PASSWORD --body "$(openssl rand -hex 16)"
gh variable set HOSTINGER_VM_ID --body "123456"
```

Save the two database passwords in a password manager. GitHub does not show secret values again. The
first deploy creates the database with these values. Changing the secrets later does not change an
existing database.

**5. Let Hostinger read `deploy/docker-compose.yml`.** The action passes Hostinger a GitHub link to
that file, not the file itself. If the repository is private, Hostinger needs access to it. The
action's Marketplace README points to an SSH deploy key and a Hostinger guide for private
repositories. This is not verified for this setup. Check it on the first deploy.

**6. Let Hostinger pull the image.** A new GHCR package is private, and the first workflow run creates
it. Hostinger needs one of these:

- make the package public: **GitHub > Packages > gocnhakim-wordpress > Package settings**. The theme
  code would then be public. The site content is already public.
- give Hostinger registry credentials for `ghcr.io`, if its Docker Manager supports that.

**7. Run the first deploy.** Merge to `main`, or open **Actions > Deploy to Hostinger > Run workflow**
and choose `main`. The `build-image` job must succeed before `deploy` runs.

**8. Finish WordPress.** When the site answers, open it in a browser and complete the install. Then
activate the **Gocnhakim** theme, assign a menu to the Primary menu location, and save
**Settings > Permalinks**. Without saving permalinks, pages other than the front page return Apache's
404.

## Day-to-day

- **Deploy:** merge to `main`. Every merge builds a new image and deploys it.
- **Theme and plugins:** edit `wordpress/wp-content` in git and merge. Files WordPress writes outside
  `uploads` are not in git, for example plugins installed from wp-admin. Add plugins to
  `wordpress/wp-content/plugins` so they deploy from code.
- **Roll back:** revert the commit on `main`. The deploy always uses the tip of `main`.
- **Local testing:** see the README. The same compose file runs locally.
- **Backups:** back up the `uploads` and `db_data` volumes. Use the Hostinger panel, or ask Hostinger
  what backup options Docker Manager has.

## Open points to confirm with Hostinger

These are not verified against a real VPS. Check them on the first deploy:

- The VPS comes from the Docker template (step 1).
- Hostinger can read `deploy/docker-compose.yml` from this repository (step 5).
- Hostinger can pull `ghcr.io/kingkong0905/gocnhakim-wordpress` (step 6).
- Hostinger passes the `environment-variables` input to the compose file, so `${DB_PASSWORD}` and
  `${WP_IMAGE_TAG}` are set. The compose file fails to start without them.
- The compose file publishes container port 80 on the VPS. Confirm which port and domain Hostinger
  routes to the site, and whether Hostinger terminates HTTPS. If it does, set the site address to
  `https://` in **Settings > General** after the install.
- A redeploy keeps the named volumes. Hostinger must keep the compose project name `gocnhakim`. A
  different project name creates new, empty volumes, and the database and uploads would appear to be
  lost.

## What was tested locally

Tested on a Mac with Docker (Colima), using the same Dockerfile and compose file:

- The image builds. The theme is in place and owned by `www-data`.
- MariaDB reports healthy, and WordPress waits for it.
- `www-data` can write to uploads.
- The WordPress install completes. The theme renders on the home page, and the 404 template renders.
- After a new image is built with a changed theme file, the recreated container serves the change.
  The uploads and database volumes are kept.

Not tested: the GitHub Actions workflow, the GHCR push, and the Hostinger side of the deploy.
