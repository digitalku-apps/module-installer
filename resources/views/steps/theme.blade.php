<x-installer::layout :step="$step" :steps="$steps">
    <form method="POST" action="{{ route('dk.installer.step.store', 'theme') }}" class="space-y-5">
        @csrf
        @if ($themes === [])
            <p class="text-sm text-gray-500">{{ __('installer::installer.theme.none') }}</p>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($themes as $name => $theme)
                    <label class="cursor-pointer overflow-hidden rounded-lg border border-gray-200 has-checked:border-primary-500 has-checked:ring-2 has-checked:ring-primary-500/30 dark:border-gray-800">
                        @if ($theme->screenshot())
                            <img src="{{ route('dk.theme.asset', ['theme' => $name, 'path' => 'screenshot']) }}?v={{ $theme->version }}" alt="" class="aspect-video w-full object-cover">
                        @else
                            <span class="flex aspect-video items-center justify-center bg-gray-100 text-gray-400 dark:bg-gray-800"><x-dk::icon name="layout-template" class="size-8" /></span>
                        @endif
                        <span class="flex items-center gap-2 p-3 text-sm font-medium">
                            <input type="radio" name="theme" value="{{ $name }}" @checked(old('theme', $values['theme'] ?? null) === $name)>
                            {{ $theme->title->resolve() }}
                            @if ($theme->rtl)<x-dk::badge>RTL</x-dk::badge>@endif
                        </span>
                    </label>
                @endforeach
            </div>
            @error('theme')<p class="text-xs text-danger-600">{{ $message }}</p>@enderror
        @endif
        @include('installer::partials.buttons')
    </form>
</x-installer::layout>
