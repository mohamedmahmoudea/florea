@extends('admin.auth.layout')
@section('title', 'دخول اللوحة')
@section('form')
    <h1>دخول لوحة التحكم</h1>
    <form method="post" action="/admin/login" data-bloom>
      @csrf
      <input type="hidden" name="next" value="{{ $next }}">
      <div class="field">
        <label for="email">الإيميل</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" dir="ltr" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email')<p class="field-error" id="email-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <div class="field">
        <label for="password">الباسوورد</label>
        <div class="pass" dir="ltr">
          <input type="password" id="password" name="password" required autocomplete="current-password" dir="ltr" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
          <button type="button" data-show="password" aria-label="إظهار الباسوورد" aria-pressed="false" hidden><svg class="eye" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg><svg class="eye-off" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg></button>
        </div>
        @error('password')<p class="field-error" id="password-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <label class="remember"><input type="checkbox" name="remember" value="1"> افتكرني على الجهاز ده</label>
      <button class="btn btn--primary btn--block" type="submit">دخول</button>
    </form>
@endsection
