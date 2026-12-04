<x-dk::layouts.installer :title="__('installer::installer.token.title')">
    <form method="POST" action="{{ route('dk.installer.token.check') }}" class="space-y-4">
        @csrf
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('installer::installer.token.help') }}</p>
        <x-dk::field :label="__('installer::installer.token.label')" for="install-token" :error="$errors->first('token')">
            <input id="install-token" type="password" name="token" class="dk-input" autocomplete="off" autofocus>
        </x-dk::field>
        <div class="flex justify-end"><x-dk::button type="submit">{{ __('installer::installer.continue') }}</x-dk::button></div>
    </form>
</x-dk::layouts.installer>
