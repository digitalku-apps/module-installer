<x-installer::layout :step="$step" :steps="$steps">
    @if ($appRoot)
        <x-dk::alert variant="warning" :title="__('installer::installer.requirements.docroot_title')">{{ __('installer::installer.requirements.docroot_help') }}</x-dk::alert>
    @endif
    @php
        $colors = ['ok' => 'text-success-600', 'warning' => 'text-warning-600', 'failed' => 'text-danger-600'];
        $icons = ['ok' => 'circle-check', 'warning' => 'triangle-alert', 'failed' => 'circle-x'];
        $passes = \Digitalku\Modules\Installer\Requirements::passes($rows);
    @endphp
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach (collect($rows)->groupBy('group') as $group => $items)
            <div>
                <p class="mb-2 text-xs font-semibold tracking-wide text-gray-500 uppercase">{{ __('installer::installer.requirements.groups.'.$group) }}</p>
                <ul class="space-y-1">
                    @foreach ($items as $row)
                        <li class="flex items-center gap-2 text-sm" data-requirement="{{ $row['key'] }}" data-status="{{ $row['status'] }}">
                            <x-dk::icon :name="$icons[$row['status']]" class="size-4 shrink-0 {{ $colors[$row['status']] }}" />
                            <span class="flex-1 text-gray-800 dark:text-gray-200">{{ $row['label'] }}</span>
                            <span class="text-xs text-gray-500" dir="ltr">{{ $row['value'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
    <form method="POST" action="{{ route('dk.installer.step.store', 'requirements') }}" class="flex justify-end gap-3">
        @csrf
        <x-dk::button variant="outline" :href="route('dk.installer.step', 'requirements')" icon="refresh-cw">{{ __('installer::installer.requirements.recheck') }}</x-dk::button>
        <x-dk::button type="submit" icon-trailing="arrow-right" :disabled="! $passes">{{ __('installer::installer.continue') }}</x-dk::button>
    </form>
</x-installer::layout>
