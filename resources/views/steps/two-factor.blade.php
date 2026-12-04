<x-installer::layout :step="$step" :steps="$steps">
    @if ($completed && is_array($recoveryCodes))
        <x-dk::alert variant="warning" :title="__('installer::installer.two_factor.codes_title')">{{ __('installer::installer.two_factor.codes_intro') }}</x-dk::alert>
        <ul class="grid grid-cols-2 gap-2 font-mono text-sm" data-recovery-codes dir="ltr">
            @foreach ($recoveryCodes as $code)
                <li class="rounded bg-gray-100 px-3 py-2 dark:bg-gray-800">{{ $code }}</li>
            @endforeach
        </ul>
        <div class="flex justify-end">
            <x-dk::button :href="route('dk.installer.index')" icon-trailing="arrow-right">{{ __('installer::installer.two_factor.saved_codes') }}</x-dk::button>
        </div>
    @else
        <form method="POST" action="{{ route('dk.installer.step.store', 'two_factor') }}" class="space-y-5" x-data="{ method: {{ Js::from(old('method', 'totp')) }} }">
            @csrf
            @if ($emailAvailable)
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="method" value="totp" x-model="method"> {{ __('installer::installer.two_factor.totp') }}</label>
                    <label class="flex items-center gap-2"><input type="radio" name="method" value="email" x-model="method"> {{ __('installer::installer.two_factor.email') }}</label>
                </div>
            @else
                <input type="hidden" name="method" value="totp">
            @endif

            <div x-show="method === 'totp'" class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="shrink-0 rounded-lg bg-white p-2" data-qr>{!! $qr !!}</div>
                <div class="space-y-2 text-sm text-gray-600 dark:text-gray-400">
                    <p>{{ __('installer::installer.two_factor.scan') }}</p>
                    <p>{{ __('installer::installer.two_factor.secret') }}: <code class="font-mono text-gray-900 dark:text-gray-100" dir="ltr">{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
                </div>
            </div>
            @if ($emailAvailable)
                <div x-show="method === 'email'" x-cloak class="flex items-center gap-3 text-sm text-gray-600 dark:text-gray-400">
                    <span>{{ __('installer::installer.two_factor.email_to', ['email' => $email]) }}</span>
                    <x-dk::button type="submit" name="action" value="send_email" variant="outline" size="sm" formnovalidate>{{ __('installer::installer.two_factor.send') }}</x-dk::button>
                </div>
            @endif

            <x-dk::field :label="__('installer::installer.two_factor.code')" for="install-code" :error="$errors->first('code')">
                <input id="install-code" name="code" inputmode="numeric" autocomplete="one-time-code" class="dk-input max-w-48 font-mono" dir="ltr">
            </x-dk::field>
            @include('installer::partials.buttons', ['label' => __('installer::installer.two_factor.verify')])
        </form>
    @endif
</x-installer::layout>
