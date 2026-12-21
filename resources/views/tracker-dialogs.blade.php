@php($url=route('tracker.change',$id))
<x-dialog :id="'edit-'.$id" title="Edit application">
    <p>{{ $record->title }}</p>
    <form data-inline class="stack" method="post" action="{{ $url }}">@csrf
        <input type="hidden" name="stamp" value="{{ $record->stamp }}">
        <input type="hidden" name="action" value="edit">
        @include('tracker-fields')
        <x-dialog-actions><x-button type="submit">Save changes</x-button></x-dialog-actions>
    </form>
</x-dialog>
<x-dialog :id="'remove-'.$id" title="Remove application?">
    <p>{{ $record->title }}</p>
    <p>{{ $record->private?'This permanently deletes your personal entry and checklist.':'Your personal progress will be retained if you track this listing again.' }}</p>
    <form data-inline method="post" action="{{ $url }}">@csrf
        <input type="hidden" name="stamp" value="{{ $record->stamp }}">
        <input type="hidden" name="action" value="remove">
        <x-dialog-actions><x-button type="submit" name="confirm" value="1">Remove</x-button></x-dialog-actions>
    </form>
</x-dialog>
<x-dialog :id="'tasks-'.$id" title="Requirements checklist">
    <div class="stack">
    <p>{{ $record->title }} · {{ $record->completed }} of {{ $record->total }} complete</p>
    @foreach(['requirement'=>$record->required,'toggle'=>$record->own] as $mode=>$tasks)
    @if(count($tasks))<h3>{{ $mode==='toggle'?'Personal requirements':'Provider requirements' }}</h3>@endif
    @foreach($tasks as $task)
        <div class="task">
            <form class="row" method="post" data-inline data-keep action="{{ $url }}">@csrf
                <input type="hidden" name="stamp" value="{{ $record->stamp }}">
                <input type="hidden" name="label" value="{{ $task->label }}">
                <input type="hidden" name="action" value="{{ $mode }}">
                <button type="submit" class="task-check" name="done" value="{{ $task->completed_at?0:1 }}" aria-pressed="{{ $task->completed_at?'true':'false' }}">
                    <span>@if($task->completed_at)<x-icon name="check" size="16"/>@endif</span>{{ $task->label }}
                </button>
            </form>
            @if($mode==='toggle')
            <details><summary>Edit requirement</summary>
            <form class="stack" method="post" data-inline data-keep action="{{ $url }}">@csrf
                <input type="hidden" name="stamp" value="{{ $record->stamp }}">
                <input type="hidden" name="label" value="{{ $task->label }}">
                <label>Requirement name<input name="replacement" value="{{ $task->label }}" maxlength="120" required></label>
                <div class="row"><x-button type="submit" name="action" value="rename">Rename</x-button>
                <x-button secondary type="submit" name="action" value="delete" formnovalidate>Delete</x-button></div>
            </form></details>
            @endif
        </div>
    @endforeach
    @endforeach
    <form class="stack" method="post" data-inline data-keep action="{{ $url }}">@csrf
        <input type="hidden" name="stamp" value="{{ $record->stamp }}">
        <input type="hidden" name="action" value="add">
        <label>New requirement<input name="label" maxlength="120" required></label>
        <x-button type="submit">Add requirement</x-button>
    </form>
    <x-button secondary data-dismiss>Done</x-button>
    </div>
</x-dialog>
