@extends('layouts.app')

@section('title', 'Manage Users')

@section('content')
<div class="mx-auto max-w-5xl">
    <h1 class="mb-6 text-3xl font-bold">Manage Users</h1>

    @if ($errors->has('role'))
        <div class="mb-4 rounded bg-red-100 px-4 py-3 text-red-800">{{ $errors->first('role') }}</div>
    @endif

    <div class="overflow-x-auto rounded-lg border bg-white shadow-sm">
        <table class="w-full text-left">
            <thead class="border-b bg-gray-50 text-sm">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Verified</th>
                    <th class="px-4 py-3">Role</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr class="border-b last:border-b-0">
                        <td class="px-4 py-3">{{ $user->name }}</td>
                        <td class="px-4 py-3">{{ $user->email }}</td>
                        <td class="px-4 py-3">{{ $user->hasVerifiedEmail() ? 'Yes' : 'No' }}</td>
                        <td class="px-4 py-3">
                            <form method="POST" action="{{ route('admin.users.update-role', $user) }}" class="flex items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <select name="role" class="rounded border-gray-300 text-sm">
                                    <option value="customer" @selected($user->role === 'customer')>Customer</option>
                                    <option value="admin" @selected($user->role === 'admin')>Admin</option>
                                </select>
                                <button type="submit" class="rounded bg-gray-900 px-3 py-1.5 text-sm text-white hover:bg-gray-700">
                                    Update
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-6">{{ $users->links() }}</div>
</div>
@endsection
