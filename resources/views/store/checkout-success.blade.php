@extends('layouts.store')

@section('title', 'Order Placed')

@section('content')
<div class="max-w-2xl mx-auto px-4 py-12">
    <div class="bg-white rounded-xl border shadow-sm p-8 text-center">
        <div class="w-16 h-16 mx-auto rounded-full bg-green-100 flex items-center justify-center mb-4">
            <i class="fas fa-check text-2xl text-green-600"></i>
        </div>
        <h1 class="text-2xl font-bold mb-2" style="color: #6B1A00;">Order Placed Successfully!</h1>
        <p class="text-sm text-gray-600">Thank you for shopping with SmartTech. Your order has been placed and is being processed.</p>

        @php
            $canPayAgain = !empty($razorpayEnabled)
                && ($order->payment_method ?? '') === 'razorpay'
                && in_array($order->payment_status ?? '', ['pending', 'failed'], true)
                && ($order->status ?? '') === 'placed';
        @endphp
        @if($canPayAgain)
            <p class="mt-4 p-3 bg-amber-50 text-amber-800 rounded-lg text-sm">Your online payment has not completed yet. You can try paying again below — your order is already placed, so this will not create a second order.</p>
        @endif

        <div class="mt-6 bg-gray-50 rounded-xl p-5 text-left space-y-2 text-sm">
            <div class="flex justify-between">
                <span class="text-gray-500">Order Number</span>
                <span class="font-bold text-gray-800">{{ $order->order_number ?? '' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Order Date</span>
                <span class="font-semibold text-gray-800">{{ optional($order->created_at)->format('d M Y, h:i A') ?? '' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Payment Method</span>
                <span class="font-semibold text-gray-800">{{ $order->payment_method === 'razorpay' ? 'Online (Razorpay)' : 'Cash on Delivery' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500">Payment Status</span>
                <span class="font-semibold text-gray-800 capitalize">{{ $order->payment_status ?? 'pending' }}</span>
            </div>
            <div class="flex justify-between border-t pt-2">
                <span class="text-gray-500">{{ ($order->payment_status ?? '') === 'paid' ? 'Total Paid' : 'Order Total' }}</span>
                <span class="font-bold text-red-800">&#8377;{{ number_format($order->total ?? 0, 2) }}</span>
            </div>
        </div>

        <div class="flex flex-col sm:flex-row gap-3 justify-center mt-8">
            @if($canPayAgain)
                <a href="{{ route('checkout.pay', $order->order_id ?? $order->id ?? '') }}" class="px-6 py-3 bg-red-800 text-white font-bold rounded-xl hover:bg-red-900">Pay Again</a>
            @endif
            <a href="{{ route('account.orders.show', $order->order_id ?? $order->id ?? '') }}" class="px-6 py-3 {{ $canPayAgain ? 'border border-gray-300 text-gray-700 font-semibold rounded-xl hover:bg-gray-50' : 'bg-red-800 text-white font-bold rounded-xl hover:bg-red-900' }}">View Order</a>
            <a href="{{ route('products') }}" class="px-6 py-3 border border-gray-300 text-gray-700 font-semibold rounded-xl hover:bg-gray-50">Continue Shopping</a>
        </div>
    </div>
</div>
@endsection
