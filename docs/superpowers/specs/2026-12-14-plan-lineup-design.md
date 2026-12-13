# Plan lineup: Free, Pro, Plus, Business, Enterprise

**Why:** price for Bangladesh in taka, with Plus as the main seller and Business as the anchor (the owner's suggested lineup, 2026-12-14).

## Decisions (approved)
- Plans stay per container. The suggestion's "Containers 1/1/3/5" row is custom domains per container.
- Taka is the headline price. Card (Paddle) customers pay round dollars: $9 / $19 / $49; yearly is 10× monthly.

| | Free | Pro | Plus (most popular) | Business |
|---|---|---|---|---|
| Month | ৳0 | ৳999 · $9 | ৳1,999 · $19 | ৳4,999 · $49 |
| Year | – | ৳9,990 · $90 | ৳19,990 · $190 | ৳49,990 · $490 |
| Requests / month | 10k | 300k | 1M | 5M |
| Custom domains | 1 | 1 | 3 | 5 |
| Request log | – | 3 days | 7 days | 30 days |
| Instances (replicas) | 1 | 1 | 1 | 2 |

- ৳ per 1k requests is shown on the cards: 3.33 / 2.00 / 1.00.
- Enterprise is not a plan you can buy: a homepage card "Custom, from ৳14,999 a month", 10M+ requests, contact by email or WhatsApp.
- Yearly taka is 10× monthly: ৳9,990 a year (about ৳833 a month), not the suggestion's ৳9,996. The card shows the yearly total.

## Approaches
1. **Seeder + one data migration (chosen).** The seeder gives fresh installs the lineup; a migration updates Pro and Business and creates Plus on existing installs (seeds never overwrite admin-owned plans). Old price rows are deactivated, not deleted.
2. Admin edits by hand on production: no record, easy to get wrong, and dev/test data would drift.

## Effects
- Live containers are all on Free and there are no subscriptions (checked 2026-12-14), so no one's limits drop. On other installs the migration then does what an admin's limit change does (`PlanLimitsChanged`): new limits at the gateway, usage re-checked, and the existing 14-day notice for containers over a lowered domain limit before extra domains stop routing.
- No grandfathering: a card subscriber on an old price keeps paying it but gets the new limits, and moving from the old $20 Pro to $19 Plus counts as a downgrade (takes effect at renewal). There are no such subscribers today.
- Paddle price IDs for the new dollar prices are set later from the admin (online payment is off).
- The gateway keeps request-log lists 31 days (Business keeps 30).
- Replicas is a displayed number today; no change to how many servers run.

## Left to the builder
Card layout for four plans plus the Enterprise card; copy wording in English and Bangla.
