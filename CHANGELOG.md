# Changelog

Release notes for the 3.x line. Each `##` heading is a released version, and the
section beneath it is what CI publishes to the updater — see
`.github/scripts/changelog-section.php`.

The 2.x line has its own CHANGELOG.md on the `2.x` branch. Releases are also on
GitHub: https://github.com/InvoiceShelf/InvoiceShelf/releases

## 3.0.0-alpha.19 - 2026-12-30

Security release, the largest so far. Every open report was fixed, and then every endpoint, the MCP server, single sign-on, the updater and the module installer were checked for the same kinds of mistakes. One of the fixes closes a way to run commands on the server from the mail settings. It also brings customizable PDF filenames and corrected two-week and 15-day schedules. **Upgrade every 3.x install now**, and read the upgrade notes first.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Security

**Server and installation**

- The mail settings of a company accepted a server address that could replace the SMTP mailer with one that starts a program on the server, so the owner of any company on a self-hosted install could run commands there. The address is now limited to SMTP servers, and addresses that are already stored are checked too. InvoiceShelf Cloud and other managed installs were not affected.
- Until the setup wizard was finished, anybody who could reach the site could complete it, or sign in as the first administrator. The wizard now asks for a one-time token that is stored on the server, and the first administrator no longer starts with a published password. GHSA-j2w2 (#1040)
- Links in password reset, invitation, invoice and estimate emails were built from the address of the request, which the sender of the request controls, so a reset link could point at somebody else's site. They are now built from `APP_URL`. GHSA-3jgm, GHSA-7677
- The steps of the updater accepted any path on the server, and values typed in the setup wizard could add lines to the `.env` file.

**Between companies**

- The filters that pick records by id could reach outside the company, so the invoice and customer lists returned records of other companies in full. GHSA-x26w, GHSA-v7wp, GHSA-479h, GHSA-c2wq, GHSA-6p73, GHSA-xj5w (#1040)
- A user who belongs to no company, or who named a company they are not in, could still read some of its data (the first is now refused, the second answered from their own company), and members could read settings meant for the owner, such as the mail password, by writing the name of the setting differently. GHSA-wc96, GHSA-3mhw
- Taxes sent along with an item, a document or a document line could be attached to records of another company. GHSA-w5cc, GHSA-pj23
- The rules that protect the email and password of a member who also belongs to another company did not apply to `PATCH` requests, so an owner could take over that member's account. An owner could also change the credentials of a super admin who is a member of their company. GHSA-5vw8
- Deleting a member erased their account in every company. It now takes them out of yours and keeps an account that is used elsewhere.
- An invitation could be accepted by any account with the invited email address, verified or not. It now belongs to the invited account, or to the account registered through the emailed link.
- The details of a user listed every company that user belongs to, with its tax numbers, address and owner. They now list only the companies the reader shares with them.
- Expense receipts could be stored in a public folder, where anybody who guessed the address could open them without signing in. New receipts are private; see the upgrade notes for older ones. (#1040)
- Recurring invoices and reminders of a company without its own mail server could be sent through the server, and from the address, of the company handled before it.
- Saving a default note cleared the default notes of other companies, document numbers and custom fields could be read from another company's records, and an exchange rate could be looked up with another company's API key. GHSA-9vm2 (#1040)

**Customer portal**

- A customer could open the portal of another company with their own sign-in and read its payment methods, and open documents that are still drafts. The portal now answers only under the customer's own company and never shows drafts, not as a PDF or next to a payment either. GHSA-p3xw
- The addresses in a customer's profile could be attached to a company or a user. GHSA-3vq6

**Accounts and output**

- A new password now signs the account out everywhere else: other browsers, API tokens and remembered sign-ins, for staff and for portal customers. A password reset disconnects its connected apps as well. Sign-in attempts are limited per account as well as per address.
- A password reset link made for a portal customer could also reset a staff account, or a customer of another company, with the same email address. It now works for that one customer only.
- Notes printed on a PDF are cleaned more strictly, so old HTML attributes can no longer point at images on other servers.
- PHP and JavaScript dependencies are updated, the mobile app included. `composer audit` and `pnpm audit` report nothing for anything that ships. (#1040)

To keep these mistakes from coming back, a new test calls every endpoint as one company with the records of another, and the security tests also run on MariaDB and PostgreSQL. Everything above without a number of its own is part of #1084.

### Improvements and fixes

- **Customizable PDF filenames.** Under Settings, Customization, a company can build the filename of its PDFs from the company name, document number, customer name, document date and its own text. The name is used for downloads, previews and email attachments. (#912)
- "Every 2 Weeks" and "Every 15 days" now mean every 14 and every 15 days, counted from the start date of the schedule. (#1011, closes #954)
- The next invoice date of a recurring invoice is shown in the company's time zone. East of UTC it used to show a day early. (#1018, closes #1017)
- Payment receipts print the Applied and Unapplied Credit labels instead of their internal names. (#1009)
- The expense list in the customer portal failed on every MySQL, MariaDB and PostgreSQL install.
- Editing a member who also belongs to a company you do not own no longer fails when their other companies are sent along.
- The German translation is complete (#1006), and the other languages are up to date with Crowdin (#1016).

### Upgrade notes

- **One migration.** It moves running "Every 2 Weeks" and "Every 15 days" schedules to the new intervals. A schedule never runs earlier than its current next date, but that date can move up to 13 days later, once.
- **Check `APP_URL`.** Links in emails are built from it, so password resets break if it is wrong or empty. The mail settings page shows a notice in both cases. On Docker, set it in the environment of the container (your compose file) and recreate the container; a value in `.env` is lost when the container is recreated, and the example compose files set `http://localhost:8090`, which you have to change.
- **Move older receipts.** Run `php artisan media:secure` once, or `docker compose exec webapp php artisan media:secure` on Docker (use the name of your own service). Without Docker, run it as the user the application runs as, not as root. It moves the receipts uploaded before this release out of the public folder. Earlier versions of the command did not find them, so run it again if you have used it before. Add `--dry-run` to see what it would move. New receipts are always kept on the server's private disk, whichever disk is the default.
- **Consider changing passwords** for the mail server, the storage disks and the database if people you do not fully trust own a company on your installation.
- **Exchange rates.** Rates are looked up only through a company's own provider. A company that relied on the provider of another one needs its own, under Settings, Exchange Rate. The same currency can now be active in several companies.
- An invitation sent to an address without an account is tied to the account registered through its link, together with the other open invitations for that address. If somebody registered in another way in the meantime, cancel the invitation and send it again.
- API clients: a request with a `company` header the user has no access to is answered, and written, in the user's own first company. Check that yours send the right one.
- Changing a password signs out the other devices and API clients of that account. Resetting it also disconnects its connected apps.
- Drafts no longer open in the customer portal. Send the document, or mark it as sent.
- Editing a sent invoice or estimate without sending it again makes it a draft, as before, so it also disappears from the portal until you send it.
- New installs need the token from `storage/app/installation-token` on the first step of the setup wizard. On Docker, `docker compose exec webapp cat storage/app/installation-token` prints it.
- If two companies share one portal address, the newer one gets an address of its own the next time its settings are saved. Its portal could not be opened before.
- `TRUSTED_PROXIES` now also applies when the configuration is cached.

### Thanks

- @AleytiaFairlight for the fixes to the list filters, receipts, setup wizard, note defaults and dependencies (#1040).
- @lnx1-1 for PDF filenames (#912), @harsh3698 for the schedule intervals (#1011), @KainanP for the receipt labels (#1009) and @thenasguys for the German translation (#1006).
- @d3do-23, @akash111-hue, @leediay153, @lml20000827, @orshih6, @michelhelsdingen, @yehiasamehsaleh, @Andyov0, @Abbos1909, @y3zier, @musicurgy, @pengusto and @LemonSodaBubbles for reporting security issues.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.19` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.19` (also `:next`).

## 3.0.0-alpha.18 - 2026-12-05

Security release. It fixes three issues for installs that hold more than one company or let untrusted members upload an avatar.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Security

- A request could name another company's records by id: an invoice, estimate or recurring invoice billed to another company's customer, an expense with another company's customer, category or payment method, a payment with another company's payment method, a document line with another company's item or tax type, an item with another company's unit. The record was stored on the document and shown back in full, so any member who could create documents could read the customers of every other company on the installation. Every such id must now belong to the active company. GHSA-mr8h, GHSA-726c (#1012)
- The user search behind adding a member searched every user on the installation by email, so the owner of any company could look up the name, email and phone of users in other companies. It now searches only the members of the active company. GHSA-h858 (#1012)
- An avatar whose content looked like an image but whose name ended in `.html` passed the upload check and was stored under that name, so it was served from your own domain as a page that ran script. Uploaded avatars, expense receipts and purchase attachments are now stored under the extension of what the file is, and a name that a browser would run as a page (`.html`, `.svg`, `.js`, `.php` and the like) is never kept. GHSA-fh4r (#1012)

### Upgrade notes

- No migrations.
- Documents that already point at another company's records keep them. Files already uploaded keep their names.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.18` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.18` (also `:next`).

## 3.0.0-alpha.17 - 2026-11-22

Seventeenth public alpha of InvoiceShelf 3.0. Existing users can sign in through an OpenID Connect identity provider, on the web and in the mobile app, and two security issues are fixed for installs that hold more than one company.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Single sign-on with OpenID Connect.** An installation can let its users sign in through one identity provider. Set `OIDC_ISSUER`, `OIDC_CLIENT_ID` and `OIDC_CLIENT_SECRET`, register `/auth/oidc/callback` at the provider, and a **Sign in with SSO** button appears next to **Login**, on the web and in the mobile app. The email and password form keeps working and the customer portal doesn't change. Single sign-on never creates users: the first sign-in links an existing user by email address, and by default only when the provider says it has verified that address (`OIDC_REQUIRE_VERIFIED_EMAIL`). Run end to end against Keycloak, Authentik, Authelia, Zitadel, Dex, Logto, Casdoor and Pocket ID. The setup guide, with a note for each of those providers, is in `docs/features/single-sign-on.md`. The sign-in in the mobile app has not been run on a device yet. (#996, closes #124)

### Security

- A user who belongs to two companies could use the role they hold in one on the records of the other, by acting in the first company while addressing a record of the second. Someone with read-only access to a company could, for example, change the status of its invoices. Roles now apply only inside the company that granted them. Installs with a single company, or where every user has one company, were not affected. (#992, #994)
- The one-time exchange-rate update for documents created before documents carried an exchange rate changed every company's documents in the chosen currency, not only the active company's, and also documents that already had a rate. The owner of any company could start it again through company settings. It now changes only the active company's documents that have no rate, and company settings can no longer start it again. Only amounts in the company's currency were affected (dashboard, reports, customer statements), never document totals. (#1000)

### Improvements and fixes

- A backup no longer reports an error when the mail server is down or not set up. After each backup the backup library emailed a placeholder address, and a failed email failed the whole run even though the zip had been written. Those emails are off; a failed backup still reaches staff as a notification. The message after starting a backup now says it has started, since it runs in the background. (#917)
- Translations are up to date with Crowdin. (#997)

### Upgrade notes

- **One migration.** It adds the `sso_identities` table. Nothing else changes until single sign-on is configured.
- **Authentik:** its stock email mapping reports every address as unverified, so a first sign-in is refused until the mapping is changed or `OIDC_REQUIRE_VERIFIED_EMAIL=false` is set. The guide covers both.

### Thanks

- @AleytiaFairlight for the first implementation of single sign-on (#989), and @nedlane for asking for it (#124).
- @cornelisonc for the backup fix (#917).

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.17` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.17` (also `:next`).

## 3.0.0-alpha.16 - 2026-11-21

Sixteenth public alpha of InvoiceShelf 3.0. Invoices can carry a payment link and a QR code that send the customer to a payment page you already have, the country list follows ISO 3166-1, and per-item taxes and the "Disable after invoice is sent" setting get four fixes.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Payment links and QR codes on invoices.** A company can point customers at a payment link it already has, such as a Stripe or PayPal payment link or a Wise or Payoneer request. Set a default under Settings → Customization → Invoices, with `{INVOICE_NUMBER}`, `{INVOICE_DUE_AMOUNT}` and `{INVOICE_CURRENCY}` filled in for each invoice, or give one invoice its own link on the invoice form. While something is left to pay, the invoice PDF prints a Pay Online block with a QR code on all three templates (the QR code can be switched off), invoice and reminder emails get a Pay Online button, and the Pay Invoice button on the public page and in the customer portal opens the link. Only http and https links are accepted, and payments made through the link are not recorded automatically. A cloned invoice does not keep its own link; recurring invoices use the default. (#965)
- **Country list on ISO 3166-1.** The Isle of Man, Jersey, Guernsey and Timor-Leste were filed under made-up codes (XM, XJ, XU, TP), so documents printed names like "Man (Isle of)" and an e-invoice could not name them. They now carry their ISO codes. Montenegro, Curaçao, Sint Maarten, the Åland Islands, St. Barthélemy, St. Martin and the Caribbean Netherlands are added, old spellings such as "Korea South" and "Bahamas The" become the current English names, and the country list is sorted by name with accents folded. (#967, closes #957)

### Improvements and fixes

- "Disable after invoice is sent" (Settings → Customization → Invoices → Retrospective Edits) now locks an invoice once it is sent, viewed or completed. Until now it locked only after a payment was recorded, so sent, unpaid invoices stayed editable. Drafts stay editable and the other modes are unchanged. (#971, fixes #952)
- Converting an estimate to an invoice no longer leaves the estimate showing each per-item tax two or three times, with totals to match. The copied tax rows kept the estimate's keys and so belonged to both documents. (#968)
- With per-item taxes on, a line that has no tax can be given one when an estimate or invoice is edited. The tax selector was missing on such lines. (#969)
- The item form shows the Taxes field whenever the company uses per-item taxes. An item created while the company used document-level taxes could never be given a tax. (#970)
- Opening a customer no longer leaves the cash flow chart empty; its first load failed with a script error. (#966)
- Translations are up to date with Crowdin. (#986)
- The iOS release job signs its archive correctly, and a release that changes nothing in the apps no longer pushes identical builds to TestFlight and the store tracks.

### Upgrade notes

- **Two migrations.** One adds `invoices.payment_link`. The other corrects the country list in place: addresses keep their country, and a country name you corrected by hand is kept.
- **"Disable after invoice is sent" is stricter.** Companies that use this mode will find sent, unpaid invoices locked. The default mode, Allow, is unaffected.
- **Estimates converted before this release** keep their duplicated tax rows. This release stops new ones.
- **Module API 1.6.0.** It adds `QrCodeGenerator` (SDK 3.7.0). Modules that declare `^1.3.0`, `^1.4.0` or `^1.5.0` keep working. An install that pins `MARKETPLACE_MODULE_API_VERSION` to an older value cannot install modules that need 1.6.

### Thanks

- @iebl for the three per-item tax fixes (#968, #969, #970).
- @pathmaka for the sent-invoice lock (#971), and @FEmser for reporting it (#952).

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.16` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.16` (also `:next`).

## 3.0.0-alpha.15 - 2026-10-26

Fifteenth public alpha of InvoiceShelf 3.0. The iOS app is ready for TestFlight: it builds with the iOS 27 SDK, runs on iOS 15 and later, and releases now upload it automatically. On phones, banners no longer sit under the status bar, the demo notice folds into one line, and the tab bar reaches the bottom edge.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **iOS app, on its way to TestFlight.** The app adopts the scene lifecycle, which the iOS 27 SDK requires (without it the app closed on launch), and needs iOS 15 or later. It declares the privacy manifest and export compliance App Store Connect asks for, and explains why it asks for local network access. Its bundle id is `com.invoiceshelf.ios`; Android stays `com.invoiceshelf.app`. Publishing a release now archives the app on a macOS runner and uploads it to TestFlight; submitting it to the App Store stays a manual step. (#958)
- **Phone layout.** On a notched phone the demo, impersonation and announcement banners were drawn under the status bar, with an empty band of header colour below them; the first banner now fills the status bar area itself. The demo notice folds into one line, "Shared demo · resets in 2 h 6 min", that opens to the full text. The tab bar is pinned to the bottom edge instead of floating above it, and the dashboard's "Owed to you" card puts View invoices beside its heading and takes about a third less height. (#959)

### Improvements and fixes

- The demo's sample data flags every invoice past its due date as overdue, so right after a reset the dashboard, the Overdue badges and the AI Assistant agree instead of showing 14 and 4 until the daily check ran. (#951)

### Upgrade notes

- **No migrations.**
- **iOS app version numbers.** iOS builds carry the version without its pre-release part, so every 3.0.0 alpha, beta and rc is "3.0.0" on iOS, told apart by its build number (3000015 for this release). Android keeps the full version.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.15` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.15` (also `:next`).

## 3.0.0-alpha.14 - 2026-10-24

Fourteenth public alpha of InvoiceShelf 3.0. A notification bell tells staff what happened: payments, viewed and answered documents, due dates, team and system events. Customers can be reminded about unpaid invoices automatically, and announcements reach everyone on an install. Translations are up to date again, with about 6,500 more strings translated.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Notification bell.** A bell in the header shows an unread count and the latest notices, with the full list under Notifications. Each person chooses, for each kind of notice, whether it reaches them in the bell, by email or both (User Settings → Notifications), and every notice and email is written in its reader's language. The staff emails InvoiceShelf already sent now go through it: a customer opened a document, and a recurring invoice or cost was created or failed. (#910)
- **More to be told about.** Estimates accepted or rejected in the customer portal, payments received, invoices paid in full or overdue, bills due in three days or overdue, invitations answered and new AI connections. Super admins also hear about a failed backup and a module switched off after an upgrade. Company owners set the defaults for their members, or switch a kind of notice off for everyone, under Company Settings → Notifications. (#911)
- **Payment reminders.** A company can email its customers about unpaid invoices on the days it chooses around the due date (by default 3 days before, and 1, 7 and 14 days after), at the hour it chooses in its own time zone, with its own subject and message and optionally the PDF. Each reminder goes out once, and one that fails is tried again later. Every invoice shows its reminders with a pause switch and Send reminder now, and a customer can be paused altogether. Every invoice email gains the placeholders `{INVOICE_TOTAL}`, `{INVOICE_DUE_AMOUNT}`, `{INVOICE_PAID_AMOUNT}` and `{INVOICE_DAYS_OVERDUE}`. (#913)
- **Announcements.** A super admin can post an announcement to everyone on the install, or to super admins only, with an optional link, a time window and translations (Administration → Settings → Announcements). The InvoiceShelf project can publish announcements too, such as a security update, and installs pick them up within an hour. Information appears in the bell; warnings and critical announcements also show as a strip across the top until dismissed. (#915)

### Improvements and fixes

- Translations are up to date with Crowdin: about 6,500 more strings translated, most of them in Albanian, Norwegian, French, Swedish, German and Estonian. A translation that would show wrong, with a translated placeholder or an empty text, now gives way to English; that fixes eight Spanish, Slovenian and Vietnamese messages that failed to display. Translations now sync through a workflow in this repository instead of Crowdin's GitHub app. (#946, #947, #948, #949)
- Six English strings lost stray spaces at their start or end. (#938)
- The public demo's company is a German business billing in euros, every module it installs gets its sample data (not only the first), a module listed in `DEMO_MODULES` without a version gets its newest release that fits, and a module that cannot be installed is left out instead of stopping the reset. (#942, #944, #945)

### Upgrade notes

- **Three migrations.** The `notifications` table gains the company and the record a notice is about; `invoice_reminders`, `announcements` and `announcement_dismissals` are new; invoices and customers gain a `reminders_paused` flag.
- **Staff emails change.** A recurring invoice or cost that fails now always tells the person who created the schedule, in the bell and by email unless they switch the email off; "Notify me" on a schedule now covers only the "created" notice. Invoice viewed and Estimate viewed reach the bell of everyone who can see the document, and email only those who switch it on, plus the company's shared mailbox when it is set under Company Settings → Notifications, as before. The six old staff email templates were removed.
- **The scheduler matters more.** Payment reminders and the announcement feed run every hour, the bill due-date check and notice pruning once a day, and `invoiceshelf:catch-up` runs the bill check too. An install without a running scheduler sends no reminders.
- **Payment reminders start switched off** for every company (Settings → Payment reminders), so upgrading emails no customer.
- **The announcement feed contacts invoiceshelf.com** once an hour, sending the installed version and update channel, as the update check does. Set `INVOICESHELF_ANNOUNCEMENTS_FEED=false` to turn it off.
- **API.** New endpoints for the bell (`/notifications`), personal and company notification preferences, payment reminder settings, an invoice's reminders (`/invoices/{invoice}/reminders`) and announcements.

### Thanks

- @Seb33300 for the English spacing fixes (#938).

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.14` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.14` (also `:next`).

## 3.0.0-alpha.13 - 2026-10-24

Thirteenth public alpha of InvoiceShelf 3.0. Invoices can become EN 16931 e-invoices: tax types and units carry the codes e-invoices are written with, and with Gotenberg the invoice PDF can embed the e-invoice XML, which makes it a ZUGFeRD / Factur-X hybrid. The official E-Invoicing module, ported from the work of André Kinne and iebl, uses both.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Tax category codes and unit codes.** A tax type now has an EN 16931 tax category (standard rate, zero rated, exempt, reverse charge, intra-community supply and the rest), with an exemption reason for the exempt categories, and a unit has a UN/ECE unit code chosen from a list. Both are in their settings forms. Ported from the ZUGFeRD work of André Kinne and iebl. (#935)
- **Hybrid e-invoice PDFs.** With the Gotenberg driver, an invoice PDF can carry an e-invoice XML as `factur-x.xml` in a PDF/A-3b file. Modules supply the XML (module API 1.5) on every way an invoice goes out: download, public link, customer portal, mail attachment and archive. If the XML cannot be produced or embedded, the ordinary PDF goes out instead. (#936, #937)

### Improvements and fixes

- Rendering an invoice or estimate with a tax per line no longer changes the line taxes it reads, so a second render of the same document (a mail after a download, for example) printed inflated tax amounts. (#934)
- PDF/A files rendered by Gotenberg now pass PDF/A validation: the author was written as a property PDF/A does not allow, so every PDF/A rendered with `GOTENBERG_PDFA` set failed veraPDF. (#936)
- Archived invoice PDFs are replaced when an invoice changes, instead of the first archive being served forever, and an archive made before a module started adding XML is rendered again rather than served without it. (#937)

### Upgrade notes

- **Existing tax types start as "Standard rate"** and units as "Piece" (C62). Before invoices that use a 0 % tax can become e-invoices, set that tax type to Zero rated or Exempt (with its exemption reason) in Settings → Tax Types.
- **E-invoices need Gotenberg 8.34 or newer, as the full image** (`gotenberg/gotenberg:8.37.0`, not the `-chromium` one, which cannot convert to PDF/A). The development compose files are pinned to it.
- **Module API 1.5.0.** Modules that declare `^1.3.0` or `^1.4.0` keep working. An install that pins `MARKETPLACE_MODULE_API_VERSION` to an older value cannot install modules that need 1.5.
- **Module authors:** SDK 3.6 (`invoiceshelf/modules ^3.6`) adds `InvoiceDocumentReader`, `PdfCapabilities` and invoice PDF attachment providers; its README's "Documents and invoice PDFs" section covers them.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.13` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.13` (also `:next`).

## 3.0.0-alpha.12 - 2026-10-24

Twelfth public alpha of InvoiceShelf 3.0. Modules can now bring the libraries they need and add to InvoiceShelf's own screens: module API 1.4 lets a module ship third-party packages the host lacks, and adds actions, panels, form sections and save hooks on invoices, estimates, customers, payments and more.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Modules with bundled dependencies.** A module can now ship the third-party packages InvoiceShelf does not include, such as a payment provider's SDK, built into the module at release and signed with it. InvoiceShelf never runs Composer for a module: it loads the bundled code after its own, so a library InvoiceShelf ships always wins, and it checks on install, when a module is enabled and on every start that the bundle still fits, disabling a module whose packages no longer do. (#931)
- **Modules on your records.** Modules can add actions to the list menus and pages of invoices, estimates, recurring invoices, customers, payments, expenses and items, panels to the record pages, sections to the invoice, estimate and customer forms, and an entry to the New menu. A module that fails while you save a record shows a warning; the record stays saved. Built on a contribution by techjollof. (#932)

### Improvements and fixes

- Enabling a module checks that it still fits this version, the same check that runs on every start, instead of switching it back on regardless. (#931)
- Module `composer.json` files are no longer merged into InvoiceShelf's own Composer setup, which leaked module packages into local installs and broke `composer update` while a module was present. (#930)

### Upgrade notes

- **Module API 1.4.0.** Modules that declare `^1.3.0` keep working. An install that pins `MARKETPLACE_MODULE_API_VERSION` to an older value cannot install modules that need 1.4.
- **Module authors:** SDK 3.5 (`invoiceshelf/modules ^3.5`) adds the `bundled` dependency policy, the `invoiceshelf-module bundle` command and the record extension API; its README covers both. When developing a module inside InvoiceShelf, run `composer install` in the module itself, since its dependencies are no longer merged into InvoiceShelf's.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.12` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.12` (also `:next`).

## 3.0.0-alpha.11 - 2026-10-21

Eleventh public alpha of InvoiceShelf 3.0. It adds purchasing (suppliers, bills, supplier credits, payments and refunds, with recurring bills and expenses) and moves the Docker image to PHP 8.5.12, which fixes two critical PHP vulnerabilities.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Security

- The Docker image ran PHP 8.4.25, which is affected by CVE-2026-109618 and CVE-2026-109619: remote code execution without signing in. It now ships PHP 8.5.12 on serversideup/php v5.0.2. Manual installs need PHP 8.4.27 or 8.5.12 or later from their host. (#923)

### Highlights

- **Purchasing.** A Purchases menu with Suppliers, Bills, Expenses and Payments. Record a supplier's bill with its lines, purchase taxes and the original document attached, as a draft or recorded into payables, then credit it, pay it and refund payments. Bills, supplier credits, payments and refunds are numbered per company like invoices (`BILL-000001`, `SC-`, `SP-`, `SR-`, with formats in the company settings). Suppliers and bills take custom fields, and purchases show in the reports and on the dashboard.
- **Recurring bills and expenses.** Bills and Expenses get a Recurring tab. A schedule creates an unpaid bill, or a draft to check first for amounts that change, or a paid expense. Each missed run is generated, dated its own day. Schedules can be paused and resumed, and the creator can be emailed about each record and when runs start failing.
- **Recurring invoices on the same scheduler.** A generated invoice is dated its scheduled day in the company's time zone, with its due date counted from that day. A schedule that missed runs sends one invoice, dated the latest missed day. Schedules can be paused and resumed, a failed run keeps the period due, shows its reason and is retried hourly, and the form previews the next five run dates.

### Improvements and fixes

- A mail server that is down no longer fails a recurring run: the invoice stays a draft and the schedule shows why.
- Saving a recurring invoice keeps its next run unless the frequency or the start date changes, so a period already billed is not billed again.
- A recurring invoice's count limit counts runs, not surviving invoices, so deleting a generated invoice no longer frees a slot.
- Completed can no longer be chosen by hand. Raising a limit reactivates a completed schedule, which carries on from today.
- A frequency the scheduler cannot read is a validation error instead of a server error.
- New abilities reach the Manager and Read only presets and every owner role on `migrate`, without a migration of their own. (#904)
- The Docker image builds and starts on serversideup v5: the scheduler is registered where v5 expects it, and OPcache keeps checking for changed files, because modules and PDF templates change PHP at runtime. (#919)
- The dashboard is translated to Spanish. (#868)

### Upgrade notes

- **Module authors:** the customer payment tables are renamed, `payments` to `customer_payments` and `payment_allocations` to `customer_payment_allocations`. A module that queries them directly needs the new names; one that uses the `Payment` model or the API is unaffected.
- The upgrade creates the purchasing tables and adds `last_error` and `notify_creator` to recurring invoices. The first `migrate` gives Manager every purchasing ability and Read only the view abilities, and tops up owner roles.
- **API:** the single-schedule `DELETE` route for recurring invoices had no handler and is removed; delete schedules in bulk as before. Pause and resume are `POST recurring-invoices/{id}/actions`.
- **Docker:** the image runs PHP 8.5.12. `composer.json` still allows PHP 8.4, and CI tests both.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.11` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.11` (also `:next`).

## 3.0.0-alpha.10 - 2026-09-26

Tenth public alpha of InvoiceShelf 3.0. Owners of a managed install can now add official modules themselves when their host allows it, and every Docker start checks installed modules against the running version.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Official modules on managed installs.** When the hosting provider mounts a writable `Modules/` directory, the owner installs, updates and removes official modules from Administration → Modules, as on any other install. Only signed releases from the official marketplace install. Pairing with a marketplace account stays with the provider, and paid modules are not offered there yet. Without a writable `Modules/` directory, a managed install behaves as before. (#893)
- **`php artisan modules:reconcile`** disables every enabled module whose `module.json` no longer fits the running InvoiceShelf version, module API, PHP version or extensions, and records the reason on the module. The Docker image runs it on every start, before migrations, so an upgrade never boots or migrates a module built for another version. (#893)

### Improvements and fixes

- **Installing, updating or removing a module now clears PHP's opcode cache.** On servers set never to re-read PHP files (`opcache.validate_timestamps=0`), an updated module otherwise kept running its old code until PHP restarted. (#893)

### Upgrade notes

- **Docker:** the image runs `modules:reconcile` when it starts. A module disabled that way keeps its data. Enable it again after installing a release that fits.
- **Hosting providers:** managed installs now reach install and uninstall whenever `Modules/` is writable. Leave it read-only to keep modules in your hands.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.10` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.10` (also `:next`).

## 3.0.0-alpha.9 - 2026-09-26

Ninth public alpha of InvoiceShelf 3.0. The super administrator can now define role presets that every company gets, and create users and place them in companies from Administration.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Role presets.** The super administrator defines roles once in Administration → Settings → Role Presets, and every company gets each one as a role it can assign but not change. Three ship: Owner (every permission), Manager (everything except managing custom fields and exchange-rate providers) and Read only (every view permission and the dashboard). Editing a preset updates it in every company; a preset still held by a member or offered in a pending invitation cannot be deleted. Companies keep their own roles. (#860, #887, #888)
- **Create users in Administration.** Users → New User creates an account with a password, a super-administrator switch and the companies it belongs to, with a role in each. An existing user's companies and roles are edited the same way. (#859, #889)
- **One permission grid** for role presets and company roles, with the shortcuts from alpha.8, and a View button that shows a preset's permissions from a company. (#888)
- `php artisan invoiceshelf:send-welcome --email=...` emails a user a link to set their password, for hosts that install with a random password and hand the instance over later. It fails when the mail is not sent. (#891)

### Improvements and fixes

- **A role with only the view permission for items, payments or expenses could add, rename and delete units, payment modes and expense categories.** Changing them now needs the edit permission, and adding them the create or edit permission. The settings pages hide those actions from members who cannot use them. (#886)
- A company owner could rename the Owner role or remove its permissions through the API. Owner and the preset roles cannot be edited or deleted from a company, and a company role can no longer be named `owner` or start with `preset:`. (#887)
- A member removed from a company kept the role they held there, so inviting them again gave it back. Leaving a company now removes it. (#889)
- A role's title follows its name when it is renamed. (#887)

### Upgrade notes

- **API:** company resources no longer include `roles`. Read a company's roles from the roles endpoint. (#887)
- The upgrade creates the three presets and gives every existing company its copies; the company's own roles are left alone. `php artisan roles:sync-presets` (optionally `--company=`) repairs a company's copies.
- **Custom roles that relied on the view-only behaviour above** lose the ability to change units, payment modes and expense categories. Give them the edit permission to keep it.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.9` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.9` (also `:next`).

## 3.0.0-alpha.8 - 2026-09-25

Eighth public alpha of InvoiceShelf 3.0. It closes security issues in the mail, file disk and installer settings, fixes foreign-currency documents on PostgreSQL, and makes the Docker image ready for hosting: it runs on a read-only filesystem, gives the customer portal a host of its own and carries its PDF fonts.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Security

- **A company owner could make the server connect to internal addresses** through the company mail settings, with an SMTP host or mail URL on a private or reserved network, and use the test mail to probe them. A company mail server must now be a public host. The super administrator keeps the private network, and `MAIL_ALLOWED_PRIVATE_HOSTS` names internal relays any owner may use. GHSA-r234 (#871)
- Any request could pick the file disk the app wrote to for its whole lifetime with a `file_disk_id` parameter. Only the backup screens choose a disk now, for themselves. (#869)
- A file disk's saved credentials could set the storage driver and other internal options. The driver comes only from the disk's type, which must be one InvoiceShelf supports, and S3-compatible disks are checked like S3 ones. (#870)
- The installer's wizard token never expired. It now lasts two hours (`INSTALL_WIZARD_TOKEN_TTL`, in minutes). (#872)

### Highlights

- **Runs on a read-only filesystem.** With `INVOICESHELF_DOTENV=false` the Docker image starts without a `.env` and takes every setting, `APP_KEY` included, from the environment. Only `storage/` and a few temporary mounts need to be writable, and CI now boots the image that way on every change to it. (#879)
- **The customer portal on a host of its own.** `CUSTOMER_PORTAL_URL` (and `CUSTOMER_PORTAL_HOSTS` for more than one) moves every link sent to a customer there. That host serves the portal and public documents only, and customer pages opened on the app host move to it. (#881)
- **Managed mode for hosting providers.** `INVOICESHELF_MANAGED=true` hides the storage, backup, PDF, server mail and module install settings from the install's owner, who then brings only their own SMTP server, and sends platform mail from the platform address with the user as Reply-To. (#875, #878)
- **PDF fonts built into an image.** `php artisan pdf:fonts:install --all --path=...` downloads the language font packages ahead of time, `PDF_FONTS_PATH` points at them and `PDF_FONTS_DOWNLOAD=false` stops downloads while the app runs. Every font now comes from a fixed release or commit and is checked against its SHA-256. (#882)
- **Headless installs** can give the administrator a random password and email them a link to set their own (`--admin-password-random --send-welcome`), read the password from a file (`INSTALL_ADMIN_PASSWORD_FILE`), and set the date format and fiscal year. (#876)

### Improvements and fixes

- **Owners can add a member with a password**, next to Invite member on the Members page, for a server that sends no mail or a colleague who should not wait for an invitation. (#859, #883)
- **Building a company role takes a few clicks:** View Only next to Select All and None, and All, View and None on each module, with the permissions they depend on ticked for you. Select All no longer adds every permission twice. (#860, #884)
- **On PostgreSQL, saving an estimate, invoice or expense in a foreign currency failed** whenever the exchange rate had decimals, with `invalid input syntax for type bigint`. Amounts converted to the company currency are now rounded to whole cents before they are stored, everywhere they are written: documents, lines, taxes, copies, recurring invoices, payments and balances. The exchange rate keeps its decimals. (#798, #862, #864)
- The exchange-rate update for existing documents, which runs after the company currency changes, took each document's discount from its subtotal and converted taxes twice. It now converts each amount from its own value. (#862)
- **Installing or removing a module from the marketplace could fail at the last step**, while clearing caches, after the module had been downloaded and verified. (#858)
- **The customer picker on invoice, estimate and recurring invoice forms logged an error in the browser console**, and keyboard focus did not follow a pick or a clear: it now moves to the customer card after a pick and back to the picker after Deselect. (#865)
- Overdue invoices and expired estimates are flagged even when the server was down at midnight: `invoiceshelf:catch-up` runs the day's checks once if they have not run, hourly and when the Docker image starts. (#877, #879)
- SQLite waits up to five seconds for a lock instead of failing with "database is locked" (`DB_BUSY_TIMEOUT`), and `DB_JOURNAL_MODE` and `DB_SYNCHRONOUS` can turn on WAL. (#874)
- Saving company SMTP settings with the optional fields left blank no longer fails. (#871)
- The company mail settings no longer fail to load their list of mail drivers for a company owner who is not the super administrator. (#878)
- The Settings link in the administration area no longer leads to a missing page. (#875)
- A PDF font package that cannot be downloaded no longer stops the document: it is logged and the PDF uses Noto Sans. (#882)
- Sign-in pages, public documents and document emails take their "Powered by" line from one setting (`INVOICESHELF_POWERED_BY`, `_NAME`, `_URL`), and the account menus link to the source code of the running version (`INVOICESHELF_SOURCE_URL`). (#880)

### Upgrade notes

- Documents saved before this release keep the company-currency amounts they were stored with. Saving a document again recalculates them.
- **Company mail on an internal address:** a company mail server on a private address that an owner who is not the super administrator saved before this release keeps sending, but its test mail is refused and saving its settings asks for a public host. List the relay in `MAIL_ALLOWED_PRIVATE_HOSTS` to keep it.
- **Docker:** the image now sets `CONTAINERIZED=true` in its environment, runs `invoiceshelf:catch-up` when it starts, and refuses to start on the key InvoiceShelf used to ship when `INVOICESHELF_MANAGED` is on or there is no `.env`.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.8` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.8` (also `:next`).

## 3.0.0-alpha.7 - 2026-09-24

Seventh public alpha of InvoiceShelf 3.0, with two fixes.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Fixes

- **PDFs failed in a Docker container whose storage volume started empty.** The PDF renderer keeps its font cache in `storage/fonts` but never created that folder, so every invoice, estimate and payment PDF failed. The container now creates it on start. (#854)
- **Opening the address of an install while signed out showed a "page not found" screen.** It now opens the sign-in page. A signed-in user still goes to the dashboard, and an unfinished install to the setup wizard. (#856)

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.7` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.7` (also `:next`).

## 3.0.0-alpha.6 - 2026-09-24

Sixth public alpha of InvoiceShelf 3.0. It fixes three problems that stopped a 3.x install from being created or from starting, found while preparing the public demo.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Fixes

- **Fresh installs on PostgreSQL stopped during the migrations**, from 3.0.0-alpha.2 on. The payment allocations migration stepped over a missing constraint in a way PostgreSQL does not allow, and every statement after it failed. (#851)
- **A Docker container with a module that ships no views did not start again.** The container prepares its caches on every start, and that step failed on the module's missing views directory. Tasks and Projects is one such module. (#851)
- **A Docker container whose storage volume started empty did not start**, because the PDF templates directory was missing. (#851)
- The sample data from `RealisticDemoSeeder` now seeds on MySQL and PostgreSQL, not only SQLite. (#851)

### Upgrade notes

- A PostgreSQL install that stopped during the migrations continues where it stopped: restart the container, or run `php artisan migrate --force`.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.6` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.6` (also `:next`).

## 3.0.0-alpha.5 - 2026-09-24

Fifth public alpha of InvoiceShelf 3.0. AI assistants can now work in InvoiceShelf: Claude, ChatGPT, Claude Code and Cursor connect over the Model Context Protocol and read, draft and send documents with the permissions of the user who connected them. The release also brings a headless install for servers that are configured rather than clicked through, the demo mode behind demo.invoiceshelf.com, and images on GHCR.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Security

- **The setup wizard's token worked as a super-administrator sign-in.** Sent without the wizard's header it opened the whole API, and nothing revoked it once the install finished. It now opens the installer alone, only while the install is unfinished, and finishing the install revokes it. (#847)

### Highlights

- **Connect an AI assistant.** An MCP server at `/mcp`, off until a super administrator switches it on under Administration > Settings > AI connections (or `php artisan mcp:enable`). Assistants sign in with OAuth, and each connection is bound to one user, one company and read or read-and-write access, chosen on a consent screen. Every user sees their connected apps under Account settings, with how to connect each client, and can make one read-only or disconnect it. (#805, #806, #845)
- **39 tools.** Search and read customers, items, invoices, estimates, payments and expenses, company figures and rankings; create and update customers, items, invoices and estimates, record payments and expenses, preview a document before saving it; send documents and delete records, which need the user's confirmation. The server does the document arithmetic exactly as the invoice form does, validates with the app's own rules, and logs every change and email. (#841 to #844)
- **Headless install.** `php artisan invoiceshelf:install` migrates, creates the super administrator and the first company from options or `INSTALL_*` variables, and closes the installer. It never creates the default `admin@invoiceshelf.com` account, and does nothing on an installed app, so it can run on every start. (#847)
- **Demo mode.** With `APP_ENV=demo` the app rebuilds itself on a schedule with sample data and a customer portal sign-in, refuses the changes that would lock out the next visitor, and tells visitors they are in the demo. This is what runs demo.invoiceshelf.com. (#848)

### Improvements and fixes

- A signed-out visitor to the customer portal's login page was sent to the staff login. (#848)
- Release images are published on GHCR as well as Docker Hub. (#849)

### Upgrade notes

- **The MCP server stays off until you switch it on.** Switching it on creates the OAuth signing keys in `storage/` if there are none; the Docker image creates them on start. To keep them outside the volume, set `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`. Replacing the keys signs every connected app out.
- Hosted assistants such as Claude and ChatGPT connect only over HTTPS, to the address in `APP_URL`.
- An unfinished install's wizard token no longer works outside the installer. Finish the install in the browser, or run `php artisan invoiceshelf:install`.
- The client manifest gains a `demo` block for the apps.
- The module runtime still advertises module API 1.3.0, so modules need no change.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.5` or `ghcr.io/invoiceshelf/invoiceshelf:3.0.0-alpha.5` (also `:next`).

## 3.0.0-alpha.4 - 2026-09-23

Fourth public alpha of InvoiceShelf 3.0. It closes a batch of security vulnerabilities, several of which affect every earlier 3.x alpha, and brings the redesign: a new look that works on a phone as well as a desktop, accessibility to WCAG 2.2 AA, right-to-left languages, and the server side of the mobile apps.

⚠️ **Pre-release, not for production.** Back up your database before upgrading and use this release for evaluation and testing only. Upgrade every 3.x install you do run: the fixed vulnerabilities are public.

### Security

- **Public document links could be guessed.** The token in an emailed invoice, estimate or payment link was a Hashids encoding of the record's id, and Hashids reads only the start of its salt, so `APP_KEY` never counted and every installation gave the same record the same token. Links now carry 40 random characters, and the upgrade re-issues every existing one. (#815)
- **Document PDFs opened for anyone signed in.** `/invoices/pdf/...` and its estimate and payment twins now open only for the document's customer, or for a member of its company who may view it. (#816)
- Members could be placed in any company, with any role, through the member API, and an owner could change the password of someone who also owns another company. GHSA-c9cx (#822)
- A company owner could run commands on the server through the sendmail path in the company mail settings. The path now comes from `MAIL_SENDMAIL_PATH` alone. GHSA-9qx7, GHSA-gx2q (#823)
- Any member could make themselves owner through an invitation, cancel another company's invitations, or accept an invitation addressed to someone else. GHSA-p6v2, GHSA-xw9w, GHSA-xrm8, GHSA-528m, GHSA-6r33, GHSA-v32w (#811)
- Any member could read the company's SMTP password and API tokens, and the bootstrap sent every member the mail transport and module settings, a module's API key included. Stored secrets now come back masked. (#819)
- The generic settings endpoints read and wrote any key, so an administrator could reopen the installer or skip the validation of the mail, PDF and file disk settings. (#813)
- An HTML file with image-like bytes passed as a logo or avatar and was served from your own domain, and uploads were stored under the name the client sent. Both the name and the content must now be an accepted type, the stored name is one of our making, and `spatie/laravel-medialibrary` moves past CVE-2026-48557. GHSA-vv96, GHSA-x7rx (#812, #835)
- The roles of another company could be read by id. GHSA-72h9, GHSA-xxw7, GHSA-cv9w (#824)
- The URL of a dedicated CurrencyConverter plan could be redirected to internal addresses. GHSA-vr74 (#825)
- Any member could set the exchange rate of every foreign-currency document while a currency change left the backfill pending. Only the owner may run it now. GHSA-3838, GHSA-g7fh (#836)
- `.env.example` shipped a fixed `APP_KEY`, which the Docker image kept. GHSA-4752 (#814)

### Highlights

- **Redesigned for phones and desktops.** Geologica, refined indigo in both themes, a dark sidebar, glass surfaces, and layouts that hold up at phone width. Base components keep their names, props and slots, so modules keep working. (#802)
- **Accessible, and right to left.** The shared components meet WCAG 2.2 AA, so modules get it too, and Arabic, Persian, Hebrew and Urdu lay out right to left. (#804)
- **Ready for the mobile apps.** The server side of the thin clients: a public client manifest, CORS for the apps' origin, a list of your signed-in devices so a lost one can be cut off, and a throttled login. The apps need this release. (#797, #799, #800)
- **Custom fields that work.** The editor works again, fields attach to items, the company and users, a field says whether it prints on the document and what a valid answer is, and the API documents and validates the write path, addressing a field by its slug. (#789 to #795)
- **Every circulating currency.** One catalogue of all circulating currencies, refreshable from the admin area. (#796, #766)

### Improvements and fixes

- Headless UI, which has had no stable release since 2024, is replaced by Reka UI. Dialogs keep focus, and tabs and selects work right to left. (#807)
- A brand-new company no longer runs into dead ends and stuck screens, and its empty lists show what will be there and how to add the first record. (#809, #810)
- Form fields have one light border. (#808)
- Behind a TLS-terminating proxy the app generates https URLs, and `FORCE_HTTPS=true` settles it when the proxy's address is not known. (#788)
- The installer and the updater require PHP 8.4.1, which the bundled dependencies need. (#834)

### Upgrade notes

- **Links in emails sent before the upgrade stop working.** Customers still find their documents in the customer portal, and you can send any document again.
- **An installation still on the shipped `APP_KEY` gets a key of its own.** The Docker image generates it on first start and keeps it in `storage/app/.app_key`, the in-app updater replaces it in `.env` as its last step, and `php artisan invoiceshelf:retire-shipped-key --rotate` does it by hand. Everyone signs in again once, and the marketplace pairing is kept. A key set in the container's environment is left alone, with a warning at startup if it is the shipped one.
- **Sendmail:** a custom sendmail path moves to `MAIL_SENDMAIL_PATH` in the environment. Paths saved in the mail settings are deleted by the upgrade.
- **Members API:** `POST` and `PUT /members` accept only companies you own, each with a role that exists there.
- **Settings API:** `GET` and `POST /settings` handle only the shell settings (branding, sidebar group labels, saving PDFs to disk), and `POST /company/settings` refuses the mail transport and module settings, which have endpoints of their own.
- **Mobile apps:** `CORS_ALLOWED_ORIGINS` is only needed for an app build of your own; the default covers the official apps. `INVOICESHELF_CLIENT_MIN_VERSION` sets the oldest app version the server accepts.
- The module runtime still advertises module API 1.3.0, so modules need no change.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.4` (also `:next`).

## 3.0.0-alpha.3 — 2026-09-21

Third public alpha of InvoiceShelf 3.0. The module platform is complete and carries its first official module, and recurring invoices generate again on a container install.

⚠️ **Pre-release — not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Recurring invoices generate again.** On a container install nothing ever started a scheduler, so recurring invoices were never created, invoices were never flagged overdue and estimates never expired. The image now supervises the scheduler itself, generation is driven by each schedule's due date rather than by the minute the scheduler happens to wake up, and the date shown on the schedule screen finally advances.
- **The module platform is finished.** Modules own a real full-page screen through a contracted route, register their own abilities into the role editor and have them granted and revoked across the module lifecycle, and read company members and invoice data through the SDK. Module API is now 1.3.0.
- **The first official module.** Tasks and Projects is on the marketplace: projects, tasks in list, board and week views, time tracking from anywhere a task appears, and invoicing straight from the work. This release is the first that can install it.

### Improvements and fixes

- Installing a module in a container failed outright: the image shipped no `Modules` directory, so the mounted volume came up owned by root. A module disabled on disk gained no tables when installed, and module settings came back as strings instead of the types they declare.
- The marketplace trusts a second official signing key, so releases signed with either verify.
- Owner-only navigation no longer disappears until a page reload right after signing in, sidebar groups keep their order when a module registers a low priority, select inputs keep their chevron, warning notifications are no longer styled as errors, and the header logo is sized to the header.
- The updater no longer treats a live SQLite database as a stale file to sweep away. Declined legacy invoice links survive, and `payments:restore-legacy-links` repairs installs that lost them.
- The schema consolidation prunes the migration rows it replaced instead of leaving them behind.

### Upgrade notes

- The container now runs Laravel's scheduler as a supervised service. Set `SCHEDULER_ENABLED=false` only if you drive the schedule elsewhere, such as a separate scheduler container or a second replica.
- `CRON_JOB_AUTH_TOKEN` enables the `GET /api/cron` webhook for hosts that can run neither a crontab nor a long-running process. The endpoint refuses every caller while it is unset.
- A migration moves every recurring invoice's next run into the future. Periods missed while no scheduler ran are skipped rather than billed in a rush, which is deliberate: catch-up would have emitted years of back-dated invoices on installs where the scheduler has never run.
- The module runtime uses InvoiceShelf Modules SDK 3.4.0 and advertises module API 1.3.0. Modules declaring `module_api` `^1.2.0` or `^1.3.0` install as before.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.3` (also `:next`).

## 3.0.0-alpha.2 — 2026-08-14

Second public alpha of InvoiceShelf 3.0, with major additions across payments, taxes, PDFs, and the module platform.

⚠️ **Pre-release — not for production.** Back up your database before upgrading and use this release for evaluation and testing only.

### Highlights

- **Credit notes:** Create, send, and render linked full-invoice reversals. Credit notes settle the original balance, preserve the relationship in both directions, and can be safely removed to restore the balance.
- **Customer accounts and payments:** Allocate a payment across multiple invoices, retain overpayments as customer credit, inspect account activity and outstanding balances, and download or email customer statements.
- **Taxes:** Track purchase taxes on expenses and in tax reports, and apply compound sales taxes at document or item level with consistent exclusive, tax-inclusive, discount, and recurring-invoice calculations.
- **PDFs:** Dompdf and Gotenberg now share one rendering contract, with common page settings, repeating headers and footers, page numbers, broader template overrides, document metadata, and optional PDF/A output through Gotenberg.
- **Modules and AI:** Pair with the official marketplace, securely install and update signed modules, and uninstall them with data-preserving or explicitly destructive flows. The AI assistant is now a free official module instead of bundled core functionality.

### Improvements and fixes

- Require invoices to be settled before marking them completed, correct demo document sequences, and surface document save failures instead of silently leaving inconsistent state.
- Improve PDF downloads, report authorization, custom templates, fonts, line heights, margins, and access to private or Docker-internal Gotenberg hosts.
- Add MariaDB support to the installer, make the application timezone configurable, recreate required storage directories on container startup, and avoid secure-context-only browser APIs on plain HTTP installations.
- Reorganize the application into explicit domain and platform boundaries while keeping public v1 API routes and durable database data compatible.
- Harden the tag-driven release pipeline so packages are tested, built, reviewed as drafts, and registered with the updater only after publication.

### Upgrade notes

- The payment migration backfills existing invoice-payment relationships into the new allocation table and validates invalid or orphaned rows before removing the legacy relationship.
- Existing tax types are classified as sales taxes. Create purchase tax types for expense input-tax tracking.
- Core AI screens and services have moved to the official AI Assistant module. Existing AI data is retained so the module can adopt it.
- Internal PHP namespaces changed as part of the domain reorganization. Custom modules or integrations importing internal application classes must update those imports; public API routes remain compatible.
- The module runtime now uses InvoiceShelf Modules SDK 3.3.0. The unsafe `module:delete` command is replaced by `module:uninstall`, with explicit confirmation required before removing module data.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.2` (also `:next`).

## 3.0.0-alpha.1 — 2026-06-14

First public alpha of InvoiceShelf 3.0 — the next-generation rewrite (Laravel 13 / PHP 8.4, Vue 3 + TypeScript, Tailwind v4).

⚠️ **Pre-release — not for production.** For evaluation and testing only.

Docker: `invoiceshelf/invoiceshelf:3.0.0-alpha.1` (also `:next`).
