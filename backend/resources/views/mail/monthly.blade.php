{{-- The month's code to its owner (App\Mail\MonthlyCodeMail). Text twin: monthly-text --}}
@extends('mail.kit.layout')
@section('content')
@php($muted = \App\Reports\Kit\Brand::current()->color('muted'))
@foreach ($lines as $line)
<p style="margin:0 0 12px;">{{ $line }}</p>
@endforeach
@include('mail.kit.facts', ['facts' => $facts])
<p style="margin:0;font-size:14px;text-align:center;color:{{ $muted }};">{{ $hint }}</p>
<p style="margin:14px 0 0;font-size:13px;text-align:center;color:{{ $muted }};">الميل ده وصلك لأنك حفظت إيميلك في حسابك عندنا. @if ($stop)<a href="{{ $stop }}" style="color:{{ $muted }};text-decoration:underline;">وقّف التذكير</a>@else وقّف التذكير @endif</p>
@endsection
