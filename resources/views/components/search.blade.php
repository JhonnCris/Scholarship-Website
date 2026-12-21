<label class="search"><x-icon name="magnifying-glass" size="20"/><input type="search" name="q" aria-label="Search scholarships" enterkeyhint="search" @if(request()->attributes->has('betaWords'))list="beta-terms" autocomplete="off"@endif {{ $attributes->merge(['placeholder'=>'Search scholarships']) }}></label>
@if(request()->attributes->has('betaWords'))
<datalist id="beta-terms">@foreach(request()->attributes->get('betaWords') as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
@endif
