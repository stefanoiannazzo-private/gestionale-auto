@php $primary = $primary ?? true; @endphp
<a href="{{ $href }}" style="display:inline-block;margin:4px 8px 4px 0;padding:12px 22px;border-radius:8px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;text-decoration:none;{{ $primary ? 'background:#A63C32;color:#ffffff;border:2px solid #A63C32' : 'background:#ffffff;color:#171717;border:2px solid #cccccc' }}">{{ $label }}</a>
