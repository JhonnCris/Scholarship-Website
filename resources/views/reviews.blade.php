<x-admin title="Scholarship verification">
<main id="content" class="recommendations stack">
<h1>Scholarship verification</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<nav class="row" aria-label="Publication status">
@foreach(['pending'=>'Pending review ('.$pendingCount.')','published'=>'Published','rejected'=>'Rejected','archived'=>'Archived or suspended'] as $key=>$label)
<a href="{{ route('reviews',['state'=>$key,'application'=>$application]) }}" @if($state===$key)aria-current="page"@endif>{{ $label }}</a>
@endforeach
</nav>
<form class="row" action="{{ route('reviews') }}">
    <input type="hidden" name="state" value="{{ $state }}">
    <label>Application status<select name="application">
    @foreach(['all','open','upcoming','closed','unknown'] as $status)
        <option value="{{ $status }}" @selected($application===$status)>{{ ucfirst($status) }}</option>
    @endforeach
    </select></label>
    <x-button type="submit" secondary>Filter</x-button>
</form>
@php($bulk=$state==='pending' && auth()->user()->hasPermission('approve-trust-change'))
<form class="stack" action="{{ route('reviews.preview') }}">
@forelse($items as $row)
<article class="panel stack review-row">
    <h2><a href="{{ route('review',$row->id) }}">{{ $row->title }}<x-icon name="arrow-right"/></a></h2>
    <p>{{ $row->name }} · Revision {{ $row->revision_number }} · {{ ucfirst($row->availability) }}</p>
    @if($bulk)
        <label class="row"><input type="checkbox" name="selected[]" value="{{ $row->id }}" aria-label="Select for review · {{ $row->title }}">Select for review</label>
    @endif
</article>
@empty<p class="admin-empty">No records in this view.</p>@endforelse
@if($bulk && $items->isNotEmpty())
    <p>Select up to 10 entries on this page. Review their evidence before confirming.</p>
    <x-button type="submit">Review selected</x-button>
@endif
</form>
<div class="row">
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</div>
</main></x-admin>
