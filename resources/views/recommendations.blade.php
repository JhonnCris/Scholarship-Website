<main class="wrap stack recommendations">
<a href="/search">All scholarships</a><h2>Recommended scholarships</h2><p>We compare published requirements with your profile. Only the provider can confirm eligibility.</p>
@if($matchingOff??false)
<p class="notice">Personalized matching is off. <a href="/study">Choose whether to use a study profile</a> or <a href="/search">explore all scholarships</a>.</p>
@elseif($failed??false)<p role="alert">Recommendations are temporarily unavailable. <a href="/search?matches=1">Try again</a></p>@else
@if($incomplete)<p class="notice">Add your education level and region for more accurate matches.</p>@endif
<p>Based on your <a href="/study">study profile</a>.</p>
@forelse(array_slice($items,0,10) as $item)
<x-listing :title="$item->title" :provider="$item->provider" :category="($item->levelLabel ? $item->levelLabel.' · ' : '').['yes'=>'Recorded criteria met','unknown'=>'Insufficient information','clarify'=>'Verify requirements'][$item->match]" :qualification="$item->hasYearRule?'Check the year requirement in details':'Year restriction not listed'" :summary="$item->summary" :deadline="$item->deadline??'Not confirmed'" :details="route('details',$item->slug)"/>
@empty
<p>No potential matches on this page. <a href="/search">Explore all scholarships</a></p>
@endforelse
<div class="row">
@if(($page-1))<a href="?matches=1&amp;page={{ $page-1 }}">Previous</a>@endif
@if((count($items)>10))<a href="?matches=1&amp;page={{ $page+1 }}">Next</a>@endif
</div>
@endif</main>

