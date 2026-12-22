@forelse($storeBranches->filter(fn ($branch) => filled($branch->opening_hours)) as $branch)
  <p>{{ $branch->name }}<br>{{ $branch->opening_hours }}</p>
@empty
  <p>Konfirmasi jam operasional melalui kontak resmi toko.</p>
@endforelse
