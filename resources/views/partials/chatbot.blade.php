{{-- Floating AI chatbot launcher. Klik langsung mengarah ke halaman /asisten-ai. --}}
@php
  $launcher = $chatbotLauncher ?? [
    'enabled' => true,
    'ai_active' => false,
    'name' => 'Planet AI',
    'label' => 'Tanya Planet AI',
    'greeting' => 'Butuh rekomendasi sepatu? Tanya Planet AI!',
    'url' => route('ai.chat'),
  ];
@endphp
@if(!request()->routeIs('ai.chat') && ($launcher['enabled'] ?? false))
  <div class="chatbot-widget" data-chatbot-widget
       data-status-url="{{ route('chatbot.status') }}">
    @if(!empty($launcher['greeting']))
      <div class="chatbot-launcher-bubble" data-chatbot-bubble>
        <a href="{{ $launcher['url'] }}" class="chatbot-launcher-link">{{ $launcher['greeting'] }}</a>
        <button type="button" class="chatbot-launcher-dismiss" data-chatbot-dismiss aria-label="Tutup sapaan chatbot">&times;</button>
      </div>
    @endif
    <a class="chatbot-fab" href="{{ $launcher['url'] }}" aria-label="{{ $launcher['label'] }}" title="{{ $launcher['label'] }}">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="3" y="8" width="18" height="12" rx="4"/>
        <path d="M12 8V4"/>
        <circle cx="12" cy="3" r="1"/>
        <path d="M9 14h.01"/>
        <path d="M15 14h.01"/>
        <path d="M2 14h1"/>
        <path d="M21 14h1"/>
      </svg>
      <span class="chatbot-fab-dot {{ !empty($launcher['ai_active']) ? 'is-online' : '' }}" data-chatbot-dot aria-hidden="true"></span>
      <span class="sr-only">{{ $launcher['label'] }}</span>
    </a>
  </div>
@endif
