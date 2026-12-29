# IskoLink

Students can search for scholarships by provider, study level and deadline. A program can have several application cycles, so the directory needs to show which version of an offer students can use.

[Explore the interactive directory](https://jhonncrislerlazar.onrender.com/work/iskolink/) · [Read the catalog queries](app/Catalog/Catalog.php)

## How a listing reaches students

The directory keeps the program, application cycle and revision separate. The catalog checks publication evidence before applying search filters. This lets a reviewer check an update while the directory continues to serve eligible listings.

For examples of how the project handles source reviews, see the [feature tests on the product release branch](https://github.com/JhonnCris/Scholarship-Website/tree/codex/product-release-20261221/tests/Feature). That branch and this QA build can differ.

## QA environment

Isolated Laravel and PostgreSQL review build. The Render blueprint creates a free web service and private database. No production data, SMTP, external collection, automated publishing, scheduler or real erasure.

Guests can browse directly. Use the owner-provided account credentials for signed-in workflows. Use synthetic details only. Staff sign-in requires a separate authenticator. The database is shared by reviewers. Changes persist until database expiry.

Synthetic account setup uses the DEMO_STUDENT, DEMO_ADMIN, DEMO_SECOND, QA_ADMIN_MFA and QA_SECOND_MFA environment variables. The last two are independent Base32 authenticator secrets. Existing accounts are never reset on restart. The application serves the tracked Vite build under public/build.
