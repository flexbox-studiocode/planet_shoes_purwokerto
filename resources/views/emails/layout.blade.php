<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="x-apple-disable-message-reformatting">
  <meta name="color-scheme" content="light only">
  <meta name="supported-color-schemes" content="light only">
  @php
    $title = $title ?? 'Planet Shoes';
    $appUrl = rtrim((string) config('app.url'), '/');
    // Logo harus URL absolut bersih (https di produksi) agar dapat dimuat
    // Gmail/Outlook yang tidak punya akses ke filesystem server.
    $logoUrl = rtrim((string) config('app.asset_url'), '/') !== ''
        ? rtrim((string) config('app.asset_url'), '/').'/assets/551d40425f15fd56.png'
        : ($appUrl !== '' ? $appUrl : 'https://planetshoes.id').'/assets/551d40425f15fd56.png';
    $logoUrl = str_starts_with(strtolower($logoUrl), 'http') ? $logoUrl : 'https://planetshoes.id/assets/551d40425f15fd56.png';
    $preheader = trim((string) ($preheader ?? ''));
  @endphp
  <title>{{ $title }}</title>
  <style>
    body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
    table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
    img { -ms-interpolation-mode: bicubic; border: 0; height: auto; outline: none; text-decoration: none; }
    body { margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #f4f4f2; }
    a { color: #111111; }
    .preheader { display: none !important; visibility: hidden; opacity: 0; color: transparent; height: 0; width: 0; max-height: 0; max-width: 0; overflow: hidden; mso-hide: all; }
    @media screen and (max-width: 620px) {
      .email-container { width: 100% !important; }
      .email-padding { padding-left: 20px !important; padding-right: 20px !important; }
      .email-h1 { font-size: 22px !important; line-height: 30px !important; }
      .email-button a { display: block !important; width: 100% !important; box-sizing: border-box; text-align: center; }
      .email-meta-key { display: block !important; padding-bottom: 2px !important; }
    }
  </style>
  <!--[if mso]>
  <style>
    .email-button a { font-family: Arial, sans-serif !important; }
  </style>
  <![endif]-->
</head>
<body style="margin:0;padding:0;background-color:#f4f4f2;">
  <span class="preheader">{{ $preheader !== '' ? $preheader : $title.' — Planet Shoes' }}</span>
  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f4f4f2;">
    <tr>
      <td align="center" style="padding:28px 12px;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" class="email-container" style="width:600px;max-width:600px;background-color:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e6e6e2;">
          {{-- Header hitam + logo resmi --}}
          <tr>
            <td align="center" style="background-color:#111111;padding:26px 24px 22px;">
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                <tr>
                  <td align="center" style="padding-bottom:4px;">
                    <a href="{{ $appUrl !== '' ? $appUrl : 'https://planetshoes.id' }}" target="_blank" rel="noopener noreferrer" style="text-decoration:none;">
                      <img src="{{ $logoUrl }}" width="146" height="50" alt="Planet Shoes" style="display:block;width:146px;height:auto;max-width:146px;border:0;color:#ffea00;font-family:Arial,sans-serif;font-size:16px;font-weight:700;letter-spacing:1px;">
                    </a>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          {{-- Garis aksen kuning --}}
          <tr>
            <td height="4" style="height:4px;line-height:4px;font-size:4px;background-color:#ffea00;">&nbsp;</td>
          </tr>
          {{-- Judul email --}}
          <tr>
            <td class="email-padding" style="padding:30px 40px 0;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;">
              <h1 class="email-h1" style="margin:0;font-size:24px;line-height:32px;font-weight:700;letter-spacing:-0.4px;color:#111111;">{{ $heading ?? $title }}</h1>
            </td>
          </tr>
          {{-- Isi utama --}}
          <tr>
            <td class="email-padding" style="padding:22px 40px 34px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:15px;line-height:24px;color:#333333;">
              @yield('content')
            </td>
          </tr>
          {{-- Divider + footer --}}
          <tr>
            <td class="email-padding" style="padding:0 40px;">
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                <tr><td height="1" style="height:1px;line-height:1px;font-size:1px;background-color:#ecece8;">&nbsp;</td></tr>
              </table>
            </td>
          </tr>
          <tr>
            <td class="email-padding" align="center" style="padding:22px 40px 30px;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:12px;line-height:20px;color:#777777;">
              <p style="margin:0 0 4px;font-weight:700;color:#111111;">Planet Shoes Purwokerto &amp; Purbalingga</p>
              <p style="margin:0 0 4px;">Butuh bantuan? WhatsApp <a href="https://wa.me/628981103354" target="_blank" rel="noopener noreferrer" style="color:#111111;text-decoration:underline;">0898 1103 354</a></p>
              <p style="margin:0 0 10px;">Instagram <a href="https://www.instagram.com/planetshoespwt.id/" target="_blank" rel="noopener noreferrer" style="color:#111111;text-decoration:underline;">@planetshoespwt.id</a></p>
              <p style="margin:0;color:#9a9a9a;">&copy; {{ date('Y') }} Planet Shoes. Email ini dikirim otomatis untuk keamanan dan informasi akun Anda.</p>
            </td>
          </tr>
        </table>
        {{-- Spacer di luar container --}}
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" class="email-container" style="width:600px;max-width:600px;">
          <tr>
            <td align="center" style="padding:16px 8px 0;font-family:'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:11px;line-height:16px;color:#9a9a9a;">
              © {{ date('Y') }} Planet Shoes · Purwokerto &amp; Purbalingga, Jawa Tengah
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
