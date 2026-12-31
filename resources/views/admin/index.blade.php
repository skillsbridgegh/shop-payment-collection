@extends('layouts.base')
@use('App\Models\Subscription')
@section('title', 'Subscriptions')
@section('private', true)
@php
    $query = array_filter(['q' => $search, 'period' => $period] + ($period === 'dates' ? ['from' => $from?->format('Y-m-d'), 'to' => $to?->format('Y-m-d')] : []));
    $range = match (true) {
        $period === '' => 'in '.now()->format('F'),
        ! $to => 'since '.$from->format('j M Y'),
        ! $from => 'up to '.$to->format('j M Y'),
        $from->isSameDay($to) => 'on '.$from->format('j M Y'),
        $period !== 'dates' => 'in '.$from->format('F Y'),
        default => $from->format('j M Y').' to '.$to->format('j M Y'),
    };
@endphp
@section('body')
<header class="admin-bar"><div>
    @include('partials.brand', ['href' => route('admin.index')])
    <form method="post" action="{{ route('admin.logout') }}">@csrf<button class="link">Sign out</button></form>
</div></header>
<main class="admin">
    <div class="admin-head">
        <h1>Subscriptions</h1>
        <p>Collected {{ $range }}: <strong class="nowrap">GHS {{ number_format($collected, 2) }}</strong></p>
    </div>
    @include('partials.alert')
    @foreach ($toReview as $payment)
    <p class="alert warn">{{ $payment->subscription->shop_name }} paid GHS {{ $payment->amount }} instead of GHS {{ $payment->subscription->amount }} on {{ $payment->created_at->format('j M Y') }}. It was not counted. Check it in Hubtel (transaction {{ $payment->transaction_id }}).</p>
    @endforeach
    <nav class="tabs" aria-label="Status">
        @foreach (['active' => 'Active', 'overdue' => 'Overdue', 'processing' => 'Processing', 'ended' => 'Ended', 'unverified' => 'Not verified', 'all' => 'All'] as $key => $label)
        <a href="{{ route('admin.index', ['show' => $key] + $query) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }} <span>{{ $counts[$key] }}</span></a>
        @endforeach
    </nav>
    <form class="filters" method="get" role="search">
        <input type="hidden" name="show" value="{{ $filter }}">
        <label class="grow">Search<input class="input" type="search" name="q" value="{{ $search }}" placeholder="Shop, name or number"></label>
        <label>Signed up
            <select class="input" name="period" id="period">
                <option value="">Any time</option>
                <option value="today" @selected($period === 'today')>Today</option>
                <option value="yesterday" @selected($period === 'yesterday')>Yesterday</option>
                <option value="dates" @selected($period === 'dates')>Choose dates</option>
                <optgroup label="Month">
                    @foreach ($months as $month)
                    <option value="{{ $month->format('Y-m') }}" @selected($period === $month->format('Y-m'))>{{ $month->format('F Y') }}</option>
                    @endforeach
                </optgroup>
            </select>
        </label>
        <label data-dates>From<input class="input" type="date" name="from" value="{{ $period === 'dates' ? $from?->format('Y-m-d') : '' }}"></label>
        <label data-dates>To<input class="input" type="date" name="to" value="{{ $period === 'dates' ? $to?->format('Y-m-d') : '' }}"></label>
        <button class="btn">Apply</button>
        @if ($query)<a class="clear" href="{{ route('admin.index', ['show' => $filter]) }}">Clear</a>@endif
        @if ($subscriptions->isNotEmpty())<a class="btn quiet" href="{{ route('admin.export', ['show' => $filter] + $query) }}" download>Export to Excel</a>@endif
    </form>
    @if ($subscriptions->isEmpty())
    <p class="empty"><strong>{{ $query ? 'No shops match these filters' : 'Nothing here yet' }}</strong>{{ $query ? 'Try another tab, other dates or a shorter search.' : 'Shops appear here as they subscribe.' }}</p>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>Shop</th><th>Status</th><th>Amount</th><th>Pays with</th><th>Paid until</th><th>Signed up</th><th>Action</th></tr></thead>
        <tbody>
        @foreach ($subscriptions as $subscription)
        <tr>
            <td><strong>{{ $subscription->shop_name }}</strong><small>{{ $subscription->name }}, <a href="tel:+{{ $subscription->phone }}" class="nowrap">{{ Subscription::localNumber($subscription->phone) }}</a></small></td>
            <td><span class="tag {{ $subscription->isOverdue() ? 'overdue' : $subscription->status }}">{{ $subscription->statusLabel() }}</span></td>
            <td class="nowrap">GHS {{ number_format($subscription->amount, 2) }}<small>a month</small></td>
            <td class="nowrap">{{ Subscription::localNumber($subscription->momo_number) }}<small>{{ Subscription::CHANNELS[$subscription->channel] }}</small></td>
            <td class="nowrap" data-label="Paid until">{{ $subscription->paid_until?->format('j M Y') ?? 'Not paid' }}</td>
            <td class="nowrap" data-label="Signed up">{{ $subscription->created_at->format('j M Y') }}</td>
            <td>@if ($subscription->canBeCancelled())<form method="post" action="{{ route('admin.cancel', $subscription) }}" data-cancel="{{ $subscription->shop_name }}">@csrf<button class="link danger">Cancel</button></form>@endif</td>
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
<dialog class="modal" id="cancel-modal" aria-labelledby="cancel-title" aria-describedby="cancel-text">
    <h2 id="cancel-title">Cancel <span></span>?</h2>
    <p id="cancel-text">Hubtel will stop the monthly charge. To pay again, the shop will have to subscribe again.</p>
    <div class="modal-actions">
        <button type="button" class="btn quiet" data-close autofocus>Keep subscription</button>
        <button type="button" class="btn danger" data-yes>Cancel subscription</button>
    </div>
</dialog>
@endsection
