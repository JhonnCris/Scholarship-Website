@php($support=config('discovery.safety_contact'))
@if(is_string($support) && filter_var($support,FILTER_VALIDATE_EMAIL) && !preg_match('/[?#%]/',$support))
<p><a href="mailto:{{ $support }}">Contact IskoLink support</a> for listing, rights, account, privacy or security concerns.</p>
@endif
