# Complete live content migrations

`cc_full` covers every populated live node, paragraph, media, taxonomy and reusable block bundle, plus path aliases. Run `prepare-complete.php` against each new source snapshot to discover additional bundles and populated fields. Definitions are installed into active migration configuration; no site-wide configuration import is needed.

Configure the `migrate_source` database connection to a **read-only live database or a local snapshot**. Back up the destination database and changed uploads first. Migrate `cc_files` and sync public/private files before running the complete content migrations. Keep the two case-sensitive filename overrides when importing onto macOS.

From the project root, run:

```sh
php vendor/bin/drush php:script web/modules/custom/cc_content_import/scripts/prepare-complete.php
bash web/modules/custom/cc_content_import/scripts/run-complete.sh
```

For DDEV, prefix both commands with `ddev exec`. Imports track source changes. Use `--update` with the runner only when a deliberate full reprocessing is needed. Run `scripts/verify-complete.php` through Drush afterward; it reports coverage and unresolved references. The verification needs the source connection too.

The importer resolves old migration mappings before UUIDs and allocates a new ID when a source number belongs to different destination content. Source-to-destination identities persist in the `cc_content_import.references` key/value collection. Original migration maps remain intact. Existing local-only content is retained; deletions and rollback are deliberately unsupported. Restore the database backup to undo an import.

Reader accounts, passwords, roles, registration/mail settings, Views and existing layout selections/overrides are preserved. Existing reusable blocks are preserved; absent blocks are seeded from live. Source author accounts are matched by UUID or email. Missing authors get blocked profiles containing public display names only, using newly allocated destination user IDs; login credentials and permissions are never copied. Deleted source authors fall back to anonymous.

All ordinary populated content fields and empty source values are copied. Paragraph references retain both their entity and revision identity; imports stop on historical revision references that need a separate revision migration rather than silently linking the wrong revision. References to entities already deleted on live are omitted and recorded in `cc_content_import.source_gaps`; verification lists these source gaps. Social media and taxonomy hierarchies are included. Legacy job images are also exposed through beta's existing teaser-media field. Webform definitions and handlers already exist on the destination and are not overwritten.

The source must remain available until verification finishes. The source connection performs reads only; set database-level read-only access when connecting directly to live. Never run a full `config:import` as part of this workflow.

Only aliases for existing source nodes and taxonomy terms are refreshed. Stale aliases for deleted content, legacy polls/webforms and live account profiles are excluded. This prevents an old live ID from accidentally resolving to unrelated beta content.

Reviewed beta reference corrections are listed in `reference_repairs.json`. The importer reapplies them after copying ordinary fields, only while the original obsolete source reference is still present. These rules add current categories/tags without duplicating existing references, and omit the empty IQ Academy image paragraph only while its image remains empty. Unknown deleted identities are never substituted by numeric ID.

Preview the corrections with `php vendor/bin/drush php:script web/modules/custom/cc_content_import/scripts/repair-references.php`. After backing up the destination, set `CC_APPLY_REFERENCE_REPAIRS=1` to apply only the corrected reference fields to existing content. Other destination fields are preserved.

## Remove the unused brand video field

Run `php vendor/bin/drush php:script web/modules/custom/cc_content_import/scripts/remove-brand-video.php`, then `php vendor/bin/drush cache:rebuild`. For local DDEV, prefix these commands with `ddev exec`.

This targeted cleanup removes the empty `field_brand_video` field from nodes, its obsolete bundle map entries, and its form, display, field group and Layout Builder references. It refuses removal if current or revision field tables contain values. Before changing anything it saves the affected configuration and bundle map to a private temporary JSON file; keep that file if a settings rollback is needed. It checks that unrelated active configuration is unchanged and can safely be rerun on beta, where this cleanup has already been applied. No full configuration import is needed.
