<x-admin title="Scholarship verification">
<main id="content" class="recommendations stack desk">
<div><h1>Scholarship verification</h1>
<p>Review evidence and manage which scholarships students can see.</p></div>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<section class="sheet">
<nav class="queue-tabs" aria-label="Publication status">
@foreach(['pending'=>'Pending review','published'=>'Published','rejected'=>'Rejected','archived'=>'Archived or suspended'] as $key=>$label)
<a href="{{ route('reviews',['state'=>$key,'application'=>$application]) }}" @if($state===$key)aria-current="page"@endif>{{ $label }} @if($key==='pending')<span class="tag">{{ $pendingCount }}</span>@endif</a>
@endforeach
</nav>
<form class="queue-tools" action="{{ route('reviews') }}">
    <input type="hidden" name="state" value="{{ $state }}">
    <label><x-icon name="sliders-horizontal" size="19"/>Application status<select name="application">
    @foreach(['all','open','upcoming','closed','unknown'] as $status)
        <option value="{{ $status }}" @selected($application===$status)>{{ ucfirst($status) }}</option>
    @endforeach
    </select></label>
    <x-button type="submit" secondary>Filter</x-button>
    @if($application!=='all')<a href="{{ route('reviews',['state'=>$state]) }}">Clear filter</a>@endif
</form>
@php($bulk=$state==='pending' && auth()->user()->hasPermission('approve-trust-change'))
<form class="queue-body" action="{{ route('reviews.preview') }}">
@forelse($items as $row)
<article class="review-row">
    <div><h2><a href="{{ route('review',$row->id) }}">{{ $row->title }}<x-icon name="arrow-right"/></a></h2>
    <p>{{ $row->name }} · Revision {{ $row->revision_number }}</p></div>
    <span class="tag" data-tone="{{ $row->availability }}">{{ ucfirst($row->availability) }}</span>
    @if($bulk)
        <label class="row"><input type="checkbox" name="selected[]" value="{{ $row->id }}" aria-label="Select for review · {{ $row->title }}">Select for review</label>
    @endif
</article>
@empty
<div class="queue-empty">
    <div class="queue-art" aria-hidden="true"><x-icon name="clipboard-text" size="48"/><x-icon name="check" size="26"/></div>
    @if($application!=='all')
        <h2>No matching scholarships</h2><p>Clear the application status filter to see all listings in this tab.</p>
    @elseif($items->previousPageUrl())
        <h2>No more listings</h2><a href="{{ route('reviews',['state'=>$state]) }}">Return to first page</a>
    @elseif($state==='pending')
        <h2>Nothing waiting for review</h2>
        <p>Announcements sent for verification will appear here.</p>
        @if(auth()->user()->hasPermission('manage-sources'))
            <a class="desk-link" href="/admin/sources">View discoveries <x-icon name="arrow-right" size="17"/></a>
        @endif
    @else
        <h2>{{ ['published'=>'No published scholarships','rejected'=>'No rejected submissions','archived'=>'No archived or suspended scholarships'][$state] ?? 'No listings' }}</h2>
    @endif
</div>
@endforelse
@if($bulk && $items->isNotEmpty())
    <div class="queue-tools"><p>Select up to 10 entries on this page. Review their evidence before confirming.</p>
    <x-button type="submit">Review selected</x-button></div>
@endif
</form>
</section>
<div class="row">
@if($items->previousPageUrl())<a href="{{ $items->previousPageUrl() }}">Previous</a>@endif
@if($items->nextPageUrl())<a href="{{ $items->nextPageUrl() }}">Next</a>@endif
</div>
</main></x-admin>
