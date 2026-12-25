<fieldset data-question class="space-y-2 rounded border border-[#262E22] p-3 text-xs">
    <input type="hidden" name="questions[{{ $index }}][question_id]" value="{{ $item['question_id'] ?? '' }}">
    @foreach(['question_id', 'value'] as $key)
        @isset($item['condition'][$key])
            <input type="hidden" name="questions[{{ $index }}][condition][{{ $key }}]" value="{{ $item['condition'][$key] }}">
        @endisset
    @endforeach
    <div class="grid gap-2 sm:grid-cols-3">
        <label>Question
            <input name="questions[{{ $index }}][label]" value="{{ $item['label'] ?? '' }}" maxlength="200" required class="workspace-field w-full">
        </label>
        <label>Answer type
            <select required name="questions[{{ $index }}][type]" data-type class="workspace-field w-full">
                @if(isset($item['type']) && !in_array($item['type'], \App\Services\FormBuilderService::FIELD_TYPES, true))
                    <option selected disabled value="">Choose a supported type</option>
                @endif
                @foreach(\App\Services\FormBuilderService::FIELD_TYPES as $type)
                    <option value="{{ $type }}" @selected(($item['type'] ?? '') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex items-center gap-2">
            <input type="checkbox" name="questions[{{ $index }}][required]" value="1" @checked($item['required'] ?? false)> Required
        </label>
    </div>
    <fieldset data-options @disabled(!in_array($item['type'] ?? '', \App\Services\FormBuilderService::CHOICE_TYPES, true))>
        <legend>Choices</legend>
        @foreach(($item['options'] ?? []) ?: [[], []] as $n => $option)
            <div data-option class="flex gap-2">
                <input type="hidden" name="questions[{{ $index }}][options][{{ $n }}][option_id]" value="{{ $option['option_id'] ?? '' }}">
                <input name="questions[{{ $index }}][options][{{ $n }}][label]" value="{{ $option['label'] ?? '' }}" maxlength="200" class="workspace-field" aria-label="Choice label">
                <button type="button" data-action="remove-choice">Remove choice</button>
            </div>
        @endforeach
        <button type="button" data-action="add-choice" class="text-[#D4F54F]">Add choice</button>
    </fieldset>
    <div class="flex gap-3">
        <button type="button" data-action="up">Move up</button>
        <button type="button" data-action="down">Move down</button>
        <button type="button" data-action="remove" class="text-red-400">Remove question</button>
    </div>
</fieldset>
