<div class="space-y-3">
    <pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:55vh;overflow:auto;font:inherit;padding:.75rem;border:1px solid #a39bb0;border-radius:.5rem">{{ $excerpt }}</pre>
    @if ($truncated)
        <p class="text-sm text-gray-600 dark:text-gray-400">Showing the first 6,000 characters. Download the original to see the whole document.</p>
    @endif
</div>
