# IskoLink QA

Isolated Laravel and PostgreSQL review build. The Render blueprint creates a free web service and private database. No production data, SMTP, external collection, automated publishing, scheduler or real erasure.

Use the review credentials supplied privately by the owner. Use synthetic details only. Staff sign-in requires a separate authenticator. The database is shared by reviewers. Changes persist until database expiry.

The site stays locked until the service has the QA_ACCESS, DEMO_STUDENT, DEMO_ADMIN, DEMO_SECOND, QA_ADMIN_MFA and QA_SECOND_MFA environment variables. The last two are independent Base32 authenticator secrets. Existing accounts are never reset on restart. The application serves the tracked Vite build under public/build.
