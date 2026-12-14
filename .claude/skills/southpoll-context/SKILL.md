---
name: southpoll-context
description: Load the SouthPoll.com knowledge base (the SPGCA association, the public site, the member portal plugin, every member journey, the "expected, not a bug" list and the user / data / configuration / code triage tree) before judging a feedback report, support question or change request for southpoll.com. Use when Carson pastes feedback, asks "is this a bug", "what does the site do when…", "how does a member…", or starts /feedback-round.
---

# SouthPoll context (SPGCA member portal)

1. Read `temp/docs/southpoll-knowledge-base.md` in full (about 2,700 words). Then `CLAUDE.md` if this session has not.
   For "where do things stand" read `temp/16-session-handoff-2026-12-12.md` (or the newest `temp/16-*` hand-off).
2. For each report, classify before proposing anything, using §5 of the knowledge base:
   - **user** — works as built; the person needs the how-to (Help Center `/members/help/`, `temp/docs/*howto*.md`).
   - **data** — one record is wrong; the office fixes it in wp-admin, or a `Migrator` data step fixes many rows.
   - **configuration** — a setting, integration or hosting state; Carson changes it in production wp-admin / provider dashboard.
   - **code** — reproducible on Local, contradicts a decision in `temp/07-open-questions.md` or the spec, or a risk → `R<n>.<k>` step.
   - **feature** — works as designed, behaviour wanted differently → decision for Carson first.
   Check §4 ("looks like a bug but is expected") and the residuals in `temp/10-code-review.md` before calling anything code.
3. State the classification, the evidence (membership status, e-mail log, Stripe, event rows) and the proposed action in one
   line per item; put it in the round file `temp/11-feedback-round-<n>.md`. Only "code" items get touchpoints and a suite check.
4. When a release or a round changes a journey, default, rule or "expected" item, update the knowledge base in the same commit
   (§7 of the file says what to keep true).
