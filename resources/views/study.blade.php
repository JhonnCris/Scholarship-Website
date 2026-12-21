<x-site active="Study profile">
<main class="wrap study-page">
    <a class="browse-link" href="/profile"><x-icon name="arrow-left" size="16"/>My profile</a>
    <div class="account-intro">
        <h1>Your study profile</h1>
        <p class="muted">You can browse without a study profile. Skip any study question.</p>
    </div>
    <form class="panel study-form stack" method="post">@csrf
        <div class="study-fields">
            <x-field name="education_level_id" label="Education level" :options="$levels" :value="old('education_level_id',$profile?->education_level_id)"/>
            <x-field name="year_level" label="Year level" :options="$years" :value="old('year_level',$profile?->year_level)"/>
        </div>
        <div class="region-guide">
            <x-field name="academic_program" label="Degree / program" :options="$programs" :value="old('academic_program',$profile?->academic_program)" aria-describedby="program-selection"/>
            <p id="program-selection" class="muted" hidden></p>
        </div>
        <div class="custom-program">
            <x-field name="other_program" label="Other degree, strand or program" maxlength="150" :value="old('other_program')"/>
        </div>
        <div class="region-guide">
            <x-field name="region_id" label="Region" :options="$regions" :value="old('region_id',$profile?->region_id)" aria-describedby="region-selection region-guide"/>
            <p id="region-selection" class="muted" hidden></p>
            <p id="region-guide" class="muted">Choose your home region. For example, XI means Davao Region and NCR means Metro Manila.</p>
        </div>
        <label class="row"><input type="checkbox" name="receiving_scholarship" value="1" @checked(old('receiving_scholarship',$profile?->receiving_scholarship))>Already receiving a scholarship</label>
        <input type="hidden" name="revision" value="{{ $revision }}">
    @unless($acknowledged)
        <label class="row"><input type="checkbox" name="adult" value="1" required>I confirm I am at least 18. If you are younger, skip this form.</label>
        <label class="row"><input type="checkbox" name="terms" value="1" required>I accept the terms and acknowledge the privacy notice.</label>
        <p><a href="/terms" target="_blank" rel="noopener">Terms</a> · <a href="/privacy-notice" target="_blank" rel="noopener">Privacy notice</a></p>
    @endunless
    <div class="notice">
        <label class="row"><input type="checkbox" name="study_consent" value="1" required>I agree to IskoLink storing these study details and using them to check eligibility and recommend scholarships.</label>
        <p>Optional. Saving replaces any earlier unconfirmed profile. Withdraw and remove your details in <a href="/privacy">Privacy and account</a> at any time.</p>
    </div>
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <div class="study-buttons"><a class="btn secondary" href="{{ route('profile') }}">{{ $profile?'Cancel':'Skip for now' }}</a><x-button type="submit">Save and continue</x-button></div>
    </form>
</main>
</x-site>
