@extends('layouts.base')
@use('App\Models\Subscription')
@section('title', 'Subscriptions')
@section('private', true)
@section('body')
<header class="admin-bar"><div>
    @include('partials.brand', ['href' => route('admin.index')])
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="link">Sign out</button></form>
</div></header>
<main class="admin">
    <div class="admin-head">
        <h1>Subscriptions</h1>
        <p>Collected in {{ now()->format('F') }}: <strong>GHS {{ number_format($collected, 2) }}</strong></p>
    </div>
    @include('partials.alert')
    @foreach ($toReview as $payment)
    <p class="alert warn">{{ $payment->subscription->shop_name }} paid GHS {{ $payment->amount }} instead of GHS {{ $payment->subscription->amount }} on {{ $payment->created_at->format('j M Y') }}. It was not counted. Check it in Hubtel (transaction {{ $payment->transaction_id }}).</p>
    @endforeach
    <div class="tools">
        <nav class="tabs" aria-label="Filter">
            @foreach (['active' => 'Active', 'overdue' => 'Overdue', 'processing' => 'Processing', 'ended' => 'Ended', 'unverified' => 'Not verified'] as $key => $label)
            <a href="{{ route('admin.index', array_filter(['show' => $key, 'q' => $search])) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }} <span>{{ $counts[$key] }}</span></a>
            @endforeach
        </nav>
        <form class="search" method="get" role="search">
            <input type="hidden" name="show" value="{{ $filter }}">
            <input class="input" type="search" name="q" value="{{ $search }}" placeholder="Shop, name or number" aria-label="Search subscriptions">
            <button class="btn">Search</button>
        </form>
    </div>
    @if ($subscriptions->isEmpty())
    <p class="empty"><strong>{{ $search !== '' ? 'No match for "'.$search.'" here' : 'Nothing here yet' }}</strong>{{ $search !== '' ? 'Try another tab or a shorter search.' : 'Shops appear here as they subscribe.' }}</p>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Shop</th><th>Status</th><th>Pays with</th><th>Paid until</th><th>Signed up</th><th>Action</th></tr></thead>
        <tbody>
        @foreach ($subscriptions as $subscription)
        <tr>
            <td><strong>{{ $subscription->shop_name }}</strong><small>{{ $subscription->name }}, <a href="tel:+{{ $subscription->phone }}" class="nowrap">{{ Subscription::localNumber($subscription->phone) }}</a></small></td>
            <td><span class="tag {{ $subscription->isOverdue() ? 'overdue' : $subscription->status }}">{{ $subscription->statusLabel() }}</span></td>
            <td class="nowrap">{{ Subscription::localNumber($subscription->momo_number) }}<small>{{ Subscription::CHANNELS[$subscription->channel] }}</small></td>
            <td class="nowrap" data-label="Paid until">{{ $subscription->paid_until?->format('j M Y') ?? 'Not paid' }}</td>
            <td class="nowrap" data-label="Signed up">{{ $subscription->created_at->format('j M Y') }}</td>
            <td>@if ($subscription->canBeCancelled())<form method="post" action="{{ route('admin.cancel', $subscription) }}" data-confirm="Cancel {{ $subscription->shop_name }}? Hubtel will stop charging this shop.">@csrf<button class="link danger">Cancel</button></form>@endif</td>
        </tr>
        @endforeach
        </tbody>
    </table></div>
    @if ($subscriptions->hasPages())
    <nav class="pager" aria-label="Pages">
        <span>@if ($subscriptions->previousPageUrl())<a href="{{ $subscriptions->previousPageUrl() }}">Newer</a>@endif</span>
        <span>@if ($subscriptions->nextPageUrl())<a href="{{ $subscriptions->nextPageUrl() }}">Older</a>@endif</span>
    </nav>
    @endif
    @endif
</main>
@endsection
