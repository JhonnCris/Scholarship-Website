<x-site active="Study profile">
<main class="wrap study-page">
    <a class="browse-link" href="/profile"><x-icon name="arrow-left" size="16"/>My profile</a>
    <div class="account-intro">
        <h1>Your study profile</h1>
        <p class="muted">All fields are optional. Keep your study details here for reference when checking scholarship requirements.</p>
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
        <div class="study-buttons"><a class="btn secondary" href="{{ route('profile') }}">{{ $profile?'Cancel':'Skip for now' }}</a><x-button type="submit">Save and continue</x-button></div>
    </form>
</main>
</x-site>
