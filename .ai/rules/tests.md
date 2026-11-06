---
paths:
  - 'tests/**'
---

# Tests

## Isolate runtime state and cleanup owned fixtures only
Full validation uses a managed MySQL test instance on 127.0.0.1:13308/celms_auth_test and private LARAVEL_STORAGE_PATH. Prepare a test-only .installed fixture after schema setup. Teardown must only remove fixture paths captured by a successful setUp; never unlink config(installer.marker_path), because a failed parent setUp leaves it pointing at the real installation marker. Guard uninitialized fixture properties before cleanup.
