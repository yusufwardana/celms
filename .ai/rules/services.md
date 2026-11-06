---
paths:
  - app/Services/SystemUpdateService.php
  - 'app/Services/Buku*.php'
  - app/Services/PermohonanService.php
  - app/Services/LandingContentPackage.php
---

# Services

## Patch ZIP baseline, version and rollback contract
Patch format 2 must verify RSA/SHA-256 signatures and baseline hashes before writing. Keep the installation lock independent of the configured cache driver. Persist installed identity in storage/app/installed-release.json and restore it with file rollback; migration recovery remains separate. New Laravel migration files may be included and run only with a verified CELMS database backup artifact configured; never include private keys, database dumps, uploaded media, or environment configuration in code patches. Existing migrations cannot be changed in a patch. If migration execution fails, database restoration remains a separate manual recovery step.

## Portable book identity and imports
Keep kode_koleksi stable across exports and edits; database IDs and ISBN are not portable identities for this catalog. Export active books and a separate eksemplar worksheet with original barcodes; media travels in the companion ZIP. Revalidate imports at confirmation, authorize book updates, and preserve destination circulation state and historical copies. Unknown author/publisher/year remain null. Similar class numbers (X/10) require review, never automatic merging.

## Handover ownership and reserved copies
Handover must verify detail ownership, book ownership of the selected copy, and that a reserved copy belongs to the same request. The form must include its own reserved copy and exclude other reservations. Keyboard barcode scanners submit the complete code on Enter; never clear the input for each character.

## Signed public landing content packages
Export only explicit public landing settings, LandingContent, LandingMenu, and referenced media. Never export accounts, SMTP secrets, books, or transactions. Use source-origin-qualified IDs plus persisted destination mappings; legacy natural matches must be unique. Validate RSA signatures and media hashes before preview and again on apply, bind preview to destination digest, create a private database backup, and update transactionally. Store imported media by content hash and remove only newly created files on rollback. Missing source rows do not delete destination-only content. Code release version is independent of content packages.
