@php
  $blocks = preg_split('/((?:^\h*\d+[.)]\h+[^\r\n]+(?:\R|$))+)/m', $instructions, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
  $copyId = 'payment-instructions-'.$paymentId;
@endphp
<section class="payment-guide" aria-labelledby="payment-guide-title">
  <div class="payment-guide-head">
    <h3 id="payment-guide-title">Langkah pembayaran</h3>
    <button class="text-button" type="button" data-copy-target="{{ $copyId }}">Salin instruksi pembayaran</button>
  </div>
  @foreach($blocks as $block)
    @if(preg_match_all('/^\h*(\d+)[.)]\h+([^\r\n]+)/m', $block, $steps, PREG_SET_ORDER))
      <ol class="payment-guide-steps" role="list" start="{{ (int) $steps[0][1] }}">
        @foreach($steps as [, $number, $step])
          <li value="{{ (int) $number }}"><span class="payment-step-number" aria-hidden="true">{{ $number }}</span><span>{{ $step }}</span></li>
        @endforeach
      </ol>
    @elseif(trim($block) !== '')
      <p class="payment-guide-text">{{ trim($block) }}</p>
    @endif
  @endforeach
  <span id="{{ $copyId }}" hidden>{{ $copyText }}</span>
</section>
