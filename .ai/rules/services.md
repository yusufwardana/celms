---
paths:
  - app/Services/SystemUpdateService.php
---

# Services

## Patch ZIP baseline, version and rollback contract
Patch format 2 must verify RSA/SHA-256 signatures and baseline hashes before writing. Keep the installation lock independent of the configured cache driver. Persist installed identity in storage/app/installed-release.json and restore it with file rollback; migration recovery remains separate. Never include private keys, database dumps, uploaded media, or environment configuration in code patches.
