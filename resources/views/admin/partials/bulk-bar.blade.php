@props(['endpoint', 'resource', 'bulkActionLabel' => null])
{{-- Reusable bulk action bar: count text + "Arsipkan item terpilih" button --}}
<div class="admin-bulk-bar" data-bulk-bar hidden>
  <span data-bulk-count hidden aria-live="polite">0 item dipilih</span>
  <span class="admin-bulk-action"><button type="button" class="button" data-bulk-action data-bulk-label="{{ $bulkActionLabel ?? 'Arsipkan item terpilih' }}" hidden disabled>{{ $bulkActionLabel ?? 'Arsipkan item terpilih' }}</button></span>
</div>
<form method="post" action="{{ $endpoint }}" class="bulk-form" hidden>
  @csrf
</form>
