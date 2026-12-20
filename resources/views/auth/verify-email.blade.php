<x-guest-layout>
    <x-authentication-card>
        <x-slot name="logo">
            <x-authentication-card-logo />
        </x-slot>

        <h1 class="text-2xl font-bold text-slate-900">Verify your email</h1>
        <p class="mt-1 text-sm text-slate-500">
            We sent a verification link to <span class="font-semibold text-slate-700">{{ auth()->user()->email }}</span>.
            Click the link in that email to start booking trips. Check your spam folder if you can't find it.
        </p>

        @if (session('status') == 'verification-link-sent')
            <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                A new verification link has been sent to your email address.
            </div>
        @endif

        <form method="POST" action="{{ route('verification.send') }}" class="mt-6">
            @csrf
            <button type="submit" class="btn-primary w-full">Resend verification email</button>
        </form>

        <div class="mt-6 flex items-center justify-center gap-4 text-sm">
            <a href="{{ route('profile.show') }}" class="font-semibold text-brand-600 hover:text-brand-700">Wrong email? Edit profile</a>
            <span class="text-slate-300" aria-hidden="true">|</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="font-semibold text-slate-600 hover:text-slate-900">Log out</button>
            </form>
        </div>
    </x-authentication-card>
</x-guest-layout>
