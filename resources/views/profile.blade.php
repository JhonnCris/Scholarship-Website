<x-site active="My profile">
<main class="wrap profile-page">
    <div class="row spread">
        <h1>My profile</h1>
        <x-button data-dialog="logout" secondary><x-icon name="sign-out" size="20"/>Sign out</x-button>
    </div>
    @if(session('status'))<p role="status" class="profile-success"><x-icon name="check" size="16"/>{{ session('status') }}</p>@endif
    <div class="profile-grid">
        <section class="panel profile-study">
            <div class="row spread">
                <h2><x-icon name="graduation-cap"/>Study profile</h2>
                <a href="{{ route('study') }}">{{ $profile?'Edit study profile':'Set up study profile' }}</a>
            </div>
            <dl>
                @foreach(['Education level'=>$levels[$profile?->education_level_id]??null,'Year level'=>$years[$profile?->year_level]??null,'Degree / program'=>$programs[$profile?->academic_program]??null,'Region'=>$regions[$profile?->region_id]??null] as $label=>$value)
                <div><dt>{{ $label }}</dt><dd>{{ $value??'Not specified' }}</dd></div>
                @endforeach
            </dl>
            <div class="profile-match">
                @if(config('discovery.directory_only'))
                <p>Check the provider’s eligibility rules against your study details. Official pages don’t include individual match results.</p>
                <a class="btn" href="/search">Explore official pages <x-icon name="arrow-right" size="16"/></a>
                @else
                <p>Compare provider requirements with your study profile.</p>
                <a class="btn" href="/search?matches=1" data-recommendations>Recommended scholarships <x-icon name="arrow-right" size="16"/></a>
                <span role="status" data-progress></span>
                @endif
            </div>
        </section>
        <section class="panel profile-settings">
            <h2><x-icon name="user-circle"/>Account settings</h2>
            <div><h3>{{ auth()->user()->name }}</h3><p class="muted">{{ auth()->user()->email }}</p></div>
            <details @if($errors->has('name')) open @endif>
                <summary>Edit profile</summary>
                <form class="stack" method="post">@csrf
                    <x-field name="name" label="Full name" :value="old('name',auth()->user()->name)" required maxlength="100"/>
                    <x-button type="submit">Save name</x-button>
                </form>
            </details>
            <details @if($errors->has('current_password')) open @endif>
                <summary>Manage sessions</summary>
                <form class="stack" action="{{ route('sessions.revoke') }}" method="post">@csrf
                    <x-field type="password" name="current_password" label="Current password" autocomplete="current-password" required/>
                    <x-button type="submit">Sign out other sessions</x-button>
                </form>
            </details>
            <a href="/privacy">Privacy and account <x-icon name="arrow-right" size="16"/></a>
        </section>
    </div>
    @include('logout')
</main>
</x-site>
