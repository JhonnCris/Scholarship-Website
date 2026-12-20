<label>Scholarship alerts<select name="frequency">
@foreach(['off'=>'Off','immediate'=>'As published','daily'=>'Daily'] as $key=>$text)<option value="{{ $key }}" @selected($frequency===$key)>{{ $text }}</option>@endforeach
</select></label>
