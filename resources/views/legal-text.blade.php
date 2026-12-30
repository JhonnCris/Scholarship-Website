@if(request()->attributes->has('betaGuest'))
<p class="eyebrow">IskoLink beta · Version {{ \App\Identity\StudyConsent::BETA_VERSION }}</p>
@if($terms)
    <h1>Terms and Conditions</h1>
    <p>Anyone can browse. Only invited adults may set up a test account. Use only your own code and a unique test password. Do not share credentials or submit personal information or applications during testing.</p>
    <p>Saving a page does not apply for an award. Check dates and requirements with the provider. External sites have their own policies. Your invitation can expire or be revoked.</p>
@else
    <h1>Privacy Notice</h1>
    <p>Invited adults use a numbered test account. We store a password hash, your acceptance, bookmarks and session and security records. We do not ask you for your name, email or study information. Essential cookies keep you signed in.</p>
    <p>Render and MonsterASP host this beta in Europe. Network and browser information, including IP address and requested URLs, may appear in logs. Do not enter personal details in searches or feedback. Email reveals your sender address.</p>
    <p>We count public visits and page views. Your session remembers the last visit date. A coded session marker and activity time help estimate active visitors over the last two minutes. Staff see totals. Following a provider link takes you to a separate site with its own privacy practices.</p>
    <p>Access expires within 14 days of invitation. Automatic deletion is off. After 14 days, the operator can clear expired accounts, including credentials, sessions and bookmarks, subject to retention holds. Acceptance and security records may remain linked to an internal number. Logs and backups are separate and their deletion dates are unverified.</p>
    <p>Contact us below for questions, access, corrections, objections or deletion requests. You may also contact the National Privacy Commission.</p>
@endif
@else
<p class="eyebrow">{{ app()->environment('production') ? 'IskoLink v1.0' : 'Restricted review' }} · Version {{ \App\Identity\StudyConsent::VERSION }}</p>
            @if($terms)
                @unless($embedded??false)<h1>Terms and Conditions</h1>@endunless
                <p>IskoLink helps students find scholarship information. @if(config('discovery.directory_only') || config('discovery.official'))The links lead to real provider websites. Check application dates and eligibility directly with each provider. IskoLink does not accept applications.@else Local examples are fictional and cannot accept applications.@endif</p>
                @if(app()->environment('production'))
                <h2>Using your account</h2>
                <p>Only adults aged 18 or older may register. You can browse without signing in. Use an email you control and a unique password. Do not upload identity documents or financial information.</p>
                @else
                <h2>Using the test site</h2>
<p>Only adults aged 18 or older may register. If you are under 18, browse without an account and do not enter personal details. Restricted testing requires an invitation.</p>
                <p>Use fictional student details, a test inbox you control and a unique test password. Only use accounts assigned to you or created by you. Do not submit identity documents, financial information or real student records.</p>
                @endif
                <h2>Scholarship decisions</h2>
                <p>Saving a listing does not submit an application. Eligibility guidance is an estimate. Providers make award decisions and set their own requirements and deadlines.</p>
                <h2>Account and link safety</h2>
                <p>Keep sign-in details and one-time codes private. Review the destination before leaving IskoLink. Stop if a listing requests a payment, password or security code.</p>
                @unless($embedded??false)
                    <h2>Scholarship sources and credits</h2>
                    <p>IskoLink uses provider and program names to identify scholarships. The icons represent provider categories. Listing a scholarship does not imply sponsorship or endorsement.</p>
                    <p>To report a copyright, trademark or attribution concern, <a href="/help#rights">contact IskoLink</a>.</p>
                    <details>
                        <summary>Phosphor Icons license</summary>
                        @foreach(preg_split('/\R\R/', trim(file_get_contents(resource_path('icons/LICENSE')))) as $paragraph)
                            <p>{{ $paragraph }}</p>
                        @endforeach
                    </details>
                    <a href="{{ route('privacy.notice') }}">Read the Privacy Notice</a>
                @endunless
            @else
                @unless($embedded??false)<h1>Privacy Notice</h1>@endunless
                @unless(app()->environment('production'))<p>Use a dedicated test inbox you control and fictional profile details. Reviewers using the same test account can see each other’s changes. This draft is pending approval before public launch.</p>@endunless
                <h2>Information stored</h2>
                <p>IskoLink stores your account name, email, password hash, optional study profile, saved bookmarks, provider follows and notifications. The private tracker stores application dates, status, notes, requirements, reminders and personal scholarship details you add. Avoid sensitive information. Session cookies keep you signed in. The service also records security and administrative activity.</p>
                <p>We count public visits and page views. Your session remembers the last visit date. To estimate active visitors, we temporarily pair a session code with the time of your last activity on the student site. We stop counting it after two minutes. Staff see totals without names, IP addresses or browsing histories.</p>
                <h2>How the information is used</h2>
                <p>You can review your study details and revisit saved pages. External sites have their own privacy policies. Staff can access account information for administration. When email delivery is enabled, Mailjet processes your email address and the verification or password reset message to deliver it.</p>
                <h2>Your choices</h2>
                <p>You can skip optional profile questions. Signed-in students can manage their profile, export account data and request or cancel deletion. @unless(app()->environment('production'))Permanent erasure is disabled during testing.@endunless Withdraw matching in Privacy and account to remove your study profile. This does not close your account. You can correct information, request access, object, request restriction or portability, and complain to the National Privacy Commission.</p>
<h2>Optional study information</h2>
<p>With your separate permission we compare your education level, program, year, region and existing award status with scholarship rules. No award decision is automated. We record your choice, time and notice version. You may browse without agreeing. Do not create an account if under 18.</p>
<h2>Storage and retention</h2>
<p>@if(app()->environment('production')){{ config('app.hosting_notice') }} Mailjet receives your email address and temporary account links for verification and recovery.@else Restricted hosting uses Render in Frankfurt and MonsterASP in Europe. The older Singapore QA service is separate. @endif Browsers send network and device details to the host. Support messages go to Gmail. We do not sell student information or use advertising trackers.</p>
<p>We aim to process approved deletion requests within 30 days. Our review targets are 12 months of inactivity and 90 days for staff security events. Review does not automatically delete records. We plan to notify you before inactivity closure. Legal or security holds may extend retention. Internal references and consent history may remain linkable. Our backup target is seven daily and four weekly encrypted copies. Automatic disposal of logs and backups is unverified.</p>
                @unless($embedded??false)<a href="{{ route('terms') }}">Read the Terms and Conditions</a>@endunless
            @endif
@endif
@unless($terms)
<p>We skip visit counts and activity tracking when your browser sends Global Privacy Control or Do Not Track. Existing activity markers stop counting after two minutes. Essential session cookies still work.</p>
@endunless
<h2>Questions and requests</h2>
<p>@if(config('discovery.operator')){{ config('discovery.operator') }} operates IskoLink as an individual and is the designated privacy contact.@endif For assistance, corrections, unsafe links or an appeal, @include('privacy-contact'). Do not include private documents or passwords.</p>
@if(config('discovery.safety_contact') !== config('discovery.privacy_email')) @include('support-contact') @endif
