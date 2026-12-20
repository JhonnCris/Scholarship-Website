@props(['type','size'=>24])
@php
    $icon = match ($type) {
        'Government agency' => 'bank',
        'Educational institution' => 'graduation-cap',
        'Foundation' => 'hand-heart',
        'Private organization' => 'buildings',
        'Local government' => 'city',
        default => 'building-office',
    };
@endphp
<x-icon :name="$icon" :size="$size"/>
