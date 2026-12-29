@extends('layouts.pay')
@section('title', 'Enter your code')
@section('private', true)
@section('content')
<h1>Enter the code we sent you</h1>
<p class="lead">Check the SMS on <strong class="nowrap">{{ \App\Models\Subscription::localNumber($subscription->momo_number) }}</strong>. The code starts with {{ $subscription->otp_prefix }}. Type only the 4 digits after it.</p>
<form class="stack" method="post" action="{{ route('subscription.show', $subscription) }}" data-busy="Checking your code…">
    @csrf
    <div class="field">
        <label for="otp">4-digit code</label>
        <div class="otp">
            <b aria-hidden="true">{{ $subscription->otp_prefix }}</b>
            <input id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{4}" maxlength="4" placeholder="0000" required autofocus
                @error('otp') aria-invalid="true" aria-describedby="otp-error" @enderror>
        </div>
        @error('otp')<p class="error" id="otp-error">{{ $message }}</p>@enderror
    </div>
    <button class="btn" type="submit">Confirm and pay GHS {{ (float) $subscription->amount }}</button>
    <p class="small">No code, or wrong number? <a href="{{ route('subscribe') }}">Start again</a></p>
</form>
@endsection
