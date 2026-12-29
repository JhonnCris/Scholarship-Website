# IskoLink

A scholarship can reopen each school year with a different deadline. IskoLink keeps each application cycle separate so students can check which dates apply before they start an application.

[Search scholarships in the walkthrough](https://jhonncrislerlazar.onrender.com/work/iskolink/)

## How the directory works

- **Program** identifies the scholarship and its provider.
- **Cycle** tracks a particular intake.
- **Revision** records a change to the listing for review.

The [catalog queries](app/Catalog/Catalog.php) check which listings can appear in search before filtering by provider, cycle or deadline. The [release branch](https://github.com/JhonnCris/Scholarship-Website/tree/codex/product-release-20261221/tests/Feature) has additional tests for the review process.

## QA environment

This branch runs a Laravel and PostgreSQL review build. Guests can browse without signing in. For signed-in checks, use the accounts provided by the project owner. Staff also need an authenticator.

**Use fictional details only.** Reviewers share the database, and changes remain visible until it expires. The build has no production data, outgoing email, external collection, automatic publishing, scheduled jobs or permanent account erasure.

### Setup notes

- Set `DEMO_STUDENT`, `DEMO_ADMIN` and `DEMO_SECOND` for the review accounts. Restarting the app preserves existing accounts.
- Use separate Base32 secrets for `QA_ADMIN_MFA` and `QA_SECOND_MFA`.
- The app serves the checked-in Vite build from `public/build`.
