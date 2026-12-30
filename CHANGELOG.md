# Changelog

Release notes for the 2.x line. Each `##` heading is a released version, and the
section beneath it is what CI publishes to the updater — see
`.github/scripts/changelog-section.php`.

Releases before 2.4.0 are on GitHub:
https://github.com/InvoiceShelf/InvoiceShelf/releases

## 2.4.10 - 2026-12-30

The largest security release of the 2.x line. Every open report was fixed, and then every endpoint was checked for the same kinds of mistakes. One of the fixes closes a way to run commands on the server from the mail settings. **Upgrade every 2.x install now**, and read the upgrade notes first: some settings pages move to the super admin, and links in emails now need a correct `APP_URL`.

### Security

**Server and installation**

- The mail settings accepted a server address that could replace the SMTP mailer with one that starts a program on the server, so the owner of any company could run commands there. The address is now limited to SMTP servers, and addresses that are already stored are checked too.
- Mail, PDF, disk, backup, module and update settings apply to the whole installation, but the owner of any company could change them. With the mail settings, an owner could receive the password reset emails of other companies. Only whoever manages the installation can open them now (see the upgrade notes). GHSA-2mq2
- Until the setup wizard was finished, anybody who could reach the site could complete it, or sign in as the first administrator. The wizard now asks for a one-time token that is stored on the server, and the first administrator no longer starts with a published password. GHSA-j2w2 (#1039)
- Links in password reset, invoice and estimate emails were built from the address of the request, which the sender of the request controls, so a reset link could point at somebody else's site. They are now built from `APP_URL`. GHSA-3jgm, GHSA-pf5p
- The updater and the module installer did not verify the certificate of the server they download from, and accepted any path on the server for the steps after the download. Both are fixed.
- The settings endpoint could overwrite any setting of the installation, and values typed in the setup wizard could add lines to the `.env` file.

**Between companies**

- The filters that pick records by id could reach outside the company, so the invoice and customer lists returned records of other companies in full. GHSA-g7j4, GHSA-v7wp, GHSA-6p73, GHSA-479h, GHSA-c2wq (#1039)
- A user who belongs to no company, or who named a company they are not in, could still read some of its data. Without a company such requests are now refused; otherwise they are answered from the user's own company. GHSA-wc96
- Taxes sent along with an item, a document or a document line could be attached to records of another company. GHSA-w5cc, GHSA-pj23
- The rules that protect the email and password of a user who also belongs to another company did not apply to `PATCH` requests, so an owner could take over that user's account. GHSA-5vw8
- The details of a user listed every company that user belongs to, with its tax numbers, address and owner. They now list only the companies the reader shares with them.
- Expense receipts were stored in a public folder, where anybody who guessed the address could open them without signing in. New receipts are private; see the upgrade notes for older ones. (#1039)
- Saving a default note cleared the default notes of other companies, document numbers and custom fields could be read from another company's records, and an exchange rate could be looked up with another company's API key. GHSA-9vm2 (#1039)
- The marketplace API token was sent to every signed-in user. It now goes only to users who manage modules. (#1039)

**Customer portal**

- A customer could open the portal of another company with their own sign-in and read its payment methods, open documents that are still drafts, and set an estimate to any status. The portal now answers only under the customer's own company, never shows drafts, not as a PDF or next to a payment either, and an estimate can only be accepted or rejected. GHSA-p3xw
- The addresses in a customer's profile could be attached to a company or a user. GHSA-3vq6

**Accounts and output**

- A new password now signs the account out everywhere else: other browsers, API tokens and remembered sign-ins, for staff and for portal customers. Sign-in attempts are limited per account as well as per address, and a password reset no longer tells whether an address has an account.
- A password reset link made for a portal customer could also reset a staff account, or a customer of another company, with the same email address. It now works for that one customer only.
- Notes printed on a PDF are cleaned more strictly, so old HTML attributes can no longer point at images on other servers. Texts from the marketplace and the update server are cleaned before they are shown.
- PHP and JavaScript dependencies are updated. `composer audit` and `pnpm audit` report nothing. (#1039)

To keep these mistakes from coming back, a new test calls every endpoint as one company with the records of another, and the security tests also run on MariaDB and PostgreSQL. Everything above without a number of its own is part of #1085.

### Fixes

- The expense list in the customer portal failed on every MySQL, MariaDB and PostgreSQL install.
- Editing a user who also belongs to a company you do not own was refused with an error about the selected companies. Their other companies now stay as they are.

### Upgrade notes

- No migrations.
- **Check `APP_URL`.** Links in emails are built from it, so password resets break if it is wrong or empty. The mail settings page shows a notice in both cases. On Docker, set it in the environment of the container (your compose file) and recreate the container; a value in `.env` is lost when the container is recreated, and the example compose files set `http://localhost:8090`, which you have to change.
- **Installation settings.** Mail, PDF, disk, backup, module and update settings are open to the super admin, to a user who owns every company on the installation, and, if there is no super admin at all, to the owner of the first company. Nothing changes on an install with one company. Whoever takes over every company on the installation also takes over managing it. If several users own companies on yours, run this update as the super admin, because its last steps already apply the new rule.
- **Move older receipts.** Run `php artisan media:secure` once, or `docker compose exec webapp php artisan media:secure` on Docker (use the name of your own service). Without Docker, run it as the user the application runs as, not as root. It moves the receipts uploaded before this release out of the public folder. Add `--dry-run` to see what it would move. New receipts are always kept on the server's private disk, whichever disk is the default.
- **Consider changing passwords** for the mail server, the storage disks and the database if people you do not fully trust own a company on your installation.
- Changing a password signs out the other devices and API clients of that account.
- API clients: a request with a `company` header the user has no access to is answered, and written, in the user's own first company. Check that yours send the right one.
- Drafts no longer open in the customer portal. Send the document, or mark it as sent.
- Editing a sent invoice or estimate without sending it again makes it a draft, as before, so it also disappears from the portal until you send it.
- Removing a user who also belongs to another company takes them out of yours and keeps their account. The super admin can only be removed by somebody who manages the installation.
- New installs need the token from `storage/app/installation-token` on the first step of the setup wizard. On Docker, `docker compose exec webapp cat storage/app/installation-token` prints it.
- Updates and modules are now downloaded only when the server's certificate can be verified. If that fails, update the CA certificates of the server.
- Installs that are seeded from the command line get a random administrator password, printed once. Set `INSTALL_ADMIN_PASSWORD` to choose it.
- `TRUSTED_PROXIES` now also applies when the configuration is cached.

### Thanks

- @AleytiaFairlight for the fixes to the list filters, receipts, setup wizard, note defaults and dependencies (#1039).
- @lml20000827, @JimmypageLedz, @leediay153, @akash111-hue, @orshih6, @michelhelsdingen, @yehiasamehsaleh, @Andyov0, @Abbos1909, @y3zier, @cybervuln2077, @musicurgy, @d3do-23 and @LemonSodaBubbles for reporting these issues.

Docker: `invoiceshelf/invoiceshelf:2.4.10` (also `:2.4`, `:2` and `:latest`).

## 2.4.9 - 2026-12-05

A security release with three fixes for installs that hold more than one company or let untrusted members upload an avatar. **Upgrade every 2.x install.**

### Security

- A request could name another company's records by id: an invoice, estimate or recurring invoice billed to another company's customer, an expense with another company's customer, category or payment method, a document line with another company's item or tax type, an item with another company's unit. The record was stored on the document and shown back in full, so any member who could create documents could read the customers of every other company on the installation. Every such id must now belong to the active company. GHSA-mr8h, GHSA-726c (#1013)
- The user search behind adding a member searched every user on the installation by email, so the owner of any company could look up the name, email and phone of users in other companies. It now searches only the members of the active company. GHSA-h858 (#1013)
- An avatar whose content looked like an image but whose name ended in `.html` passed the upload check and was stored under that name, so it was served from your own domain as a page that ran script. Uploaded avatars and expense receipts are now stored under the extension of what the file is, and a name that a browser would run as a page (`.html`, `.svg`, `.js`, `.php` and the like) is never kept. GHSA-fh4r (#1013)

### Upgrade notes

- No migrations.
- Documents that already point at another company's records keep them. Files already uploaded keep their names.

Docker: `invoiceshelf/invoiceshelf:2.4.9` (also `:2.4`, `:2` and `:latest`).

## 2.4.8 - 2026-11-22

A security release with two fixes for installs that hold more than one company, and a fix to amounts due after a payment is deleted.

### Security

- A user who belongs to two companies could use the role they hold in one on the records of the other, by acting in the first company while addressing a record of the second. Someone with view-only access to a company could, for example, change the status of its invoices. Roles now apply only inside the company that granted them. Installs with a single company, or where every user has one company, were not affected. (#995)
- The one-time exchange-rate update for documents created before documents carried an exchange rate changed every company's documents in the chosen currency, not only the active company's, and also documents that already had a rate. The owner of any company could start it again through company settings. It now changes only the active company's documents that have no rate, and company settings can no longer start it again. Only amounts in the company's currency were affected (dashboard, reports, customer balances), never document totals. Installs with a single company were not affected by the first part. (#1001)

### Fixes

- Deleting a payment restored the invoice's amount due but not its amount due in the company's currency, so the dashboard and customer balances still counted the deleted payment as owed. (#983, fixes #978)

### Upgrade notes

- No migrations.
- Invoices that had a payment deleted before this release keep the wrong amount due in the company's currency until a payment is recorded on them or they are saved again.

### Thanks

- @daheym for the amount due fix (#983) and the report (#978).

## 2.4.7 - 2026-10-21

Moves the Docker image to PHP 8.4.27, which fixes two critical PHP vulnerabilities, and makes recurring invoices generate however the scheduler is run. **Upgrade every Docker install**, and update PHP on manual installs.

### Security

- The Docker image ran PHP 8.4.25, which is affected by CVE-2026-109618 and CVE-2026-109619: remote code execution without signing in. The image is now built on serversideup/php v5.0.2 with PHP 8.4.27. Manual installs run the server's own PHP, which has to be updated separately (see the upgrade notes). (#922)

### Fixes

- **Recurring invoices were not generated** unless the scheduler happened to run in the exact minute a schedule was due, in the company's time zone. A crontab that ran less often than every minute, ran late, or was down for a while skipped the period, and nothing caught it up. The scheduler now bills every schedule whose next invoice date has passed, whenever it runs. (#924)
- Saving a recurring invoice counted its next invoice date from the start date, so an edited schedule showed a date in the past. It now counts from today, or from the start date while that is still ahead, in the company's time zone. (#924)
- When a recurring invoice is sent automatically and the email fails, the invoice is kept as a draft to send by hand. (#924)
- An image built from the 2.x source since 8 October did not start, because the serversideup base it builds on moved to v5. The image now pins serversideup v5.0.2 and registers its scheduler where v5 expects it. (#922)

### Upgrade notes

- **Docker:** pull the new image and recreate the container, for example `docker compose pull && docker compose up -d`. The image runs the scheduler itself, so no cron is needed. `php -v` in the container reports 8.4.27.
- **Manual installs:** update PHP to 8.4.27 or later through your operating system or host. The scheduler needs a crontab entry that runs every minute:

  ```
  * * * * * cd /path/to/invoiceshelf && php artisan schedule:run >> /dev/null 2>&1
  ```

  A less frequent entry no longer loses invoices; they are created at the first run after they fall due.
- **Hosts without a crontab** that call `/api/cron` from an external scheduler: set `CRON_JOB_AUTH_TOKEN` in `.env` and send the same value in the `x-authorization-token` header. Since 2.4.3 the endpoint refuses every call without it.
- **Invoices that were missed:** after upgrading, a recurring invoice whose latest period was never billed gets one invoice for it at the next scheduler run, dated that day. Periods missed before that are not billed retroactively; create those by hand. Afterwards, check that each recurring invoice shows the next invoice date you expect.
- If you build the image yourself, rebuild it from the 2.4.7 source. Dockerfiles from earlier 2.x releases no longer start on the current serversideup base.

Docker: `invoiceshelf/invoiceshelf:2.4.7` (also `:2.4`, `:2` and `:latest`).

## 2.4.6 - 2026-09-25

Closes two security issues in the file disk settings and fixes foreign-currency documents on PostgreSQL.

### Security

- Any request could pick the file disk the app wrote to for its whole lifetime with a `file_disk_id` parameter. Only the backup routes choose a disk now. (#873)
- A file disk's saved credentials could set the storage driver and other internal options. The driver comes only from the disk's type, which must be one InvoiceShelf supports. (#873)

### Fixes

- **On PostgreSQL, saving an estimate, invoice, recurring invoice, payment or expense in a foreign currency failed** whenever the exchange rate had decimals, with `invalid input syntax for type bigint`. Amounts converted to the company currency are now rounded to whole cents before they are stored. The exchange rate keeps its decimals. (#798, #861, #863)
- An invoice converted from an estimate now gets its balance in the company currency, and estimate lines take their company-currency tax from the line instead of from the whole estimate. (#861)
- The exchange-rate update for existing documents, which runs after the company currency changes, took each document's discount from its subtotal and converted taxes twice. It now converts each amount from its own value. (#861)

### Upgrade notes

- Documents saved before this release keep the company-currency amounts they were stored with. Saving a document again recalculates them.

Docker: `invoiceshelf/invoiceshelf:2.4.6` (also `:2.4`, `:2` and `:latest`).

## 2.4.5 - 2026-09-23

Security follow-up to 2.4.4. It completes two fixes that 2.4.4 only partly covered, and corrects the PHP version the installer and the updater ask for. **Upgrade every 2.x install.**

### Security

- Logos, avatars and receipts were stored under the name the client sent, so a name such as `shell.php.jpg` passed the type check and reached web servers that run any file with `.php` anywhere in its name. The stored name now keeps only the last extension, and `spatie/laravel-medialibrary` moves to 11.23.8, past CVE-2026-48557. GHSA-x7rx (#838)
- Any member of a company could set the exchange rate of every foreign-currency document while a currency change left the backfill pending. Only the owner may run it now. GHSA-3838 (#839)

### Fixes

- The installer and the updater ask for PHP 8.4.1, which the bundled dependencies have needed since 2.2.0. Installs on PHP 8.2 or 8.3 were offered updates that left them unable to start. (#833)

### Upgrade notes

- If you are still on PHP 8.2 or 8.3, move to PHP 8.4.1 or later first. The updater now says so instead of letting the update through.
- New uploads are stored under the new names; files already uploaded keep theirs.

Docker: `invoiceshelf/invoiceshelf:2.4.5` (also `:2.4`, `:2` and `:latest`).

## 2.4.4 - 2026-09-23

Security release for the 2.x line. It closes nine vulnerabilities: two let people read documents they should never have seen, and one let an administrator run commands on the server. **Upgrade every 2.x install**, and read the upgrade notes first, because links in emails you have already sent stop working.

### Public document links could be guessed

The link in an invoice, estimate or payment email opens the document without signing in, so the token in it has to be secret. It was built from the record's number with Hashids, salted with `APP_KEY`, but Hashids reads only the start of its salt and the key never counted: every installation gave the same record the same token. Anyone could work through the numbers and open every emailed document still inside its link expiry, which is 7 days by default and unlimited if a company turned expiry off.

Links now carry 40 random characters, and the upgrade gives every existing document and sent email a new one. (#817)

### Document PDFs opened for anyone signed in

`/invoices/pdf/...`, `/estimates/pdf/...` and `/payments/pdf/...` only checked that someone was signed in, so any customer portal account, or any user of any company on the installation, could open any document whose link it had or could guess. A customer now opens only their own documents, and a user only their own company's. (#820)

### Other fixes

- Adding or editing a user trusted the list of companies it was given, so an owner could put an account into any other company on the installation with any role. A user now goes only into companies you own, with a role that exists there, and a user who also belongs to someone else's company keeps their email and password. GHSA-c9cx (#826)
- The sendmail path in the mail settings was run as a command, which let an administrator run anything on the server. It now comes from `MAIL_SENDMAIL_PATH` alone. GHSA-gx2q (#827)
- A payment could name another company's invoice, marking it paid and returning it to the caller. The invoice, customer and payment method must now belong to your company. GHSA-99x6, GHSA-95jm, GHSA-jc2f (#828)
- Roles of another company could be read by id. GHSA-72h9, GHSA-xxw7, GHSA-cv9w (#829)
- The URL of a dedicated CurrencyConverter plan was fetched as given, so it could reach internal addresses and the cloud metadata endpoint. It must now be a public address, and redirects are no longer followed. GHSA-3w68, GHSA-vr74 (#830)
- An upload whose content looked like an image passed even when its name did not, so an HTML file could be stored as a logo or avatar and served from your own domain. GHSA-vv96, GHSA-x7rx (#818)
- `.env.example` shipped a fixed `APP_KEY`, and the Docker image kept it, so Docker installs without a key of their own shared one public key. GHSA-4752 (#821)

### Upgrade notes

- **Links in emails sent before the upgrade stop working.** Customers still find their documents in the customer portal, and you can send any document again.
- **Docker:** on the first start after upgrading, the container generates an `APP_KEY` of its own and keeps it in `storage/app/.app_key`, so it survives recreating the container. Everyone signs in again once. If you set `APP_KEY` yourself nothing changes, unless you set it to the key from the old `.env.example`: the container warns about that at startup, and you should replace it.
- **Manual installs:** if your `.env` still has `APP_KEY=base64:kgk/4DW1vEVy7aEvet5FPp5un6PIGe/so8H0mvoUtW0=`, run `php artisan key:generate --force`. Everyone signs in again once; 2.x stores nothing else encrypted with it.
- **Sendmail:** if you use the sendmail driver with a custom path, set it as `MAIL_SENDMAIL_PATH` in the environment. A path saved in the mail settings is deleted by the upgrade.
- **CurrencyConverter:** the URL of a dedicated plan must be publicly reachable.

Docker: `invoiceshelf/invoiceshelf:2.4.4` (also `:2.4`, `:2` and `:latest`).

## 2.4.3 — 2026-09-21

Maintenance release for the 2.x line. Recurring invoices have never been generated on a container install, and this fixes that. Recommended for every 2.x install.

### Recurring invoices were never created

Nothing started Laravel's scheduler. No compose file defined one, no entrypoint started one, and the base image ships none, so everything on the schedule was dead: recurring invoices were never generated, invoices were never flagged overdue and estimates never expired. The image now supervises the scheduler alongside the web server, so a container install needs no crontab of its own.

The documentation made this hard to spot, because it said cron was handled for you in Docker. It never was.

### The cron webhook refused every call

`GET /api/cron` exists for hosts that can run neither a crontab nor a long-running process. Its middleware compares the request against a configuration key that was deleted in #479 without the middleware being touched, so the endpoint has rejected every caller since 2025-09-19, whatever you set in your environment.

The key is restored, the comparison is constant time, and the endpoint refuses outright when no token is configured. It also runs the scheduler at most once a minute now, so calling it more often than intended cannot generate the same invoice twice.

### The next invoice date never advanced

It was recomputed from the schedule's start date on every run, so it stayed pinned to the first occurrence and the date on the schedule screen was wrong from the first generated invoice onwards. It now counts from the present, in the company's own time zone, and a migration corrects the stored values.

### Upgrade notes

- The container now runs the scheduler as a supervised service. Set `SCHEDULER_ENABLED=false` only if you drive the schedule elsewhere, such as a separate scheduler container.
- On a bare-metal install, keep your existing crontab entry. Nothing changes for you.
- `CRON_JOB_AUTH_TOKEN` enables the webhook again. The endpoint stays refused while it is unset.
- A migration moves every recurring invoice's next run into the future. Periods missed while no scheduler ran are skipped rather than billed at once, which is deliberate on installs where the scheduler has never run.

This release also carries the release-pipeline work described under 2.4.3-beta.1 through beta.3, which has no effect on the application.

Docker: `invoiceshelf/invoiceshelf:2.4.3` (also `:2.4`, `:2` and `:latest`).

## 2.4.3-beta.3 — 2026-07-29

A third pre-release, cut to verify the release pipeline end to end after the previous one exposed a hole in it. **It contains no application changes.**

- Releases now stop at a draft, and publishing is a deliberate act. 2.4.3-beta.2 was published by the workflow itself, and because GitHub does not start workflow runs from events raised by `GITHUB_TOKEN`, nothing downstream ran — that release reached the updater only after being registered by hand, and never got Docker images.
- Laravel Boost has been removed and `AGENTS.md` is now the single source of truth for contributor and agent guidance, matching the 3.x branch.

Insider channel only. 2.4.2 remains current on stable and there is nothing here you need.

## 2.4.3-beta.2 — 2026-07-29

A second pre-release, cut to exercise the tag-triggered release flow. **It contains no application changes** — the only thing on 2.x since beta.1 is the release tooling itself:

- Releases are now cut by pushing a tag. The notes come from this file, the package is attached before the release is published, and a tag with no changelog section stops the run before anything is published.

This is the first release on this branch created without anyone publishing it by hand. Insider channel only; 2.4.2 remains current on stable and there is nothing here you need.

## 2.4.3-beta.1 — 2026-07-29

A pre-release cut to exercise the release pipeline end to end. **It contains no application changes** — everything since 2.4.2 is release tooling:

- Registration on the updater is fixed, and can now be re-run for an existing tag without production access. Previously a failure there left a release published but offered to nobody.
- Re-running a registration no longer rebuilds and republishes the `:latest` Docker image as a side effect.
- Release notes now come from `CHANGELOG.md`, so what installs are offered is written and reviewed alongside the change rather than composed at publish time.

Insider channel only. If you are on stable, 2.4.2 remains current and there is nothing here you need.

## 2.4.2 — 2026-07-29

Maintenance release for the 2.x line, fixing five issues reported against the Docker images. Recommended for all self-hosted 2.x installs.

### Containers failing to start on mounted volumes

The entrypoint now recreates `storage/framework`, `storage/logs` and `storage/app` when a volume is missing them, instead of leaving the app to die with `Please provide a valid cache path`. Docker seeds a named volume only once, when it is empty, so a volume created by an older image never gained those directories on its own.

It also no longer aborts on a `chown` it has no permission to make — a single file owned by your host user was previously enough to stop the container booting. If a mount genuinely is not writable, startup now says so and names the fix rather than failing later with a stack trace.

Fixes [docker#75](https://github.com/InvoiceShelf/docker/issues/75), [docker#69](https://github.com/InvoiceShelf/docker/issues/69); improves [docker#77](https://github.com/InvoiceShelf/docker/issues/77) and [docker#63](https://github.com/InvoiceShelf/docker/issues/63).

### The application timezone was ignored

`APP_TIMEZONE` had no effect at all, so recurring invoices and scheduled tasks always ran on UTC no matter what you configured. Setting `TIMEZONE` on the container now works as documented.

**Behaviour change:** if you have been setting `TIMEZONE` expecting it to work, your schedules will move to that timezone after upgrading. Fixes [docker#64](https://github.com/InvoiceShelf/docker/issues/64).

### Setup wizard blank on MariaDB

A fresh install using the shipped `docker-compose.mysql.yml` could not get past the database step, because that file sets `DB_CONNECTION=mariadb` and the wizard had no form for it. Fixes [docker#79](https://github.com/InvoiceShelf/docker/issues/79).

### Gotenberg on a private network

The SSRF guard added in 2.4.0 rejected `http://pdf:3000` — its own shipped default — which made the standard sidecar setup impossible to configure. Name the host you trust to permit it, and only it:

```
GOTENBERG_ALLOWED_PRIVATE_HOST=http://pdf:3000
```

Every other private address stays blocked, so the setting cannot be repointed at an internal service. Fixes [#688](https://github.com/InvoiceShelf/InvoiceShelf/issues/688).

### PHP 8.5 compatibility

`PDO::MYSQL_ATTR_SSL_CA` is deprecated in PHP 8.5; the correct constant is now resolved per version. No change on PHP 8.4.

---

Docker: `invoiceshelf/invoiceshelf:2.4.2` (also `:latest`, `:2`, `:2.4`).

## 2.4.1 — 2026-06-14

Security patch for the 2.x line.

Fixes a multi-tenant authorization issue in user management where a company owner could access user accounts belonging to another company. **All self-hosted 2.x installs should update.**

Docker: `invoiceshelf/invoiceshelf:2.4.1` (also `:latest`, `:2`, `:2.4`).

## 2.4.0 — 2026-06-12

### 2.x is entering feature freeze

InvoiceShelf **2.4.0 marks the feature freeze for the 2.x line.** New feature development now moves to the next-generation **3.x** branch. From here, **2.x will receive security patches only, through September 1, 2027 (2027-09-01)** — no new features, but it stays supported and safe to run. We recommend planning your upgrade to 3.x before then; the in-app updater path to 3.x is being prepared.

This release rolls up the final round of 2.x work: security hardening, dependency updates, groundwork for a clean v2 → v3 upgrade, a move to pnpm for the frontend toolchain, and a couple of contributor features.

### Security
- Enforce company scope on notes, estimate→invoice conversion, and user bulk-delete — GHSA-85wc, GHSA-j2vg, GHSA-wxrv (#661)
- Harden public EmailLog token endpoints — GHSA-73q7 (#662)
- Validate `ORDER BY` input on list endpoints — GHSA-cp8p (#663)
- Restrict the Gotenberg renderer host to public addresses — GHSA-mfxg (#664)
- Recompute document totals server-side so client-supplied totals aren't trusted — GHSA-8c69 (#665)
- Update dependencies to patched versions (#674): `laravel/framework` (CVE-2026-48019), `symfony/*`, `guzzlehttp/psr7`, `vite`
- Patch frontend dependencies — axios, vite, postcss, follow-redirects (#653)

### Improvements
- Add duplicate expense action (#617) — @mchev
- Support 3-decimal tax percentages, e.g. `6.625%` (#616) — @mchev
- Updater: manifest-based stale-file cleanup + cache clearing, preparing a clean v2 → v3 in-app upgrade path (#659)

### Build & Tooling
- Migrate the frontend toolchain to **pnpm** and pin a stable Vite build (#666, #674)

### Translations
- New Crowdin translation updates across many locales (#615)

> ℹ️ The CSV export work (#649) was reverted before this release and is deferred.

**Full Changelog**: https://github.com/InvoiceShelf/InvoiceShelf/compare/2.3.3...2.4.0
