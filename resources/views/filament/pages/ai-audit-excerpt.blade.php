<div class="space-y-3">
    @if ($excerpt === null)
        <p>No excerpt is available. Older events, screening failures, and input containing possible credentials do not retain one.</p>
    @else
        <p>Only a short, redacted excerpt is saved. Treat it as untrusted text.</p>
        <pre class="max-h-72 overflow-auto whitespace-pre-wrap break-words rounded-lg border border-gray-200 p-4 text-sm dark:border-gray-700">{{ $excerpt }}</pre>
    @endif
</div>
