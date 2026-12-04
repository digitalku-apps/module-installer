<x-installer::layout :step="$step" :steps="$steps">
    <x-dk::alert variant="success" :title="__('installer::installer.finish.title')">{{ __('installer::installer.finish.body') }}</x-dk::alert>

    <div class="space-y-2">
        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('installer::installer.finish.cron') }}</p>
        <pre class="overflow-x-auto rounded-md bg-gray-900 p-3 text-xs text-gray-100" dir="ltr">{{ \Digitalku\Modules\Installer\Steps\FinishStep::cronLine() }}</pre>
        <p class="text-xs text-gray-500">{{ __('installer::installer.finish.cron_help') }}</p>
    </div>

    @if ($accounts = session('dk-installer.demo_accounts'))
        <div class="space-y-2" data-demo-accounts>
            <p class="text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('installer::installer.finish.demo_accounts') }}</p>
            <table class="w-full text-sm">
                @foreach ($accounts as $account)
                    <tr class="border-t border-gray-100 dark:border-gray-800">
                        <td class="py-1.5">{{ $account['role'] }}</td>
                        <td class="py-1.5 font-mono" dir="ltr">{{ $account['username'] }}</td>
                        <td class="py-1.5 font-mono" dir="ltr">{{ $account['password'] }}</td>
                    </tr>
                @endforeach
            </table>
            <p class="text-xs text-gray-500">{{ __('installer::installer.finish.demo_help') }}</p>
        </div>
    @endif

    <div class="flex justify-end">
        <x-dk::button :href="route('dk.login')" icon-trailing="log-in">{{ __('installer::installer.finish.login') }}</x-dk::button>
    </div>
</x-installer::layout>
