# Follow-up pipeline: a guide for building it in another SaaS

This folder describes the follow-up module that runs inside Trackr (reminder emails and SMS for people who
signed up but stalled, plus alerts when something they depend on breaks), written so it can be rebuilt in a
different product. It describes the module as it is in the Trackr repository at commit `a1dae90`
(30 December 2026).

The module is about 1,300 lines of PHP. Most of it is not specific to Trackr. What changes from product to
product is the list of rules (who qualifies for which message) and the words.

## What the module does

Once an hour the app asks a list of small rule classes "who qualifies for your message right now?". For every
answer it checks consent, claims a row in a send log so the message can never go twice, and sends an email or
an SMS. Nothing outside the app decides who gets a message or holds customer data.

```
scheduler (hourly)
   │
   ▼
master switch on? ──no──► stop
   │ yes
   ▼
for each rule ──► "who is due?" ──► list of Due(user, message, about what, channels)
   │
   ▼
for each Due and channel
   ├─ may this person be written to?        no ─► "no consent"
   ├─ SMS at night and it can wait?         yes ─► "quiet hours" (tried again next hour)
   ├─ test mode? ─► target = test address   none set ─► "no test target"
   ├─ claim a row in the send log           already there ─► "already sent"
   └─ send ─► "sent"      failed ─► give the row back ─► "failed" (tried again next hour)

feeding the rules:   sign-up date, last dashboard open, resource state, health checks, billing state
feeding consent:     unsubscribe page, bounce and complaint webhook, confirmed phone + SMS box
controlled from:     admin panel (switch, test mode, keys, timings, texts)
```

## The files

| File | What it covers |
|---|---|
| [01-pipeline.md](01-pipeline.md) | The hourly run step by step, every outcome, and the loops around it |
| [02-data-model.md](02-data-model.md) | Tables, user columns and settings |
| [03-rules.md](03-rules.md) | The rule contract, the timing window, the four rule patterns, how to write a rule |
| [04-sending-and-consent.md](04-sending-and-consent.md) | Email, SMS, unsubscribe, bounces, test mode, dry run, phone numbers |
| [05-admin-panel.md](05-admin-panel.md) | Switch, keys, timings and texts in the admin panel |
| [06-porting-checklist.md](06-porting-checklist.md) | Build order with a check for each phase, tests to write, going live |

Read 01 first. If the other product is also Laravel, 06 lists which Trackr files can be copied almost unchanged.

## What is generic and what is yours

| Part | Generic | Changes per product |
|---|---|---|
| Runner, `Due`, rule interface, timing window | Yes, copy as is | Nothing |
| Send log table | Yes | Nothing |
| Unsubscribe token and page, bounce webhook | Yes | Mail provider's webhook format if not Resend |
| SMS sender interface | Yes | The provider class, phone number format, quiet-hours time zone |
| Texts (defaults in files, overrides in a table) | Yes | The words, the languages |
| Timings in settings | Yes | The setting names |
| **Rules** | The four patterns | Every rule: your sign-up funnel, your resources, your health checks, your billing |
| "Who may be written to" (`Owners`) | The idea | Your account model: who owns what, who is staff, who is disabled |

## The rules the design follows

These are the mistakes the module is built to make impossible. Keep them when porting; each one has a test in
Trackr.

1. **Never the same message twice.** A unique row in the send log is claimed before sending.
2. **No backlog blast.** A message is due for 48 hours from its moment and then never. Switching the system on,
   or a scheduler that was down for a week, mails nobody who is days late.
3. **Test mode cannot reach a customer.** Every message goes to one test address or number, and a test copy
   cannot unsubscribe the real person.
4. **A failed send is retried, not lost and not doubled.** The claim is given back on failure; SMS retries
   carry the same idempotency key.
5. **Consent is checked at send time, in one place.** Rules never look at unsubscribe or bounce state.
6. **Opening a link changes nothing.** Email scanners open links; unsubscribing needs a button press (or the
   mail client's one-click POST).
7. **No false alarms.** A health alert is sent only when the app can rule out its own fault and every reason
   it already knows about.
8. **No message repeats news the app already sends.** If the billing code already emails an overdue invoice,
   the follow-up for it is SMS only.
9. **Secrets stay out of the repository and out of responses.** Keys are saved encrypted in the admin panel
   and never returned; the panel shows only that one is saved and its last four characters.
10. **One broken rule or delivery never stops the rest of the run.**

## Words used in this guide

- **Message key**: the name of one message, such as `unverified_3`. Texts, timings, channels and the send log
  all use it. A key never changes once customers have received it.
- **Scope**: what a message is about (`container:12`, `domain:7:20261229`). Empty for a message about the
  account itself. It is what makes "once" mean "once per thing" or "once per incident".
- **Due**: one message one person qualifies for at this moment.
- **Urgent**: a service alert. Its email goes out even to someone who unsubscribed, and its SMS ignores quiet
  hours.
- **Owner**: the person a follow-up is written to. In Trackr, the owner of a workspace.
