---
paths:
  - 'app/{Http,Exports,Models}/**'
---

# Http Exports Models

## Member access and unknown identity data
Member exports and forms must accept unknown birth and contact metadata without fabricated values. Escape member data in raw HTML. Block inactive or archived membership both at login and for existing sessions; require first-login password change. Keep username/email login usable for imported accounts. Orphan profiles require verified name and new credentials through admin recovery; never infer account links from row order.
