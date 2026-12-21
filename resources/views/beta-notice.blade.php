@if(app()->environment('staging'))
<aside class="beta-note" aria-label="Invitation testing">
    <div data-beta-note>
        <p><strong>Beta</strong> · Browse without signing in. Only invited adults can create a test account. Keep personal information private and confirm dates with the provider.</p>
        <button type="button" data-beta-dismiss hidden aria-label="Dismiss beta notice"><x-icon name="x" size="18"/></button>
    </div>
    <details>
        <summary>Beta feedback</summary>
        <p>Reply privately to your inviter with the page, action and expected result. Leave out names, credentials, documents and screenshots of accounts. For a safety concern, @include('privacy-contact'). Sending email reveals your sender address.</p>
    </details>
</aside>
@endif
