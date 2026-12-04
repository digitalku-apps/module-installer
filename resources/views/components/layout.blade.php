{{-- Installer page: steps on the side, flash messages, step content. --}}
@props(['step', 'steps'])
<x-dk::layouts.installer :title="$step->label()" :steps="array_map(fn ($s) => $s->label(), $steps)" :current="$step->key()">
    <div class="space-y-5" data-installer-step="{{ $step->key() }}">
        @if ($step->description())
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $step->description() }}</p>
        @endif
        @if ($message = session('dk-installer.error'))
            <x-dk::alert variant="danger" data-installer-error>{{ $message }}</x-dk::alert>
        @endif
        @if ($message = session('dk-installer.notice'))
            <x-dk::alert variant="success">{{ $message }}</x-dk::alert>
        @endif

        {{ $slot }}

        @if (! in_array($step->key(), ['language', 'finish'], true))
            <form method="POST" action="{{ route('dk.installer.restart') }}" class="border-t border-gray-200 pt-4 text-end dark:border-gray-800"
                  data-confirm="{{ __('installer::installer.restart_confirm') }}">
                @csrf
                <button type="submit" class="text-xs text-gray-500 hover:text-danger-600 hover:underline">{{ __('installer::installer.restart') }}</button>
            </form>
        @endif
    </div>
</x-dk::layouts.installer>
