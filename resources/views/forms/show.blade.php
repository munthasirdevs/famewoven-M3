<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $form->title }} — FameWoven Forms</title>
    <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}">
</head>
<body class="min-h-screen bg-[#080A07] text-[#F2F5EC] antialiased">
<main class="mx-auto max-w-2xl px-4 py-8 sm:py-12">
    <div class="rounded-2xl border border-[#1E241B] bg-[#0E120C] p-6 sm:p-8 space-y-6">
        <header>
            <h1 class="text-2xl font-semibold text-[#F2F5EC]">{{ $form->title }}</h1>
            @if($form->description)
                <p class="mt-2 text-sm text-[#9AA391]">{{ $form->description }}</p>
            @endif
        </header>

        @if(session('status'))
            <div class="rounded-lg border border-[#D4F54F]/40 bg-[#141A10] px-4 py-3 text-sm text-[#D4F54F]" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="rounded-lg border border-red-500/40 bg-red-950/40 px-4 py-3 text-sm text-red-200" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        @if($effectiveStatus !== 'open')
            <div class="rounded-lg border border-[#262E22] bg-[#141A10] p-4 text-sm text-[#9AA391]">
                This form is currently <strong>{{ $effectiveStatus }}</strong> and not accepting new responses.
            </div>
        @else
            <form method="POST" action="{{ route('forms.public.submit', $form->slug) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="submission_id" value="{{ $submissionId }}">
                <div class="sr-only" aria-hidden="true">
                    <label for="website_hp">Leave this field blank</label>
                    <input id="website_hp" name="website_hp" type="text" tabindex="-1" autocomplete="off" class="w-px">
                </div>

                @foreach($questions as $q)
                    @php
                        $id = $q['question_id'];
                        $type = $q['type'];
                        $value = old('answers.'.$id);
                        $required = $q['required'] && empty($q['condition']);
                        $fieldClass = 'mt-1 w-full rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F]';
                    @endphp
                    <div>
                        @if(in_array($type, ['single_choice', 'multi_choice'], true))
                            <fieldset>
                                <legend>{{ $q['label'] }} {{ $q['required'] ? '*' : '' }}</legend>
                                @foreach($q['options'] as $option)
                                    <label class="flex items-center gap-2">
                                        <input type="{{ $type === 'single_choice' ? 'radio' : 'checkbox' }}"
                                               name="answers[{{ $id }}]{{ $type === 'multi_choice' ? '[]' : '' }}"
                                               value="{{ $option['label'] }}" @checked(in_array($option['label'], (array) $value, true))
                                               @required($required && $type === 'single_choice')>
                                        {{ $option['label'] }}
                                    </label>
                                @endforeach
                            </fieldset>
                        @else
                            <label for="q-{{ $id }}" class="block text-sm font-medium text-[#F2F5EC]">
                                {{ $q['label'] }} {{ $q['required'] ? '*' : '' }}
                            </label>
                            @if($type === 'long_text')
                                <textarea id="q-{{ $id }}" name="answers[{{ $id }}]" rows="3" class="{{ $fieldClass }}"
                                          @required($required)>{{ is_scalar($value) ? $value : '' }}</textarea>
                            @elseif(in_array($type, ['dropdown', 'rating', 'yes_no'], true))
                                @php($options = match ($type) { 'rating' => range(1, 5), 'yes_no' => ['Yes', 'No'], default => array_column($q['options'], 'label') })
                                <select id="q-{{ $id }}" name="answers[{{ $id }}]" class="{{ $fieldClass }}" @required($required)>
                                    <option value="">Choose an option</option>
                                    @foreach($options as $option)
                                        <option value="{{ $option }}" @selected($value === (string) $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input id="q-{{ $id }}" name="answers[{{ $id }}]" type="{{ $type === 'short_text' ? 'text' : $type }}"
                                       @if($type === 'number') step="any" @endif value="{{ is_scalar($value) ? $value : '' }}"
                                       class="{{ $fieldClass }}" @required($required)>
                            @endif
                        @endif
                    </div>
                @endforeach

                <button type="submit" class="min-h-11 rounded-lg bg-[#D4F54F] px-5 py-2.5 text-sm font-semibold text-[#080A07] hover:bg-[#e1fb75] focus:outline-none focus:ring-2 focus:ring-[#D4F54F]">
                    Submit Response
                </button>
            </form>
        @endif
    </div>
</main>
</body>
</html>
