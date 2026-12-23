<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  @php $title = $title ?? 'Planet Shoes'; @endphp
  <title>{{ $title }}</title>
  <style>
    body {margin:0;padding:0;background:#fafafa;font-family:Arial,sans-serif;color:#111;}
    .wrapper {max-width:600px;margin:0 auto;padding:20px;}
    .header {background:#111;color:#fff;padding:20px 24px;text-align:center;}
    .header img {max-width:180px;margin-top:8px;}
    .content {background:#fff;padding:24px;border-top:4px solid #ffea00;}
    .footer {font-size:12px;color:#777;padding:20px 24px;text-align:center;border-top:1px solid #ddd;margin-top:24px;}
    .footer a {color:#777;text-decoration:none;}
    .badge {display:inline-block;background:#ffea00;color:#111;padding:2px 6px;margin:2px;border-radius:3px;font-size:12px;}
    .hr {height:1px;background:#ddd;margin:20px 0;}
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="header">
      <a href="https://www.planetshoes.id"><img data-asset="551d40425f15fd56.png"
           src="https://planetshoes.id/assets/551d40425f15fd56.png"
           alt="Planet Shoes" decoding="async"></a>
      <h2>{{ $title ?: 'Planet Shoes' }}</h2>
    </div>

    <div class="content">
      @yield('content')
    </div>

    <div class="footer">
      <p>Planet Shoes Purwokerto &amp; Purbalingga</p>
      <p>WhatsApp 0898 1103 354</p>
      <p><a href="https://www.instagram.com/planetshoespwt.id/" target="_blank">Instagram @planetshoespwt.id</a></p>
      <p class="copyright"><span>© 2026 Planet Shoes.</span></p>
    </div>
  </div>
</body>
</html>
