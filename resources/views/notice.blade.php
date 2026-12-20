<x-site :active="$terms?'Terms and Conditions':'Privacy Notice'">
    <main class="wrap policy-page">
        <a class="browse-link" href="{{ route('register') }}"><x-icon name="arrow-left" size="16"/>Back to registration</a>
        <article class="panel">
            <p class="eyebrow">Draft for testing</p>
            @if($terms)
                <h1>Terms and Conditions</h1>
                <p>IskoLink helps students find scholarship information. @if(config('discovery.directory_only'))The links lead to real provider websites. Check application dates and eligibility directly with each provider. This QA site does not take applications.@else Local examples are fictional and cannot accept applications.@endif</p>
                <h2>Using the test site</h2>
                <p>Use fictional student details, a test inbox you control and a unique test password. Only use accounts assigned to you or created by you. Do not submit identity documents, financial information or real student records.</p>
                <h2>Scholarship decisions</h2>
                <p>Saving a listing does not submit an application. Eligibility guidance is an estimate. Providers make award decisions and set their own requirements and deadlines.</p>
                <h2>Account and link safety</h2>
                <p>Keep sign-in details and one-time codes private. Review the destination before leaving IskoLink. Stop if a listing requests a payment, password or security code.</p>
                <a href="{{ route('privacy.notice') }}">Read the Privacy Notice</a>
            @else
                <h1>Privacy Notice</h1>
                <p>Use a dedicated test inbox you control and fictional profile details. Reviewers using the same test account can see each other’s changes. This draft is pending approval before public launch.</p>
                <h2>Information stored</h2>
                <p>IskoLink stores your account name, email, password hash, optional study profile, saved bookmarks and notifications. Earlier test accounts may still have historical application records. Session cookies keep you signed in. The service also records security and administrative activity.</p>
                <h2>How the information is used</h2>
                <p>You can review your study details and revisit saved pages. External sites have their own privacy policies. Staff can access account information for administration. When email delivery is enabled, Mailjet processes your email address and the verification or password reset message to deliver it.</p>
                <h2>Your choices</h2>
                <p>You can skip optional profile questions. Signed-in students can manage their profile, export account data and request or cancel deletion. Permanent erasure is disabled during testing. Retention and backup procedures await approval.</p>
                <a href="{{ route('terms') }}">Read the Terms and Conditions</a>
            @endif
        </article>
    </main>
</x-site>
