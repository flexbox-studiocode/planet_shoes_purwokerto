{{-- CTA button reusable untuk email — inline style agar aman di Gmail/Outlook. --}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:22px 0;">
  <tr>
    <td align="center" class="email-button">
      <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
         style="display:inline-block;background-color:#111111;color:#ffea00;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:15px;line-height:20px;font-weight:700;letter-spacing:0.2px;text-decoration:none;padding:14px 28px;border-radius:8px;">
        {{ $label }}
      </a>
    </td>
  </tr>
</table>
