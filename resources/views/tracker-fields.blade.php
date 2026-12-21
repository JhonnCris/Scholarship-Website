<div class="tracker-fields">
@if(!$record || $record->private)
<label>Scholarship name<input name="title" maxlength="180" required value="{{ $record->title??'' }}"></label>
<label>Provider<input name="provider" maxlength="150" required value="{{ $record->provider??'' }}"></label>
<label class="full">Source URL (optional, HTTPS only)<input type="url" name="source_url" maxlength="1000" value="{{ $record->source_url??'' }}"></label>
<label>Deadline<input type="date" name="deadline" value="{{ $record->deadline??'' }}"></label>
@endif
<label>Application date<input type="date" name="applied_on" max="{{ now('Asia/Manila')->toDateString() }}" value="{{ $record->applied_on??'' }}"></label>
<label>Application status<select name="status">@foreach($states as $key=>$state)<option value="{{ $key }}" @selected(($record->status??'interested')===$key)>{{ $state }}</option>@endforeach</select></label>
<label>Inbox reminder<select name="reminder_days"><option value="">Off</option>
@foreach([0=>'On deadline day',1=>'1 day before',3=>'3 days before',7=>'7 days before'] as $lead=>$label)
<option value="{{ $lead }}" @selected(($record->reminder_days??null)===$lead)>{{ $label }}</option>@endforeach
</select></label>
<label class="full">Personal notes<textarea name="notes" rows="3" maxlength="2000">{{ $record->notes??'' }}</textarea></label>
<small class="muted full">Keep passwords, government ID numbers and financial information out of your notes.</small>
</div>
