<x-admin title="Bulk review">
<main id="content" class="recommendations stack">
<a href="{{ route('reviews') }}">Verification queue</a>
<h1>Review {{ count($reviews) }} selected</h1>
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<p>Check each source. Review possible duplicates individually. A stale record or failed safety check cancels the whole decision.</p>
<form class="stack" method="post" action="{{ route('reviews.bulk') }}">@csrf
@foreach($reviews as $review)
    @php($item=$review['item'])
    <article class="panel stack">
    <input type="hidden" name="selected[]" value="{{ $item->id }}">
    <input type="hidden" name="items[{{ $item->id }}][stamp]" value="{{ $review['stamp'] }}">
    <input type="hidden" name="items[{{ $item->id }}][previous]" value="{{ $review['last']->id??0 }}">
    <h2><a href="{{ route('review',$item->id) }}">{{ $item->title }}</a></h2>
    <p>{{ $item->name }} · {{ $review['cycle']->cycle }} · Revision {{ $item->revision_number }}</p>
    <p>{{ $item->original_url }} · {{ $item->observed_at }}</p>
    <blockquote>{{ $item->passage }}</blockquote>
    @foreach(['summary','description','eligibility','benefits','instructions'] as $field)<p>{{ ucfirst($field) }} · {{ $item->$field??'Unknown' }}</p>@endforeach
    <p>Opens {{ $item->opens_on??'Unknown' }} · Deadline {{ $item->deadline_at??$item->deadline_date??'Unknown' }}</p>
    @foreach($review['links'] as $link)<p>{{ $link->purpose }} · {{ $link->health }} · {{ $link->original_url }}</p>@endforeach
    @foreach($review['risks'] as $risk)
        @if(!$risk->resolved_at)<p>{{ $risk->severity }} · {{ $risk->reason }}</p>@endif
    @endforeach
    @if($review['peers']->isNotEmpty())<strong>Possible duplicate. Use individual review for approval.</strong>@endif
    </article>
@endforeach
<fieldset><legend>Checked for every scholarship before approval</legend>
@foreach($checks as $check)<label class="row"><input type="checkbox" name="checks[{{ $check }}]" value="1">{{ ucfirst($check) }}</label>@endforeach
</fieldset>
<label>Decision<select name="action" required>
<option value="">Select one decision for all</option>
<option value="publish">Verify and publish all</option>
<option value="reject">Reject all</option></select></label>
<label>Investigation notes<textarea name="notes" required maxlength="3000"></textarea></label>
<x-button data-dialog="confirm-bulk">Review decision</x-button>
<x-dialog id="confirm-bulk" title="Confirm group decision">
<p>Your decision applies to all {{ count($reviews) }} selected scholarships. Each decision is logged separately. Published records become visible immediately.</p>
<x-dialog-actions><x-button type="submit" name="confirm" value="1">Confirm decision</x-button></x-dialog-actions>
</x-dialog>
</form></main></x-admin>
