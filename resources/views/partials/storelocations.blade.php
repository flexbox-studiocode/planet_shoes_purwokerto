@forelse($storeBranches->filter(fn ($branch) => filled($branch->address)) as $branch)
  <p>{{ $branch->name }}<br>{{ $branch->address }}</p>
@empty
  <p>Purwokerto dan Purbalingga</p>
@endforelse
