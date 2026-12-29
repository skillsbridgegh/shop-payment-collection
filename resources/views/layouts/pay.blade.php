@extends('layouts.base')
@section('body')
<div class="page">
    <header class="panel">
        @include('partials.brand', ['href' => route('subscribe')])
        <div class="panel-body">
            <div class="sign-wrap">
                <div class="chains" aria-hidden="true"><span></span><span></span></div>
                <div class="sign">
                    <div class="sign-face" @if (! isset($subscription)) aria-hidden="true" @endif>
                        @php($signName = isset($subscription) ? $subscription->shop_name : (old('shop_name') ?: 'Your shop name'))
                        <p id="sign-name" @class(['sign-name', 'long' => mb_strlen($signName) > 22, 'longer' => mb_strlen($signName) > 40])>{{ $signName }}</p>
                        <p id="sign-tel" class="sign-tel">Tel: {{ isset($subscription) ? \App\Models\Subscription::localNumber($subscription->phone) : '0XX XXX XXXX' }}</p>
                    </div>
                </div>
                @yield('plate')
            </div>
            <p class="price"><strong>GHS {{ (float) (isset($subscription) ? $subscription->amount : $price) }}</strong> <span>per month</span></p>
            <p class="panel-note">Charged to your MoMo once a month until you cancel. To cancel, contact us.</p>
        </div>
    </header>
    <main class="main"><div class="main-inner">@yield('content')</div></main>
</div>
@endsection
