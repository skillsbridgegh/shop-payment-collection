@extends('layouts.base')
@section('title', 'Admin sign in')
@section('private', true)
@section('body')
<main class="login">
    @include('partials.brand', ['href' => route('subscribe')])
    <h1>Admin sign in</h1>
    <form class="stack" method="post" action="{{ route('admin.login') }}">
        @csrf
        <div class="field">
            <label for="password">Password</label>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required autofocus @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')<p class="error" id="password-error">{{ $message }}</p>@enderror
        </div>
        <button class="btn" type="submit">Sign in</button>
    </form>
</main>
@endsection
