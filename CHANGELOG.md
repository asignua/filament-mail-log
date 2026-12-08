# Changelog

All notable changes to `asignua/filament-mail-log` are documented here.

## v1.5.1 - 2026-12-08

- Fix: `mail-log:prune` and the stale-delivery sweep failed with a TypeError in apps that call `Date::use(CarbonImmutable::class)`. Repository methods now take any `Carbon\CarbonInterface`.
- The test suite also runs with immutable dates (extra CI step).
- Upgrading: Composer bump, nothing to change.

## v1.5.0 - 2026-11-30

- **UUID / ULID keys:** `relations.key_type` defaults to the new `auto`, which types `related_id` after the primary key of the user model (bigint, `uuid` for `HasUuids`, `ulid` for `HasUlids`, `string` for other string keys), so apps with UUID / ULID models link their mail without any setting. `int`, `uuid`, `ulid` and `string` still work as before.
- Existing installs need nothing: with `auto`, a `related_id` column that is already an integer is detected, and keys are validated against it (a UUID is skipped, never written). If the column type cannot be read, it counts as an integer column (fail safe; probed again next time). An explicitly published `key_type` keeps its value.
- The suite also runs with UUID user (and related record) keys (extra CI job).

## v1.4.0 - 2026-11-10

- Requires Filament ^5.11.2; replaced deprecated Filament API calls: `Filter::schema()` -> `Filter::form()` (4, mail log table filters).
- Laravel 13 deprecations: the workbench panel uses `PreventRequestForgery` (with a `VerifyCsrfToken` fallback for Laravel 12). Laravel 12 is still supported.

## v1.3.0 - 2026-11-01
- New: **relate mail to models.** A message is linked to any number of Eloquent models (polymorphic `related_type` / `related_id`). Declare them on a Mailable (`HasMailLogRelations` trait + `RelatesToMailLog`, or `->relatedTo($order)`) or a Notification (`RelatesToMailLog`, `RelatesToModels`); the notifiable of a mail notification is linked automatically. Nothing is added to the message that is sent. A resend inherits the links; `mail-log:prune` removes them with the message. Config: `relations.*`. `related_id` is typed like Laravel's `morphs()` (`relations.key_type`: `int` default, `uuid`, `ulid`, `string`) so `with('mailLogs')`, `withCount()` and `whereHas()` work on PostgreSQL; decide before migrating. `relatedTo()` keeps only `[morph class, key]` pairs (no model attributes in queue payloads).
- New: **`MailLogsRelationManager`** ("Emails" tab for any resource) plus the `HasMailLogs` trait (`$model->mailLogs()`), a **Related record** filter in the mail log table and a "Related records" section on the message page. The row "View" action opens the message page.
- New: **bounce / complaint alerts** (off by default, `alerts.*`): on a hard bounce, a complaint or a new suppressed address, a Filament database notification goes to the users a `receiveMailLogAlerts` gate lets in (or `BounceAlerts::recipientsUsing()`), and optionally a mail to `alerts.mail_to`. Delivered by a queued job (`DeliverBounceAlert`; the webhook only enqueues), the gate scan is bounded (`alerts.scan_limit`, `alerts.max_recipients`; prefer `BounceAlerts::recipientsUsing()`), the held-back alerts are named in the next one. Throttled per address and per window, never alerts twice for a redelivered webhook or about its own alert mail.
- **Needs one new migration** (`create_mail_log_relations_table`); publish and run it. Until then logging works as before and the relation UI is hidden. Database alerts need Laravel's `notifications` table.
- `DeliveryRepository::suppress()` now returns whether the address was new.
- Translations: German, Spanish, French, Italian, Dutch, Polish, Brazilian Portuguese, Turkish.

## 1.2.0 - 2026-10-25
- New: **delivery tracking through provider webhooks** (Postmark, Mailgun, Amazon SES via SNS, Resend, SendGrid): delivered, bounced (hard / soft), complained, opened, clicked, rejected and deferred events are stored in `mail_log_events`, the latest meaningful one is kept on the message as `delivery_status` (with a precedence that makes late and out-of-order webhooks harmless). Signature checks per provider (403 on a bad one, replay window, SNS certificate and topic checks, automatic SNS subscription confirmation), idempotent on the provider event id, processed in the request. Off until a provider is enabled with its secret. Add your own provider by implementing `Webhooks\Contracts\WebhookDriver`.
- New: outgoing mail is stamped with `X-Metadata-mail_log_id` (a Symfony `MetadataHeader`) while a provider is on, so events can be matched without the transport message id; `webhooks.stamp_headers` adds more header names for SMTP relays.
- New: **suppression list** (`mail_log_suppressions`): hard bounces and complaints are recorded; with `suppression.enabled` suppressed addresses are dropped from outgoing mail and a message with no recipient left is not sent (status `suppressed`). "Suppressions" resource; removing is closed behind the `manageMailSuppressions` gate / `authorizeSuppressions()`.
- New: delivery status badge column and filter in the table, a "Delivery events" timeline on the message page, English and Ukrainian translations.
- **Needs three new migrations** (`add_delivery_status_to_mail_logs_table`, `create_mail_log_events_table`, `create_mail_log_suppressions_table`); publish and run them. Until then logging works as before and the new UI is hidden.
- Hardening after review: SNS certificate host pinned to real regional endpoints and the certificate itself verified; Mailgun signature bound to its first body; only real bounces / complaints suppress (Mailgun reasons, Postmark `SpamNotification`, SES `not-spam`); bad keys and certificates give 403 instead of 500; out-of-range event dates fall back to now; fresh unmatched events get a retryable 503; client IP / user agent / geolocation are no longer stored; refused requests log at debug.
- Config: `webhooks.*`, `suppression.*`.

## 1.1.0 - 2026-10-25

- New: **Resend** action (message page and row menu): mails the stored copy again to the same or other recipients, with optional Cc/Bcc, validated addresses and a confirmation modal. Closed by default behind its own permission (`resendMailLog` gate or `MailLogPlugin::authorizeResend()`), separate from viewing the log.
- The modal warns when secrets were removed from the stored copy (signed links will be broken) or the body was cut, and says that attachments are not resent (only their names are stored).
- The resend is logged as a new row linked to the original (`resent_from_id`); the message page shows "Resent from #id" / "Resent N times". **Needs the new migration** `add_resent_from_id_to_mail_logs_table` (publish and run it; until then logging works as before and the action is hidden).
- Config: `resend.enabled`, `resend.mailer`, `resend.queue`.
- English and Ukrainian translations.

## 1.0.1 - 2026-10-12

- Fix: the HTML preview iframe is full width on a stock Filament panel (it used Tailwind classes that Filament's CSS does not contain, so it was 300px wide). Inline styles, light and dark mode.
- Fix: redaction of `redaction.path_prefixes` now removes EVERY segment after the prefix. Laravel's verification link `/email/verify/{id}/{hash}` was stored as `/email/verify/[REDACTED]/{hash}`: the id was hidden and the secret hash stayed visible. The e-mail query of a reset link (`?email=…`) is still kept: it is personal data, not a secret (use `redaction.patterns` to drop it).
- Docs: screenshots, cover and a workbench demo.

## 1.0.0 - 2026-10-09

- Fix: redaction regexes are UTF-8 safe (`u` flag, Unicode-aware boundary), so `Пароль: …` is redacted; default credential labels now include uk/ru, de, pl, es; custom `patterns` must carry `u` for non-ASCII text.

- Log of every outgoing mail with the `queued` / `sending` / `sent` / `failed` lifecycle, correlated through the queue.
- Redaction of signed-link signatures, tokens, reset-password paths and credential labels before storing.
- Read-only Filament resource with filters, sandboxed HTML preview, plain text and headers tabs.
- Optional mail preview page for registered mailables, with a language switch.
- `mail-log:prune` with retention and a schedule that can be switched off.
- Configurable table, connection, body size cap, ignored headers, access gate.
- English and Ukrainian translations.
