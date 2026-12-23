<nav class="admin-tabs admin-settings-tabs" aria-label="Pengaturan">
@foreach(['settings.index'=>'Toko','settings.integrations'=>'Integrasi','settings.roles'=>'Hak akses','settings.chatbot'=>'Chatbot AI','settings.activity'=>'Log aktivitas'] as $route=>$label)
<a href="{{ route('admin.'.$route) }}" @if(request()->routeIs('admin.'.$route)) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
