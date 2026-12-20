@props(['status'])
@php
    [$icon,$text] = match($status) {
        'verified'=>['seal-check','Verified source'],
        'pending'=>['seal-check','Pending verification'],
        'recheck'=>['calendar-blank','Needs recheck'],
        'reported'=>['flag','Reported listing'],
        'blocked'=>['flag','Link suspended'],
        'expired'=>['calendar-blank','Verification expired'],
    };
@endphp
<span class="badge {{ $status }}"><x-icon :name="$icon" :fill="$status==='verified'" size="16"/>{{ $text }}</span>
