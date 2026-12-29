@extends('layouts.pay')
@php
    use App\Models\Subscription;
    $overdue = $subscription->isOverdue();
    $paid = $subscription->status === Subscription::ACTIVE && ! $overdue;
    $momo = Subscription::localNumber($subscription->momo_number);
    $until = $subscription->paid_until?->format('j F Y');
@endphp
@section('title', $paid ? 'Subscription active' : 'Your subscription')
@section('private', true)
@if ($paid)
@section('body-class', 'is-paid')
@section('plate')
<div class="plate"><div class="chains" aria-hidden="true"><span></span><span></span></div><p>Paid until {{ $until }}</p></div>
@endsection
@endif
@section('content')
@if ($subscription->status === Subscription::PROCESSING)
    <div data-poll="{{ route('subscription.status', $subscription) }}">
        <h1>Approve the payment on your phone</h1>
        <p class="lead">A prompt for GHS&nbsp;{{ (float) $subscription->amount }} is on its way to <strong class="nowrap">{{ $momo }}</strong>. Enter your MoMo PIN to approve it.</p>
        <p class="waiting" role="status">Waiting for your payment</p>
        @if ($subscription->channel === 'mtn_gh_rec')
        <p class="steps-title">No prompt on your phone?</p>
        <ol class="steps">
            <li>Dial <strong>*170#</strong></li>
            <li>Choose <strong>My Wallet</strong></li>
            <li>Choose <strong>My Approvals</strong></li>
            <li>Choose <strong>PreApprovals</strong> and approve</li>
        </ol>
        @endif
        <p class="alert warn" id="slow" hidden>This can take up to 10 minutes. You can close this page and open the same link later to check. Please do not pay again.</p>
    </div>
@elseif ($paid)
    <h1>Payment received. Your shop is subscribed.</h1>
    <p class="lead">Thank you, {{ $subscription->name }}. Your next payment of GHS&nbsp;{{ (float) $subscription->amount }} is on {{ $until }}. Keep money in your MoMo so it goes through.</p>
    <dl class="facts">
        <div><dt>Shop</dt><dd>{{ $subscription->shop_name }}</dd></div>
        <div><dt>Paying with</dt><dd>{{ Subscription::CHANNELS[$subscription->channel] }}, {{ $momo }}</dd></div>
        <div><dt>Paid until</dt><dd>{{ $until }}</dd></div>
    </dl>
@elseif ($overdue)
    <h1>Your last payment did not go through</h1>
    <p class="lead">Your subscription was paid until {{ $until }}. Put at least GHS&nbsp;{{ (float) $subscription->amount }} in your MoMo, then subscribe again.</p>
    <p class="actions"><a class="btn" href="{{ route('subscribe') }}">Subscribe again</a></p>
@elseif ($subscription->status === Subscription::FAILED)
    <h1>The payment did not go through</h1>
    <p class="lead">Check that <strong class="nowrap">{{ $momo }}</strong> has at least GHS&nbsp;{{ (float) $subscription->amount }}, then try again and approve the prompt on your phone.</p>
    <p class="actions"><a class="btn" href="{{ route('subscribe') }}">Try again</a></p>
@else
    <h1>This subscription is cancelled</h1>
    <p class="lead">Your MoMo will not be charged again.@if ($subscription->paid_until?->isFuture()) It is paid until {{ $until }}.@endif</p>
    <p class="actions"><a class="btn" href="{{ route('subscribe') }}">Subscribe again</a></p>
@endif
@endsection
