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
                    <div>
                        <label for="q-{{ $q['question_id'] }}" class="block text-sm font-medium text-[#F2F5EC]">
                            {{ $q['label'] }} @if($q['required']) <span class="text-[#D4F54F]">*</span> @endif
                        </label>
                        @if($q['type'] === 'long_text')
                            <textarea id="q-{{ $q['question_id'] }}" name="answers[{{ $q['question_id'] }}]" rows="3"
                                      class="mt-1 w-full rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus:outline-none"></textarea>
                        @else
                            <input id="q-{{ $q['question_id'] }}" name="answers[{{ $q['question_id'] }}]" type="text"
                                   class="mt-1 w-full rounded-lg border border-[#262E22] bg-[#080A07] px-3 py-2 text-base sm:text-sm text-[#F2F5EC] focus:border-[#D4F54F] focus:outline-none">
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
