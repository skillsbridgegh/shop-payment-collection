@extends('layouts.pay')
@section('title', 'Subscribe your shop')
@section('content')
<h1>Subscribe your shop</h1>
<p class="lead">Fill this in and we will send a code to your MoMo number to confirm.</p>
@include('partials.alert')
<form class="stack" id="subscribe-form" method="post" action="{{ route('subscribe') }}" data-busy="Sending your code…">
    @csrf
    @include('partials.field', ['name' => 'name', 'label' => 'Your name', 'attrs' => new \Illuminate\Support\HtmlString('autocomplete="name" maxlength="100"')])
    @include('partials.field', ['name' => 'phone', 'label' => 'Phone number', 'attrs' => new \Illuminate\Support\HtmlString('type="tel" inputmode="tel" autocomplete="tel" placeholder="024 123 4567" maxlength="20"')])
    @include('partials.field', ['name' => 'shop_name', 'label' => 'Shop name', 'attrs' => new \Illuminate\Support\HtmlString('autocomplete="organization" maxlength="100"')])
    <div class="field">
        <div class="label-row">
            <label for="momo_number">MoMo number to pay with</label>
            <button class="link nowrap" type="button" id="same-number" hidden>Same as phone</button>
        </div>
        <input class="input" id="momo_number" name="momo_number" value="{{ \App\Models\Subscription::localNumber(old('momo_number', '')) }}" type="tel" inputmode="tel" placeholder="024 123 4567" maxlength="20" required
            @error('momo_number') aria-invalid="true" aria-describedby="momo_number-error" @enderror>
        @error('momo_number')<p class="error" id="momo_number-error">{{ $message }}</p>@enderror
    </div>
    <fieldset class="field">
        <legend>Network</legend>
        <div class="networks">
            @foreach (\App\Models\Subscription::CHANNELS as $value => $label)
            <label class="network">
                <input type="radio" name="channel" value="{{ $value }}" required @checked(old('channel') === $value)>
                <span><img @class(['mtn' => $value === 'mtn_gh_rec']) src="{{ asset($value === 'mtn_gh_rec' ? 'img/mtn.svg' : 'img/telecel.png') }}" width="32" height="32" alt="">{{ $label }}<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7"/></svg></span>
            </label>
            @endforeach
        </div>
        @error('channel')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <button class="btn" type="submit">Subscribe for GHS {{ (float) $price }} a month</button>
    <p class="small">Your MoMo is charged GHS {{ (float) $price }} today, then the same amount every month until you cancel. To cancel, contact us.</p>
</form>
@endsection
@push('scripts')
<script src="{{ asset('js/subscribe.js') }}?v={{ filemtime(public_path('js/subscribe.js')) }}" defer></script>
@endpush
