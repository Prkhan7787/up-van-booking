# CLI Migration Launcher

`migrate.php` is intended for an authorized interactive or maintenance PHP CLI session on the IIS host. It exits before loading application code unless `PHP_SAPI` is exactly `cli`; the file is under `tools/`, outside the documented `public/` web root.

The launcher reads the existing project `.env` without displaying it and connects only through `ConnectionFactory`'s `migration` profile. The existing database identity and scoped-grant checks remain active.

## Read-only commands

```powershell
php tools/migrate.php status
php tools/migrate.php plan
php tools/migrate.php preflight
```

`status` reads the migration ledger and table inventory. `plan` verifies the pinned SQL and lists applied/pending versions for the selected target. `preflight` also checks that the ledger is a complete applied prefix of that target's pinned plan and that the database object inventory matches it. All three require the selected Migration profile to pass the existing connection and grant guards. The current launcher defaults to Production (`up_van_booking`). Test remains a separately reviewed runner target, not an alias for Production.

## Target plans and migration history

`database/manifest.php` remains the history source and Migration 005 remains registered there. `MigrationPlan::forTarget()` first validates the complete pinned manifest and checksums, then classifies entries explicitly:

- **Production (`up_van_booking`):** 001 Identity → 002 Booking Design → 003 Roles → 004 Auth Security.
- **Test (`up_van_booking_test`):** the same 001–004 baseline followed by 005 Vehicle Registration Only.

Migration 005 is not deleted or marked applied by this split. Its SQL and validator explicitly restrict it to the Test database. It replaces the composite registration unique index with a registration-only unique index and drops `registration_province`; Test-only 006 then depends on 005 and adds the province field back together with `requested_vehicle_id`. 007 depends on 006; 008 depends on 007; 009 is a Test-only proposal; 010 is a Test-only draft with 001/004/RBAC prerequisites; 011 is a proposal branch with an explicit 010 policy. Those later entries are not in the default plan and remain separately gated/opt-in. No later Test migration is promoted to Production by this plan.

The Production plan is deliberately limited to the four entries already classified as baseline/production in the pinned code. A preflight against the actual Production schema and ledger must pass before a Production apply is considered. Extra rows, missing rows, dirty status, checksum drift, or schema inventory differences fail closed and require manual investigation. Do not edit the ledger or change historical statuses to make the plan pass.

## Apply

`apply` requires a backup manifest and its SHA-256. The manifest is JSON with this shape:

```json
{
  "format": "up-van-booking-logical-backup-v1",
  "database": "up_van_booking",
  "created_at_utc": "2026-12-22T08:00:00Z",
  "files": [
    { "path": "up_van_booking.sql", "bytes": 1234, "sha256": "<64 lowercase hex characters>" }
  ]
}
```

Each listed file must be non-empty, within the manifest's directory, and match its recorded size and hash. The manifest and backup directory must be outside the project tree. The backup manifest check establishes file integrity and freshness; it does not prove a restore rehearsal.

```powershell
$manifest = 'D:\approved-backups\up_van_booking\backup-manifest.json'
$hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $manifest).Hash.ToLowerInvariant()
php tools/migrate.php apply --confirm=up_van_booking "--backup-manifest=$manifest" "--backup-sha256=$hash"
```

The command does not change `DB_PHASE_B_APPROVED`. `MigrationRunner` still enforces that gate, the pinned plan, identity, grants, schema, ledger and its own execution checks. No web route invokes this launcher. Use it only when the Phase B approval and server-side PHP CLI access have been explicitly activated through their existing controls.

The Runner now selects the explicit target-aware plan above. Production `apply` still requires a passing live preflight, verified backup manifest, the existing `DB_PHASE_B_APPROVED` gate, Production identity and scoped grant checks, and the Runner's schema/ledger checks. Test-only flags are rejected for Production. The launcher does not open gates or auto-adopt objects. Until a server-authorized PHP CLI session is available and the live Production preflight passes, do not run `apply`.

## Server access prerequisite

The project folder contains no approved IIS task, scheduled task, remote shell, or other documented channel that invokes PHP CLI on the Server. The workstation used for this file review also has no PHP CLI command available. Ask the Server administrator once to confirm/provision an approved, auditable PHP CLI invocation under the existing IIS host and project directory, with access limited to this project's protected `.env`, the existing `up_van_migrator` profile and required backup location. Keep execution out of HTTP; no new public endpoint, MySQL port, account or grant is required by this launcher. The administrator must also confirm the existing backup destination/read access and the controlled way to set the Phase B approval gate; neither is changed by the CLI.
