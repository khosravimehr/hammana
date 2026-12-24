<x-layouts.auth title="تأیید رمز عبور">
    <div class="mb-8">
        <h1 class="text-2xl font-extrabold text-stone-900">تأیید دوباره رمز عبور</h1>
        <p class="mt-2 leading-7 text-stone-500">این بخش اطلاعات حساسی دارد. برای ادامه، رمز عبور خود را دوباره وارد کنید.</p>
    </div>
    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5" novalidate>
        @csrf
        <div class="space-y-1.5">
            <label for="confirm-password" class="block text-sm font-semibold text-stone-700">رمز عبور</label>
            <input id="confirm-password" name="password" type="password" dir="ltr" autocomplete="current-password" autofocus required class="field @error('password') field-invalid @enderror">
            @error('password')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <x-ui.button type="submit" class="w-full">تأیید</x-ui.button>
    </form>
</x-layouts.auth>
