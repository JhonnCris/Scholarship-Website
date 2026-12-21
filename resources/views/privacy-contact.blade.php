@php($address = config('discovery.privacy_email'))
@if(is_string($address) && filter_var($address,FILTER_VALIDATE_EMAIL) && !preg_match('/[?#%]/',$address))email <a href="mailto:{{ $address }}">{{ $address }}</a>@else contact the operator through your private test invitation
@endif
