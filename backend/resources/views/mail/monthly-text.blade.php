{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@foreach ($facts as $f)
{!! $f['label'] !!}: {!! $f['value'] !!}
@endforeach

{!! $hint !!}
{!! $button['label'] !!}: {!! $button['url'] !!}

الميل ده وصلك لأنك حفظت إيميلك في حسابك عندنا.
@if ($stop)
وقّف التذكير: {!! $stop !!}
@endif

{!! $footnote !!}
{{ config('brand.name') }} · https://{{ config('brand.site') }}
