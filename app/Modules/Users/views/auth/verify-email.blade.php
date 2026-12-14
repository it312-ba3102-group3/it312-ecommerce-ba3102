@extends('layouts.app')

@section('title', 'Verify Email')

@section('content')
<div class="mx-auto max-w-lg rounded-lg border bg-white p-6 shadow-sm">
    <h1 class="text-2xl font-bold">Verify your email address</h1>
    <p class="mt-3 text-gray-600">
        Before continuing, please check your email for a verification link.
    </p>

    @if (session('status'))
        <div class="mt-4 rounded bg-green-100 px-4 py-3 text-green-800">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
        @csrf
        <button type="submit" class="rounded bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">
            Resend verification email
        </button>
    </form>
</div>
@endsection
