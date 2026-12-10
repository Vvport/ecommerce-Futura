<div style="font-family:Arial,sans-serif;max-width:600px">
  <h2 style="color:#1d4ed8">Monitorly - Futura Sistemas</h2>
  @foreach ($alerts as $a)
    <div style="border-left:4px solid #{{ str_pad(dechex($colors[$a->level] ?? 0x3B82F6), 6, '0', STR_PAD_LEFT) }};padding:8px 12px;margin:12px 0;background:#f8fafc">
      <strong>{{ $a->title }}</strong><br>
      <span style="white-space:pre-line">{{ $a->message }}</span><br>
      <a href="{{ \App\Alerts\AlertDispatcher::link($a) }}">Abrir no painel</a>
    </div>
  @endforeach
</div>
