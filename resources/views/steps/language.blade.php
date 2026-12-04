<x-installer::layout :step="$step" :steps="$steps">
    <form method="POST" action="{{ route('dk.installer.step.store', 'language') }}" class="space-y-5">
        @csrf
        @php $locale = $fields[0]; @endphp
        <x-dk::field :label="$locale->label" for="install-locale" :error="$errors->first('locale')">
            <select id="install-locale" name="locale" class="dk-input" onchange="this.form.querySelector('[name=preview]').value='1'; this.form.submit()">
                @foreach ($locale->options as $code => $name)
                    <option value="{{ $code }}" @selected(old('locale', app()->getLocale()) === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </x-dk::field>
        <input type="hidden" name="preview" value="0">
        <x-dk::license-notice name="accept_license" :error="$errors->first('accept_license')" />
        @include('installer::partials.buttons')
    </form>
</x-installer::layout>
