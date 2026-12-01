<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $doc->title }}</title>
</head>
<body class="min-h-screen bg-[#080A07] text-[#F2F5EC] p-8">
<article class="mx-auto max-w-3xl rounded-xl border border-[#1E241B] bg-[#0E120C] p-8">
    <h1 class="text-2xl font-semibold">{{ $doc->title }}</h1>
    <p class="mt-1 text-xs text-[#9AA391]">Read-only shared document (v{{ $doc->revision }})</p>
    <div class="mt-6 prose prose-invert max-w-none">{!! $doc->content_html !!}</div>
</article>
</body>
</html>
