@if (is_string($notes) && filled($notes))
  <details class="mt-3 rounded-xl border border-white/10 bg-white/[0.04] p-3 text-sm text-[#F2F5EC]">
    <summary class="cursor-pointer rounded font-medium outline-[#D4F54F] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4">Preview saved notes</summary>
    @if (mb_strlen($notes, 'UTF-8') > \App\Support\SafeRichText::SOURCE_LIMIT)
      <p class="mt-3 text-xs text-[#9AA391]">Showing the first {{ number_format(\App\Support\SafeRichText::SOURCE_LIMIT) }} characters.</p>
    @endif
    <div data-saved-notes-preview class="mt-3 break-words leading-relaxed [&_a]:text-[#D4F54F] [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_p]:mb-2 [&_pre]:whitespace-pre-wrap [&_ul]:list-disc">
      {{ app(\App\Support\SafeRichText::class)->render($notes) }}
    </div>
  </details>
@endif
